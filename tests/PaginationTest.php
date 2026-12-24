<?php

declare(strict_types=1);

namespace RayaCash\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use RayaCash\Invoice;
use RayaCash\ListObject;
use RayaCash\Merchant;
use RayaCash\Payment;
use RayaCash\PaymentLink;
use RayaCash\Product;
use RayaCash\PspCustomer;
use RayaCash\PspTransfer;
use RayaCash\RayaCash;
use RayaCash\RayaClient;
use RayaCash\Tests\Support\Fixtures;
use RayaCash\Tests\Support\RecordedRequest;
use RayaCash\Tests\Support\TestCase;
use RayaCash\Transfer;

/**
 * La paginación por cursor: nextPage() y autoPagingIter(), un Generator que pide cada página
 * recién cuando hace falta (test_pagination.py, con los extras de pagination.test.ts).
 *
 * Los 4 tests de Python que solo existen para async (async for y mezclar for con async for) no
 * tienen equivalente: PHP es sincrónico.
 *
 * Cada test llama a autoPagingIter() antes de su primer foreach o if. Después de uno, Xdebug 3.5
 * escribe fuera de lugar al anotar las ramas de un generador, y la cobertura puede terminar en un
 * «Segmentation fault».
 */
final class PaginationTest extends TestCase
{
    private const NO_CONTEXT = 'Esta lista no sabe cómo pedir la página siguiente (no vino de un '
        . "método list): pedila vos con ['cursor' => \$page->next_cursor].";

    public function testAutoPagingIterWalksEveryPage(): void
    {
        $this->queueThreePages();
        $page = $this->api->client()->transfers->list(
            ['direction' => 'inbound', 'limit' => 2],
            ['api_key' => Fixtures::OTHER_KEY],
        );
        self::assertSame(['t1', 't2', 't3', 't4', 't5'], self::ids($page->autoPagingIter()));
        self::assertCount(3, $this->api->requests); // al llegar al final no pide otra página
        self::assertSame(
            [
                ['direction' => 'inbound', 'limit' => '2'],
                ['direction' => 'inbound', 'limit' => '2', 'cursor' => 'c1'],
                ['direction' => 'inbound', 'limit' => '2', 'cursor' => 'c2'],
            ],
            $this->queries(),
        );
        // Las opciones de la primera request también viajan en las siguientes.
        self::assertSame(['Bearer ' . Fixtures::OTHER_KEY], $this->authorizations());
    }

    /** «se puede cortar el recorrido a mitad de camino» (Node). */
    public function testTheWalkCanStopHalfway(): void
    {
        $this->queueThreePages();
        $page = $this->api->client()->transfers->list();
        $ids = [];
        foreach ($page->autoPagingIter() as $transfer) {
            $ids[] = $transfer->id;
            if (count($ids) === 3) {
                break;
            }
        }
        self::assertSame(['t1', 't2', 't3'], $ids);
        self::assertCount(2, $this->api->requests);
        self::assertSame(1, $this->api->pending());
    }

    /**
     * De PHP: autoPagingIter() es un Generator perezoso. Armarlo no pide nada, y la página
     * siguiente se pide recién al pasar el último elemento de la anterior.
     */
    public function testAutoPagingIterIsALazyGenerator(): void
    {
        $this->queueThreePages();
        $transfers = $this->api->client()->transfers->list()->autoPagingIter();
        self::assertCount(1, $this->api->requests);
        self::assertSame([0, 't1'], [$transfers->key(), $transfers->current()->id]);
        $transfers->next();
        self::assertSame([1, 't2'], [$transfers->key(), $transfers->current()->id]);
        self::assertCount(1, $this->api->requests); // toda la primera página, sin pedir otra
        $transfers->next();
        self::assertSame([2, 't3'], [$transfers->key(), $transfers->current()->id]);
        self::assertCount(2, $this->api->requests);
    }

    /** De PHP: las claves siguen 0, 1, 2… entre páginas, así iterator_to_array() no pisa nada. */
    public function testAutoPagingIterKeysKeepCountingAcrossPages(): void
    {
        $this->queueThreePages();
        $all = iterator_to_array($this->api->client()->transfers->list()->autoPagingIter());
        self::assertSame([0, 1, 2, 3, 4], array_keys($all));
        self::assertSame(['t1', 't2', 't3', 't4', 't5'], self::ids($all));
    }

    /** De PHP (Q7 del diseño): una página vacía en el medio no corta el recorrido. */
    public function testAutoPagingIterFollowsEmptyPagesInTheMiddle(): void
    {
        $this->api->add(200, Fixtures::transferPage(['t1'], 'c1'));
        $this->api->add(200, Fixtures::transferPage([], 'c2'));
        $this->api->add(200, Fixtures::transferPage(['t2'], null));
        $page = $this->api->client()->transfers->list();
        self::assertSame(['t1', 't2'], self::ids($page->autoPagingIter()));
        self::assertSame([[], ['cursor' => 'c1'], ['cursor' => 'c2']], $this->queries());
    }

    public function testNextPageOnTheLastPageMakesNoRequest(): void
    {
        $this->api->add(200, Fixtures::transferPage(['t1'], null));
        $page = $this->api->client()->transfers->list(['direction' => 'outbound']);
        $empty = $page->nextPage();
        self::assertSame([], iterator_to_array($empty));
        self::assertFalse($empty->has_more);
        self::assertSame(ListObject::class, $empty::class); // el instanceof de Node
        // Python lo repite con next_page_async(); acá no hay async: otra vez nextPage().
        self::assertSame([], $page->nextPage()->data);
        self::assertCount(1, $this->api->requests);
        self::assertSame([], iterator_to_array($empty->autoPagingIter()));
        // Como en Node: la siguiente de la página vacía también está vacía, sin request.
        self::assertSame([], self::ids($empty->nextPage()->autoPagingIter()));
        self::assertCount(1, $this->api->requests);
    }

    /** @return iterable<string, array{mixed}> */
    public static function missingCursors(): iterable
    {
        yield 'next_cursor null' => [null];
        // De PHP, con la misma regla que Python: el cursor tiene que ser un string no vacío.
        yield 'next_cursor vacío' => [''];
        yield 'next_cursor numérico' => [123];
    }

    #[DataProvider('missingCursors')]
    public function testHasMoreWithoutACursorStops(mixed $cursor): void
    {
        $this->api->add(
            200,
            ['object' => 'list', 'data' => [], 'has_more' => true, 'next_cursor' => $cursor],
        );
        $page = $this->api->client()->transfers->list();
        self::assertSame([], iterator_to_array($page->autoPagingIter()));
        self::assertSame([], $page->nextPage()->data);
        self::assertCount(1, $this->api->requests);
    }

    public function testAListWithoutContextCannotFetchMore(): void
    {
        $page = ListObject::constructFrom(Fixtures::transferPage(['t1'], 'c1'));
        // RuntimeError «…pedila vos con cursor=next_cursor.» en Python; acá, un LogicException
        // con la sintaxis de PHP.
        $error = self::assertThrows(
            \LogicException::class,
            static fn() => $page->nextPage(),
            "['cursor' => \$page->next_cursor]",
        );
        self::assertSame(self::NO_CONTEXT, $error->getMessage());
        self::assertSame(['t1'], self::ids($page));

        // De PHP: count() es el de esta página, y autoPagingIter() da t1 y falla igual al ir a
        // buscar la siguiente.
        self::assertCount(1, $page);
        $transfers = $page->autoPagingIter();
        self::assertSame(['t1'], self::ids([$transfers->current()]));
        $error = self::assertThrows(
            \LogicException::class,
            static function () use ($transfers): void {
                $transfers->next();
            },
        );
        self::assertSame(self::NO_CONTEXT, $error->getMessage());
        self::assertSame([], $this->api->requests);
    }

    /** De PHP: una lista del estilo global también pagina, con la configuración global. */
    public function testTheGlobalStyleAlsoPages(): void
    {
        RayaCash::setApiKey(Fixtures::TEST_KEY);
        RayaCash::setHttpClient($this->api);
        $this->queueThreePages();
        $page = Transfer::list(['limit' => 2]);
        self::assertSame(['t1', 't2', 't3', 't4', 't5'], self::ids($page->autoPagingIter()));
        self::assertSame(
            [
                ['limit' => '2'],
                ['limit' => '2', 'cursor' => 'c1'],
                ['limit' => '2', 'cursor' => 'c2'],
            ],
            $this->queries(),
        );
        self::assertSame(['Bearer ' . Fixtures::TEST_KEY], $this->authorizations());
    }

    /**
     * Raya PSP: los clientes se recorren por su propia ruta, con los mismos filtros y las mismas
     * opciones, y cada elemento es un PspCustomer.
     */
    public function testPspCustomersWalkEveryPage(): void
    {
        $this->api->add(200, Fixtures::pspCustomerPage(['pspc_1', 'pspc_2'], 'c1'));
        $this->api->add(200, Fixtures::pspCustomerPage(['pspc_3', 'pspc_4'], 'c2'));
        $this->api->add(200, Fixtures::pspCustomerPage(['pspc_5'], null));
        $page = $this->api->client()->psp->customers->list(
            ['status' => 'active', 'limit' => 2],
            ['api_key' => Fixtures::OTHER_KEY],
        );
        $ids = [];
        $classes = [];
        foreach ($page->autoPagingIter() as $index => $pspCustomer) {
            $ids[$index] = $pspCustomer->id;
            $classes[] = $pspCustomer::class;
        }
        self::assertSame(['pspc_1', 'pspc_2', 'pspc_3', 'pspc_4', 'pspc_5'], $ids);
        self::assertSame(array_fill(0, 5, PspCustomer::class), $classes);
        foreach ($this->api->requests as $request) {
            self::assertSame('/v1/psp/customers', $request->path);
        }
        self::assertSame(
            [
                ['status' => 'active', 'limit' => '2'],
                ['status' => 'active', 'limit' => '2', 'cursor' => 'c1'],
                ['status' => 'active', 'limit' => '2', 'cursor' => 'c2'],
            ],
            $this->queries(),
        );
        self::assertSame(['Bearer ' . Fixtures::OTHER_KEY], $this->authorizations());
    }

    /**
     * Raya PSP: las transferencias de un cliente, página por página con nextPage() y con el
     * estilo global, por su propia ruta y con el mismo filtro.
     */
    public function testPspTransfersWalkEveryPage(): void
    {
        RayaCash::setApiKey(Fixtures::TEST_KEY);
        RayaCash::setHttpClient($this->api);
        $this->api->add(200, Fixtures::pspTransferPage(['pspt_1', 'pspt_2'], 'c1'));
        $this->api->add(200, Fixtures::pspTransferPage(['pspt_3'], null));
        $page = PspTransfer::list(['customer' => Fixtures::PSP_CUSTOMER_ID, 'limit' => 2]);
        $next = $page->nextPage();
        $ids = [];
        $classes = [];
        foreach ([$page, $next] as $each) {
            foreach ($each as $pspTransfer) {
                $ids[] = $pspTransfer->id;
                $classes[] = $pspTransfer::class;
            }
        }
        self::assertSame(['pspt_1', 'pspt_2', 'pspt_3'], $ids);
        self::assertSame(array_fill(0, 3, PspTransfer::class), $classes);
        self::assertFalse($next->has_more);
        // La última página no pide otra.
        self::assertSame([], $next->nextPage()->data);
        foreach ($this->api->requests as $request) {
            self::assertSame('/v1/psp/transfers', $request->path);
        }
        self::assertSame(
            [
                ['customer' => Fixtures::PSP_CUSTOMER_ID, 'limit' => '2'],
                ['customer' => Fixtures::PSP_CUSTOMER_ID, 'limit' => '2', 'cursor' => 'c1'],
            ],
            $this->queries(),
        );
        self::assertSame(['Bearer ' . Fixtures::TEST_KEY], $this->authorizations());
    }

    /**
     * El Facturador: las facturas se recorren por su propia ruta, con los mismos filtros y las
     * mismas opciones (con autoPagingIter() y con el estilo global), y cada elemento es una
     * Invoice.
     */
    public function testInvoicesWalkEveryPage(): void
    {
        $this->api->add(200, Fixtures::invoicePage(['inv_1', 'inv_2'], 'c1'));
        $this->api->add(200, Fixtures::invoicePage(['inv_3', 'inv_4'], 'c2'));
        $this->api->add(200, Fixtures::invoicePage(['inv_5'], null));
        $page = $this->api->client()->invoices->list(
            ['status' => 'issued', 'created_gte' => '2026-11-01T00:00:00-03:00', 'limit' => 2],
            ['api_key' => Fixtures::OTHER_KEY],
        );
        $ids = [];
        $classes = [];
        foreach ($page->autoPagingIter() as $index => $invoice) {
            $ids[$index] = $invoice->id;
            $classes[] = $invoice::class;
        }
        self::assertSame(['inv_1', 'inv_2', 'inv_3', 'inv_4', 'inv_5'], $ids);
        self::assertSame(array_fill(0, 5, Invoice::class), $classes);
        foreach ($this->api->requests as $request) {
            self::assertSame('/v1/invoices', $request->path);
        }
        $filters = ['status' => 'issued', 'created_gte' => '2026-11-01T00:00:00-03:00'];
        self::assertSame(
            [
                [...$filters, 'limit' => '2'],
                [...$filters, 'limit' => '2', 'cursor' => 'c1'],
                [...$filters, 'limit' => '2', 'cursor' => 'c2'],
            ],
            $this->queries(),
        );
        self::assertSame(['Bearer ' . Fixtures::OTHER_KEY], $this->authorizations());

        // Con el estilo global, página por página con nextPage().
        RayaCash::setApiKey(Fixtures::TEST_KEY);
        RayaCash::setHttpClient($this->api);
        $this->api->requests = [];
        $this->api->add(200, Fixtures::invoicePage(['inv_6'], 'c3'));
        $this->api->add(200, Fixtures::invoicePage(['inv_7'], null));
        $first = Invoice::list(['status' => 'rejected']);
        $next = $first->nextPage();
        self::assertSame(['inv_6', 'inv_7'], [$first->data[0]->id, $next->data[0]->id]);
        self::assertFalse($next->has_more);
        self::assertSame(
            [['status' => 'rejected'], ['status' => 'rejected', 'cursor' => 'c3']],
            $this->queries(),
        );
        self::assertSame(['Bearer ' . Fixtures::TEST_KEY], $this->authorizations());
    }

    /**
     * Los merchants: se recorren por su propia ruta (/v1/payments/merchants, no la de los pagos),
     * con el mismo status, el mismo limit y las mismas opciones (con autoPagingIter() y con el
     * estilo global), y cada elemento es un Merchant.
     */
    public function testMerchantsWalkEveryPage(): void
    {
        $this->api->add(200, Fixtures::merchantPage(['mch_1', 'mch_2'], 'c1'));
        $this->api->add(200, Fixtures::merchantPage(['mch_3', 'mch_4'], 'c2'));
        $this->api->add(200, Fixtures::merchantPage(['mch_5'], null));
        $page = $this->api->client()->payments->merchants->list(
            ['status' => 'inactive', 'limit' => 2],
            ['api_key' => Fixtures::OTHER_KEY],
        );
        $ids = [];
        $classes = [];
        foreach ($page->autoPagingIter() as $index => $merchant) {
            $ids[$index] = $merchant->id;
            $classes[] = $merchant::class;
        }
        self::assertSame(['mch_1', 'mch_2', 'mch_3', 'mch_4', 'mch_5'], $ids);
        self::assertSame(array_fill(0, 5, Merchant::class), $classes);
        foreach ($this->api->requests as $request) {
            self::assertSame('/v1/payments/merchants', $request->path);
        }
        self::assertSame(
            [
                ['status' => 'inactive', 'limit' => '2'],
                ['status' => 'inactive', 'limit' => '2', 'cursor' => 'c1'],
                ['status' => 'inactive', 'limit' => '2', 'cursor' => 'c2'],
            ],
            $this->queries(),
        );
        self::assertSame(['Bearer ' . Fixtures::OTHER_KEY], $this->authorizations());

        // Con el estilo global, página por página con nextPage().
        RayaCash::setApiKey(Fixtures::TEST_KEY);
        RayaCash::setHttpClient($this->api);
        $this->api->requests = [];
        $this->api->add(200, Fixtures::merchantPage(['mch_6'], 'c3'));
        $this->api->add(200, Fixtures::merchantPage(['mch_7'], null));
        $first = Merchant::list(['status' => 'active']);
        $next = $first->nextPage();
        self::assertSame(['mch_6', 'mch_7'], [$first->data[0]->id, $next->data[0]->id]);
        self::assertFalse($next->has_more);
        self::assertSame(
            [['status' => 'active'], ['status' => 'active', 'cursor' => 'c3']],
            $this->queries(),
        );
        self::assertSame(['Bearer ' . Fixtures::TEST_KEY], $this->authorizations());
    }

    /**
     * Las tres listas de los links de pago, con el cliente y con el estilo global: su ruta, el
     * status que filtra, sus páginas de ejemplo, la clase de cada elemento, la clave con la que
     * salen (con el cliente, la de otra cuenta, que va en las opciones) y cómo se piden.
     *
     * @return iterable<string, array{
     *     string,
     *     string,
     *     \Closure(list<string>, string|null): array<string, mixed>,
     *     class-string<Product|PaymentLink|Payment>,
     *     string,
     *     \Closure(RayaClient): ListObject<Product|PaymentLink|Payment>,
     * }>
     */
    public static function linkLists(): iterable
    {
        $other = ['api_key' => Fixtures::OTHER_KEY];
        $products = ['/v1/products', 'archived', Fixtures::productPage(...), Product::class];
        yield 'products->list' => [
            ...$products,
            Fixtures::OTHER_KEY,
            static fn(RayaClient $client): ListObject => $client->products->list(
                ['status' => 'archived', 'limit' => 2],
                $other,
            ),
        ];
        yield 'Product::list' => [
            ...$products,
            Fixtures::TEST_KEY,
            static fn(): ListObject => Product::list(['status' => 'archived', 'limit' => 2]),
        ];
        $links = [
            '/v1/payment_links',
            'active',
            Fixtures::paymentLinkPage(...),
            PaymentLink::class,
        ];
        yield 'paymentLinks->list' => [
            ...$links,
            Fixtures::OTHER_KEY,
            static fn(RayaClient $client): ListObject => $client->paymentLinks->list(
                ['status' => 'active', 'limit' => 2],
                $other,
            ),
        ];
        yield 'PaymentLink::list' => [
            ...$links,
            Fixtures::TEST_KEY,
            static fn(): ListObject => PaymentLink::list(['status' => 'active', 'limit' => 2]),
        ];
        $payments = [
            '/v1/payment_links/' . Fixtures::PAYMENT_LINK_ID . '/payments',
            'succeeded',
            Fixtures::linkPaymentPage(...),
            Payment::class,
        ];
        yield 'paymentLinks->listPayments' => [
            ...$payments,
            Fixtures::OTHER_KEY,
            static fn(RayaClient $client): ListObject => $client->paymentLinks->listPayments(
                Fixtures::PAYMENT_LINK_ID,
                ['status' => 'succeeded', 'limit' => 2],
                $other,
            ),
        ];
        yield 'PaymentLink::listPaymentsById' => [
            ...$payments,
            Fixtures::TEST_KEY,
            static fn(): ListObject => PaymentLink::listPaymentsById(
                Fixtures::PAYMENT_LINK_ID,
                ['status' => 'succeeded', 'limit' => 2],
            ),
        ];
    }

    /**
     * Los productos, los links y los pagos de un link: cada lista se recorre por su propia ruta (la
     * de los pagos lleva el id del link), con los mismos filtros y las mismas opciones.
     *
     * @param \Closure(list<string>, string|null): array<string, mixed> $pageOf
     * @param class-string<Product|PaymentLink|Payment> $class
     * @param \Closure(RayaClient): ListObject<Product|PaymentLink|Payment> $list
     */
    #[DataProvider('linkLists')]
    public function testLinkListsWalkEveryPage(
        string $path,
        string $status,
        \Closure $pageOf,
        string $class,
        string $key,
        \Closure $list,
    ): void {
        RayaCash::setApiKey(Fixtures::TEST_KEY);
        RayaCash::setHttpClient($this->api);
        $this->api->add(200, $pageOf(['x1', 'x2'], 'k1'));
        $this->api->add(200, $pageOf(['x3', 'x4'], 'k2'));
        $this->api->add(200, $pageOf(['x5'], null));
        $ids = [];
        $classes = [];
        foreach ($list($this->api->client())->autoPagingIter() as $index => $item) {
            $ids[$index] = $item->id;
            $classes[] = $item::class;
        }
        self::assertSame(['x1', 'x2', 'x3', 'x4', 'x5'], $ids);
        self::assertSame(array_fill(0, 5, $class), $classes);
        $filters = ['status' => $status, 'limit' => '2'];
        self::assertSame(
            [$filters, [...$filters, 'cursor' => 'k1'], [...$filters, 'cursor' => 'k2']],
            $this->queries(), // al llegar al final no pide otra página
        );
        foreach ($this->api->requests as $request) {
            self::assertSame(['GET', $path], [$request->method, $request->path]);
        }
        // Las opciones de la primera request también viajan en las siguientes.
        self::assertSame(["Bearer {$key}"], $this->authorizations());
    }

    /**
     * Cortar el foreach no pide más. nextPage() trae la página que sigue y, en la última, nada.
     *
     * @param \Closure(list<string>, string|null): array<string, mixed> $pageOf
     * @param class-string<Product|PaymentLink|Payment> $class
     * @param \Closure(RayaClient): ListObject<Product|PaymentLink|Payment> $list
     */
    #[DataProvider('linkLists')]
    public function testLinkListsGoPageByPage(
        string $path,
        string $status,
        \Closure $pageOf,
        string $class,
        string $key,
        \Closure $list,
    ): void {
        RayaCash::setApiKey(Fixtures::TEST_KEY);
        RayaCash::setHttpClient($this->api);
        $this->api->add(200, $pageOf(['x1', 'x2'], 'k1'));
        $page = $list($this->api->client());
        foreach ($page->autoPagingIter() as $item) {
            self::assertSame('x1', $item->id);
            break;
        }
        self::assertTrue($page->has_more);
        self::assertCount(1, $this->api->requests);
        $this->api->add(200, $pageOf(['x3'], null));
        $last = $page->nextPage();
        self::assertCount(1, $last);
        self::assertSame(['x3', $class], [$last->data[0]->id, $last->data[0]::class]);
        self::assertSame([], $last->nextPage()->data);
        $filters = ['status' => $status, 'limit' => '2'];
        self::assertSame([$filters, [...$filters, 'cursor' => 'k1']], $this->queries());
        self::assertSame(['GET', $path], [$this->api->last()->method, $this->api->last()->path]);
        self::assertSame(["Bearer {$key}"], $this->authorizations());
    }

    /** $paymentLink->listPayments() también pagina, con el cliente del que vino el link. */
    public function testThePaymentsOfALinkYouHaveWalkEveryPage(): void
    {
        $this->api->add(200, Fixtures::PAYMENT_LINK);
        $link = $this->api->client(Fixtures::OTHER_KEY)->paymentLinks->retrieve(
            Fixtures::PAYMENT_LINK_ID,
        );
        $this->api->add(200, Fixtures::linkPaymentPage(['p1', 'p2'], 'k1'));
        $this->api->add(200, Fixtures::linkPaymentPage(['p3'], null));
        $ids = [];
        foreach ($link->listPayments(['limit' => 2])->autoPagingIter() as $payment) {
            self::assertSame(Payment::class, $payment::class);
            self::assertSame($link->id, $payment->metadata['payment_link']);
            $ids[] = $payment->id;
        }
        self::assertSame(['p1', 'p2', 'p3'], $ids);
        $url = 'https://api.raya.cash/v1/payment_links/' . Fixtures::PAYMENT_LINK_ID . '/payments';
        self::assertSame(
            ["{$url}?limit=2", "{$url}?limit=2&cursor=k1"],
            [$this->api->requests[1]->url, $this->api->requests[2]->url],
        );
        self::assertCount(3, $this->api->requests);
        self::assertSame(['Bearer ' . Fixtures::OTHER_KEY], $this->authorizations());
    }

    /**
     * Divergencia declarada: un clon conserva cómo pedir la página siguiente, con las mismas
     * opciones (en Python, copy.copy() de una lista no). serialize() lo deja afuera, como pickle.
     */
    public function testACloneKeepsThePagingContext(): void
    {
        $this->api->add(200, Fixtures::transferPage(['t1'], 'c1'));
        $page = $this->api->client()->transfers->list(
            ['limit' => 1],
            ['api_key' => Fixtures::OTHER_KEY],
        );
        $this->api->add(200, Fixtures::transferPage(['t2'], null));
        $copy = clone $page;
        self::assertSame(['t2'], self::ids($copy->nextPage()));
        self::assertSame(['limit' => '1', 'cursor' => 'c1'], $this->api->last()->query);
        self::assertSame(['Bearer ' . Fixtures::OTHER_KEY], $this->authorizations());

        $restored = unserialize(serialize($page));
        self::assertInstanceOf(ListObject::class, $restored);
        self::assertSame(['t1'], self::ids($restored));
        $error = self::assertThrows(\LogicException::class, static fn() => $restored->nextPage());
        self::assertSame(self::NO_CONTEXT, $error->getMessage());
        self::assertCount(2, $this->api->requests);
    }

    /**
     * La clave de la llamada queda guardada para pedir las páginas siguientes, pero nunca a la
     * vista: ni en los dumps, ni en el JSON, ni serializada (invariante 11 del contrato común de
     * los SDKs de Raya).
     */
    public function testThePerCallKeyOfAPageNeverShowsInDumps(): void
    {
        $this->api->add(200, Fixtures::TRANSFER_LIST);
        $page = $this->api->client()->transfers->list([], ['api_key' => Fixtures::OTHER_KEY]);
        ob_start();
        var_dump($page);
        $dumps = [
            'var_dump' => (string) ob_get_clean(),
            'print_r' => print_r($page, true),
            'var_export' => var_export($page, true),
            'json_encode' => json_encode($page, JSON_THROW_ON_ERROR),
            'serialize' => serialize($page),
            '(array)' => self::everything($page),
        ];
        // Un pedazo del medio: aparece si se filtró la clave entera (no si va enmascarada).
        $secret = substr(Fixtures::OTHER_KEY, 20, 16);
        foreach ($dumps as $how => $dump) {
            self::assertStringNotContainsString($secret, $dump, $how);
        }

        $this->api->add(200, Fixtures::transferPage([], null));
        $page->nextPage();
        self::assertSame(['Bearer ' . Fixtures::OTHER_KEY], $this->authorizations());
    }

    /** Como queue_three_pages() en Python: t1 y t2, t3 y t4, t5 (y no hay más). */
    private function queueThreePages(): void
    {
        $this->api->add(200, Fixtures::transferPage(['t1', 't2'], 'c1'));
        $this->api->add(200, Fixtures::transferPage(['t3', 't4'], 'c2'));
        $this->api->add(200, Fixtures::transferPage(['t5'], null));
    }

    /** @return list<array<string, string>> La query de cada request, decodificada. */
    private function queries(): array
    {
        return array_map(
            static fn(RecordedRequest $request): array => $request->query,
            $this->api->requests,
        );
    }

    /** @return list<string|null> Los Authorization distintos que llegaron (como un set). */
    private function authorizations(): array
    {
        return array_values(array_unique(array_map(
            static fn(RecordedRequest $request): ?string => $request->header('authorization'),
            $this->api->requests,
        )));
    }

    /**
     * Los ids, en orden. Cada elemento tiene que ser un Transfer.
     *
     * @param iterable<mixed> $transfers
     * @return list<string>
     */
    private static function ids(iterable $transfers): array
    {
        $ids = [];
        foreach ($transfers as $transfer) {
            self::assertInstanceOf(Transfer::class, $transfer);
            $ids[] = $transfer->id;
        }
        return $ids;
    }

    /** Todo lo que guarda un valor, recorrido con (array): también lo privado de cada objeto. */
    private static function everything(mixed $value): string
    {
        if (is_object($value)) {
            $value = (array) $value;
        }
        if (!is_array($value)) {
            return is_scalar($value) ? (string) $value : '';
        }
        $text = '';
        foreach ($value as $key => $item) {
            $text .= $key . '=' . self::everything($item) . "\n";
        }
        return $text;
    }
}
