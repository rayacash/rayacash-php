<?php

declare(strict_types=1);

namespace RayaCash\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use RayaCash\Balance;
use RayaCash\ConnectOrder;
use RayaCash\ConnectPayout;
use RayaCash\DedicatedAccount;
use RayaCash\DedicatedAccountTransfer;
use RayaCash\Exception\ApiConnectionException;
use RayaCash\Exception\ApiException;
use RayaCash\Exception\AuthenticationException;
use RayaCash\Exception\ConflictException;
use RayaCash\Exception\IdempotencyException;
use RayaCash\Exception\InvalidRequestException;
use RayaCash\Exception\NotFoundException;
use RayaCash\Exception\PermissionDeniedException;
use RayaCash\Exception\RateLimitException;
use RayaCash\Exception\RayaException;
use RayaCash\Exception\UnprocessableEntityException;
use RayaCash\HttpClient\TransportException;
use RayaCash\IdentityVerification;
use RayaCash\IdentityVerificationFiles;
use RayaCash\Invoice;
use RayaCash\ListObject;
use RayaCash\Merchant;
use RayaCash\OAuthToken;
use RayaCash\Payment;
use RayaCash\PaymentLink;
use RayaCash\Product;
use RayaCash\PspBalance;
use RayaCash\PspCustomer;
use RayaCash\PspCustomerBalance;
use RayaCash\PspTransfer;
use RayaCash\RayaCash;
use RayaCash\RayaClient;
use RayaCash\Reconciliation;
use RayaCash\Tests\Support\FakeDecimal;
use RayaCash\Tests\Support\Fixtures;
use RayaCash\Tests\Support\TestCase;
use RayaCash\Transfer;
use RayaCash\User;
use RayaCash\Util\Uuid;

/** Los 56 endpoints: método, ruta, query, body y headers exactos (test_endpoints.py). */
final class EndpointsTest extends TestCase
{
    private const IDEMPOTENCY_KEY = '9b2f6c4e-1d3a-4e8b-a5c7-0f9e8d7c6b5a';
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-'
        . '[0-9a-f]{12}\z/';

    /** Lo que llegó a la redirect_uri de la app de ejemplo, más sus credenciales. */
    private const TOKEN_PARAMS = [
        'client_id' => Fixtures::CLIENT_ID,
        'client_secret' => Fixtures::CLIENT_SECRET,
        'code' => Fixtures::CODE,
        'redirect_uri' => Fixtures::REDIRECT_URI,
    ];

    private const ITEM = ['title' => 'Pedido 1042', 'quantity' => 1, 'unit_price' => 45000];
    private const ITEM_EXAMPLE
        = "['title' => 'Pedido 1042', 'quantity' => 1, 'unit_price' => 45000]";

    public function testBalanceRetrieve(): void
    {
        $this->api->add(200, Fixtures::BALANCE);
        $balance = $this->api->client()->balance->retrieve();
        self::assertSame(Balance::class, $balance::class);
        self::assertSame(152340.5, $balance->available);
        self::assertSame('ARS', $balance->currency);
        $request = $this->api->last();
        self::assertSame(
            ['GET', 'https://api.raya.cash/v1/balance'],
            [$request->method, $request->url],
        );
        self::assertNull($request->body);
        self::assertNull($request->header('idempotency-key'));
        $response = $balance->getLastResponse();
        self::assertNotNull($response);
        self::assertSame('req_test00000000000000000001', $response->requestId);
        self::assertSame(200, $response->httpStatus);
        self::assertNull($response->idempotencyKey);
    }

    public function testTransferCreate(): void
    {
        $this->api->add(201, Fixtures::TRANSFER_OUTBOUND_PENDING);
        $transfer = $this->api->client()->transfers->create(
            ['amount' => new FakeDecimal('25000.00'), 'destination' => '0000123380736153041182'],
            ['idempotency_key' => self::IDEMPOTENCY_KEY],
        );
        self::assertSame(Transfer::class, $transfer::class);
        self::assertSame('pending', $transfer->status);
        self::assertSame('Proveedora Ejemplo S. A.', $transfer->counterparty->name);
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/transfers'],
            [$request->method, $request->url],
        );
        self::assertSame(
            '{"amount":25000,"destination":"0000123380736153041182"}',
            $request->body,
        );
        self::assertSame('application/json', $request->header('content-type'));
        self::assertSame(self::IDEMPOTENCY_KEY, $request->header('idempotency-key'));
        self::assertSame(self::IDEMPOTENCY_KEY, $transfer->getLastResponse()?->idempotencyKey);
    }

    /** @return iterable<string, array{int|float|string|\Stringable, string}> */
    public static function amountForms(): iterable
    {
        yield 'float' => [25000.5, '25000.5'];
        yield 'string' => ['25000.50', '25000.5'];
        yield 'int' => [1, '1'];
        // Lo que en Node es un bigint: un decimal exacto (en PHP 8.4+, también BcMath\Number;
        // armado por nombre porque PHPStan analiza desde PHP 8.1, que no lo tiene).
        yield 'Stringable' => [new FakeDecimal('25000'), '25000'];
        $bcmath = 'BcMath\Number';
        if (class_exists($bcmath)) {
            $number = new $bcmath('25000.00');
            if ($number instanceof \Stringable) {
                yield 'BcMath\Number' => [$number, '25000'];
            }
        }
    }

    #[DataProvider('amountForms')]
    public function testTransferAmountForms(
        int|float|string|\Stringable $amount,
        string $expected,
    ): void {
        $this->api->add(201, Fixtures::TRANSFER_OUTBOUND_PENDING);
        $this->api->client()->transfers->create(
            ['amount' => $amount, 'destination' => 'proveedor.ejemplo'],
            ['idempotency_key' => 'k'],
        );
        self::assertSame(
            '{"amount":' . $expected . ',"destination":"proveedor.ejemplo"}',
            $this->api->last()->body,
        );
    }

    public function testTransferCreateRequiresAnIdempotencyKey(): void
    {
        $transfers = $this->api->client()->transfers;
        // Sin opciones: PHP no deja llamar sin el segundo argumento.
        self::assertThrows(
            \ArgumentCountError::class,
            // @phpstan-ignore arguments.count (lo que haría alguien sin PHPStan)
            static fn() => $transfers->create(['amount' => 1, 'destination' => 'x']),
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $transfers->create(
                ['amount' => 1, 'destination' => 'x'],
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['idempotency_key' => null],
            ),
            'transfers->create necesita idempotency_key',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $transfers->create(
                ['amount' => 1, 'destination' => 'x'],
                ['idempotency_key' => 'con espacios'],
            ),
            'idempotency_key tiene que tener de 1 a 255 caracteres ASCII visibles',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $transfers->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['amount' => 1, 'destination' => 123],
                ['idempotency_key' => 'k'],
            ),
            'destination tiene que ser un string',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $transfers->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['amount' => true, 'destination' => 'x'],
                ['idempotency_key' => 'k'],
            ),
            'amount no puede ser un bool',
        );
        // La clave entre los parámetros se perdería: va en las opciones (como en Node).
        foreach (['idempotency_key', 'idempotencyKey'] as $name) {
            self::assertThrows(
                \TypeError::class,
                static fn() => $transfers->create(
                    ['amount' => 1, 'destination' => 'x', $name => 'k'],
                    ['idempotency_key' => 'k'],
                ),
                "transfers->create no acepta {$name} entre los parámetros: va en las opciones",
            );
        }
        self::assertSame([], $this->api->requests);
    }

    public function testTransferRetrieve(): void
    {
        $this->api->add(200, Fixtures::TRANSFER_INBOUND);
        $transfer = $this->api->client()->transfers->retrieve(Fixtures::TRANSFER_INBOUND['id']);
        self::assertSame(Transfer::class, $transfer::class);
        self::assertSame('inbound', $transfer->direction);
        self::assertSame(48169.59, $transfer->net_amount);
        self::assertSame(
            ['GET', '/v1/transfers/' . Fixtures::TRANSFER_INBOUND['id']],
            [$this->api->last()->method, $this->api->last()->path],
        );
    }

    public function testIdsAreEncodedAndNeverEmpty(): void
    {
        $client = $this->api->client();
        $this->api->add(
            404,
            ['error' => ['code' => 'TRANSFER_NOT_FOUND', 'message' => 'x', 'data' => null]],
        );
        self::assertThrows(
            NotFoundException::class,
            static fn() => $client->transfers->retrieve('../balance'),
        );
        self::assertSame('/v1/transfers/..%2Fbalance', $this->api->last()->path);
        self::assertThrows(
            \ValueError::class,
            static fn() => $client->transfers->retrieve(''),
            'transferId no puede estar vacío.',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $client->payments->refund(' '),
            'paymentId no puede estar vacío.',
        );
        // PHP: un segmento de puntos sacaría la request de su ruta (curl lo resuelve):
        // retrieve('.') pediría /v1/transfers/ y refund('..'), POST /v1/refund.
        self::assertThrows(
            \ValueError::class,
            static fn() => $client->transfers->retrieve('.'),
            'transferId no puede ser "." ni "..".',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $client->payments->refund('..'),
            'paymentId no puede ser "." ni "..".',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => Payment::constructFrom(['object' => 'payment', 'id' => '.'])->refund(),
            'paymentId no puede ser "." ni "..".',
        );
        self::assertCount(1, $this->api->requests);
    }

    public function testTransferList(): void
    {
        $this->api->add(200, Fixtures::TRANSFER_LIST);
        $page = $this->api->client()->transfers->list([
            'direction' => 'inbound',
            'created_gte' => new \DateTimeImmutable('2026-10-23 03:00', new \DateTimeZone('UTC')),
            'created_lt' => '2026-10-24T00:00:00-03:00',
            'limit' => 2,
        ]);
        self::assertSame(ListObject::class, $page::class);
        $classes = [];
        foreach ($page as $transfer) {
            $classes[] = $transfer::class;
        }
        self::assertSame([Transfer::class, Transfer::class], $classes);
        self::assertTrue($page->has_more);
        $request = $this->api->last();
        self::assertSame(['GET', '/v1/transfers'], [$request->method, $request->path]);
        self::assertSame(
            [
                'direction' => 'inbound',
                'created_gte' => '2026-10-23T03:00:00+00:00',
                'created_lt' => '2026-10-24T00:00:00-03:00',
                'limit' => '2',
            ],
            $request->query,
        );

        // El "+" de un offset viaja codificado: si no, el servidor lo leería como un espacio.
        $this->api->add(
            200,
            [...Fixtures::TRANSFER_LIST, 'has_more' => false, 'next_cursor' => null],
        );
        $this->api->client()->transfers->list(['created_gte' => '2026-10-23T00:00:00+00:00']);
        self::assertStringContainsString(
            '?created_gte=2026-10-23T00%3A00%3A00%2B00%3A00',
            $this->api->last()->url,
        );
    }

    public function testTransferListWithoutFilters(): void
    {
        $this->api->add(
            200,
            [...Fixtures::TRANSFER_LIST, 'has_more' => false, 'next_cursor' => null],
        );
        $this->api->client()->transfers->list();
        self::assertSame('https://api.raya.cash/v1/transfers', $this->api->last()->url);
    }

    public function testPaymentCreate(): void
    {
        $this->api->add(201, Fixtures::PAYMENT_PENDING);
        $payment = $this->api->client()->payments->create([
            'amount' => 15000,
            'description' => 'Pedido #1042',
            'external_reference' => 'pedido-1042',
            'return_url' => 'https://tienda.example.com/pedidos/1042',
            'metadata' => ['cliente_id' => '8812'],
        ]);
        self::assertSame(Payment::class, $payment::class);
        self::assertSame('0000123322813466534007', $payment->bank_transfer->cvu);
        self::assertStringEndsWith(Fixtures::PAYMENT_ID, $payment->checkout_url);
        $request = $this->api->last();
        self::assertSame(['POST', '/v1/payments'], [$request->method, $request->path]);
        self::assertSame(
            [
                'amount' => 15000,
                'description' => 'Pedido #1042',
                'external_reference' => 'pedido-1042',
                'return_url' => 'https://tienda.example.com/pedidos/1042',
                'metadata' => ['cliente_id' => '8812'],
            ],
            $this->api->lastJson(),
        );
        // Sin clave propia, generamos un UUID v4 para esta llamada.
        self::assertMatchesRegularExpression(
            self::UUID_V4,
            $request->header('idempotency-key') ?? '',
        );
    }

    /**
     * Sin idempotency_key, cada llamada genera la suya (invariante 3: una vez por llamada, la
     * misma en sus reintentos). Una clave repetida haría que el segundo pago diera 409
     * IDEMPOTENCY_KEY_REUSED, o el primero de nuevo si los parámetros coinciden.
     */
    public function testGeneratedIdempotencyKeysAreNewOnEachCall(): void
    {
        $client = $this->api->client();
        $this->api->add(201, Fixtures::PAYMENT_PENDING);
        $this->api->add(201, Fixtures::PAYMENT_PENDING);
        $this->api->add(200, Fixtures::PAYMENT_REFUNDED);
        $client->payments->create(['amount' => 15000]);
        $client->payments->create(['amount' => 15000]);
        $client->payments->refund(Fixtures::PAYMENT_ID);
        $keys = [];
        foreach ($this->api->requests as $request) {
            $key = $request->header('idempotency-key') ?? '';
            self::assertMatchesRegularExpression(self::UUID_V4, $key);
            $keys[] = $key;
        }
        self::assertCount(3, $keys);
        self::assertSame($keys, array_values(array_unique($keys)));
    }

    /** La que el README recomienda guardar antes de llamar: un UUID v4 nuevo cada vez. */
    public function testUuidV4(): void
    {
        $uuids = [];
        for ($i = 0; $i < 100; $i++) {
            $uuids[] = Uuid::v4();
        }
        foreach ($uuids as $uuid) {
            self::assertMatchesRegularExpression(self::UUID_V4, $uuid);
        }
        self::assertCount(100, array_unique($uuids));
    }

    public function testPaymentCreateSendsOnlyWhatYouPass(): void
    {
        $client = $this->api->client();
        $this->api->add(201, Fixtures::PAYMENT_PENDING);
        $client->payments->create(
            ['amount' => new FakeDecimal('15000.50'), 'description' => null, 'return_url' => null],
            ['idempotency_key' => 'pedido-1042-pago'],
        );
        self::assertSame('{"amount":15000.5}', $this->api->last()->body);
        self::assertSame('pedido-1042-pago', $this->api->last()->header('idempotency-key'));
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $client->payments->create(['amount' => 1, 'metadata' => [['a', 'b']]]),
            'metadata tiene que ser un array de string a string',
        );
        self::assertCount(1, $this->api->requests);

        // PHP: la metadata viaja siempre como objeto JSON. Un [] de PHP saldría como lista, que
        // la API rechaza: va como {}. Un stdClass también vale.
        $this->api->add(201, Fixtures::PAYMENT_PENDING);
        $this->api->add(201, Fixtures::PAYMENT_PENDING);
        $client->payments->create(['amount' => 1, 'metadata' => []]);
        self::assertSame('{"amount":1,"metadata":{}}', $this->api->last()->body);
        $client->payments->create(['amount' => 1, 'metadata' => (object) ['a' => 'b']]);
        self::assertSame('{"amount":1,"metadata":{"a":"b"}}', $this->api->last()->body);
    }

    /**
     * Sin amount (o en null), un pago de monto abierto: amount no viaja y el body queda en {}
     * (nunca sin body), que la API toma igual que {"amount": null}, también para la
     * idempotencia. El pago trae amount en null mientras está pending.
     */
    public function testPaymentCreateWithoutAnAmountIsAnOpenAmountPayment(): void
    {
        $client = $this->api->client();
        $this->api->add(201, Fixtures::PAYMENT_OPEN_PENDING);
        $payment = $client->payments->create([], ['idempotency_key' => 'donacion-731-pago']);
        $request = $this->api->last();
        self::assertSame(['POST', '/v1/payments'], [$request->method, $request->path]);
        self::assertSame('{}', $request->body);
        self::assertSame('application/json', $request->header('content-type'));
        self::assertSame('donacion-731-pago', $request->header('idempotency-key'));
        foreach ([['amount' => null], ['amount' => null, 'merchant' => null]] as $params) {
            $this->api->add(201, Fixtures::PAYMENT_OPEN_PENDING);
            $client->payments->create($params);
            self::assertSame('{}', $this->api->last()->body);
            self::assertMatchesRegularExpression(
                self::UUID_V4,
                $this->api->last()->header('idempotency-key') ?? '',
            );
        }
        $this->api->add(201, Fixtures::PAYMENT_OPEN_PENDING);
        $client->payments->create([
            'amount' => null,
            'description' => 'Donación',
            'external_reference' => 'donacion-731',
        ]);
        self::assertSame(
            '{"description":"Donaci\u00f3n","external_reference":"donacion-731"}',
            $this->api->last()->body,
        );
        // El pago: amount en null mientras está pending y la página de pago de monto abierto.
        self::assertSame(Payment::class, $payment::class);
        self::assertSame(Payment::STATUS_PENDING, $payment->status);
        self::assertNull($payment->amount);
        self::assertNull($payment->amount_received);
        self::assertSame(
            'https://raya.cash/pago/' . Fixtures::OPEN_PAYMENT_ID,
            $payment->checkout_url,
        );
        self::assertSame(Fixtures::PAYMENT_OPEN_PENDING, $payment->toArray());
        self::assertCount(4, $this->api->requests);
    }

    /** 0 no es monto abierto: viaja tal cual y responde la API (los 4xx no se reintentan). */
    public function testPaymentCreateWithAmountZeroIsSentAndTheApiRejectsIt(): void
    {
        $this->api->addError(
            400,
            'PARAMETER_INVALID',
            'amount tiene que ser un número con hasta 2 decimales (por ejemplo, 1500 o 1500.5).',
            ['field' => 'amount'],
        );
        $client = $this->api->client();
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $client->payments->create(['amount' => 0]),
            errorCode: 'PARAMETER_INVALID',
        );
        self::assertSame('amount', $error->getParam());
        self::assertSame('{"amount":0}', $this->api->last()->body);
        self::assertCount(1, $this->api->requests);
    }

    /**
     * El amount de un pago, si viene, se valida como siempre. El null se resuelve en
     * payments->create(): Encoding::canonicalAmount() (la comparten las transferencias, los
     * payouts, las facturas y Raya PSP) lo sigue rechazando, sin mandar nada.
     */
    public function testPaymentCreateValidatesTheAmountItGetsAndTheOtherAmountsStayRequired(): void
    {
        $client = $this->api->client();
        foreach ([true, '1500,50', NAN, []] as $amount) {
            $error = self::thrown(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                static fn() => $client->payments->create(['amount' => $amount]),
            );
            self::assertTrue(
                $error instanceof \TypeError || $error instanceof \ValueError,
                $error::class,
            );
            self::assertStringStartsWith('amount ', $error->getMessage());
        }
        $key = ['idempotency_key' => 'k'];
        $calls = [
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $client->transfers->create(['destination' => 'alias.prueba'], $key),
            static fn() => $client->transfers->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['amount' => null, 'destination' => 'alias.prueba'],
                $key,
            ),
            static fn() => $client->connect->payouts->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['amount' => null, 'destination' => 'ana.ejemplo'],
                $key,
            ),
            static fn() => $client->invoices->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['dni' => '12345678', 'amount' => null],
                $key,
            ),
            static fn() => $client->psp->transfers->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                [
                    'customer' => Fixtures::PSP_CUSTOMER_ID,
                    'amount' => null,
                    'destination' => 'alias.prueba',
                ],
                $key,
            ),
        ];
        foreach ($calls as $call) {
            self::assertThrows(\TypeError::class, $call, 'amount tiene que ser un número en pesos');
        }
        self::assertSame([], $this->api->requests);
    }

    /** Pagado, la primera transferencia es su monto: amount es igual a amount_received. */
    public function testAnOpenAmountPaymentOncePaidHasTheReceivedAmount(): void
    {
        $this->api->add(200, Fixtures::PAYMENT_OPEN_SUCCEEDED);
        $payment = $this->api->client()->payments->retrieve(Fixtures::OPEN_PAYMENT_ID);
        self::assertSame(Payment::class, $payment::class);
        self::assertSame(Payment::STATUS_SUCCEEDED, $payment->status);
        self::assertSame([2750.5, 2750.5], [$payment->amount, $payment->amount_received]);
        self::assertNull($payment->failure_code);
        self::assertSame(Fixtures::PAYMENT_OPEN_SUCCEEDED, $payment->toArray());
    }

    /**
     * Una lista no es metadata, como en Python (tiene que ser un dict). Pero PHP convierte las
     * claves "0", "1"… en una lista, también en la metadata de un pago que ya trajiste: el error
     * dice cómo mandarla. Otras claves que parecen enteros vuelven como int y viajan igual.
     */
    public function testPaymentMetadataWithIndexKeys(): void
    {
        $client = $this->api->client();
        $list = 'metadata tiene que ser un array de string a string, como '
            . "['cliente_id' => '8812'], no una lista. Si sus claves son \"0\", \"1\"…, PHP la "
            . 'convirtió en una: mandala como (object) $metadata.';
        $create = static fn(mixed $metadata): Payment => $client->payments->create(
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            ['amount' => 1500, 'metadata' => $metadata],
        );
        $error = self::assertThrows(
            \TypeError::class,
            static fn() => $create(['0' => 'sku-1', '1' => 'sku-2']),
        );
        self::assertSame($list, $error->getMessage());
        $error = self::assertThrows(\TypeError::class, static fn() => $create('cliente_id=8812'));
        self::assertSame(
            "metadata tiene que ser un array de string a string, como ['cliente_id' => '8812'].",
            $error->getMessage(),
        );

        $this->api->add(
            200,
            [...Fixtures::PAYMENT_PENDING, 'metadata' => (object) ['sku-1', 'sku-2']],
        );
        $payment = $client->payments->retrieve(Fixtures::PAYMENT_ID);
        self::assertSame(['sku-1', 'sku-2'], $payment->metadata);
        $error = self::assertThrows(\TypeError::class, static fn() => $create($payment->metadata));
        self::assertSame($list, $error->getMessage());
        self::assertCount(1, $this->api->requests);
        $this->api->add(201, Fixtures::PAYMENT_PENDING);
        $create((object) $payment->metadata);
        self::assertSame(
            '{"amount":1500,"metadata":{"0":"sku-1","1":"sku-2"}}',
            $this->api->last()->body,
        );

        $this->api->add(
            200,
            [...Fixtures::PAYMENT_PENDING, 'metadata' => ['8812' => 'sku-1', 'canal' => 'web']],
        );
        $payment = $client->payments->retrieve(Fixtures::PAYMENT_ID);
        self::assertSame([8812 => 'sku-1', 'canal' => 'web'], $payment->metadata);
        $this->api->add(201, Fixtures::PAYMENT_PENDING);
        $create($payment->metadata);
        self::assertSame(
            '{"amount":1500,"metadata":{"8812":"sku-1","canal":"web"}}',
            $this->api->last()->body,
        );
    }

    public function testPaymentRetrieve(): void
    {
        $this->api->add(200, Fixtures::PAYMENT_SUCCEEDED);
        $payment = $this->api->client()->payments->retrieve(Fixtures::PAYMENT_ID);
        self::assertSame('succeeded', $payment->status);
        self::assertSame('0000123300602983525937', $payment->payer?->account);
        self::assertSame(
            ['GET', '/v1/payments/' . Fixtures::PAYMENT_ID],
            [$this->api->last()->method, $this->api->last()->path],
        );
    }

    public function testPaymentRefund(): void
    {
        $this->api->add(200, Fixtures::PAYMENT_REFUNDED);
        $payment = $this->api->client()->payments->refund(
            Fixtures::PAYMENT_ID,
            ['idempotency_key' => 'reembolso-1'],
        );
        self::assertSame('refunded', $payment->status);
        $request = $this->api->last();
        self::assertSame(
            ['POST', '/v1/payments/' . Fixtures::PAYMENT_ID . '/refund'],
            [$request->method, $request->path],
        );
        // El reembolso va sin body. El Content-Length: 0 lo pone CurlClient: lo mira
        // TransportTest, contra un servidor de verdad.
        self::assertNull($request->body);
        self::assertNull($request->header('content-type'));
        self::assertSame('reembolso-1', $request->header('idempotency-key'));
    }

    // --- Raya Connect: apps y cuentas conectadas --------------------------------------------

    /** POST /v1/oauth/token: sin Authorization ni Idempotency-Key; grant_type lo pone el SDK. */
    public function testOAuthToken(): void
    {
        $this->api->add(200, Fixtures::OAUTH_TOKEN);
        // Un cliente sin clave alcanza: la app se identifica con client_id y client_secret.
        $token = $this->api->client(null)->oauth->token(self::TOKEN_PARAMS);
        self::assertSame(OAuthToken::class, $token::class);
        self::assertSame(Fixtures::ACCESS_TOKEN, $token->access_token);
        self::assertSame(Fixtures::USER_ID, $token->user_id);
        self::assertSame(['Bearer', 'orders profile'], [$token->token_type, $token->scope]);
        self::assertNull($token->expires_in);
        self::assertNull($token->refresh_token);
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/oauth/token'],
            [$request->method, $request->url],
        );
        self::assertSame(
            [
                'client_id' => Fixtures::CLIENT_ID,
                'client_secret' => Fixtures::CLIENT_SECRET,
                'grant_type' => 'authorization_code',
                'code' => Fixtures::CODE,
                'redirect_uri' => Fixtures::REDIRECT_URI,
            ],
            $this->api->lastJson(),
        );
        self::assertSame('application/json', $request->header('content-type'));
        self::assertNull($request->header('authorization'));
        self::assertArrayNotHasKey('Authorization', $request->headers());
        self::assertNull($request->header('idempotency-key'));
        $response = $token->getLastResponse();
        self::assertNotNull($response);
        self::assertSame(
            ['req_test00000000000000000001', null],
            [$response->requestId, $response->idempotencyKey],
        );

        // Con un cliente con clave es igual: la clave no viaja. Y las otras opciones sí valen.
        $this->api->add(200, Fixtures::OAUTH_TOKEN);
        $this->api->client()->oauth->token(self::TOKEN_PARAMS, ['timeout' => 5]);
        self::assertNull($this->api->last()->header('authorization'));
        $request = $this->api->last();
        self::assertSame([5.0, 5.0], [$request->timeout, $request->connectTimeout]);

        // Los errores de la API, con su clase: OAUTH_CLIENT_INVALID es 401 y no se reintenta.
        $this->api->addError(
            401,
            'OAUTH_CLIENT_INVALID',
            'El client_id o el client_secret no son válidos.',
        );
        $oauth = $this->api->client(null)->oauth;
        self::assertThrows(
            AuthenticationException::class,
            static fn() => $oauth->token(self::TOKEN_PARAMS),
            errorCode: 'OAUTH_CLIENT_INVALID',
        );
        $this->api->addError(400, 'OAUTH_GRANT_INVALID');
        self::assertThrows(
            InvalidRequestException::class,
            static fn() => $oauth->token(self::TOKEN_PARAMS),
            errorCode: 'OAUTH_GRANT_INVALID',
        );
        self::assertCount(4, $this->api->requests);
    }

    public function testOAuthTokenRejectsWhatCannotWork(): void
    {
        $oauth = $this->api->client(null)->oauth;
        // Los cuatro parámetros van como string, y ninguno puede faltar.
        foreach (array_keys(self::TOKEN_PARAMS) as $name) {
            $without = self::TOKEN_PARAMS;
            unset($without[$name]);
            self::assertThrows(
                \TypeError::class,
                // @phpstan-ignore argument.type (a propósito: falta un parámetro)
                static fn() => $oauth->token($without),
                "oauth->token necesita {$name} como string (",
            );
        }
        // La pista del client_secret nombra también el de una app de un sandbox.
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (a propósito: falta el client_secret)
            static fn() => $oauth->token([...self::TOKEN_PARAMS, 'client_secret' => null]),
        );
        self::assertSame(
            'oauth->token necesita client_secret como string (el raya_cs_live_… de Developers › '
                . 'Apps, o el raya_cs_test_… de una app de un sandbox), no null.',
            $error->getMessage(),
        );
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $oauth->token([...self::TOKEN_PARAMS, 'client_id' => 7650337728110670]),
        );
        self::assertSame(
            'oauth->token necesita client_id como string (el número de tu aplicación, como '
                . "'7650337728110670', entre comillas), no int.",
            $error->getMessage(),
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $oauth->token([...self::TOKEN_PARAMS, 'code' => '']),
            'oauth->token necesita code como string (el code que llegó a la query de tu '
                . 'redirect_uri), no uno vacío.',
        );
        // grant_type lo pone el SDK: no es un parámetro.
        self::assertThrows(
            \TypeError::class,
            static fn() => $oauth->token(
                [...self::TOKEN_PARAMS, 'grant_type' => 'authorization_code'],
            ),
            'oauth->token no acepta "grant_type": los parámetros son client_id, client_secret, '
                . 'code y redirect_uri.',
        );
        // Sin Authorization no hay api_key, y sin Idempotency-Key no hay idempotency_key.
        foreach ([Fixtures::TEST_KEY, 123] as $apiKey) {
            self::assertThrows(
                \TypeError::class,
                // Un int, a propósito: también se rechaza.
                static fn() => $oauth->token(self::TOKEN_PARAMS, ['api_key' => $apiKey]),
                'oauth->token no acepta api_key en las opciones: no lleva Authorization, la app '
                    . 'se identifica con client_id y client_secret.',
            );
        }
        self::assertThrows(
            \TypeError::class,
            static fn() => $oauth->token(self::TOKEN_PARAMS, ['idempotency_key' => 'k']),
            'oauth->token no acepta idempotency_key: no lleva Idempotency-Key, el code se canjea '
                . 'una sola vez.',
        );
        self::assertSame([], $this->api->requests);
    }

    /** Sin Idempotency-Key, el error de un corte no dice que se reintente con la misma. */
    public function testOAuthTokenConnectionErrorDoesNotMentionTheIdempotencyKey(): void
    {
        $this->api->failWith(TransportException::network('sin red'));
        $oauth = $this->api->client(null, ['max_network_retries' => 0])->oauth;
        $error = self::assertThrows(
            ApiConnectionException::class,
            static fn() => $oauth->token(self::TOKEN_PARAMS),
            errorCode: 'NETWORK_ERROR',
        );
        self::assertSame(
            'No pudimos conectarnos con la API de Raya (sin red).',
            $error->getMessage(),
        );
        self::assertNull($error->getIdempotencyKey());
    }

    /** GET /v1/users/:id, con el access_token de la cuenta en Authorization, como una clave. */
    public function testUserRetrieve(): void
    {
        $this->api->add(200, Fixtures::USER);
        $connected = $this->api->client(Fixtures::ACCESS_TOKEN);
        $user = $connected->users->retrieve(Fixtures::USER_ID);
        self::assertSame(User::class, $user::class);
        self::assertSame(['personal', 'Lucía'], [$user->type, $user->first_name]);
        self::assertSame('34567890', $user->identification?->number);
        self::assertSame('Almacén Ejemplo', $user->merchant?->name);
        $request = $this->api->last();
        self::assertSame(
            ['GET', '/v1/users/' . Fixtures::USER_ID],
            [$request->method, $request->path],
        );
        self::assertSame('Bearer ' . Fixtures::ACCESS_TOKEN, $request->header('authorization'));
        self::assertNull($request->body);
        self::assertNull($request->header('idempotency-key'));

        // 'me' también vale; cualquier otro id es USER_NOT_FOUND (nunca revela si existe).
        $this->api->add(200, Fixtures::USER);
        $connected->users->retrieve('me');
        self::assertSame('/v1/users/me', $this->api->last()->path);
        $this->api->addError(404, 'USER_NOT_FOUND');
        self::assertThrows(
            NotFoundException::class,
            static fn() => $connected->users->retrieve('9d4f2b7e-0000-4e0a-9b8f-2a5c7d1e6f40'),
            errorCode: 'USER_NOT_FOUND',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $connected->users->retrieve(''),
            'userId no puede estar vacío.',
        );
        self::assertCount(3, $this->api->requests);
    }

    /** POST /v1/connect/orders: el body en el orden de la API, con la metadata como objeto. */
    public function testConnectOrderCreate(): void
    {
        $this->api->add(201, Fixtures::CONNECT_ORDER_PENDING);
        $connected = $this->api->client(Fixtures::ACCESS_TOKEN);
        $connectOrder = $connected->connect->orders->create([
            'items' => [self::ITEM],
            'fee' => 500,
            'external_reference' => 'pedido-1042',
            'back_urls' => [
                'success' => 'https://tienda.example.com/pedidos/1042',
                'failure' => 'https://tienda.example.com/pedidos/1042/error',
            ],
            'auto_return' => 'approved',
            'notification_url' => Fixtures::NOTIFICATION_URL,
            'metadata' => ['pedido_id' => '1042'],
        ]);
        self::assertSame(ConnectOrder::class, $connectOrder::class);
        self::assertSame('pending', $connectOrder->status);
        self::assertSame(
            [45000, 500, 44500],
            [$connectOrder->amount, $connectOrder->fee, $connectOrder->net_amount],
        );
        self::assertSame('0000123390456538582824', $connectOrder->bank_transfer->cvu);
        // La página de pago sigue en raya.cash/checkout/<id>.
        self::assertStringEndsWith(
            '/checkout/' . Fixtures::CONNECT_ORDER_ID,
            $connectOrder->checkout_url,
        );
        self::assertSame(Fixtures::USER_ID, $connectOrder->account);
        $request = $this->api->last();
        self::assertSame(['POST', '/v1/connect/orders'], [$request->method, $request->path]);
        self::assertSame('Bearer ' . Fixtures::ACCESS_TOKEN, $request->header('authorization'));
        self::assertSame(
            '{"items":[{"title":"Pedido 1042","quantity":1,"unit_price":45000}],"fee":500,'
                . '"external_reference":"pedido-1042","metadata":{"pedido_id":"1042"},'
                . '"back_urls":{"success":"https://tienda.example.com/pedidos/1042",'
                . '"failure":"https://tienda.example.com/pedidos/1042/error"},'
                . '"auto_return":"approved",'
                . '"notification_url":"' . Fixtures::NOTIFICATION_URL . '"}',
            $request->body,
        );
        // Sin clave propia, generamos un UUID v4 para esta llamada, como en payments->create.
        self::assertMatchesRegularExpression(
            self::UUID_V4,
            $request->header('idempotency-key') ?? '',
        );
    }

    /** fee y unit_price viajan como números JSON exactos, como amount; lo demás, solo si vino. */
    public function testConnectOrderCreateSendsCanonicalAmountsAndOnlyWhatYouPass(): void
    {
        $connected = $this->api->client(Fixtures::ACCESS_TOKEN);
        $this->api->add(201, Fixtures::CONNECT_ORDER_PENDING);
        $connected->connect->orders->create(
            [
                'items' => [
                    ['title' => 'Remera', 'quantity' => 2, 'unit_price' => '1500.50'],
                    [
                        'title' => 'Envio',
                        'quantity' => 1,
                        'unit_price' => new FakeDecimal('800.00'),
                    ],
                ],
                'fee' => 120.5,
                'description' => null,
                'back_urls' => null,
                'expires_in' => 3600,
            ],
            ['idempotency_key' => 'pedido-1043-connect'],
        );
        self::assertSame(
            '{"items":[{"title":"Remera","quantity":2,"unit_price":1500.5},'
                . '{"title":"Envio","quantity":1,"unit_price":800}],"fee":120.5,"expires_in":3600}',
            $this->api->last()->body,
        );
        self::assertSame('pedido-1043-connect', $this->api->last()->header('idempotency-key'));

        // Una metadata vacía viaja como {}, y unas back_urls sin URLs no viajan.
        $this->api->add(201, Fixtures::CONNECT_ORDER_PENDING);
        $connected->connect->orders->create([
            'items' => [self::ITEM],
            'fee' => null,
            'metadata' => [],
            'back_urls' => ['success' => null],
        ]);
        self::assertSame(
            '{"items":[{"title":"Pedido 1042","quantity":1,"unit_price":45000}],"metadata":{}}',
            $this->api->last()->body,
        );

        // Un ítem sin un campo viaja sin él: lo reclama la API, que nombra el ítem.
        $this->api->addError(
            400,
            'PARAMETER_MISSING',
            'Falta el parámetro items[0].title.',
            ['field' => 'items[0].title'],
        );
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $connected->connect->orders->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['items' => [['quantity' => 1, 'unit_price' => 45000], ['title' => 'Envio']]],
            ),
            errorCode: 'PARAMETER_MISSING',
        );
        self::assertSame('items[0].title', $error->getParam());
        self::assertSame(
            '{"items":[{"quantity":1,"unit_price":45000},{"title":"Envio"}]}',
            $this->api->last()->body,
        );
        self::assertCount(3, $this->api->requests);
    }

    /** Lo que nunca puede andar falla antes de mandar nada; los rangos los valida la API. */
    public function testConnectOrderCreateRejectsWhatCannotWork(): void
    {
        $orders = $this->api->client(Fixtures::ACCESS_TOKEN)->connect->orders;
        // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan: los casos de abajo)
        $create = static fn(array $params): ConnectOrder => $orders->create($params);
        $cases = [
            [
                ['items' => self::ITEM],
                'items tiene que ser una lista de ítems, como [' . self::ITEM_EXAMPLE
                    . '], no array.',
            ],
            [
                ['items' => 'Pedido 1042'],
                'items tiene que ser una lista de ítems, como [' . self::ITEM_EXAMPLE
                    . '], no string.',
            ],
            [
                ['items' => [['Pedido 1042', 1, 45000]]],
                'items[0] tiene que ser un array con title, quantity y unit_price, como '
                    . self::ITEM_EXAMPLE . ', no array.',
            ],
            [
                ['items' => [self::ITEM, 'Envio']],
                'items[1] tiene que ser un array con title, quantity y unit_price, como '
                    . self::ITEM_EXAMPLE . ', no string.',
            ],
            [
                ['items' => [[...self::ITEM, 'sku' => 'A1']]],
                'items[0] no acepta "sku": los parámetros son title, quantity y unit_price.',
            ],
            [
                ['items' => [[...self::ITEM, 'unit_price' => true]]],
                'items[0].unit_price no puede ser un bool: mandá un número en pesos, como 1500 o '
                    . '1500.5.',
            ],
            [
                ['items' => [self::ITEM], 'fee' => true],
                'fee no puede ser un bool: mandá un número en pesos, como 1500 o 1500.5.',
            ],
            [
                ['items' => [self::ITEM], 'back_urls' => 'https://tienda.example.com/pedidos/1042'],
                "back_urls tiene que ser un array con success y/o failure, como ['success' => "
                    . "'https://tienda.example.com/pedidos/1042'], no string.",
            ],
            [
                ['items' => [self::ITEM], 'back_urls' => ['pending' => 'https://x.example']],
                'back_urls no acepta "pending": los parámetros son success y failure.',
            ],
            [
                ['items' => [self::ITEM], 'metadata' => ['sku-1', 'sku-2']],
                "metadata tiene que ser un array de string a string, como ['cliente_id' => "
                    . "'8812'], no una lista. Si sus claves son \"0\", \"1\"…, PHP la convirtió en "
                    . 'una: mandala como (object) $metadata.',
            ],
            [
                ['items' => [self::ITEM], 'marketplace_fee' => 500],
                'connect->orders->create no acepta "marketplace_fee": los parámetros son items, '
                    . 'fee, description, external_reference, metadata, back_urls, auto_return, '
                    . 'notification_url y expires_in.',
            ],
            [
                ['items' => [self::ITEM], 'notificationUrl' => Fixtures::NOTIFICATION_URL],
                'connect->orders->create no acepta "notificationUrl" (¿quisiste decir '
                    . 'notification_url?): los parámetros son items, fee, description, '
                    . 'external_reference, metadata, back_urls, auto_return, notification_url y '
                    . 'expires_in.',
            ],
            [
                ['items' => [self::ITEM], 'idempotency_key' => 'k'],
                'connect->orders->create no acepta idempotency_key entre los parámetros: va en '
                    . "las opciones, el último argumento (['idempotency_key' => …]).",
            ],
        ];
        foreach ($cases as [$params, $message]) {
            $error = self::assertThrows(\TypeError::class, static fn() => $create($params));
            self::assertSame($message, $error->getMessage());
        }
        self::assertThrows(
            \ValueError::class,
            static fn() => $create(['items' => [self::ITEM], 'fee' => 'cien']),
            'fee "cien" no es un número: usá punto decimal y nada más, como "1500.50".',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $create(['items' => [[...self::ITEM, 'unit_price' => '']]]),
            'items[0].unit_price "" no es un número',
        );
        self::assertSame([], $this->api->requests);
    }

    public function testConnectOrderRetrieve(): void
    {
        $this->api->add(200, Fixtures::CONNECT_ORDER_SUCCEEDED);
        $connected = $this->api->client(Fixtures::ACCESS_TOKEN);
        $connectOrder = $connected->connect->orders->retrieve(Fixtures::CONNECT_ORDER_ID);
        self::assertSame('succeeded', $connectOrder->status);
        self::assertSame(45000, $connectOrder->amount_received);
        self::assertSame('0000123300602983525937', $connectOrder->payer?->account);
        self::assertSame(
            ['GET', '/v1/connect/orders/' . Fixtures::CONNECT_ORDER_ID],
            [$this->api->last()->method, $this->api->last()->path],
        );
        self::assertSame(
            'Bearer ' . Fixtures::ACCESS_TOKEN,
            $this->api->last()->header('authorization'),
        );
        $this->api->addError(404, 'ORDER_NOT_FOUND', 'No encontramos ese pago.');
        self::assertThrows(
            NotFoundException::class,
            static fn() => $connected->connect->orders->retrieve(Fixtures::PAYMENT_ID),
            errorCode: 'ORDER_NOT_FOUND',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $connected->connect->orders->retrieve('..'),
            'orderId no puede ser "." ni "..".',
        );
        self::assertCount(2, $this->api->requests);
    }

    public function testConnectOrderRefund(): void
    {
        $connected = $this->api->client(Fixtures::ACCESS_TOKEN);
        $this->api->add(200, Fixtures::CONNECT_ORDER_REFUNDED);
        $connectOrder = $connected->connect->orders->refund(
            Fixtures::CONNECT_ORDER_ID,
            ['idempotency_key' => 'reembolso-1'],
        );
        self::assertSame('refunded', $connectOrder->status);
        $request = $this->api->last();
        self::assertSame(
            ['POST', '/v1/connect/orders/' . Fixtures::CONNECT_ORDER_ID . '/refund'],
            [$request->method, $request->path],
        );
        // Como el de un pago (Payment): sin body ni Content-Type.
        self::assertNull($request->body);
        self::assertNull($request->header('content-type'));
        self::assertSame('reembolso-1', $request->header('idempotency-key'));

        // Desde el pago, con el cliente del que vino: devuelve uno nuevo, este no cambia.
        $this->api->add(200, Fixtures::CONNECT_ORDER_SUCCEEDED);
        $succeeded = $connected->connect->orders->retrieve(Fixtures::CONNECT_ORDER_ID);
        $this->api->add(200, Fixtures::CONNECT_ORDER_REFUNDED);
        $refunded = $succeeded->refund();
        self::assertSame(['refunded', 'succeeded'], [$refunded->status, $succeeded->status]);
        self::assertSame(
            '/v1/connect/orders/' . Fixtures::CONNECT_ORDER_ID . '/refund',
            $this->api->last()->path,
        );
        self::assertSame(
            'Bearer ' . Fixtures::ACCESS_TOKEN,
            $this->api->last()->header('authorization'),
        );
        self::assertMatchesRegularExpression(
            self::UUID_V4,
            $this->api->last()->header('idempotency-key') ?? '',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => ConnectOrder::constructFrom(['object' => 'connect.order'])->refund(),
            'Este ConnectOrder no tiene id: no se puede reembolsar.',
        );
        self::assertCount(3, $this->api->requests);
    }

    // --- Raya Connect: payouts, con la clave secreta de tu cuenta ------------------------------

    /** POST /v1/connect/payouts: el body exacto de la API y la clave secreta como credencial. */
    public function testConnectPayoutCreate(): void
    {
        $this->api->add(201, Fixtures::CONNECT_PAYOUT_PENDING);
        $payout = $this->api->client()->connect->payouts->create(
            ['amount' => new FakeDecimal('60000.00'), 'destination' => 'ana.ejemplo'],
            ['idempotency_key' => self::IDEMPOTENCY_KEY],
        );
        self::assertSame(ConnectPayout::class, $payout::class);
        self::assertSame(ConnectPayout::STATUS_PENDING, $payout->status);
        self::assertSame(
            [60000, 870.25, 59129.75],
            [$payout->amount, $payout->processing_fee, $payout->net_amount],
        );
        self::assertSame('ARS', $payout->currency);
        self::assertSame(ConnectPayout\Origin::class, $payout->origin::class);
        self::assertSame('0000123368198805021689', $payout->origin->account);
        self::assertSame('Tienda Ejemplo', $payout->origin->name);
        self::assertSame(ConnectPayout\Counterparty::class, $payout->counterparty::class);
        self::assertSame('Ana Ejemplo', $payout->counterparty->name);
        self::assertSame('20345678902', $payout->counterparty->tax_id);
        self::assertNull($payout->reference);
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/connect/payouts'],
            [$request->method, $request->url],
        );
        self::assertSame('{"amount":60000,"destination":"ana.ejemplo"}', $request->body);
        self::assertSame('application/json', $request->header('content-type'));
        self::assertSame(self::IDEMPOTENCY_KEY, $request->header('idempotency-key'));
        // Con tu clave secreta: la plata sale de tu saldo, no del de una cuenta conectada.
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertSame(self::IDEMPOTENCY_KEY, $payout->getLastResponse()?->idempotencyKey);
    }

    #[DataProvider('amountForms')]
    public function testConnectPayoutAmountForms(
        int|float|string|\Stringable $amount,
        string $expected,
    ): void {
        $this->api->add(201, Fixtures::CONNECT_PAYOUT_PENDING);
        $this->api->client()->connect->payouts->create(
            ['amount' => $amount, 'destination' => 'ana.ejemplo'],
            ['idempotency_key' => 'k'],
        );
        self::assertSame(
            '{"amount":' . $expected . ',"destination":"ana.ejemplo"}',
            $this->api->last()->body,
        );
    }

    /** Lo mismo que en transfers->create: nada sale sin clave de idempotencia y destino string. */
    public function testConnectPayoutCreateRejectsWhatCannotWork(): void
    {
        $payouts = $this->api->client()->connect->payouts;
        // Sin opciones: PHP no deja llamar sin el segundo argumento.
        self::assertThrows(
            \ArgumentCountError::class,
            // @phpstan-ignore arguments.count (lo que haría alguien sin PHPStan)
            static fn() => $payouts->create(['amount' => 1, 'destination' => 'x']),
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $payouts->create(
                ['amount' => 1, 'destination' => 'x'],
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['idempotency_key' => null],
            ),
            'connect->payouts->create necesita idempotency_key',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $payouts->create(
                ['amount' => 1, 'destination' => 'x'],
                ['idempotency_key' => 'con espacios'],
            ),
            'idempotency_key tiene que tener de 1 a 255 caracteres ASCII visibles',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $payouts->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['amount' => 1, 'destination' => 123],
                ['idempotency_key' => 'k'],
            ),
            'destination tiene que ser un string',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $payouts->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['amount' => true, 'destination' => 'x'],
                ['idempotency_key' => 'k'],
            ),
            'amount no puede ser un bool',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $payouts->create(['amount' => 1], ['idempotency_key' => 'k']),
            'destination tiene que ser un string',
        );
        // El body son amount y destination, nada más (el texto de la transferencia es fijo), y la
        // clave de idempotencia va en las opciones, nunca entre los parámetros.
        self::assertThrows(
            \TypeError::class,
            static fn() => $payouts->create(
                ['amount' => 1, 'destination' => 'x', 'description' => 'Liquidación'],
                ['idempotency_key' => 'k'],
            ),
            'connect->payouts->create no acepta "description": los parámetros son amount y '
                . 'destination.',
        );
        foreach (['idempotency_key', 'idempotencyKey'] as $name) {
            self::assertThrows(
                \TypeError::class,
                static fn() => $payouts->create(
                    ['amount' => 1, 'destination' => 'x', $name => 'k'],
                    ['idempotency_key' => 'k'],
                ),
                "connect->payouts->create no acepta {$name} entre los parámetros: va en las "
                    . 'opciones',
            );
        }
        self::assertSame([], $this->api->requests);
    }

    /** La cuenta sin negocio con cuenta propia: 403 con el código de los payouts. */
    public function testConnectPayoutCreateWithoutAnOwnOrigin(): void
    {
        $message = 'Para enviar payouts, primero configurá el descriptor del comercio en '
            . 'Configuración › Negocio.';
        $this->api->addError(403, 'PAYOUT_ORIGIN_UNAVAILABLE', $message);
        $payouts = $this->api->client()->connect->payouts;
        $error = self::assertThrows(
            PermissionDeniedException::class,
            static fn() => $payouts->create(
                ['amount' => 60000, 'destination' => 'ana.ejemplo'],
                ['idempotency_key' => 'k'],
            ),
            $message,
            'PAYOUT_ORIGIN_UNAVAILABLE',
        );
        self::assertSame(403, $error->getCode());
        self::assertNull($error->getData());
        self::assertSame('k', $this->api->last()->header('idempotency-key'));
        self::assertCount(1, $this->api->requests); // un 403 no se reintenta
    }

    /**
     * La cuenta sin los payouts activados (no los pidió o no aprobamos su solicitud): 403 sin
     * descontar nada, con el código de la activación.
     */
    public function testConnectPayoutCreateWithoutPayoutsActivated(): void
    {
        $message = 'Los payouts todavía no están activados para tu cuenta. Activalos o mirá el '
            . 'estado de tu solicitud en Negocios › Connect › Transferencias.';
        $this->api->addError(403, 'PAYOUTS_NOT_ACTIVATED', $message);
        $payouts = $this->api->client()->connect->payouts;
        $error = self::assertThrows(
            PermissionDeniedException::class,
            static fn() => $payouts->create(
                ['amount' => 60000, 'destination' => 'ana.ejemplo'],
                ['idempotency_key' => 'k'],
            ),
            $message,
            'PAYOUTS_NOT_ACTIVATED',
        );
        self::assertSame(403, $error->getCode());
        self::assertSame($message, $error->getMessage());
        self::assertNull($error->getData());
        self::assertNull($error->getRetryAfter());
        self::assertSame('k', $error->getIdempotencyKey());
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/connect/payouts'],
            [$request->method, $request->url],
        );
        self::assertSame('k', $request->header('idempotency-key'));
        self::assertCount(1, $this->api->requests); // un 403 no se reintenta
    }

    public function testConnectPayoutRetrieve(): void
    {
        $this->api->add(200, Fixtures::CONNECT_PAYOUT_COMPLETED);
        $client = $this->api->client();
        $payout = $client->connect->payouts->retrieve(Fixtures::CONNECT_PAYOUT_ID);
        self::assertSame(ConnectPayout::class, $payout::class);
        self::assertSame('completed', $payout->status);
        self::assertSame('M7Q2X9T4K1V6N3B8R5W0ZD', $payout->reference);
        $request = $this->api->last();
        self::assertSame(
            ['GET', '/v1/connect/payouts/' . Fixtures::CONNECT_PAYOUT_ID],
            [$request->method, $request->path],
        );
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertNull($request->header('idempotency-key'));
        self::assertNull($request->body);
        $this->api->addError(404, 'PAYOUT_NOT_FOUND', 'No encontramos ese payout.');
        self::assertThrows(
            NotFoundException::class,
            static fn() => $client->connect->payouts->retrieve(Fixtures::PAYMENT_ID),
            'No encontramos ese payout.',
            'PAYOUT_NOT_FOUND',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $client->connect->payouts->retrieve('..'),
            'payoutId no puede ser "." ni "..".',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $client->connect->payouts->retrieve(''),
            'payoutId no puede estar vacío.',
        );
        self::assertCount(2, $this->api->requests);
    }

    public function testConnectPayoutList(): void
    {
        $this->api->add(200, Fixtures::CONNECT_PAYOUT_LIST);
        $client = $this->api->client();
        $page = $client->connect->payouts->list([
            'status' => 'completed',
            'created_gte' => new \DateTimeImmutable('2026-10-23 03:00', new \DateTimeZone('UTC')),
            'created_lt' => '2026-10-24T00:00:00-03:00',
            'limit' => 50,
            'cursor' => 'c0',
        ]);
        self::assertSame(ListObject::class, $page::class);
        $classes = [];
        foreach ($page as $payout) {
            $classes[] = $payout::class;
        }
        self::assertSame([ConnectPayout::class, ConnectPayout::class], $classes);
        self::assertFalse($page->has_more);
        self::assertNull($page->next_cursor);
        $request = $this->api->last();
        self::assertSame(['GET', '/v1/connect/payouts'], [$request->method, $request->path]);
        self::assertSame(
            [
                'status' => 'completed',
                'created_gte' => '2026-10-23T03:00:00+00:00',
                'created_lt' => '2026-10-24T00:00:00-03:00',
                'limit' => '50',
                'cursor' => 'c0',
            ],
            $request->query,
        );
        self::assertNull($request->body);
        // Sin filtros, sin query.
        $this->api->add(200, Fixtures::CONNECT_PAYOUT_LIST);
        $client->connect->payouts->list();
        self::assertSame([], $this->api->last()->query);
        // direction es de transfers: acá no existe.
        self::assertThrows(
            \TypeError::class,
            static fn() => $client->connect->payouts->list(['direction' => 'inbound']),
            'connect->payouts->list no acepta "direction"',
        );
        self::assertCount(2, $this->api->requests);
    }

    /** La lista se pagina por su propia ruta y conserva los filtros. */
    public function testConnectPayoutListWalksPagesOnItsOwnRoute(): void
    {
        $this->api->add(
            200,
            [...Fixtures::CONNECT_PAYOUT_LIST, 'has_more' => true, 'next_cursor' => 'c1'],
        );
        $this->api->add(200, Fixtures::CONNECT_PAYOUT_LIST);
        $page = $this->api->client()->connect->payouts->list(['status' => 'failed', 'limit' => 2]);
        $ids = [];
        foreach ($page->autoPagingIter() as $payout) {
            $ids[] = $payout->id;
        }
        self::assertCount(4, $ids);
        self::assertCount(2, $this->api->requests);
        self::assertSame(
            ['/v1/connect/payouts', ['status' => 'failed', 'limit' => '2', 'cursor' => 'c1']],
            [$this->api->last()->path, $this->api->last()->query],
        );
    }

    // --- Identidad: verificaciones, con la clave secreta de tu cuenta --------------------------

    /** POST /v1/identity/verifications: el body en el orden de la API, no en el de tu array. */
    public function testIdentityVerificationCreate(): void
    {
        $this->api->add(201, Fixtures::VERIFICATION_PENDING);
        $verification = $this->api->client()->identity->verifications->create([
            'expires_in' => 86400,
            'return_url' => 'https://tienda.example.com/cuenta',
            'metadata' => ['plan' => 'pro'],
            'external_reference' => 'cliente-8812',
            'type' => 'document',
        ]);
        self::assertSame(IdentityVerification::class, $verification::class);
        self::assertSame(IdentityVerification::STATUS_PENDING, $verification->status);
        self::assertSame(Fixtures::VERIFICATION_PENDING['url'], $verification->url);
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/identity/verifications'],
            [$request->method, $request->url],
        );
        self::assertSame(
            '{"type":"document","external_reference":"cliente-8812","metadata":{"plan":"pro"},'
                . '"return_url":"https://tienda.example.com/cuenta","expires_in":86400}',
            $request->body,
        );
        self::assertSame('application/json', $request->header('content-type'));
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        // Sin clave propia, generamos un UUID v4 para esta llamada.
        $key = $request->header('idempotency-key') ?? '';
        self::assertMatchesRegularExpression(self::UUID_V4, $key);
        self::assertSame($key, $verification->getLastResponse()?->idempotencyKey);
    }

    public function testIdentityVerificationCreateBiometric(): void
    {
        $this->api->add(201, Fixtures::VERIFICATION_BIOMETRIC_VERIFIED);
        $verification = $this->api->client()->identity->verifications->create([
            'type' => IdentityVerification::TYPE_BIOMETRIC,
            'reference' => Fixtures::VERIFICATION_ID,
        ]);
        self::assertSame(
            '{"type":"biometric","reference":"' . Fixtures::VERIFICATION_ID . '"}',
            $this->api->last()->body,
        );
        self::assertSame(Fixtures::BIOMETRIC_VERIFICATION_ID, $verification->id);
        self::assertSame(Fixtures::VERIFICATION_ID, $verification->reference);
        self::assertSame('not_applicable', $verification->checks->registry->status);
    }

    public function testIdentityVerificationCreateSendsOnlyWhatYouPass(): void
    {
        $verifications = $this->api->client()->identity->verifications;
        $this->api->add(201, Fixtures::VERIFICATION_PENDING);
        $verifications->create(
            [
                'type' => 'document',
                'external_reference' => null,
                'metadata' => null,
                'return_url' => null,
                'expires_in' => null,
                'reference' => null,
            ],
            ['idempotency_key' => 'alta-cliente-8812'],
        );
        self::assertSame('{"type":"document"}', $this->api->last()->body);
        self::assertSame('alta-cliente-8812', $this->api->last()->header('idempotency-key'));
        // La metadata viaja siempre como objeto JSON: [] va como {}, y un stdClass también vale.
        $this->api->add(201, Fixtures::VERIFICATION_PENDING);
        $this->api->add(201, Fixtures::VERIFICATION_PENDING);
        $verifications->create(['type' => 'document', 'metadata' => []]);
        self::assertSame('{"type":"document","metadata":{}}', $this->api->last()->body);
        $verifications->create(['type' => 'document', 'metadata' => (object) ['plan' => 'pro']]);
        self::assertSame(
            '{"type":"document","metadata":{"plan":"pro"}}',
            $this->api->last()->body,
        );
    }

    /** Lo que nunca puede andar falla antes de mandar nada. */
    public function testIdentityVerificationCreateRejectsWhatCannotWork(): void
    {
        $verifications = $this->api->client()->identity->verifications;
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $verifications->create(['document']),
            'identity->verifications->create recibe un array con los nombres de los parámetros, '
                . "como ['type' => 'document'], no una lista.",
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $verifications->create(['type' => 'document', 'expires' => 3600]),
            'identity->verifications->create no acepta "expires": los parámetros son type, '
                . 'external_reference, metadata, return_url, expires_in y reference.',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $verifications->create(
                ['type' => 'document', 'externalReference' => 'cliente-8812'],
            ),
            'no acepta "externalReference" (¿quisiste decir external_reference?)',
        );
        // La clave entre los parámetros se perdería: va en las opciones.
        foreach (['idempotency_key', 'idempotencyKey'] as $name) {
            self::assertThrows(
                \TypeError::class,
                static fn() => $verifications->create(['type' => 'document', $name => 'k']),
                "identity->verifications->create no acepta {$name} entre los parámetros: va en las "
                    . 'opciones',
            );
        }
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $verifications->create(['type' => 'document', 'metadata' => ['pro']]),
            'metadata tiene que ser un array de string a string',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $verifications->create(['type' => 'document', 'metadata' => 'plan=pro']),
            'metadata tiene que ser un array de string a string',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $verifications->create(
                ['type' => 'document'],
                ['idempotency_key' => 'con espacios'],
            ),
            'idempotency_key tiene que tener de 1 a 255 caracteres ASCII visibles',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $verifications->create(
                ['type' => 'document'],
                ['idempotencyKey' => 'k'],
            ),
            'options no acepta "idempotencyKey" (¿quisiste decir idempotency_key?)',
        );
        self::assertSame([], $this->api->requests);
    }

    /**
     * expires_in viaja como vino, como en Node (Python rechaza lo que no es un int): un float sin
     * decimales sale como entero, y la API lo acepta; un string, tal cual, y la API lo rechaza.
     */
    public function testIdentityVerificationExpiresInTravelsAsItCame(): void
    {
        $verifications = $this->api->client()->identity->verifications;
        $this->api->add(201, Fixtures::VERIFICATION_PENDING);
        // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
        $verifications->create(['type' => 'document', 'expires_in' => 86400.0]);
        self::assertSame('{"type":"document","expires_in":86400}', $this->api->last()->body);
        $this->api->addError(400, 'PARAMETER_INVALID', 'expires_in…', ['field' => 'expires_in']);
        $error = self::assertThrows(
            InvalidRequestException::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $verifications->create(['type' => 'document', 'expires_in' => '86400']),
            errorCode: 'PARAMETER_INVALID',
        );
        self::assertSame('expires_in', $error->getParam());
        self::assertSame('{"type":"document","expires_in":"86400"}', $this->api->last()->body);
    }

    /** Lo demás lo valida la API, como en Node: create([]) llega y vuelve PARAMETER_MISSING. */
    public function testIdentityVerificationCreateLeavesTheRulesToTheApi(): void
    {
        $this->api->addError(
            400,
            'PARAMETER_MISSING',
            'Falta el parámetro type.',
            ['field' => 'type'],
        );
        $verifications = $this->api->client()->identity->verifications;
        $error = self::assertThrows(
            InvalidRequestException::class,
            // @phpstan-ignore argument.type (a propósito: falta type)
            static fn() => $verifications->create([]),
            'Falta el parámetro type.',
            'PARAMETER_MISSING',
        );
        self::assertSame('type', $error->getParam());
        self::assertSame('{}', $this->api->last()->body);
        self::assertCount(1, $this->api->requests);
    }

    public function testIdentityVerificationRetrieve(): void
    {
        $this->api->add(200, Fixtures::VERIFICATION_VERIFIED);
        $verification = $this->api->client()->identity->verifications->retrieve(
            Fixtures::VERIFICATION_ID,
        );
        self::assertSame(IdentityVerification::class, $verification::class);
        self::assertSame(IdentityVerification::STATUS_VERIFIED, $verification->status);
        $person = $verification->person;
        self::assertNotNull($person);
        self::assertSame(['María Laura', 'Rosario'], [$person->first_name, $person->address->city]);
        self::assertSame('hit', $verification->checks->registry->face_match);
        self::assertSame(1000, $verification->amount);
        $request = $this->api->last();
        self::assertSame(
            ['GET', '/v1/identity/verifications/' . Fixtures::VERIFICATION_ID],
            [$request->method, $request->path],
        );
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertNull($request->header('idempotency-key'));
        self::assertNull($request->header('content-type'));
        self::assertNull($request->body);
        self::assertSame([], $request->query);
    }

    public function testIdentityVerificationDeclinedComesWithItsReason(): void
    {
        $this->api->add(200, Fixtures::VERIFICATION_DECLINED);
        $verification = $this->api->client()->identity->verifications->retrieve(
            Fixtures::VERIFICATION_ID,
        );
        self::assertSame(IdentityVerification::STATUS_DECLINED, $verification->status);
        self::assertSame(
            IdentityVerification\DeclineReason::class,
            get_debug_type($verification->decline_reason),
        );
        self::assertSame(
            IdentityVerification::DECLINE_CODE_REGISTRY_DATA_MISMATCH,
            $verification->decline_reason?->code,
        );
        self::assertNull($verification->person);
        self::assertNull($verification->amount);
        self::assertFalse($verification->checks->registry->data_match);
    }

    public function testIdentityVerificationIdsAreEncodedAndNeverEmpty(): void
    {
        $verifications = $this->api->client()->identity->verifications;
        $this->api->add(200, Fixtures::VERIFICATION_PENDING);
        $verifications->retrieve('../cancel');
        self::assertSame('/v1/identity/verifications/..%2Fcancel', $this->api->last()->path);
        $instance = static fn(string $id): mixed => IdentityVerification::constructFrom(
            ['object' => 'identity.verification', 'id' => $id],
        )->cancel();
        $calls = [
            static fn(string $id): mixed => $verifications->retrieve($id),
            static fn(string $id): mixed => $verifications->cancel($id),
            static fn(string $id): mixed => $verifications->files($id),
            $instance,
        ];
        $invalid = [
            ['   ', 'verificationId no puede estar vacío.'],
            ['.', 'verificationId no puede ser "." ni "..".'],
            ['..', 'verificationId no puede ser "." ni "..".'],
        ];
        foreach ($calls as $call) {
            foreach ($invalid as [$id, $message]) {
                self::assertThrows(\ValueError::class, static fn() => $call($id), $message);
            }
        }
        foreach (array_slice($calls, 0, 3) as $call) {
            self::assertThrows(
                \ValueError::class,
                static fn() => $call(''),
                'verificationId no puede estar vacío.',
            );
        }
        // Una verificación con el id vacío no tiene id.
        self::assertThrows(
            \ValueError::class,
            static fn() => $instance(''),
            'Esta IdentityVerification no tiene id: no se puede cancelar.',
        );
        self::assertCount(1, $this->api->requests);
    }

    public function testIdentityVerificationList(): void
    {
        $this->api->add(200, Fixtures::VERIFICATION_LIST);
        $verifications = $this->api->client()->identity->verifications;
        // Los filtros en cualquier orden: la query sale en el de la API.
        $page = $verifications->list([
            'limit' => 50,
            'cursor' => 'c1',
            'created_lt' => '2026-10-25T00:00:00+00:00',
            'created_gte' => new \DateTimeImmutable('2026-11-10 03:00', new \DateTimeZone('UTC')),
            'external_reference' => 'cliente 8812',
            'type' => 'document',
            'status' => 'verified',
        ]);
        self::assertSame(ListObject::class, $page::class);
        $classes = [];
        foreach ($page as $verification) {
            $classes[] = $verification::class;
        }
        self::assertSame([IdentityVerification::class, IdentityVerification::class], $classes);
        self::assertTrue($page->has_more);
        self::assertSame(Fixtures::VERIFICATION_NEXT_CURSOR, $page->next_cursor);
        $request = $this->api->last();
        self::assertSame(['GET', '/v1/identity/verifications'], [$request->method, $request->path]);
        self::assertSame(
            'https://api.raya.cash/v1/identity/verifications?status=verified&type=document'
                . '&external_reference=cliente%208812&created_gte=2026-11-10T03%3A00%3A00%2B00%3A00'
                . '&created_lt=2026-10-25T00%3A00%3A00%2B00%3A00&limit=50&cursor=c1',
            $request->url,
        );
        self::assertNull($request->body);
        self::assertNull($request->header('idempotency-key'));
        // Sin filtros, la URL pelada.
        $this->api->add(200, Fixtures::VERIFICATION_LIST);
        $verifications->list();
        self::assertSame(
            'https://api.raya.cash/v1/identity/verifications',
            $this->api->last()->url,
        );
        self::assertCount(2, $this->api->requests);
    }

    public function testIdentityVerificationListRejectsWhatCannotWork(): void
    {
        $verifications = $this->api->client()->identity->verifications;
        self::assertThrows(
            \TypeError::class,
            static fn() => $verifications->list(['estado' => 'verified']),
            'identity->verifications->list no acepta "estado": los parámetros son status, type, '
                . 'external_reference, created_gte, created_lt, limit y cursor.',
        );
        // direction es de transfers: acá no existe.
        self::assertThrows(
            \TypeError::class,
            static fn() => $verifications->list(['direction' => 'inbound']),
            'identity->verifications->list no acepta "direction"',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $verifications->list(['limit' => 1.5]),
            'limit no acepta un float.',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $verifications->list(['status' => true]),
            'status no puede ser un bool.',
        );
        // La Idempotency-Key solo va en los POST.
        $get = [
            static fn() => $verifications->retrieve('idv_x', ['idempotency_key' => 'k']),
            static fn() => $verifications->files('idv_x', ['idempotency_key' => 'k']),
            static fn() => $verifications->list([], ['idempotency_key' => 'k']),
        ];
        foreach ($get as $call) {
            self::assertThrows(
                \ValueError::class,
                $call,
                'La Idempotency-Key solo va en los POST.',
            );
        }
        self::assertSame([], $this->api->requests);
    }

    /** La lista se pagina por su propia ruta, con los mismos filtros y las mismas opciones. */
    public function testIdentityVerificationListWalksPagesOnItsOwnRoute(): void
    {
        $this->api->add(200, Fixtures::verificationPage(['idv_1', 'idv_2'], 'c1'));
        $this->api->add(200, Fixtures::verificationPage(['idv_3', 'idv_4'], 'c2'));
        $this->api->add(200, Fixtures::verificationPage(['idv_5'], null));
        $page = $this->api->client()->identity->verifications->list(
            ['status' => 'verified', 'limit' => 2],
            ['api_key' => Fixtures::OTHER_KEY],
        );
        $ids = [];
        foreach ($page->autoPagingIter() as $verification) {
            $ids[] = $verification->id;
        }
        self::assertSame(['idv_1', 'idv_2', 'idv_3', 'idv_4', 'idv_5'], $ids);
        $queries = [];
        foreach ($this->api->requests as $request) {
            self::assertSame('/v1/identity/verifications', $request->path);
            self::assertSame('Bearer ' . Fixtures::OTHER_KEY, $request->header('authorization'));
            $queries[] = $request->query;
        }
        self::assertSame(
            [
                ['status' => 'verified', 'limit' => '2'],
                ['status' => 'verified', 'limit' => '2', 'cursor' => 'c1'],
                ['status' => 'verified', 'limit' => '2', 'cursor' => 'c2'],
            ],
            $queries,
        );
    }

    /** POST /v1/identity/verifications/:id/cancel: sin body, solo con su Idempotency-Key. */
    public function testIdentityVerificationCancel(): void
    {
        $this->api->add(200, Fixtures::VERIFICATION_CANCELED);
        $verifications = $this->api->client()->identity->verifications;
        $verification = $verifications->cancel(Fixtures::VERIFICATION_ID);
        self::assertSame(IdentityVerification::class, $verification::class);
        self::assertSame(IdentityVerification::STATUS_CANCELED, $verification->status);
        $request = $this->api->last();
        self::assertSame(
            ['POST', '/v1/identity/verifications/' . Fixtures::VERIFICATION_ID . '/cancel'],
            [$request->method, $request->path],
        );
        self::assertNull($request->body);
        self::assertNull($request->header('content-type'));
        self::assertMatchesRegularExpression(
            self::UUID_V4,
            $request->header('idempotency-key') ?? '',
        );
        // Con tu clave. Cancelar una que ya está canceled la devuelve igual.
        $this->api->add(200, Fixtures::VERIFICATION_CANCELED);
        $again = $verifications->cancel(
            Fixtures::VERIFICATION_ID,
            ['idempotency_key' => 'cancelar-cliente-8812'],
        );
        self::assertSame(IdentityVerification::STATUS_CANCELED, $again->status);
        self::assertSame('cancelar-cliente-8812', $this->api->last()->header('idempotency-key'));
    }

    public function testIdentityVerificationFiles(): void
    {
        $this->api->add(200, Fixtures::VERIFICATION_FILES);
        $files = $this->api->client()->identity->verifications->files(Fixtures::VERIFICATION_ID);
        self::assertSame(IdentityVerificationFiles::class, $files::class);
        self::assertSame(IdentityVerificationFiles\File::class, get_debug_type($files->front));
        self::assertSame(Fixtures::VERIFICATION_FILES['front']['url'], $files->front?->url);
        self::assertSame(
            Fixtures::VERIFICATION_FILES['selfie']['expires_at'],
            $files->selfie?->expires_at,
        );
        $request = $this->api->last();
        self::assertSame(
            ['GET', '/v1/identity/verifications/' . Fixtures::VERIFICATION_ID . '/files'],
            [$request->method, $request->path],
        );
        self::assertNull($request->header('idempotency-key'));
        self::assertNull($request->body);
    }

    /** Cuatro POST sin clave propia: cuatro UUID v4 distintos, uno por llamada. */
    public function testIdentityVerificationPostsGenerateANewKeyOnEachCall(): void
    {
        $verifications = $this->api->client()->identity->verifications;
        for ($i = 0; $i < 4; $i++) {
            $this->api->add(201, Fixtures::VERIFICATION_PENDING);
        }
        $verifications->create(['type' => 'document']);
        $verifications->create(['type' => 'document']);
        $verifications->cancel(Fixtures::VERIFICATION_ID);
        $verifications->cancel(Fixtures::VERIFICATION_ID);
        $keys = [];
        foreach ($this->api->requests as $request) {
            $key = $request->header('idempotency-key') ?? '';
            self::assertMatchesRegularExpression(self::UUID_V4, $key);
            $keys[] = $key;
        }
        self::assertCount(4, array_unique($keys));
    }

    public function testIdentityVerificationNotFound(): void
    {
        $this->api->addError(404, 'VERIFICATION_NOT_FOUND', 'No encontramos esa verificación.');
        $verifications = $this->api->client()->identity->verifications;
        $error = self::assertThrows(
            NotFoundException::class,
            static fn() => $verifications->retrieve(Fixtures::VERIFICATION_ID),
            'No encontramos esa verificación.',
            'VERIFICATION_NOT_FOUND',
        );
        self::assertSame('req_test00000000000000000001', $error->getRequestId());
        self::assertCount(1, $this->api->requests);
    }

    /** 409 VERIFICATION_NOT_CANCELABLE: una sola request, con el estado en getData(). */
    public function testIdentityVerificationNotCancelable(): void
    {
        $this->api->addError(
            409,
            'VERIFICATION_NOT_CANCELABLE',
            'Solo podés cancelar verificaciones pending o in_progress.',
            ['status' => 'processing'],
        );
        $verifications = $this->api->client()->identity->verifications;
        $error = self::assertThrows(
            ConflictException::class,
            static fn() => $verifications->cancel(
                Fixtures::VERIFICATION_ID,
                ['idempotency_key' => 'cancelar-cliente-8812'],
            ),
            'Solo podés cancelar verificaciones pending o in_progress.',
            'VERIFICATION_NOT_CANCELABLE',
        );
        self::assertSame(ConflictException::class, $error::class);
        self::assertSame(['status' => 'processing'], $error->getData());
        self::assertSame('cancelar-cliente-8812', $error->getIdempotencyKey());
        self::assertCount(1, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /** El tope de verificaciones: 429 con Retry-After: 3600, que no se reintenta. */
    public function testIdentityVerificationLimitIsNotRetried(): void
    {
        $this->api->addError(
            429,
            'RATE_LIMITED',
            'Llegaste al máximo de verificaciones por día.',
            ['limit' => 'daily'],
            ['Retry-After' => '3600'],
        );
        $verifications = $this->api->client()->identity->verifications;
        $error = self::assertThrows(
            RateLimitException::class,
            static fn() => $verifications->create(['type' => 'document']),
            errorCode: 'RATE_LIMITED',
        );
        self::assertSame(3600.0, $error->getRetryAfter());
        self::assertSame(['limit' => 'daily'], $error->getData());
        self::assertCount(1, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * Identidad todavía no está disponible en el sandbox: con una clave de prueba responde 403
     * SANDBOX_NOT_SUPPORTED.
     */
    public function testIdentityVerificationSandboxNotSupported(): void
    {
        $message = 'Este endpoint todavía no está disponible en un sandbox.';
        $this->api->addError(403, 'SANDBOX_NOT_SUPPORTED', $message);
        $verifications = $this->api->client(Fixtures::SANDBOX_KEY)->identity->verifications;
        self::assertThrows(
            PermissionDeniedException::class,
            static fn() => $verifications->list(),
            $message,
            'SANDBOX_NOT_SUPPORTED',
        );
        self::assertSame(
            'Bearer ' . Fixtures::SANDBOX_KEY,
            $this->api->last()->header('authorization'),
        );
        self::assertCount(1, $this->api->requests);
    }

    // --- Raya PSP: los clientes, sus transferencias y el saldo, con la clave secreta -----------

    /**
     * POST /v1/psp/customers con Raya Identity: solo identity_verification (más tu
     * external_reference y tu metadata), en el orden de la API (pspexternal/api_params.py) y no
     * en el de tu array, con una Idempotency-Key por llamada. El CUIL, el nombre y el tipo de
     * persona salen de la verificación.
     */
    public function testPspCustomerCreate(): void
    {
        $this->api->add(201, Fixtures::PSP_CUSTOMER_CREATED);
        $pspCustomer = $this->api->client()->psp->customers->create([
            'metadata' => ['plan' => 'pro'],
            'external_reference' => 'cliente-8812',
            'identity_verification' => Fixtures::VERIFICATION_ID,
        ]);
        self::assertSame(PspCustomer::class, $pspCustomer::class);
        self::assertSame(PspCustomer::STATUS_ACTIVE, $pspCustomer->status);
        self::assertSame(
            ['27123456781', 'María Laura Ejemplo', 'F', Fixtures::VERIFICATION_ID],
            [
                $pspCustomer->tax_id,
                $pspCustomer->name,
                $pspCustomer->person_type,
                $pspCustomer->identity_verification,
            ],
        );
        self::assertSame(PspCustomer\Cvu::class, get_debug_type($pspCustomer->cvu));
        self::assertSame(
            [Fixtures::PSP_ACCOUNT, 'maria_ejemplo'],
            [$pspCustomer->cvu?->account, $pspCustomer->cvu?->alias],
        );
        self::assertSame(0, $pspCustomer->balance);
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/psp/customers'],
            [$request->method, $request->url],
        );
        self::assertSame(
            '{"identity_verification":"idv_3kT9vQ2mXw7Lp0aBcD4eF6gH",'
                . '"external_reference":"cliente-8812","metadata":{"plan":"pro"}}',
            $request->body,
        );
        self::assertSame('application/json', $request->header('content-type'));
        // Con tu clave secreta, y sin clave propia, un UUID v4 para esta llamada.
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        $key = $request->header('idempotency-key') ?? '';
        self::assertMatchesRegularExpression(self::UUID_V4, $key);
        $response = $pspCustomer->getLastResponse();
        self::assertNotNull($response);
        self::assertSame([$key, 201], [$response->idempotencyKey, $response->httpStatus]);
    }

    /**
     * Sin Raya Identity (tu propio KYC), una persona humana: sus datos y las tres URLs, sin gender
     * (el sexo sale del frente del DNI), en el orden de la API, y 202 verifying.
     */
    public function testPspCustomerCreateWithThePhotos(): void
    {
        $photo = Fixtures::PSP_PHOTO_URLS;
        $this->api->add(202, Fixtures::PSP_CUSTOMER_VERIFYING);
        $pspCustomer = $this->api->client()->psp->customers->create(
            [
                'selfie_url' => $photo['selfie_url'],
                'document_back_url' => $photo['document_back_url'],
                'document_front_url' => $photo['document_front_url'],
                'person_type' => PspCustomer::PERSON_TYPE_F,
                'name' => 'María Laura Ejemplo',
                'tax_id' => '27123456781',
            ],
            ['idempotency_key' => 'alta-cliente-8812'],
        );
        self::assertSame(PspCustomer::STATUS_VERIFYING, $pspCustomer->status);
        self::assertNull($pspCustomer->cvu);
        self::assertNull($pspCustomer->identity_verification);
        self::assertSame(202, $pspCustomer->getLastResponse()?->httpStatus);
        self::assertSame(
            '{"tax_id":"27123456781","name":"Mar\u00eda Laura Ejemplo","person_type":"F",'
                . '"document_front_url":"' . $photo['document_front_url'] . '",'
                . '"document_back_url":"' . $photo['document_back_url'] . '",'
                . '"selfie_url":"' . $photo['selfie_url'] . '"}',
            $this->api->last()->body,
        );
        self::assertStringContainsString(
            '"selfie_url":"https://archivos.example.com/kyc/selfie.jpg?firma=ejemplo"',
            $this->api->last()->body,
        );
        self::assertSame('alta-cliente-8812', $this->api->last()->header('idempotency-key'));
    }

    /** Una persona jurídica no lleva prueba de identidad: la revisamos y vuelve verifying. */
    public function testPspCustomerCreateForALegalPerson(): void
    {
        $this->api->add(202, Fixtures::PSP_COMPANY_VERIFYING);
        $pspCustomer = $this->api->client()->psp->customers->create([
            'tax_id' => '30712345672',
            'name' => 'Distribuidora Ejemplo S. A.',
            'person_type' => PspCustomer::PERSON_TYPE_J,
            'external_reference' => 'cliente-8813',
        ]);
        self::assertSame(
            '{"tax_id":"30712345672","name":"Distribuidora Ejemplo S. A.","person_type":"J",'
                . '"external_reference":"cliente-8813"}',
            $this->api->last()->body,
        );
        self::assertSame(Fixtures::PSP_COMPANY_ID, $pspCustomer->id);
        self::assertSame(['J', 'verifying'], [$pspCustomer->person_type, $pspCustomer->status]);
        self::assertSame([], $pspCustomer->metadata);
    }

    /** Solo viaja lo que pasás: los null no van, y la metadata va siempre como objeto JSON. */
    public function testPspCustomerCreateSendsOnlyWhatYouPass(): void
    {
        $customers = $this->api->client()->psp->customers;
        $this->api->add(201, Fixtures::PSP_CUSTOMER_CREATED);
        $customers->create([
            'identity_verification' => Fixtures::VERIFICATION_ID,
            'tax_id' => null,
            'name' => null,
            'person_type' => null,
            'document_front_url' => null,
            'document_back_url' => null,
            'selfie_url' => null,
            'external_reference' => null,
            'metadata' => null,
        ]);
        self::assertSame(
            '{"identity_verification":"' . Fixtures::VERIFICATION_ID . '"}',
            $this->api->last()->body,
        );
        // Con las fotos, una identity_verification en null tampoco va.
        $this->api->add(202, Fixtures::PSP_CUSTOMER_VERIFYING);
        $customers->create([
            'identity_verification' => null,
            'tax_id' => '27123456781',
            'name' => 'María Laura Ejemplo',
            'person_type' => 'F',
            ...Fixtures::PSP_PHOTO_URLS,
        ]);
        self::assertSame(
            [
                'tax_id' => '27123456781',
                'name' => 'María Laura Ejemplo',
                'person_type' => 'F',
                ...Fixtures::PSP_PHOTO_URLS,
            ],
            $this->api->lastJson(),
        );
        // La metadata viaja siempre como objeto JSON: [] va como {}, y un stdClass también vale.
        $this->api->add(202, Fixtures::PSP_COMPANY_VERIFYING);
        $this->api->add(202, Fixtures::PSP_COMPANY_VERIFYING);
        $customers->create([
            'tax_id' => '30712345672',
            'name' => 'Ejemplo S. A.',
            'person_type' => 'J',
            'metadata' => [],
        ]);
        self::assertSame(
            '{"tax_id":"30712345672","name":"Ejemplo S. A.","person_type":"J","metadata":{}}',
            $this->api->last()->body,
        );
        $customers->create([
            'tax_id' => '30712345672',
            'name' => 'Ejemplo S. A.',
            'person_type' => 'J',
            'metadata' => (object) ['plan' => 'pro'],
        ]);
        self::assertSame(
            '{"tax_id":"30712345672","name":"Ejemplo S. A.","person_type":"J",'
                . '"metadata":{"plan":"pro"}}',
            $this->api->last()->body,
        );
    }

    /**
     * Lo que nunca puede andar falla antes de mandar nada: un parámetro que no es de la API
     * (también gender y terms_accepted_at), una identity_verification que no es un string y, sin
     * ella, un tax_id o un name que no son strings (también si faltan).
     */
    public function testPspCustomerCreateRejectsWhatCannotWork(): void
    {
        $customers = $this->api->client()->psp->customers;
        $valid = ['identity_verification' => Fixtures::VERIFICATION_ID];
        $photos = [
            'tax_id' => '27123456781',
            'name' => 'María Laura Ejemplo',
            'person_type' => 'F',
            ...Fixtures::PSP_PHOTO_URLS,
        ];
        $names = 'identity_verification, tax_id, name, person_type, document_front_url, '
            . 'document_back_url, selfie_url, external_reference y metadata';
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $customers->create([Fixtures::VERIFICATION_ID]),
            'psp->customers->create recibe un array con los nombres de los parámetros, como '
                . "['identity_verification' => 'idv_…'], no una lista.",
        );
        // gender ya no es un parámetro: el sexo sale del frente del DNI. Y sin términos en la
        // API, terms_accepted_at tampoco.
        self::assertThrows(
            \TypeError::class,
            static fn() => $customers->create([...$photos, 'gender' => 'F']),
            "psp->customers->create no acepta \"gender\": los parámetros son {$names}.",
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $customers->create(
                [...$valid, 'terms_accepted_at' => '2026-10-24T13:05:00-03:00'],
            ),
            "psp->customers->create no acepta \"terms_accepted_at\": los parámetros son {$names}.",
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $customers->create(
                // @phpstan-ignore argument.type (a propósito: en camelCase)
                ['identityVerification' => Fixtures::VERIFICATION_ID],
            ),
            'no acepta "identityVerification" (¿quisiste decir identity_verification?)',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $customers->create(
                // @phpstan-ignore argument.type (a propósito: tax_id en camelCase)
                ['taxId' => '30712345672', 'name' => 'Ejemplo S. A.', 'person_type' => 'J'],
            ),
            'no acepta "taxId" (¿quisiste decir tax_id?)',
        );
        // identity_verification es el id (idv_…), no la IdentityVerification entera.
        $verification = IdentityVerification::constructFrom(Fixtures::VERIFICATION_VERIFIED);
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $customers->create(['identity_verification' => $verification]),
            'identity_verification tiene que ser un string con el id de una verificación de '
                . 'Identidad (idv_…), no RayaCash\IdentityVerification.',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $customers->create(['identity_verification' => 1042]),
            'identity_verification tiene que ser un string con el id de una verificación de '
                . 'Identidad (idv_…), no int.',
        );
        // Sin identity_verification van los datos: tax_id y name, siempre como string (lo que no
        // es un string falla, también si falta), con la pista de Raya Identity.
        $hint = ' Si tu cliente se verificó con Raya Identity, mandá solo identity_verification.';
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (a propósito: sin parámetros)
            static fn() => $customers->create([]),
            'tax_id tiene que ser un string: el CUIL o CUIT de tu cliente, 11 dígitos sin guiones, '
                . "como '27123456781'.{$hint}",
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $customers->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                [...$photos, 'tax_id' => 27123456781],
            ),
            "como '27123456781'.{$hint}",
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $customers->create(
                // @phpstan-ignore argument.type (a propósito: falta tax_id)
                ['name' => 'Ejemplo S. A.', 'person_type' => 'J', 'external_reference' => 'c-1'],
            ),
            "como '27123456781'.{$hint}",
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $customers->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                [...$photos, 'name' => ['María', 'Ejemplo']],
            ),
            'name tiene que ser un string: el nombre y apellido de tu cliente (o su razón '
                . "social).{$hint}",
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $customers->create(
                // @phpstan-ignore argument.type (a propósito: falta name)
                ['tax_id' => '30712345672', 'person_type' => 'J'],
            ),
            'name tiene que ser un string: el nombre y apellido de tu cliente (o su razón '
                . "social).{$hint}",
        );
        // La clave entre los parámetros se perdería: va en las opciones.
        foreach (['idempotency_key', 'idempotencyKey'] as $name) {
            self::assertThrows(
                \TypeError::class,
                static fn() => $customers->create(
                    ['identity_verification' => Fixtures::VERIFICATION_ID, $name => 'k'],
                ),
                "psp->customers->create no acepta {$name} entre los parámetros: va en las "
                    . 'opciones',
            );
        }
        self::assertThrows(
            \TypeError::class,
            static fn() => $customers->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                [...$valid, 'metadata' => ['pro']],
            ),
            'metadata tiene que ser un array de string a string',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $customers->create($valid, ['idempotencyKey' => 'k']),
            'options no acepta "idempotencyKey" (¿quisiste decir idempotency_key?)',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $customers->create($valid, ['idempotency_key' => 'con espacios']),
            'idempotency_key tiene que tener de 1 a 255 caracteres ASCII visibles',
        );
        self::assertSame([], $this->api->requests);
    }

    /**
     * Las formas y los formatos los valida la API, no el SDK: un CUIL con un dígito de menos, un
     * alta sin person_type o sin las fotos e identity_verification con los datos (en vez de sola)
     * llegan, y vuelven con el campo en getParam(). También lo que dice de una verificación.
     */
    public function testPspCustomerCreateLeavesTheRulesToTheApi(): void
    {
        $customers = $this->api->client()->psp->customers;
        $message = 'tax_id tiene que ser un CUIL o CUIT válido: 11 dígitos, sin guiones.';
        $this->api->addError(400, 'PARAMETER_INVALID', $message, ['field' => 'tax_id']);
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $customers->create([
                'tax_id' => '2712345678',
                'name' => 'María Laura Ejemplo',
                'person_type' => 'F',
                ...Fixtures::PSP_PHOTO_URLS,
            ]),
            $message,
            'PARAMETER_INVALID',
        );
        self::assertSame('tax_id', $error->getParam());
        $this->api->addError(
            400,
            'PARAMETER_MISSING',
            'Falta el parámetro person_type.',
            ['field' => 'person_type'],
        );
        $error = self::assertThrows(
            InvalidRequestException::class,
            // @phpstan-ignore argument.type (a propósito: falta person_type)
            static fn() => $customers->create(['tax_id' => '27123456781', 'name' => 'María']),
            'Falta el parámetro person_type.',
            'PARAMETER_MISSING',
        );
        self::assertSame('person_type', $error->getParam());
        self::assertSame('{"tax_id":"27123456781","name":"Mar\u00eda"}', $this->api->last()->body);
        // Una persona humana sin Raya Identity y sin las fotos.
        $this->api->addError(
            400,
            'PARAMETER_MISSING',
            'Falta el parámetro document_front_url.',
            ['field' => 'document_front_url'],
        );
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $customers->create(
                // @phpstan-ignore argument.type (a propósito: sin las fotos)
                ['tax_id' => '27123456781', 'name' => 'María Laura Ejemplo', 'person_type' => 'F'],
            ),
            'Falta el parámetro document_front_url.',
            'PARAMETER_MISSING',
        );
        self::assertSame('document_front_url', $error->getParam());
        // identity_verification va sola: con los datos, la API responde en el primero que sobra.
        $message = 'Con identity_verification no mandes tax_id, name, person_type ni fotos: los '
            . 'tomamos de la verificación.';
        $this->api->addError(400, 'PARAMETER_INVALID', $message, ['field' => 'tax_id']);
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $customers->create(
                // @phpstan-ignore argument.type (a propósito: identity_verification con tax_id)
                ['identity_verification' => Fixtures::VERIFICATION_ID, 'tax_id' => '27123456781'],
            ),
            $message,
            'PARAMETER_INVALID',
        );
        self::assertSame('tax_id', $error->getParam());
        self::assertSame(
            '{"identity_verification":"' . Fixtures::VERIFICATION_ID . '","tax_id":"27123456781"}',
            $this->api->last()->body,
        );
        // Una verificación con la que no se puede crear el cliente (acá, sin un CUIL válido).
        $message = 'Esa verificación no tiene un CUIL válido: creá el cliente con tax_id, name, '
            . 'person_type y las fotos.';
        $this->api->addError(
            400,
            'PARAMETER_INVALID',
            $message,
            ['field' => 'identity_verification'],
        );
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $customers->create(
                ['identity_verification' => Fixtures::VERIFICATION_ID],
            ),
            $message,
            'PARAMETER_INVALID',
        );
        self::assertSame('identity_verification', $error->getParam());
        self::assertCount(5, $this->api->requests);
    }

    /**
     * Los errores propios de Raya PSP: la clase sale del status, la data llega tal cual y ninguno
     * se reintenta.
     *
     * @return iterable<string, array{
     *     \Closure(RayaClient): mixed,
     *     int,
     *     string,
     *     array<string, string|null>|null,
     *     class-string<RayaException>,
     * }>
     */
    public static function pspErrors(): iterable
    {
        $person = ['identity_verification' => Fixtures::VERIFICATION_ID];
        $company = ['tax_id' => '30712345672', 'name' => 'Ejemplo S. A.', 'person_type' => 'J'];
        $create = static fn(RayaClient $client): mixed => $client->psp->customers->create($person);
        $createCompany = static fn(RayaClient $client): mixed => $client->psp->customers->create(
            $company,
        );
        $transfer = static fn(RayaClient $client): mixed => $client->psp->transfers->create(
            ['customer' => Fixtures::PSP_CUSTOMER_ID, 'amount' => 18350.5, 'destination' => 'x'],
            ['idempotency_key' => 'k'],
        );
        yield 'PSP_NOT_ACTIVATED' => [
            $create,
            403,
            'PSP_NOT_ACTIVATED',
            null,
            PermissionDeniedException::class,
        ];
        // Con ese CUIL o CUIT, o con esa verificación: el id es el del cliente que ya tenés.
        yield 'CUSTOMER_ALREADY_EXISTS' => [
            $create,
            409,
            'CUSTOMER_ALREADY_EXISTS',
            ['customer' => Fixtures::PSP_CUSTOMER_ID],
            ConflictException::class,
        ];
        // Solo de una persona jurídica: su razón social no es la del Registro Nacional de
        // Sociedades.
        yield 'CUSTOMER_DATA_MISMATCH' => [
            $createCompany,
            422,
            'CUSTOMER_DATA_MISMATCH',
            ['field' => 'name'],
            UnprocessableEntityException::class,
        ];
        yield 'TAX_ID_NOT_REGISTERED' => [
            $createCompany,
            422,
            'TAX_ID_NOT_REGISTERED',
            null,
            UnprocessableEntityException::class,
        ];
        yield 'CUSTOMER_NOT_FOUND en retrieve' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->retrieve('pspc_x'),
            404,
            'CUSTOMER_NOT_FOUND',
            null,
            NotFoundException::class,
        ];
        yield 'CUSTOMER_STATUS_CONFLICT: un bloqueo de Raya' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->unblock('pspc_x'),
            409,
            'CUSTOMER_STATUS_CONFLICT',
            ['status' => 'blocked', 'blocked_by' => 'raya'],
            ConflictException::class,
        ];
        yield 'CUSTOMER_STATUS_CONFLICT: dar de baja uno verifying' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->close('pspc_x'),
            409,
            'CUSTOMER_STATUS_CONFLICT',
            ['status' => 'verifying', 'blocked_by' => null],
            ConflictException::class,
        ];
        yield 'CUSTOMER_NOT_FOUND en transfers->create' => [
            $transfer,
            404,
            'CUSTOMER_NOT_FOUND',
            ['field' => 'customer'],
            NotFoundException::class,
        ];
        yield 'INSUFFICIENT_BALANCE: tu saldo manda' => [
            $transfer,
            422,
            'INSUFFICIENT_BALANCE',
            null,
            UnprocessableEntityException::class,
        ];
        yield 'CUSTOMER_INSUFFICIENT_BALANCE' => [
            $transfer,
            422,
            'CUSTOMER_INSUFFICIENT_BALANCE',
            null,
            UnprocessableEntityException::class,
        ];
        yield 'TRANSFERS_BLOCKED' => [
            $transfer,
            403,
            'TRANSFERS_BLOCKED',
            null,
            PermissionDeniedException::class,
        ];
        yield 'TRANSFER_NOT_FOUND' => [
            static fn(RayaClient $client): mixed => $client->psp->transfers->retrieve('pspt_x'),
            404,
            'TRANSFER_NOT_FOUND',
            null,
            NotFoundException::class,
        ];
    }

    /**
     * @param \Closure(RayaClient): mixed $call
     * @param array<string, string|null>|null $data
     * @param class-string<RayaException> $class
     */
    #[DataProvider('pspErrors')]
    public function testPspErrors(
        \Closure $call,
        int $status,
        string $code,
        ?array $data,
        string $class,
    ): void {
        $this->api->addError($status, $code, 'Mensaje de prueba.', $data);
        $client = $this->api->client();
        $error = self::assertThrows($class, static fn() => $call($client), errorCode: $code);
        self::assertSame($class, $error::class);
        self::assertSame($status, $error->getHttpStatus());
        self::assertSame('Mensaje de prueba.', $error->getMessage());
        self::assertSame($data, $error->getData());
        self::assertCount(1, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * Un alta con Raya Identity que el banco todavía no puede hacer (503 BANK_UNAVAILABLE con
     * Retry-After: 60) se reintenta con la misma Idempotency-Key y el mismo body; el tope por CUIL
     * de las altas con fotos (429 con un Retry-After de más de 60 s) y API_UNAVAILABLE no se
     * reintentan.
     */
    public function testPspCustomerCreateRetries(): void
    {
        $customers = $this->api->client()->psp->customers;
        $params = ['identity_verification' => Fixtures::VERIFICATION_ID];
        $photos = [
            'tax_id' => '27123456781',
            'name' => 'María Laura Ejemplo',
            'person_type' => 'F',
            ...Fixtures::PSP_PHOTO_URLS,
        ];
        $this->api->addError(503, 'BANK_UNAVAILABLE', headers: ['Retry-After' => '60']);
        $this->api->add(201, Fixtures::PSP_CUSTOMER_CREATED);
        $pspCustomer = $customers->create($params);
        self::assertSame(PspCustomer::STATUS_ACTIVE, $pspCustomer->status);
        self::assertSame([60.0], $this->sleeps);
        [$first, $second] = $this->api->requests;
        self::assertSame($first->header('idempotency-key'), $second->header('idempotency-key'));
        self::assertSame($first->body, $second->body);

        $this->api->addError(
            429,
            'RATE_LIMITED',
            'Hiciste demasiadas requests. Esperá unos segundos y probá de nuevo.',
            ['limit' => 'kyc_per_tax_id'],
            ['Retry-After' => '86400'],
        );
        $error = self::assertThrows(
            RateLimitException::class,
            static fn() => $customers->create($photos),
            errorCode: 'RATE_LIMITED',
        );
        self::assertSame(86400.0, $error->getRetryAfter());
        self::assertSame(['limit' => 'kyc_per_tax_id'], $error->getData());
        $this->api->addError(503, 'API_UNAVAILABLE');
        self::assertThrows(
            ApiException::class,
            static fn() => $customers->create($params),
            errorCode: 'API_UNAVAILABLE',
        );
        self::assertCount(4, $this->api->requests);
        self::assertSame([60.0], $this->sleeps);
    }

    public function testPspCustomerRetrieve(): void
    {
        $this->api->add(200, Fixtures::PSP_CUSTOMER_ACTIVE);
        $pspCustomer = $this->api->client()->psp->customers->retrieve(Fixtures::PSP_CUSTOMER_ID);
        self::assertSame(PspCustomer::class, $pspCustomer::class);
        self::assertSame(23649.5, $pspCustomer->balance);
        self::assertSame('MARIA LAURA EJEMPLO', $pspCustomer->cvu?->holder_name);
        self::assertSame(['plan' => 'pro'], $pspCustomer->metadata);
        $request = $this->api->last();
        self::assertSame(
            ['GET', '/v1/psp/customers/' . Fixtures::PSP_CUSTOMER_ID],
            [$request->method, $request->path],
        );
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertNull($request->header('idempotency-key'));
        self::assertNull($request->header('content-type'));
        self::assertNull($request->body);
        self::assertSame([], $request->query);
    }

    public function testPspCustomerRetrieveBalance(): void
    {
        $this->api->add(200, Fixtures::PSP_CUSTOMER_BALANCE);
        $customerBalance = $this->api->client()->psp->customers->retrieveBalance(
            Fixtures::PSP_CUSTOMER_ID,
        );
        self::assertSame(PspCustomerBalance::class, $customerBalance::class);
        self::assertSame(
            [Fixtures::PSP_CUSTOMER_ID, 23649.5, 23649.5, 'ARS'],
            [
                $customerBalance->customer,
                $customerBalance->available,
                $customerBalance->transferable,
                $customerBalance->currency,
            ],
        );
        $request = $this->api->last();
        self::assertSame(
            ['GET', '/v1/psp/customers/' . Fixtures::PSP_CUSTOMER_ID . '/balance'],
            [$request->method, $request->path],
        );
        self::assertNull($request->header('idempotency-key'));
        self::assertNull($request->body);
    }

    public function testPspCustomerList(): void
    {
        $this->api->add(200, Fixtures::PSP_CUSTOMER_LIST);
        $customers = $this->api->client()->psp->customers;
        // Los filtros en cualquier orden: la query sale en el de la API.
        $page = $customers->list([
            'cursor' => 'c1',
            'limit' => 50,
            'created_lt' => '2026-10-25T00:00:00-03:00',
            'created_gte' => new \DateTimeImmutable('2026-10-24 03:00', new \DateTimeZone('UTC')),
            'external_reference' => 'cliente 8812',
            'status' => PspCustomer::STATUS_ACTIVE,
        ]);
        self::assertSame(ListObject::class, $page::class);
        $classes = [];
        foreach ($page as $pspCustomer) {
            $classes[] = $pspCustomer::class;
        }
        self::assertSame([PspCustomer::class, PspCustomer::class], $classes);
        self::assertSame(
            [Fixtures::PSP_COMPANY_ID, Fixtures::PSP_CUSTOMER_ID],
            [$page->data[0]->id, $page->data[1]->id],
        );
        self::assertFalse($page->has_more);
        self::assertNull($page->next_cursor);
        $request = $this->api->last();
        self::assertSame(['GET', '/v1/psp/customers'], [$request->method, $request->path]);
        self::assertSame(
            'https://api.raya.cash/v1/psp/customers?status=active'
                . '&external_reference=cliente%208812&created_gte=2026-10-24T03%3A00%3A00%2B00%3A00'
                . '&created_lt=2026-10-25T00%3A00%3A00-03%3A00&limit=50&cursor=c1',
            $request->url,
        );
        self::assertNull($request->body);
        self::assertNull($request->header('idempotency-key'));
        // Sin filtros, la URL pelada.
        $this->api->add(200, Fixtures::PSP_CUSTOMER_LIST);
        $customers->list();
        self::assertSame('https://api.raya.cash/v1/psp/customers', $this->api->last()->url);
        self::assertCount(2, $this->api->requests);
    }

    public function testPspCustomerListRejectsWhatCannotWork(): void
    {
        $customers = $this->api->client()->psp->customers;
        // Sin filtro por CUIL o CUIT: sería un dato personal en la URL.
        self::assertThrows(
            \TypeError::class,
            static fn() => $customers->list(['tax_id' => '27123456781']),
            'psp->customers->list no acepta "tax_id": los parámetros son status, '
                . 'external_reference, created_gte, created_lt, limit y cursor.',
        );
        // direction es de las transferencias: acá no existe.
        self::assertThrows(
            \TypeError::class,
            static fn() => $customers->list(['direction' => 'inbound']),
            'psp->customers->list no acepta "direction"',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $customers->list(['limit' => 1.5]),
            'limit no acepta un float.',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $customers->list(['status' => true]),
            'status no puede ser un bool.',
        );
        // La Idempotency-Key solo va en los POST.
        $get = [
            static fn() => $customers->retrieve('pspc_x', ['idempotency_key' => 'k']),
            static fn() => $customers->retrieveBalance('pspc_x', ['idempotency_key' => 'k']),
            static fn() => $customers->list([], ['idempotency_key' => 'k']),
        ];
        foreach ($get as $call) {
            self::assertThrows(
                \ValueError::class,
                $call,
                'La Idempotency-Key solo va en los POST.',
            );
        }
        self::assertSame([], $this->api->requests);
    }

    /**
     * Las cuatro acciones: POST /v1/psp/customers/:id/<acción>, sin body y con su Idempotency-Key
     * (una nueva por llamada, si no pasás la tuya). recreate puede volver 202 pending.
     */
    public function testPspCustomerActions(): void
    {
        $customers = $this->api->client()->psp->customers;
        $base = '/v1/psp/customers/' . Fixtures::PSP_CUSTOMER_ID;
        $this->api->add(200, Fixtures::PSP_CUSTOMER_BLOCKED);
        $blocked = $customers->block(Fixtures::PSP_CUSTOMER_ID);
        self::assertSame(PspCustomer::class, $blocked::class);
        self::assertSame(
            [PspCustomer::STATUS_BLOCKED, PspCustomer::BLOCKED_BY_ACCOUNT],
            [$blocked->status, $blocked->blocked_by],
        );
        $this->api->add(200, Fixtures::PSP_CUSTOMER_ACTIVE);
        $unblocked = $customers->unblock(Fixtures::PSP_CUSTOMER_ID);
        self::assertSame(
            [PspCustomer::STATUS_ACTIVE, null],
            [$unblocked->status, $unblocked->blocked_by],
        );
        $this->api->add(200, Fixtures::PSP_CUSTOMER_CLOSED);
        $closed = $customers->close(Fixtures::PSP_CUSTOMER_ID);
        self::assertSame(
            [PspCustomer::STATUS_CLOSED, PspCustomer\Cvu::STATUS_CLOSING, 23649.5],
            [$closed->status, $closed->cvu?->status, $closed->balance],
        );
        $this->api->add(202, Fixtures::PSP_CUSTOMER_PENDING);
        $recreated = $customers->recreate(
            Fixtures::PSP_CUSTOMER_ID,
            ['idempotency_key' => 'recrear-cliente-8812'],
        );
        self::assertSame(PspCustomer::STATUS_PENDING, $recreated->status);
        self::assertSame(202, $recreated->getLastResponse()?->httpStatus);
        $paths = [];
        $keys = [];
        foreach ($this->api->requests as $request) {
            $paths[] = "{$request->method} {$request->path}";
            $keys[] = $request->header('idempotency-key') ?? '';
            self::assertNull($request->body);
            self::assertNull($request->header('content-type'));
            self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        }
        self::assertSame(
            [
                "POST {$base}/block",
                "POST {$base}/unblock",
                "POST {$base}/close",
                "POST {$base}/recreate",
            ],
            $paths,
        );
        $generated = array_slice($keys, 0, 3);
        foreach ($generated as $key) {
            self::assertMatchesRegularExpression(self::UUID_V4, $key);
        }
        self::assertCount(3, array_unique($generated));
        self::assertSame('recrear-cliente-8812', $keys[3]);
    }

    public function testPspCustomerIdsAreEncodedAndNeverEmpty(): void
    {
        $customers = $this->api->client()->psp->customers;
        $this->api->add(200, Fixtures::PSP_CUSTOMER_ACTIVE);
        $customers->retrieve('../balance');
        self::assertSame('/v1/psp/customers/..%2Fbalance', $this->api->last()->path);
        $calls = [
            static fn(string $id): mixed => $customers->retrieve($id),
            static fn(string $id): mixed => $customers->retrieveBalance($id),
            static fn(string $id): mixed => $customers->block($id),
            static fn(string $id): mixed => $customers->unblock($id),
            static fn(string $id): mixed => $customers->close($id),
            static fn(string $id): mixed => $customers->recreate($id),
            static fn(string $id): mixed => PspCustomer::constructFrom(
                ['object' => 'psp.customer', 'id' => $id],
            )->block(),
        ];
        $invalid = [
            ['   ', 'customerId no puede estar vacío.'],
            ['.', 'customerId no puede ser "." ni "..".'],
            ['..', 'customerId no puede ser "." ni "..".'],
        ];
        foreach ($calls as $call) {
            foreach ($invalid as [$id, $message]) {
                self::assertThrows(\ValueError::class, static fn() => $call($id), $message);
            }
        }
        foreach (array_slice($calls, 0, 6) as $call) {
            self::assertThrows(
                \ValueError::class,
                static fn() => $call(''),
                'customerId no puede estar vacío.',
            );
        }
        self::assertCount(1, $this->api->requests);
    }

    /** POST /v1/psp/transfers: customer, amount y destination, con la Idempotency-Key tuya. */
    public function testPspTransferCreate(): void
    {
        $this->api->add(201, Fixtures::PSP_TRANSFER_OUTBOUND_PENDING);
        $pspTransfer = $this->api->client()->psp->transfers->create(
            [
                'destination' => '0000123380736153041182',
                'amount' => new FakeDecimal('18350.50'),
                'customer' => Fixtures::PSP_CUSTOMER_ID,
            ],
            ['idempotency_key' => self::IDEMPOTENCY_KEY],
        );
        self::assertSame(PspTransfer::class, $pspTransfer::class);
        self::assertSame(
            [PspTransfer::STATUS_PENDING, PspTransfer::DIRECTION_OUTBOUND],
            [$pspTransfer->status, $pspTransfer->direction],
        );
        self::assertSame(
            [18350.5, 61.37, 18289.13],
            [$pspTransfer->amount, $pspTransfer->fee, $pspTransfer->net_amount],
        );
        self::assertSame(PspTransfer\Counterparty::class, $pspTransfer->counterparty::class);
        self::assertSame('Proveedora Ejemplo S. A.', $pspTransfer->counterparty->name);
        self::assertSame(Fixtures::PSP_ACCOUNT, $pspTransfer->account);
        self::assertNull($pspTransfer->reference);
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/psp/transfers'],
            [$request->method, $request->url],
        );
        self::assertSame(
            '{"customer":"' . Fixtures::PSP_CUSTOMER_ID . '","amount":18350.5,'
                . '"destination":"0000123380736153041182"}',
            $request->body,
        );
        self::assertSame('application/json', $request->header('content-type'));
        self::assertSame(self::IDEMPOTENCY_KEY, $request->header('idempotency-key'));
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertSame(self::IDEMPOTENCY_KEY, $pspTransfer->getLastResponse()?->idempotencyKey);
    }

    #[DataProvider('amountForms')]
    public function testPspTransferAmountForms(
        int|float|string|\Stringable $amount,
        string $expected,
    ): void {
        $this->api->add(201, Fixtures::PSP_TRANSFER_OUTBOUND_PENDING);
        $this->api->client()->psp->transfers->create(
            ['customer' => 'pspc_x', 'amount' => $amount, 'destination' => 'proveedor.ejemplo'],
            ['idempotency_key' => 'k'],
        );
        self::assertSame(
            '{"customer":"pspc_x","amount":' . $expected . ',"destination":"proveedor.ejemplo"}',
            $this->api->last()->body,
        );
    }

    /**
     * Como en transfers->create: nada sale sin la clave de idempotencia, ni sin un cliente y un
     * destino string.
     */
    public function testPspTransferCreateRejectsWhatCannotWork(): void
    {
        $transfers = $this->api->client()->psp->transfers;
        $params = ['customer' => 'pspc_x', 'amount' => 1, 'destination' => 'x'];
        // Sin opciones: PHP no deja llamar sin el segundo argumento.
        self::assertThrows(
            \ArgumentCountError::class,
            // @phpstan-ignore arguments.count (lo que haría alguien sin PHPStan)
            static fn() => $transfers->create($params),
        );
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $transfers->create($params, []),
        );
        self::assertSame(
            'psp->transfers->create necesita idempotency_key: generá un UUID v4 (por ejemplo, '
                . 'con RayaCash\Util\Uuid::v4()), guardalo con la operación antes de llamar y '
                . 'reusalo en cada reintento: $client->psp->transfers->create([...], '
                . "['idempotency_key' => \$clave]).",
            $error->getMessage(),
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $transfers->create($params, ['idempotency_key' => null]),
            'psp->transfers->create necesita idempotency_key',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $transfers->create($params, ['idempotency_key' => 'con espacios']),
            'idempotency_key tiene que tener de 1 a 255 caracteres ASCII visibles',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $transfers->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['customer' => 8812, 'amount' => 1, 'destination' => 'x'],
                ['idempotency_key' => 'k'],
            ),
            'customer tiene que ser un string: el id del cliente (pspc_…).',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $transfers->create(
                // @phpstan-ignore argument.type (a propósito: falta customer)
                ['amount' => 1, 'destination' => 'x'],
                ['idempotency_key' => 'k'],
            ),
            'customer tiene que ser un string',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $transfers->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['customer' => 'pspc_x', 'amount' => 1, 'destination' => 123],
                ['idempotency_key' => 'k'],
            ),
            'destination tiene que ser un string',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $transfers->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['customer' => 'pspc_x', 'amount' => true, 'destination' => 'x'],
                ['idempotency_key' => 'k'],
            ),
            'amount no puede ser un bool',
        );
        // El body son customer, amount y destination, nada más (el texto de la transferencia es
        // fijo), y la clave de idempotencia va en las opciones, nunca entre los parámetros.
        self::assertThrows(
            \TypeError::class,
            static fn() => $transfers->create(
                ['customer' => 'pspc_x', 'amount' => 1, 'destination' => 'x', 'description' => 'y'],
                ['idempotency_key' => 'k'],
            ),
            'psp->transfers->create no acepta "description": los parámetros son customer, amount '
                . 'y destination.',
        );
        foreach (['idempotency_key', 'idempotencyKey'] as $name) {
            self::assertThrows(
                \TypeError::class,
                static fn() => $transfers->create(
                    ['customer' => 'pspc_x', 'amount' => 1, 'destination' => 'x', $name => 'k'],
                    ['idempotency_key' => 'k'],
                ),
                "psp->transfers->create no acepta {$name} entre los parámetros: va en las "
                    . 'opciones',
            );
        }
        self::assertSame([], $this->api->requests);
    }

    public function testPspTransferRetrieve(): void
    {
        $this->api->add(200, Fixtures::PSP_TRANSFER_INBOUND);
        $transfers = $this->api->client()->psp->transfers;
        $pspTransfer = $transfers->retrieve(Fixtures::PSP_INBOUND_ID);
        self::assertSame(PspTransfer::class, $pspTransfer::class);
        self::assertSame(PspTransfer::DIRECTION_INBOUND, $pspTransfer->direction);
        self::assertSame(
            [42000, 133.9, 41866.1],
            [$pspTransfer->amount, $pspTransfer->fee, $pspTransfer->net_amount],
        );
        self::assertSame('H6T2Y9P4W1K7N3X8Q5R0ZB', $pspTransfer->reference);
        self::assertSame('Varios', $pspTransfer->description);
        self::assertNull($pspTransfer->counterparty->alias);
        $request = $this->api->last();
        self::assertSame(
            ['GET', '/v1/psp/transfers/' . Fixtures::PSP_INBOUND_ID],
            [$request->method, $request->path],
        );
        self::assertNull($request->header('idempotency-key'));
        self::assertNull($request->body);
        self::assertThrows(
            \ValueError::class,
            static fn() => $transfers->retrieve(''),
            'transferId no puede estar vacío.',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $transfers->retrieve('..'),
            'transferId no puede ser "." ni "..".',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $transfers->retrieve('pspt_x', ['idempotency_key' => 'k']),
            'La Idempotency-Key solo va en los POST.',
        );
        self::assertCount(1, $this->api->requests);
    }

    public function testPspTransferList(): void
    {
        $this->api->add(200, Fixtures::PSP_TRANSFER_LIST);
        $transfers = $this->api->client()->psp->transfers;
        // Los filtros en cualquier orden: la query sale en el de la API.
        $page = $transfers->list([
            'cursor' => 'c1',
            'limit' => 2,
            'created_lt' => '2026-10-25T00:00:00-03:00',
            'created_gte' => '2026-10-24T00:00:00-03:00',
            'status' => PspTransfer::STATUS_COMPLETED,
            'direction' => PspTransfer::DIRECTION_INBOUND,
            'customer' => Fixtures::PSP_CUSTOMER_ID,
        ]);
        self::assertSame(ListObject::class, $page::class);
        $classes = [];
        foreach ($page as $pspTransfer) {
            $classes[] = $pspTransfer::class;
        }
        self::assertSame([PspTransfer::class, PspTransfer::class], $classes);
        self::assertSame(
            [PspTransfer::DIRECTION_OUTBOUND, PspTransfer::DIRECTION_INBOUND],
            [$page->data[0]->direction, $page->data[1]->direction],
        );
        self::assertNull($page->next_cursor);
        $request = $this->api->last();
        self::assertSame(['GET', '/v1/psp/transfers'], [$request->method, $request->path]);
        self::assertSame(
            [
                'customer' => Fixtures::PSP_CUSTOMER_ID,
                'direction' => 'inbound',
                'status' => 'completed',
                'created_gte' => '2026-10-24T00:00:00-03:00',
                'created_lt' => '2026-10-25T00:00:00-03:00',
                'limit' => '2',
                'cursor' => 'c1',
            ],
            $request->query,
        );
        self::assertNull($request->body);
        // Sin filtros, sin query; y los filtros son los de la API.
        $this->api->add(200, Fixtures::PSP_TRANSFER_LIST);
        $transfers->list();
        self::assertSame('https://api.raya.cash/v1/psp/transfers', $this->api->last()->url);
        self::assertThrows(
            \TypeError::class,
            static fn() => $transfers->list(['cliente' => Fixtures::PSP_CUSTOMER_ID]),
            'psp->transfers->list no acepta "cliente": los parámetros son customer, direction, '
                . 'status, created_gte, created_lt, limit y cursor.',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $transfers->list([], ['idempotency_key' => 'k']),
            'La Idempotency-Key solo va en los POST.',
        );
        self::assertCount(2, $this->api->requests);
    }

    public function testPspBalanceRetrieve(): void
    {
        $this->api->add(200, Fixtures::PSP_BALANCE);
        $balance = $this->api->client()->psp->balance;
        $pspBalance = $balance->retrieve();
        self::assertSame(PspBalance::class, $pspBalance::class);
        self::assertSame(
            [640200.5, 512875.25, 'ARS'],
            [$pspBalance->available, $pspBalance->customers_balance, $pspBalance->currency],
        );
        $request = $this->api->last();
        self::assertSame(
            ['GET', 'https://api.raya.cash/v1/psp/balance'],
            [$request->method, $request->url],
        );
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertNull($request->header('idempotency-key'));
        self::assertNull($request->body);
        // No tiene filtros: lo único que recibe son las opciones.
        self::assertThrows(
            \TypeError::class,
            static fn() => $balance->retrieve(['limit' => 1]),
            'options no acepta "limit"',
        );
        self::assertCount(1, $this->api->requests);
    }

    /** Raya PSP todavía no está disponible en el sandbox: con una clave de prueba, 403. */
    public function testPspSandboxNotSupported(): void
    {
        $message = 'Este endpoint todavía no está disponible en un sandbox.';
        $this->api->addError(403, 'SANDBOX_NOT_SUPPORTED', $message);
        $psp = $this->api->client(Fixtures::SANDBOX_KEY)->psp;
        self::assertThrows(
            PermissionDeniedException::class,
            static fn() => $psp->customers->list(),
            $message,
            'SANDBOX_NOT_SUPPORTED',
        );
        self::assertSame(
            'Bearer ' . Fixtures::SANDBOX_KEY,
            $this->api->last()->header('authorization'),
        );
        self::assertCount(1, $this->api->requests);
    }

    // --- Facturador: facturas electrónicas de ARCA, con la clave secreta ----------------------

    /**
     * POST /v1/invoices: el body en el orden de la API (facturador/api_params.py: dni, amount y
     * metadata), no en el de tu array, con la Idempotency-Key obligatoria. Vuelve 202 con la
     * factura pending, todavía sin número ni CAE.
     */
    public function testInvoiceCreate(): void
    {
        $this->api->add(202, Fixtures::INVOICE_PENDING);
        $invoice = $this->api->client()->invoices->create(
            [
                'metadata' => ['pedido' => '1042'],
                'amount' => 15000,
                'dni' => Fixtures::INVOICE_DNI,
            ],
            ['idempotency_key' => self::IDEMPOTENCY_KEY],
        );
        self::assertSame(Invoice::class, $invoice::class);
        self::assertSame(
            [Invoice::STATUS_PENDING, Invoice::TYPE_B, null, null],
            [$invoice->status, $invoice->type, $invoice->number, $invoice->cae],
        );
        self::assertSame(
            [15000, 12396.69, 2603.31],
            [$invoice->amount, $invoice->net_amount, $invoice->vat_amount],
        );
        self::assertSame(
            [5, Invoice::CONCEPT_PRODUCTS, null],
            [$invoice->point_of_sale, $invoice->concept, $invoice->issued_on],
        );
        $response = $invoice->getLastResponse();
        self::assertNotNull($response);
        self::assertSame(
            [202, self::IDEMPOTENCY_KEY],
            [$response->httpStatus, $response->idempotencyKey],
        );
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/invoices'],
            [$request->method, $request->url],
        );
        self::assertSame(
            '{"dni":"12345678","amount":15000,"metadata":{"pedido":"1042"}}',
            $request->body,
        );
        self::assertSame('application/json', $request->header('content-type'));
        self::assertSame(self::IDEMPOTENCY_KEY, $request->header('idempotency-key'));
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
    }

    #[DataProvider('amountForms')]
    public function testInvoiceAmountForms(
        int|float|string|\Stringable $amount,
        string $expected,
    ): void {
        $this->api->add(202, Fixtures::INVOICE_PENDING);
        $this->api->client()->invoices->create(
            ['dni' => Fixtures::INVOICE_DNI, 'amount' => $amount],
            ['idempotency_key' => 'k'],
        );
        self::assertSame(
            '{"dni":"12345678","amount":' . $expected . '}',
            $this->api->last()->body,
        );
    }

    public function testInvoiceCreateSendsOnlyWhatYouPass(): void
    {
        $invoices = $this->api->client()->invoices;
        $this->api->add(202, Fixtures::INVOICE_PENDING);
        $invoices->create(
            ['dni' => Fixtures::INVOICE_DNI, 'amount' => '15000.50', 'metadata' => null],
            ['idempotency_key' => 'venta-1042'],
        );
        self::assertSame('{"dni":"12345678","amount":15000.5}', $this->api->last()->body);
        self::assertSame('venta-1042', $this->api->last()->header('idempotency-key'));
        // La metadata viaja siempre como objeto JSON: [] va como {}, y un stdClass también vale.
        $this->api->add(202, Fixtures::INVOICE_PENDING);
        $this->api->add(202, Fixtures::INVOICE_PENDING);
        $invoices->create(
            ['dni' => Fixtures::INVOICE_DNI, 'amount' => 1, 'metadata' => []],
            ['idempotency_key' => 'k1'],
        );
        self::assertSame('{"dni":"12345678","amount":1,"metadata":{}}', $this->api->last()->body);
        $metadata = (object) ['pedido' => '1'];
        $invoices->create(
            ['dni' => Fixtures::INVOICE_DNI, 'amount' => 1, 'metadata' => $metadata],
            ['idempotency_key' => 'k2'],
        );
        self::assertSame(
            '{"dni":"12345678","amount":1,"metadata":{"pedido":"1"}}',
            $this->api->last()->body,
        );
        self::assertCount(3, $this->api->requests);
    }

    /**
     * Como en transfers->create: nada sale sin la clave de idempotencia (una venta, una factura),
     * con un parámetro que no es de la API, con la clave entre los parámetros, con una metadata
     * que no es un objeto o con un monto que no es un número.
     */
    public function testInvoiceCreateRejectsWhatCannotWork(): void
    {
        $invoices = $this->api->client()->invoices;
        $params = ['dni' => Fixtures::INVOICE_DNI, 'amount' => 15000];
        $key = ['idempotency_key' => 'k'];
        // Sin opciones: PHP no deja llamar sin el segundo argumento.
        self::assertThrows(
            \ArgumentCountError::class,
            // @phpstan-ignore arguments.count (lo que haría alguien sin PHPStan)
            static fn() => $invoices->create($params),
        );
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $invoices->create($params, []),
        );
        self::assertSame(
            'invoices->create necesita idempotency_key: generá un UUID v4 (por ejemplo, con '
                . 'RayaCash\Util\Uuid::v4()), guardalo con la venta antes de llamar y reusalo en '
                . "cada reintento: \$client->invoices->create([...], ['idempotency_key' => "
                . '$clave]).',
            $error->getMessage(),
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $invoices->create($params, ['idempotency_key' => null]),
            'invoices->create necesita idempotency_key',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $invoices->create($params, ['idempotency_key' => 'con espacios']),
            'idempotency_key tiene que tener de 1 a 255 caracteres ASCII visibles',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $invoices->create($params, ['idempotencyKey' => 'k']),
            'options no acepta "idempotencyKey" (¿quisiste decir idempotency_key?)',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $invoices->create([Fixtures::INVOICE_DNI, 15000], $key),
            "invoices->create recibe un array con los nombres de los parámetros, como ['dni' => "
                . "'12345678', 'amount' => 15000], no una lista.",
        );
        // El body es dni, amount y metadata, nada más: el tipo de factura, el punto de venta y el
        // concepto salen de la configuración de tu Facturador.
        self::assertThrows(
            \TypeError::class,
            static fn() => $invoices->create([...$params, 'point_of_sale' => 5], $key),
            'invoices->create no acepta "point_of_sale": los parámetros son dni, amount y '
                . 'metadata.',
        );
        foreach (['idempotency_key', 'idempotencyKey'] as $name) {
            self::assertThrows(
                \TypeError::class,
                static fn() => $invoices->create([...$params, $name => 'k'], $key),
                "invoices->create no acepta {$name} entre los parámetros: va en las opciones",
            );
        }
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $invoices->create([...$params, 'metadata' => ['1042']], $key),
            'metadata tiene que ser un array de string a string',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $invoices->create([...$params, 'metadata' => 'pedido=1042'], $key),
            'metadata tiene que ser un array de string a string',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $invoices->create(['dni' => '12345678', 'amount' => true], $key),
            'amount no puede ser un bool',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (a propósito: falta amount)
            static fn() => $invoices->create(['dni' => '12345678'], $key),
            'amount tiene que ser un número en pesos',
        );
        // Un DNI que no es texto (un número, como lo devuelve una columna INT) o que falta: con
        // el mismo texto que la API, como en Node.
        $dni = 'dni tiene que ser un DNI de 6 a 8 dígitos, como texto (por ejemplo, "12345678").';
        foreach ([12345678, 12345678.0, null] as $value) {
            $error = self::assertThrows(
                \TypeError::class,
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                static fn() => $invoices->create(['dni' => $value, 'amount' => 15000], $key),
            );
            self::assertSame($dni, $error->getMessage());
        }
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (a propósito: falta dni)
            static fn() => $invoices->create(['amount' => 15000], $key),
        );
        self::assertSame($dni, $error->getMessage());
        self::assertSame([], $this->api->requests);
    }

    /**
     * Los dígitos del DNI los valida la API, como en Node y en Python: el string viaja como vino
     * (con puntos, la API los saca) y uno que no es un DNI vuelve PARAMETER_INVALID, con dni en
     * getParam() y el mismo texto que el chequeo local.
     */
    public function testInvoiceCreateLeavesTheDniDigitsToTheApi(): void
    {
        $invoices = $this->api->client()->invoices;
        $key = ['idempotency_key' => 'k'];
        $this->api->add(202, Fixtures::INVOICE_PENDING);
        $invoice = $invoices->create(['dni' => '12.345.678', 'amount' => 15000], $key);
        self::assertSame('{"dni":"12.345.678","amount":15000}', $this->api->last()->body);
        self::assertSame(Fixtures::INVOICE_DNI, $invoice->dni);

        $message = 'dni tiene que ser un DNI de 6 a 8 dígitos, como texto (por ejemplo, '
            . '"12345678").';
        $this->api->addError(400, 'PARAMETER_INVALID', $message, ['field' => 'dni']);
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $invoices->create(['dni' => '1234', 'amount' => 15000], $key),
            $message,
            'PARAMETER_INVALID',
        );
        self::assertSame('dni', $error->getParam());
        self::assertSame('{"dni":"1234","amount":15000}', $this->api->last()->body);
        self::assertCount(2, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testInvoiceRetrieve(): void
    {
        $this->api->add(200, Fixtures::INVOICE_ISSUED);
        $invoices = $this->api->client()->invoices;
        $invoice = $invoices->retrieve(Fixtures::INVOICE_ID);
        self::assertSame(Invoice::class, $invoice::class);
        self::assertSame(
            [Invoice::STATUS_ISSUED, 5, 128, Fixtures::INVOICE_CAE],
            [$invoice->status, $invoice->point_of_sale, $invoice->number, $invoice->cae],
        );
        self::assertSame(
            ['2026-11-28', '2026-11-18', '2026-11-18T15:12:41Z'],
            [$invoice->cae_expires_on, $invoice->issued_on, $invoice->issued_at],
        );
        self::assertNull($invoice->failure_reason);
        self::assertSame([], $invoice->arca_messages);
        self::assertSame(['pedido' => '1042'], $invoice->metadata);
        $request = $this->api->last();
        self::assertSame(
            ['GET', '/v1/invoices/' . Fixtures::INVOICE_ID],
            [$request->method, $request->path],
        );
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertNull($request->header('idempotency-key'));
        self::assertNull($request->body);

        // Una rechazada: el motivo y lo que dijo ARCA, cada uno con su clase.
        $this->api->add(200, Fixtures::INVOICE_REJECTED);
        $rejected = $invoices->retrieve(Fixtures::INVOICE_REJECTED_ID);
        self::assertSame(Invoice::STATUS_REJECTED, $rejected->status);
        self::assertSame(Invoice\FailureReason::class, get_debug_type($rejected->failure_reason));
        self::assertSame(Invoice::FAILURE_CODE_ARCA_REJECTED, $rejected->failure_reason?->code);
        self::assertCount(1, $rejected->arca_messages);
        self::assertSame(Invoice\ArcaMessage::class, $rejected->arca_messages[0]::class);
        self::assertSame(
            [Invoice\ArcaMessage::TYPE_OBSERVATION, 10015],
            [$rejected->arca_messages[0]->type, $rejected->arca_messages[0]->code],
        );
        self::assertNull($rejected->number);
        $path = $this->api->last()->path;
        self::assertSame('/v1/invoices/' . Fixtures::INVOICE_REJECTED_ID, $path);
        self::assertCount(2, $this->api->requests);
    }

    /** Los ids, como en el resto: nunca vacíos ni "." o "..", y codificados en la ruta. */
    public function testInvoiceIdsAreEncodedAndNeverEmpty(): void
    {
        $invoices = $this->api->client()->invoices;
        $this->api->addError(404, 'INVOICE_NOT_FOUND', 'No encontramos esa factura.');
        self::assertThrows(
            NotFoundException::class,
            static fn() => $invoices->retrieve('../balance'),
            'No encontramos esa factura.',
            'INVOICE_NOT_FOUND',
        );
        self::assertSame('/v1/invoices/..%2Fbalance', $this->api->last()->path);
        self::assertThrows(
            \ValueError::class,
            static fn() => $invoices->retrieve(''),
            'invoiceId no puede estar vacío.',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $invoices->retrieve('..'),
            'invoiceId no puede ser "." ni "..".',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $invoices->retrieve('inv_x', ['idempotency_key' => 'k']),
            'La Idempotency-Key solo va en los POST.',
        );
        self::assertCount(1, $this->api->requests);
    }

    public function testInvoiceList(): void
    {
        $this->api->add(200, Fixtures::INVOICE_LIST);
        $invoices = $this->api->client()->invoices;
        // Los filtros en cualquier orden: la query sale en el de la API.
        $page = $invoices->list([
            'cursor' => 'c1',
            'limit' => 2,
            'created_lt' => '2026-11-19T00:00:00-03:00',
            'created_gte' => new \DateTimeImmutable('2026-11-18 03:00', new \DateTimeZone('UTC')),
            'status' => Invoice::STATUS_REJECTED,
        ]);
        self::assertSame(ListObject::class, $page::class);
        $classes = [];
        foreach ($page as $invoice) {
            $classes[] = $invoice::class;
        }
        self::assertSame([Invoice::class, Invoice::class], $classes);
        self::assertSame(
            [Invoice::STATUS_REJECTED, Invoice::STATUS_ISSUED],
            [$page->data[0]->status, $page->data[1]->status],
        );
        self::assertNull($page->next_cursor);
        $request = $this->api->last();
        self::assertSame(['GET', '/v1/invoices'], [$request->method, $request->path]);
        self::assertSame(
            [
                'status' => 'rejected',
                'created_gte' => '2026-11-18T03:00:00+00:00',
                'created_lt' => '2026-11-19T00:00:00-03:00',
                'limit' => '2',
                'cursor' => 'c1',
            ],
            $request->query,
        );
        self::assertNull($request->body);
        // Sin filtros, sin query; y los filtros son los de la API: no se filtra por DNI.
        $this->api->add(200, Fixtures::INVOICE_LIST);
        $invoices->list();
        self::assertSame('https://api.raya.cash/v1/invoices', $this->api->last()->url);
        self::assertThrows(
            \TypeError::class,
            static fn() => $invoices->list(['dni' => Fixtures::INVOICE_DNI]),
            'invoices->list no acepta "dni": los parámetros son status, created_gte, created_lt, '
                . 'limit y cursor.',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $invoices->list([], ['idempotency_key' => 'k']),
            'La Idempotency-Key solo va en los POST.',
        );
        self::assertCount(2, $this->api->requests);
    }

    /**
     * @return iterable<string, array{
     *     \Closure(RayaClient): mixed,
     *     int,
     *     string,
     *     array<string, string>|null,
     *     class-string<RayaException>,
     * }>
     */
    public static function invoiceErrors(): iterable
    {
        $create = static fn(RayaClient $client): mixed => $client->invoices->create(
            ['dni' => Fixtures::INVOICE_DNI, 'amount' => 15000],
            ['idempotency_key' => 'k'],
        );
        // El Facturador sin configurar, verificando la conexión con ARCA, con algo para
        // resolver, con el certificado vencido o desactivado: el motivo en data.reason.
        $reasons = [
            'not_configured',
            'checking',
            'action_required',
            'certificate_expired',
            'disabled',
        ];
        foreach ($reasons as $reason) {
            yield "FACTURADOR_NOT_READY: {$reason}" => [
                $create,
                403,
                'FACTURADOR_NOT_READY',
                ['reason' => $reason],
                PermissionDeniedException::class,
            ];
        }
        yield 'INVOICE_NOT_FOUND' => [
            static fn(RayaClient $client): mixed => $client->invoices->retrieve('inv_x'),
            404,
            'INVOICE_NOT_FOUND',
            null,
            NotFoundException::class,
        ];
        // La misma clave con otro dni o monto: una clave por venta.
        yield 'IDEMPOTENCY_KEY_REUSED' => [
            $create,
            409,
            'IDEMPOTENCY_KEY_REUSED',
            null,
            IdempotencyException::class,
        ];
        yield 'PARAMETER_INVALID: amount' => [
            $create,
            400,
            'PARAMETER_INVALID',
            ['field' => 'amount'],
            InvalidRequestException::class,
        ];
    }

    /**
     * @param \Closure(RayaClient): mixed $call
     * @param array<string, string>|null $data
     * @param class-string<RayaException> $class
     */
    #[DataProvider('invoiceErrors')]
    public function testInvoiceErrors(
        \Closure $call,
        int $status,
        string $code,
        ?array $data,
        string $class,
    ): void {
        $this->api->addError($status, $code, 'Mensaje de prueba.', $data);
        $client = $this->api->client();
        $error = self::assertThrows($class, static fn() => $call($client), errorCode: $code);
        self::assertSame($class, $error::class);
        self::assertSame($status, $error->getHttpStatus());
        self::assertSame('Mensaje de prueba.', $error->getMessage());
        self::assertSame($data, $error->getData());
        self::assertCount(1, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * Un 503 se reintenta con la misma Idempotency-Key y el mismo body (nunca dos facturas por
     * una venta), y la clave queda en el error si se agotan los intentos. El tope de facturas
     * abiertas de tu cuenta (429 con Retry-After: 300) y API_UNAVAILABLE no se reintentan.
     */
    public function testInvoiceCreateRetriesWithTheSameKey(): void
    {
        $invoices = $this->api->client()->invoices;
        $params = ['dni' => Fixtures::INVOICE_DNI, 'amount' => 15000];
        $this->api->addError(503, 'TEMPORARILY_UNAVAILABLE', headers: ['Retry-After' => '5']);
        $this->api->add(202, Fixtures::INVOICE_PENDING);
        $invoice = $invoices->create($params, ['idempotency_key' => 'venta-1042']);
        self::assertSame(Invoice::STATUS_PENDING, $invoice->status);
        self::assertSame([5.0], $this->sleeps);
        [$first, $second] = $this->api->requests;
        self::assertSame('venta-1042', $first->header('idempotency-key'));
        self::assertSame('venta-1042', $second->header('idempotency-key'));
        self::assertSame($first->body, $second->body);

        $this->api->addError(
            429,
            'RATE_LIMITED',
            'Hiciste demasiadas requests. Esperá unos segundos y probá de nuevo.',
            null,
            ['Retry-After' => '300'],
        );
        $error = self::assertThrows(
            RateLimitException::class,
            static fn() => $invoices->create($params, ['idempotency_key' => 'venta-1043']),
            errorCode: 'RATE_LIMITED',
        );
        self::assertSame(300.0, $error->getRetryAfter());
        self::assertSame('venta-1043', $error->getIdempotencyKey());
        $this->api->addError(503, 'API_UNAVAILABLE');
        self::assertThrows(
            ApiException::class,
            static fn() => $invoices->create($params, ['idempotency_key' => 'venta-1044']),
            errorCode: 'API_UNAVAILABLE',
        );
        self::assertCount(4, $this->api->requests);
        self::assertSame([5.0], $this->sleeps);
    }

    /**
     * El Facturador emite facturas reales, ante ARCA: con una clave de prueba responde 403
     * SANDBOX_NOT_SUPPORTED.
     */
    public function testInvoiceSandboxNotSupported(): void
    {
        $message = 'Este endpoint todavía no está disponible en un sandbox.';
        $this->api->addError(403, 'SANDBOX_NOT_SUPPORTED', $message);
        $this->api->addError(403, 'SANDBOX_NOT_SUPPORTED', $message);
        $invoices = $this->api->client(Fixtures::SANDBOX_KEY)->invoices;
        self::assertThrows(
            PermissionDeniedException::class,
            static fn() => $invoices->create(
                ['dni' => Fixtures::INVOICE_DNI, 'amount' => 15000],
                ['idempotency_key' => 'k'],
            ),
            $message,
            'SANDBOX_NOT_SUPPORTED',
        );
        self::assertThrows(
            PermissionDeniedException::class,
            static fn() => $invoices->list(),
            $message,
            'SANDBOX_NOT_SUPPORTED',
        );
        self::assertSame(
            'Bearer ' . Fixtures::SANDBOX_KEY,
            $this->api->last()->header('authorization'),
        );
        self::assertCount(2, $this->api->requests);
    }

    // --- Merchants: cobrar en nombre de tus clientes, con la clave secreta ---------------------

    /**
     * POST /v1/payments/merchants: el body en el orden de la API (publicapi/merchant_params.py:
     * name, descriptor y tax_id), no en el de tu array, con una Idempotency-Key por llamada.
     * Vuelve 201 con el merchant active y el descriptor como lo registró el banco.
     */
    public function testMerchantCreate(): void
    {
        $this->api->add(201, Fixtures::MERCHANT_ACTIVE);
        $merchant = $this->api->client()->payments->merchants->create([
            'tax_id' => Fixtures::MERCHANT_TAX_ID,
            'descriptor' => 'Panadería Ejemplo',
            'name' => 'Panadería Ejemplo',
        ]);
        self::assertSame(Merchant::class, $merchant::class);
        self::assertSame(
            [Fixtures::MERCHANT_ID, 'Panadería Ejemplo', 'PANADERIA EJEMPLO'],
            [$merchant->id, $merchant->name, $merchant->descriptor],
        );
        self::assertSame(
            [Fixtures::MERCHANT_TAX_ID, Merchant::STATUS_ACTIVE, null],
            [$merchant->tax_id, $merchant->status, $merchant->deactivated_by],
        );
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/payments/merchants'],
            [$request->method, $request->url],
        );
        // El JSON en ASCII, como json.dumps: la í viaja escapada, como la escribe json_encode().
        $name = json_encode('Panadería Ejemplo', JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('í', $name);
        self::assertSame(
            '{"name":' . $name . ',"descriptor":' . $name . ',"tax_id":"30715986423"}',
            $request->body,
        );
        self::assertSame(
            [
                'name' => 'Panadería Ejemplo',
                'descriptor' => 'Panadería Ejemplo',
                'tax_id' => Fixtures::MERCHANT_TAX_ID,
            ],
            $this->api->lastJson(),
        );
        self::assertSame('application/json', $request->header('content-type'));
        // Con tu clave secreta, y sin clave propia, un UUID v4 para esta llamada.
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        $key = $request->header('idempotency-key') ?? '';
        self::assertMatchesRegularExpression(self::UUID_V4, $key);
        $response = $merchant->getLastResponse();
        self::assertNotNull($response);
        self::assertSame([$key, 201], [$response->idempotencyKey, $response->httpStatus]);

        // Con tu clave: la misma en el header y en la respuesta.
        $this->api->add(201, Fixtures::MERCHANT_ACTIVE);
        $merchant = $this->api->client()->payments->merchants->create(
            ['name' => 'Panadería Ejemplo', 'descriptor' => 'PANADERIA EJEMPLO', 'tax_id' => '1'],
            ['idempotency_key' => 'alta-merchant-1042'],
        );
        self::assertSame('alta-merchant-1042', $this->api->last()->header('idempotency-key'));
        self::assertSame('alta-merchant-1042', $merchant->getLastResponse()?->idempotencyKey);
        self::assertCount(2, $this->api->requests);
    }

    /**
     * Lo que nunca puede andar falla antes de mandar nada: un parámetro que no es de la API, la
     * clave entre los parámetros y un name, un descriptor o un tax_id que no son strings (también
     * si faltan), con el mismo texto que en Node.
     */
    public function testMerchantCreateRejectsWhatCannotWork(): void
    {
        $merchants = $this->api->client()->payments->merchants;
        $valid = [
            'name' => 'Panadería Ejemplo',
            'descriptor' => 'PANADERIA EJEMPLO',
            'tax_id' => Fixtures::MERCHANT_TAX_ID,
        ];
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $merchants->create(['Panadería Ejemplo', 'PANADERIA EJEMPLO']),
            'payments->merchants->create recibe un array con los nombres de los parámetros, como '
                . "['name' => 'Panadería Ejemplo', 'descriptor' => 'PANADERIA EJEMPLO', 'tax_id' "
                . "=> '30715986423'], no una lista.",
        );
        // El body es name, descriptor y tax_id, nada más: el status sale de la API.
        self::assertThrows(
            \TypeError::class,
            static fn() => $merchants->create([...$valid, 'status' => 'active']),
            'payments->merchants->create no acepta "status": los parámetros son name, descriptor '
                . 'y tax_id.',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $merchants->create(
                // @phpstan-ignore argument.type (a propósito: tax_id en camelCase)
                ['name' => 'x', 'descriptor' => 'X', 'taxId' => Fixtures::MERCHANT_TAX_ID],
            ),
            'no acepta "taxId" (¿quisiste decir tax_id?)',
        );
        foreach (['idempotency_key', 'idempotencyKey'] as $name) {
            self::assertThrows(
                \TypeError::class,
                static fn() => $merchants->create([...$valid, $name => 'k']),
                "payments->merchants->create no acepta {$name} entre los parámetros: va en las "
                    . 'opciones',
            );
        }
        // Un CUIT como número (el de una columna INT) o que falta: el texto dice qué va.
        $taxId = 'tax_id tiene que ser un string con el CUIT o CUIL del merchant, 11 dígitos sin '
            . 'guiones (como "30715986423"), no ';
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $merchants->create([...$valid, 'tax_id' => 30715986423]),
        );
        self::assertSame("{$taxId}int.", $error->getMessage());
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (a propósito: falta tax_id)
            static fn() => $merchants->create(['name' => 'x', 'descriptor' => 'X']),
        );
        self::assertSame("{$taxId}null.", $error->getMessage());
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $merchants->create([...$valid, 'name' => ['Panadería', 'Ejemplo']]),
        );
        self::assertSame(
            'name tiene que ser un string con el nombre del merchant, no array.',
            $error->getMessage(),
        );
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (a propósito: sin parámetros)
            static fn() => $merchants->create([]),
        );
        self::assertSame(
            'name tiene que ser un string con el nombre del merchant, no null.',
            $error->getMessage(),
        );
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $merchants->create([...$valid, 'descriptor' => null]),
        );
        self::assertSame(
            'descriptor tiene que ser un string con el descriptor del merchant (el nombre que ve '
                . 'quien paga), no null.',
            $error->getMessage(),
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $merchants->create($valid, ['idempotencyKey' => 'k']),
            'options no acepta "idempotencyKey" (¿quisiste decir idempotency_key?)',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $merchants->create($valid, ['idempotency_key' => 'con espacios']),
            'idempotency_key tiene que tener de 1 a 255 caracteres ASCII visibles',
        );
        self::assertSame([], $this->api->requests);
    }

    /**
     * Los largos, los caracteres del descriptor, los nombres reservados y el CUIT o CUIL los
     * valida la API, no el SDK: llegan tal como vinieron y vuelven con el campo en getParam().
     */
    public function testMerchantCreateLeavesTheRulesToTheApi(): void
    {
        $merchants = $this->api->client()->payments->merchants;
        $cases = [
            [
                ['name' => '   ', 'descriptor' => 'PANADERIA EJEMPLO', 'tax_id' => '30715986423'],
                'name',
                'name tiene que tener de 2 a 120 caracteres, en una sola línea.',
            ],
            [
                ['name' => 'Ejemplo', 'descriptor' => 'LOCAL 123456', 'tax_id' => '30715986423'],
                'descriptor',
                'descriptor tiene que tener de 3 a 40 caracteres (letras, números, espacios y . & '
                    . '-), al menos una letra y ningún número de 6 cifras o más.',
            ],
            [
                ['name' => 'Ejemplo', 'descriptor' => 'BANCO NACION', 'tax_id' => '30715986423'],
                'descriptor',
                'descriptor no puede incluir «BANCO NACION»: es un nombre reservado.',
            ],
            [
                ['name' => 'Ejemplo', 'descriptor' => 'EJEMPLO', 'tax_id' => '30-71598642-3'],
                'tax_id',
                'tax_id tiene que ser un CUIL o CUIT válido: 11 dígitos, sin guiones.',
            ],
        ];
        foreach ($cases as [$params, $field, $message]) {
            $this->api->addError(400, 'PARAMETER_INVALID', $message, ['field' => $field]);
            $error = self::assertThrows(
                InvalidRequestException::class,
                static fn() => $merchants->create($params),
                $message,
                'PARAMETER_INVALID',
            );
            self::assertSame($field, $error->getParam());
            self::assertSame($params, $this->api->lastJson());
        }
        self::assertCount(4, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * Un 503 que se puede reintentar (TEMPORARILY_UNAVAILABLE, con Retry-After: 5) sale otra vez
     * con la misma Idempotency-Key y el mismo body. BANK_UNAVAILABLE llega con Retry-After: 120
     * (más de los 60 s que espera el SDK): una sola request, con la clave en el error, porque
     * reintentar sería otro intento con el banco. El tope diario de altas (429 con data.limit en
     * daily) con un Retry-After de más de 60 s y API_UNAVAILABLE tampoco se reintentan (con 60 s
     * o menos, el tope diario se reintenta como cualquier 429: ver el test de abajo).
     */
    public function testMerchantCreateRetries(): void
    {
        $merchants = $this->api->client()->payments->merchants;
        $params = [
            'name' => 'Panadería Ejemplo',
            'descriptor' => 'PANADERIA EJEMPLO',
            'tax_id' => Fixtures::MERCHANT_TAX_ID,
        ];
        $this->api->addError(503, 'TEMPORARILY_UNAVAILABLE', headers: ['Retry-After' => '5']);
        $this->api->add(201, Fixtures::MERCHANT_ACTIVE);
        $merchant = $merchants->create($params);
        self::assertSame(Merchant::STATUS_ACTIVE, $merchant->status);
        self::assertSame([5.0], $this->sleeps);
        [$first, $second] = $this->api->requests;
        self::assertSame($first->header('idempotency-key'), $second->header('idempotency-key'));
        self::assertSame($first->body, $second->body);

        $this->api->addError(
            503,
            'BANK_UNAVAILABLE',
            'No pudimos verificar el descriptor con el banco. Probá más tarde.',
            null,
            ['Retry-After' => '120'],
        );
        $error = self::assertThrows(
            ApiException::class,
            static fn() => $merchants->create($params, ['idempotency_key' => 'alta-1']),
            errorCode: 'BANK_UNAVAILABLE',
        );
        self::assertSame(ApiException::class, $error::class);
        self::assertSame([503, 120.0], [$error->getHttpStatus(), $error->getRetryAfter()]);
        self::assertSame('alta-1', $error->getIdempotencyKey());
        self::assertCount(3, $this->api->requests);

        $this->api->addError(
            429,
            'RATE_LIMITED',
            'Hiciste demasiadas requests. Esperá unos segundos y probá de nuevo.',
            ['limit' => 'daily'],
            ['Retry-After' => '41234'],
        );
        $error = self::assertThrows(
            RateLimitException::class,
            static fn() => $merchants->create($params),
            errorCode: 'RATE_LIMITED',
        );
        self::assertSame(41234.0, $error->getRetryAfter());
        self::assertSame(['limit' => 'daily'], $error->getData());
        $this->api->addError(503, 'API_UNAVAILABLE');
        self::assertThrows(
            ApiException::class,
            static fn() => $merchants->create($params),
            errorCode: 'API_UNAVAILABLE',
        );
        self::assertCount(5, $this->api->requests);
        self::assertSame([5.0], $this->sleeps);
    }

    /**
     * El tope diario de altas con un Retry-After de 60 s o menos (la ventana se libera enseguida)
     * se reintenta solo, como cualquier 429: el SDK espera lo que pide Retry-After y vuelve a
     * mandar el alta con la misma Idempotency-Key y el mismo body (el 429 no creó nada).
     */
    public function testMerchantCreateRetriesTheDailyLimitWithAShortRetryAfter(): void
    {
        $this->api->addError(
            429,
            'RATE_LIMITED',
            'Hiciste demasiadas requests. Esperá unos segundos y probá de nuevo.',
            ['limit' => 'daily'],
            ['Retry-After' => '1'],
        );
        $this->api->add(201, Fixtures::MERCHANT_ACTIVE);
        $merchant = $this->api->client()->payments->merchants->create([
            'name' => 'Panadería Ejemplo',
            'descriptor' => 'PANADERIA EJEMPLO',
            'tax_id' => Fixtures::MERCHANT_TAX_ID,
        ]);
        self::assertSame(Merchant::class, $merchant::class);
        self::assertSame(Fixtures::MERCHANT_ID, $merchant->id);
        self::assertSame([1.0], $this->sleeps);
        self::assertCount(2, $this->api->requests);
        [$first, $second] = $this->api->requests;
        $key = (string) $first->header('idempotency-key');
        self::assertMatchesRegularExpression(self::UUID_V4, $key);
        self::assertSame($key, $second->header('idempotency-key'));
        self::assertSame($first->body, $second->body);
        self::assertSame($key, $merchant->getLastResponse()?->idempotencyKey);
    }

    public function testMerchantRetrieve(): void
    {
        $this->api->add(200, Fixtures::MERCHANT_INACTIVE);
        $merchant = $this->api->client()->payments->merchants->retrieve(Fixtures::MERCHANT_ID);
        self::assertSame(Merchant::class, $merchant::class);
        self::assertSame(
            [Merchant::STATUS_INACTIVE, Merchant::DEACTIVATED_BY_ACCOUNT],
            [$merchant->status, $merchant->deactivated_by],
        );
        $request = $this->api->last();
        self::assertSame(
            ['GET', '/v1/payments/merchants/' . Fixtures::MERCHANT_ID],
            [$request->method, $request->path],
        );
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertNull($request->header('idempotency-key'));
        self::assertNull($request->header('content-type'));
        self::assertNull($request->body);
        self::assertSame([], $request->query);
    }

    /** Los ids, como en el resto: nunca vacíos ni "." o "..", y codificados en la ruta. */
    public function testMerchantIdsAreEncodedAndNeverEmpty(): void
    {
        $merchants = $this->api->client()->payments->merchants;
        $this->api->addError(404, 'MERCHANT_NOT_FOUND', 'No encontramos ese merchant.');
        self::assertThrows(
            NotFoundException::class,
            static fn() => $merchants->retrieve('../reactivate'),
            'No encontramos ese merchant.',
            'MERCHANT_NOT_FOUND',
        );
        self::assertSame('/v1/payments/merchants/..%2Freactivate', $this->api->last()->path);
        $calls = [
            static fn(string $id): mixed => $merchants->retrieve($id),
            static fn(string $id): mixed => $merchants->update($id, ['name' => 'Ejemplo']),
            static fn(string $id): mixed => $merchants->deactivate($id),
            static fn(string $id): mixed => $merchants->reactivate($id),
            static fn(string $id): mixed => Merchant::constructFrom(
                ['object' => 'merchant', 'id' => $id],
            )->deactivate(),
        ];
        $invalid = [
            ['   ', 'merchantId no puede estar vacío.'],
            ['.', 'merchantId no puede ser "." ni "..".'],
            ['..', 'merchantId no puede ser "." ni "..".'],
        ];
        foreach ($calls as $call) {
            foreach ($invalid as [$id, $message]) {
                self::assertThrows(\ValueError::class, static fn() => $call($id), $message);
            }
        }
        foreach (array_slice($calls, 0, 4) as $call) {
            self::assertThrows(
                \ValueError::class,
                static fn() => $call(''),
                'merchantId no puede estar vacío.',
            );
        }
        self::assertThrows(
            \ValueError::class,
            static fn() => $merchants->retrieve('mch_x', ['idempotency_key' => 'k']),
            'La Idempotency-Key solo va en los POST.',
        );
        self::assertCount(1, $this->api->requests);
    }

    public function testMerchantList(): void
    {
        $this->api->add(200, Fixtures::MERCHANT_LIST);
        $merchants = $this->api->client()->payments->merchants;
        // Los filtros en cualquier orden: la query sale en el de la API.
        $page = $merchants->list(['cursor' => 'c1', 'limit' => 50, 'status' => 'active']);
        self::assertSame(ListObject::class, $page::class);
        $classes = [];
        foreach ($page as $merchant) {
            $classes[] = $merchant::class;
        }
        self::assertSame([Merchant::class, Merchant::class], $classes);
        self::assertSame(
            [Fixtures::MERCHANT_ID, Fixtures::MERCHANT_PERSON_ID],
            [$page->data[0]->id, $page->data[1]->id],
        );
        self::assertFalse($page->has_more);
        self::assertNull($page->next_cursor);
        $request = $this->api->last();
        self::assertSame(['GET', '/v1/payments/merchants'], [$request->method, $request->path]);
        self::assertSame(
            'https://api.raya.cash/v1/payments/merchants?status=active&limit=50&cursor=c1',
            $request->url,
        );
        self::assertNull($request->body);
        self::assertNull($request->header('idempotency-key'));
        // Sin filtros, la URL pelada.
        $this->api->add(200, Fixtures::MERCHANT_LIST);
        $merchants->list();
        self::assertSame('https://api.raya.cash/v1/payments/merchants', $this->api->last()->url);
        self::assertCount(2, $this->api->requests);
    }

    public function testMerchantListRejectsWhatCannotWork(): void
    {
        $merchants = $this->api->client()->payments->merchants;
        // Sin filtro por CUIT o CUIL: sería un dato personal en la URL. Ni por fecha.
        self::assertThrows(
            \TypeError::class,
            static fn() => $merchants->list(['tax_id' => Fixtures::MERCHANT_TAX_ID]),
            'payments->merchants->list no acepta "tax_id": los parámetros son status, limit y '
                . 'cursor.',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $merchants->list(['created_gte' => '2026-11-01T00:00:00-03:00']),
            'payments->merchants->list no acepta "created_gte"',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $merchants->list(['limit' => 1.5]),
            'limit no acepta un float.',
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $merchants->list(['status' => true]),
            'status no puede ser un bool.',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $merchants->list([], ['idempotency_key' => 'k']),
            'La Idempotency-Key solo va en los POST.',
        );
        self::assertSame([], $this->api->requests);
    }

    /**
     * POST /v1/payments/merchants/:id: name y descriptor, en el orden de la API y solo los que
     * vinieron (un null no viaja; sin ninguno, el body es {}), con una Idempotency-Key por
     * llamada.
     */
    public function testMerchantUpdate(): void
    {
        $merchants = $this->api->client()->payments->merchants;
        $path = '/v1/payments/merchants/' . Fixtures::MERCHANT_ID;
        $this->api->add(200, Fixtures::MERCHANT_UPDATED);
        $merchant = $merchants->update(
            Fixtures::MERCHANT_ID,
            ['descriptor' => 'PANADERIA EJEMPLO CENTRO', 'name' => 'Panadería Ejemplo'],
        );
        self::assertSame(Merchant::class, $merchant::class);
        self::assertSame('PANADERIA EJEMPLO CENTRO', $merchant->descriptor);
        $request = $this->api->last();
        self::assertSame(['POST', $path], [$request->method, $request->path]);
        $name = json_encode('Panadería Ejemplo', JSON_THROW_ON_ERROR); // la í, escapada
        self::assertSame(
            '{"name":' . $name . ',"descriptor":"PANADERIA EJEMPLO CENTRO"}',
            $request->body,
        );
        self::assertSame('application/json', $request->header('content-type'));
        self::assertMatchesRegularExpression(
            self::UUID_V4,
            $request->header('idempotency-key') ?? '',
        );

        // Solo lo que vino: un null no viaja, y sin nada el body es {} (no cambia nada).
        $this->api->add(200, Fixtures::MERCHANT_UPDATED);
        $this->api->add(200, Fixtures::MERCHANT_ACTIVE);
        $merchants->update(
            Fixtures::MERCHANT_ID,
            ['name' => null, 'descriptor' => 'PANADERIA EJEMPLO CENTRO'],
            ['idempotency_key' => 'cambio-descriptor-1'],
        );
        self::assertSame('{"descriptor":"PANADERIA EJEMPLO CENTRO"}', $this->api->last()->body);
        self::assertSame('cambio-descriptor-1', $this->api->last()->header('idempotency-key'));
        $merchants->update(Fixtures::MERCHANT_ID, []);
        self::assertSame('{}', $this->api->last()->body);
        self::assertSame('application/json', $this->api->last()->header('content-type'));
        self::assertCount(3, $this->api->requests);
    }

    /**
     * Lo que update no acepta falla antes de mandar nada: un parámetro que no es name ni
     * descriptor (el CUIT o CUIL y el status no se cambian acá) y uno que no es un string.
     */
    public function testMerchantUpdateRejectsWhatCannotWork(): void
    {
        $merchants = $this->api->client()->payments->merchants;
        foreach (['tax_id', 'status'] as $name) {
            self::assertThrows(
                \TypeError::class,
                static fn() => $merchants->update(Fixtures::MERCHANT_ID, [$name => 'x']),
                "payments->merchants->update no acepta \"{$name}\": los parámetros son name y "
                    . 'descriptor.',
            );
        }
        self::assertThrows(
            \TypeError::class,
            static fn() => $merchants->update(Fixtures::MERCHANT_ID, ['PANADERIA EJEMPLO']),
            'payments->merchants->update recibe un array con los nombres de los parámetros, como '
                . "['descriptor' => 'PANADERIA EJEMPLO'], no una lista.",
        );
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $merchants->update(Fixtures::MERCHANT_ID, ['name' => 1042]),
        );
        self::assertSame(
            'name tiene que ser un string con el nombre del merchant, no int.',
            $error->getMessage(),
        );
        $error = self::assertThrows(
            \TypeError::class,
            static fn() => $merchants->update(
                Fixtures::MERCHANT_ID,
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['descriptor' => ['PANADERIA', 'EJEMPLO']],
            ),
        );
        self::assertSame(
            'descriptor tiene que ser un string con el descriptor del merchant (el nombre que ve '
                . 'quien paga), no array.',
            $error->getMessage(),
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $merchants->update(
                Fixtures::MERCHANT_ID,
                ['descriptor' => 'X', 'idempotency_key' => 'k'],
            ),
            'payments->merchants->update no acepta idempotency_key entre los parámetros: va en '
                . 'las opciones',
        );
        self::assertSame([], $this->api->requests);
    }

    /**
     * Desactivar y reactivar: POST /v1/payments/merchants/:id/deactivate y /reactivate, sin body
     * y con su Idempotency-Key (una nueva por llamada, si no pasás la tuya).
     */
    public function testMerchantDeactivateAndReactivate(): void
    {
        $merchants = $this->api->client()->payments->merchants;
        $base = '/v1/payments/merchants/' . Fixtures::MERCHANT_ID;
        $this->api->add(200, Fixtures::MERCHANT_INACTIVE);
        $inactive = $merchants->deactivate(Fixtures::MERCHANT_ID);
        self::assertSame(Merchant::class, $inactive::class);
        self::assertSame(
            [Merchant::STATUS_INACTIVE, Merchant::DEACTIVATED_BY_ACCOUNT],
            [$inactive->status, $inactive->deactivated_by],
        );
        $this->api->add(200, Fixtures::MERCHANT_ACTIVE);
        $active = $merchants->reactivate(Fixtures::MERCHANT_ID);
        self::assertSame(
            [Merchant::STATUS_ACTIVE, null],
            [$active->status, $active->deactivated_by],
        );
        // Repetir una acción que ya se hizo devuelve el merchant igual.
        $this->api->add(200, Fixtures::MERCHANT_ACTIVE);
        $merchants->reactivate(Fixtures::MERCHANT_ID, ['idempotency_key' => 'reactivar-1']);
        $paths = [];
        $keys = [];
        foreach ($this->api->requests as $request) {
            $paths[] = "{$request->method} {$request->path}";
            $keys[] = $request->header('idempotency-key') ?? '';
            self::assertNull($request->body);
            self::assertNull($request->header('content-type'));
            self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        }
        self::assertSame(
            ["POST {$base}/deactivate", "POST {$base}/reactivate", "POST {$base}/reactivate"],
            $paths,
        );
        foreach (array_slice($keys, 0, 2) as $key) {
            self::assertMatchesRegularExpression(self::UUID_V4, $key);
        }
        self::assertNotSame($keys[0], $keys[1]);
        self::assertSame('reactivar-1', $keys[2]);
    }

    /**
     * @return iterable<string, array{
     *     \Closure(RayaClient): mixed,
     *     int,
     *     string,
     *     array<string, string|null>|null,
     *     class-string<RayaException>,
     * }>
     */
    public static function merchantErrors(): iterable
    {
        $create = static fn(RayaClient $client): mixed => $client->payments->merchants->create(
            ['name' => 'Panadería Ejemplo', 'descriptor' => 'PANADERIA EJEMPLO', 'tax_id' => '1'],
        );
        $update = static fn(RayaClient $client): mixed => $client->payments->merchants->update(
            Fixtures::MERCHANT_ID,
            ['descriptor' => 'PANADERIA EJEMPLO CENTRO'],
        );
        // Los merchants están en piloto: tu cuenta todavía no los tiene.
        yield 'API_NOT_ENABLED' => [
            $create,
            403,
            'API_NOT_ENABLED',
            null,
            PermissionDeniedException::class,
        ];
        yield 'MERCHANT_NOT_CONFIGURED' => [
            $create,
            403,
            'MERCHANT_NOT_CONFIGURED',
            null,
            PermissionDeniedException::class,
        ];
        yield 'DESCRIPTOR_REJECTED en create' => [
            $create,
            422,
            'DESCRIPTOR_REJECTED',
            ['field' => 'descriptor'],
            UnprocessableEntityException::class,
        ];
        yield 'DESCRIPTOR_REJECTED en update' => [
            $update,
            422,
            'DESCRIPTOR_REJECTED',
            ['field' => 'descriptor'],
            UnprocessableEntityException::class,
        ];
        // Un nombre bloqueado o uno reservado: PARAMETER_INVALID en descriptor.
        yield 'PARAMETER_INVALID: descriptor' => [
            $create,
            400,
            'PARAMETER_INVALID',
            ['field' => 'descriptor'],
            InvalidRequestException::class,
        ];
        yield 'MERCHANT_NOT_FOUND en retrieve' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->retrieve(
                'mch_x',
            ),
            404,
            'MERCHANT_NOT_FOUND',
            null,
            NotFoundException::class,
        ];
        yield 'MERCHANT_NOT_FOUND en deactivate' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->deactivate(
                'mch_x',
            ),
            404,
            'MERCHANT_NOT_FOUND',
            null,
            NotFoundException::class,
        ];
        yield 'MERCHANT_STATUS_CONFLICT: actualizar uno inactive' => [
            $update,
            409,
            'MERCHANT_STATUS_CONFLICT',
            ['status' => 'inactive', 'deactivated_by' => 'account'],
            ConflictException::class,
        ];
        yield 'MERCHANT_STATUS_CONFLICT: reactivar uno que desactivó Raya' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->reactivate(
                Fixtures::MERCHANT_ID,
            ),
            409,
            'MERCHANT_STATUS_CONFLICT',
            ['status' => 'inactive', 'deactivated_by' => 'raya'],
            ConflictException::class,
        ];
        // La misma clave con otro alta: una clave por merchant.
        yield 'IDEMPOTENCY_KEY_REUSED' => [
            $create,
            409,
            'IDEMPOTENCY_KEY_REUSED',
            null,
            IdempotencyException::class,
        ];
        yield 'PARAMETER_INVALID: status de la lista' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->list(
                ['status' => 'active'],
            ),
            400,
            'PARAMETER_INVALID',
            ['field' => 'status'],
            InvalidRequestException::class,
        ];
    }

    /**
     * @param \Closure(RayaClient): mixed $call
     * @param array<string, string|null>|null $data
     * @param class-string<RayaException> $class
     */
    #[DataProvider('merchantErrors')]
    public function testMerchantErrors(
        \Closure $call,
        int $status,
        string $code,
        ?array $data,
        string $class,
    ): void {
        $this->api->addError($status, $code, 'Mensaje de prueba.', $data);
        $client = $this->api->client();
        $error = self::assertThrows($class, static fn() => $call($client), errorCode: $code);
        self::assertSame($class, $error::class);
        self::assertSame($status, $error->getHttpStatus());
        self::assertSame('Mensaje de prueba.', $error->getMessage());
        self::assertSame($data, $error->getData());
        self::assertCount(1, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * payments->create con merchant: viaja último en el body (el orden de
     * publicapi/payment_params.py), aunque llegue antes, y el pago lo trae en merchant. Sin él, o
     * en null, el body es el de siempre.
     */
    public function testPaymentCreateWithAMerchant(): void
    {
        $payments = $this->api->client()->payments;
        $this->api->add(201, Fixtures::PAYMENT_MERCHANT_PENDING);
        $payment = $payments->create([
            'merchant' => Fixtures::MERCHANT_ID,
            'amount' => 8500,
            'description' => 'Pedido #2077',
            'metadata' => ['pedido' => '2077'],
        ]);
        self::assertSame(Payment::class, $payment::class);
        self::assertSame(Fixtures::MERCHANT_ID, $payment->merchant);
        self::assertSame('0000123346218970532214', $payment->bank_transfer->cvu);
        $request = $this->api->last();
        self::assertSame(['POST', '/v1/payments'], [$request->method, $request->path]);
        self::assertSame(
            '{"amount":8500,"description":"Pedido #2077","metadata":{"pedido":"2077"},'
                . '"merchant":"mch_8fK2nQ4xLz7Rb1Tv9Wc3Yd5H"}',
            $request->body,
        );
        self::assertMatchesRegularExpression(
            self::UUID_V4,
            $request->header('idempotency-key') ?? '',
        );

        // Sin merchant (o en null), el body de siempre, y el pago lo trae en null.
        $this->api->add(201, [...Fixtures::PAYMENT_MERCHANT_PENDING, 'merchant' => null]);
        $payment = $payments->create(['amount' => 15000, 'merchant' => null]);
        self::assertSame('{"amount":15000}', $this->api->last()->body);
        self::assertNull($payment->merchant);
        self::assertCount(2, $this->api->requests);
    }

    /**
     * merchant es el id del merchant (mch_…): un número o el Merchant entero fallan antes de
     * mandar nada, con el mismo texto que en Node. Su formato lo valida la API.
     */
    public function testPaymentCreateRejectsAMerchantThatIsNotAString(): void
    {
        $payments = $this->api->client()->payments;
        $merchant = Merchant::constructFrom(Fixtures::MERCHANT_ACTIVE);
        $cases = [
            'int' => 8812,
            'RayaCash\Merchant' => $merchant,
            'array' => [Fixtures::MERCHANT_ID],
        ];
        foreach ($cases as $type => $value) {
            $error = self::assertThrows(
                \TypeError::class,
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                static fn() => $payments->create(['amount' => 8500, 'merchant' => $value]),
            );
            self::assertSame(
                "merchant tiene que ser un string con el id de un merchant (mch_…), no {$type}.",
                $error->getMessage(),
            );
        }
        self::assertThrows(
            \TypeError::class,
            static fn() => $payments->create(
                ['amount' => 1, 'merchantId' => Fixtures::MERCHANT_ID],
            ),
            'payments->create no acepta "merchantId"',
        );
        self::assertSame([], $this->api->requests);

        // Un id con otro formato llega: lo responde la API, con merchant en getParam().
        $message = 'merchant tiene que ser el id de un merchant: mch_ seguido de 24 letras y '
            . 'números.';
        $this->api->addError(400, 'PARAMETER_INVALID', $message, ['field' => 'merchant']);
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $payments->create(['amount' => 1, 'merchant' => 'mch_corto']),
            $message,
            'PARAMETER_INVALID',
        );
        self::assertSame('merchant', $error->getParam());
        self::assertSame('{"amount":1,"merchant":"mch_corto"}', $this->api->last()->body);
    }

    /**
     * @return iterable<string, array{
     *     int,
     *     string,
     *     array<string, string|null>|null,
     *     class-string<RayaException>,
     *     string|null,
     * }>
     */
    public static function paymentMerchantErrors(): iterable
    {
        // No existe o no es tuyo: con merchant en getParam().
        yield 'MERCHANT_NOT_FOUND' => [
            404,
            'MERCHANT_NOT_FOUND',
            ['field' => 'merchant'],
            NotFoundException::class,
            'merchant',
        ];
        yield 'MERCHANT_STATUS_CONFLICT' => [
            409,
            'MERCHANT_STATUS_CONFLICT',
            ['status' => 'inactive', 'deactivated_by' => 'account'],
            ConflictException::class,
            null,
        ];
        // Mandaste merchant y tu cuenta todavía no tiene merchants (están en piloto).
        yield 'API_NOT_ENABLED' => [
            403,
            'API_NOT_ENABLED',
            null,
            PermissionDeniedException::class,
            null,
        ];
        // La API todavía no acepta merchant.
        yield 'PARAMETER_UNKNOWN' => [
            400,
            'PARAMETER_UNKNOWN',
            ['field' => 'merchant'],
            InvalidRequestException::class,
            'merchant',
        ];
    }

    /**
     * @param array<string, string|null>|null $data
     * @param class-string<RayaException> $class
     */
    #[DataProvider('paymentMerchantErrors')]
    public function testPaymentCreateWithAMerchantErrors(
        int $status,
        string $code,
        ?array $data,
        string $class,
        ?string $param,
    ): void {
        $this->api->addError($status, $code, 'Mensaje de prueba.', $data);
        $payments = $this->api->client()->payments;
        $error = self::assertThrows(
            $class,
            static fn() => $payments->create(['amount' => 8500, 'merchant' => 'mch_x']),
            errorCode: $code,
        );
        self::assertSame($class, $error::class);
        self::assertSame($data, $error->getData());
        if ($error instanceof InvalidRequestException) {
            self::assertSame($param, $error->getParam());
        }
        self::assertCount(1, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * Un pago con merchant puede esperar un CVU: 503 CVU_UNAVAILABLE con Retry-After: 5 se
     * reintenta con la misma Idempotency-Key y el mismo body, también merchant.
     */
    public function testPaymentCreateWithAMerchantRetriesWithTheSameKey(): void
    {
        $this->api->addError(503, 'CVU_UNAVAILABLE', headers: ['Retry-After' => '5']);
        $this->api->add(201, Fixtures::PAYMENT_MERCHANT_PENDING);
        $payment = $this->api->client()->payments->create(
            ['amount' => 8500, 'merchant' => Fixtures::MERCHANT_ID],
            ['idempotency_key' => 'pedido-2077-pago'],
        );
        self::assertSame(Fixtures::MERCHANT_ID, $payment->merchant);
        self::assertSame([5.0], $this->sleeps);
        [$first, $second] = $this->api->requests;
        self::assertSame('pedido-2077-pago', $first->header('idempotency-key'));
        self::assertSame('pedido-2077-pago', $second->header('idempotency-key'));
        self::assertSame(
            '{"amount":8500,"merchant":"mch_8fK2nQ4xLz7Rb1Tv9Wc3Yd5H"}',
            $first->body,
        );
        self::assertSame($first->body, $second->body);
    }

    /**
     * En un sandbox, con la clave secreta de prueba: el alta es al instante (sin el banco) y un
     * pago con merchant sale con el CVU de prueba de siempre, con su id en merchant.
     */
    public function testMerchantsWorkInTheSandbox(): void
    {
        $sandbox = $this->api->client(Fixtures::SANDBOX_KEY);
        $this->api->add(201, Fixtures::SANDBOX_MERCHANT);
        $merchant = $sandbox->payments->merchants->create(
            ['name' => 'Panadería Ejemplo', 'descriptor' => 'PANADERIA EJEMPLO', 'tax_id' => '1'],
        );
        self::assertSame(
            [Fixtures::SANDBOX_MERCHANT_ID, Merchant::STATUS_ACTIVE],
            [$merchant->id, $merchant->status],
        );
        self::assertSame(
            'Bearer ' . Fixtures::SANDBOX_KEY,
            $this->api->last()->header('authorization'),
        );
        $this->api->add(201, Fixtures::SANDBOX_PAYMENT_MERCHANT_PENDING);
        $payment = $sandbox->payments->create(['amount' => 2500, 'merchant' => $merchant->id]);
        self::assertSame(
            [Fixtures::SANDBOX_ALIAS, Fixtures::SANDBOX_MERCHANT_ID],
            [$payment->bank_transfer->alias, $payment->merchant],
        );
        self::assertSame(
            ['amount' => 2500, 'merchant' => Fixtures::SANDBOX_MERCHANT_ID],
            $this->api->lastJson(),
        );
        self::assertSame(
            'Bearer ' . Fixtures::SANDBOX_KEY,
            $this->api->last()->header('authorization'),
        );
        self::assertCount(2, $this->api->requests);
    }

    // --- Links de pago: products y paymentLinks, con la clave secreta --------------------------

    /**
     * POST /v1/products: el body en el orden de la API (name, unit_price, description e
     * image_url), no en el de tu array, con una Idempotency-Key por llamada. Vuelve 201 con el
     * producto active; la imagen, en null hasta que la procesamos.
     */
    public function testProductCreate(): void
    {
        $this->api->add(201, Fixtures::PRODUCT);
        $product = $this->api->client()->products->create(
            [
                'image_url' => 'https://tienda.example.com/remera-negra.jpg',
                'description' => 'Algodón peinado, talle único.',
                'unit_price' => 15000,
                'name' => 'Remera negra',
            ],
            ['idempotency_key' => self::IDEMPOTENCY_KEY],
        );
        self::assertSame(Product::class, $product::class);
        self::assertSame(Fixtures::PRODUCT, $product->toArray());
        self::assertSame(
            [Fixtures::PRODUCT_ID, Product::STATUS_ACTIVE, 15000, null],
            [$product->id, $product->status, $product->unit_price, $product->image_url],
        );
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/products'],
            [$request->method, $request->url],
        );
        // El JSON en ASCII: las tildes viajan escapadas, como las escribe json_encode().
        $description = json_encode('Algodón peinado, talle único.', JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('ó', $description);
        self::assertSame(
            '{"name":"Remera negra","unit_price":15000,"description":' . $description
                . ',"image_url":"https://tienda.example.com/remera-negra.jpg"}',
            $request->body,
        );
        self::assertSame('application/json', $request->header('content-type'));
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertSame(self::IDEMPOTENCY_KEY, $request->header('idempotency-key'));
        $response = $product->getLastResponse();
        self::assertNotNull($response);
        self::assertSame(
            [self::IDEMPOTENCY_KEY, 201],
            [$response->idempotencyKey, $response->httpStatus],
        );

        // Con lo mínimo: un opcional en null no viaja y, sin clave propia, un UUID v4 por llamada.
        $keys = [];
        for ($i = 0; $i < 2; $i++) {
            $this->api->add(201, Fixtures::PRODUCT);
            $this->api->client()->products->create([
                'name' => 'Remera negra',
                'unit_price' => 15000,
                'description' => null,
                'image_url' => null,
            ]);
            $request = $this->api->last();
            self::assertSame('{"name":"Remera negra","unit_price":15000}', $request->body);
            $keys[] = $request->header('idempotency-key') ?? '';
        }
        foreach ($keys as $key) {
            self::assertMatchesRegularExpression(self::UUID_V4, $key);
        }
        self::assertCount(2, array_unique($keys));
    }

    /** @return iterable<string, array{int|float|string|\Stringable, string}> */
    public static function unitPriceForms(): iterable
    {
        yield 'int' => [15000, '15000'];
        yield 'float' => [15000.5, '15000.5'];
        yield 'string' => ['15000.50', '15000.5'];
        yield 'Stringable' => [new FakeDecimal('15000.50'), '15000.5'];
        yield 'fuera de rango: lo responde la API' => ['0.1', '0.1'];
        // En PHP 8.4+, también BcMath\Number: ver amountForms().
        $bcmath = 'BcMath\Number';
        if (class_exists($bcmath)) {
            $number = new $bcmath('15000.50');
            if ($number instanceof \Stringable) {
                yield 'BcMath\Number' => [$number, '15000.5'];
            }
        }
    }

    /**
     * unit_price acepta los mismos montos que amount y que el unit_price de Connect, y viaja como
     * número JSON exacto: el de un producto (al crearlo y al cambiarlo) y el de un ítem suelto.
     */
    #[DataProvider('unitPriceForms')]
    public function testUnitPricesTravelAsExactNumbers(
        int|float|string|\Stringable $unitPrice,
        string $expected,
    ): void {
        $client = $this->api->client();
        $this->api->add(201, Fixtures::PRODUCT);
        $client->products->create(['name' => 'Remera', 'unit_price' => $unitPrice]);
        self::assertSame(
            '{"name":"Remera","unit_price":' . $expected . '}',
            $this->api->last()->body,
        );
        $this->api->add(200, Fixtures::PRODUCT);
        $client->products->update(Fixtures::PRODUCT_ID, ['unit_price' => $unitPrice]);
        self::assertSame('{"unit_price":' . $expected . '}', $this->api->last()->body);
        $this->api->add(201, Fixtures::PAYMENT_LINK_ORDER);
        $client->paymentLinks->create(
            ['items' => [['name' => 'Remera', 'unit_price' => $unitPrice]]],
        );
        self::assertSame(
            '{"items":[{"name":"Remera","unit_price":' . $expected . '}]}',
            $this->api->last()->body,
        );
    }

    /** @return iterable<string, array{mixed, class-string<\Throwable>, string}> */
    public static function invalidUnitPrices(): iterable
    {
        yield 'bool' => [
            true,
            \TypeError::class,
            'unit_price no puede ser un bool: mandá un número en pesos, como 1500 o 1500.5.',
        ];
        yield 'array' => [
            [15000],
            \TypeError::class,
            'unit_price tiene que ser un número en pesos (int, float, string decimal o un decimal '
                . 'como BcMath\Number o BigDecimal), no array.',
        ];
        yield 'texto' => [
            'quince mil',
            \ValueError::class,
            'unit_price "quince mil" no es un número: usá punto decimal y nada más, como '
                . '"1500.50".',
        ];
        yield 'vacío' => [
            '',
            \ValueError::class,
            'unit_price "" no es un número: usá punto decimal y nada más, como "1500.50".',
        ];
        yield 'NAN' => [
            NAN,
            \ValueError::class,
            'unit_price tiene que ser un número finito, no NAN.',
        ];
    }

    /**
     * Un unit_price que no es un monto rompería el JSON: falla antes de mandar nada. En un ítem
     * suelto, con su posición.
     *
     * @param class-string<\Throwable> $class
     */
    #[DataProvider('invalidUnitPrices')]
    public function testAUnitPriceThatIsNotAnAmountFailsBeforeSending(
        mixed $unitPrice,
        string $class,
        string $message,
    ): void {
        $client = $this->api->client();
        $error = self::assertThrows(
            $class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $client->products->create(['name' => 'x', 'unit_price' => $unitPrice]),
        );
        self::assertSame($message, $error->getMessage());
        $error = self::assertThrows(
            $class,
            static fn() => $client->products->update(
                Fixtures::PRODUCT_ID,
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['unit_price' => $unitPrice],
            ),
        );
        self::assertSame($message, $error->getMessage());
        $items = [
            ['product' => Fixtures::PRODUCT_ID],
            ['name' => 'Remera', 'unit_price' => $unitPrice],
        ];
        $error = self::assertThrows(
            $class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $client->paymentLinks->create(['items' => $items]),
        );
        self::assertSame("items[1].{$message}", $error->getMessage());
        self::assertSame([], $this->api->requests);
    }

    /**
     * Lo que nunca puede andar falla antes de mandar nada: un parámetro que no es de la API (el
     * status y la moneda los pone ella), la clave entre los parámetros y un unit_price que falta.
     */
    public function testProductCreateRejectsWhatCannotWork(): void
    {
        $products = $this->api->client()->products;
        $valid = ['name' => 'Remera negra', 'unit_price' => 15000];
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $products->create(['Remera negra', 15000]),
            'products->create recibe un array con los nombres de los parámetros, como '
                . "['name' => 'Remera negra', 'unit_price' => 15000], no una lista.",
        );
        $names = 'los parámetros son name, unit_price, description y image_url.';
        foreach (['status' => 'active', 'currency' => 'ARS'] as $name => $value) {
            self::assertThrows(
                \TypeError::class,
                static fn() => $products->create([...$valid, $name => $value]),
                "products->create no acepta \"{$name}\": {$names}",
            );
        }
        // Los nombres de Node.js.
        $camel = ['unitPrice' => 'unit_price', 'imageUrl' => 'image_url'];
        foreach ($camel as $name => $hint) {
            self::assertThrows(
                \TypeError::class,
                static fn() => $products->create([...$valid, $name => 'x']),
                "products->create no acepta \"{$name}\" (¿quisiste decir {$hint}?): {$names}",
            );
        }
        self::assertThrows(
            \TypeError::class,
            static fn() => $products->create([...$valid, 'idempotency_key' => 'k']),
            'products->create no acepta idempotency_key entre los parámetros: va en las opciones',
        );
        $missing = 'unit_price tiene que ser un número en pesos (int, float, string decimal o un '
            . 'decimal como BcMath\Number o BigDecimal), no null.';
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (a propósito: falta unit_price)
            static fn() => $products->create(['name' => 'Remera negra']),
        );
        self::assertSame($missing, $error->getMessage());
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (a propósito: unit_price en null)
            static fn() => $products->create(['name' => 'Remera negra', 'unit_price' => null]),
        );
        self::assertSame($missing, $error->getMessage());
        self::assertThrows(
            \ValueError::class,
            static fn() => $products->create($valid, ['idempotency_key' => 'con espacios']),
            'idempotency_key tiene que tener de 1 a 255 caracteres ASCII visibles',
        );
        self::assertSame([], $this->api->requests);
    }

    /**
     * @return iterable<string, array{
     *     'create'|'update',
     *     string,
     *     string|int,
     *     string,
     * }>
     */
    public static function productRules(): iterable
    {
        $name = 'name tiene que ser un texto de 1 a 120 caracteres, en una sola línea.';
        yield 'name vacío' => ['create', 'name', '', $name];
        yield 'name en dos líneas' => ['create', 'name', "Remera\nnegra", $name];
        yield 'unit_price en 0' => [
            'create',
            'unit_price',
            0,
            'unit_price tiene que ser un número con hasta 2 decimales (por ejemplo, 1500 o '
                . '1500.5).',
        ];
        yield 'image_url sin https' => [
            'create',
            'image_url',
            'http://10.0.0.1/x.jpg',
            'image_url tiene que ser una URL https:// pública de una imagen JPG o PNG, de hasta '
                . '2048 caracteres.',
        ];
        yield 'status de más' => [
            'update',
            'status',
            'deleted',
            'status tiene que ser active o archived.',
        ];
    }

    /**
     * Los largos, el rango del precio, la URL y el status los valida la API, no el SDK: llegan tal
     * como vinieron y vuelven con el campo en getParam().
     *
     * @param 'create'|'update' $method
     */
    #[DataProvider('productRules')]
    public function testProductRulesAreLeftToTheApi(
        string $method,
        string $field,
        string|int $value,
        string $message,
    ): void {
        $products = $this->api->client()->products;
        $this->api->addError(400, 'PARAMETER_INVALID', $message, ['field' => $field]);
        $params = $method === 'create'
            ? [...['name' => 'Remera negra', 'unit_price' => 15000], $field => $value]
            : [$field => $value];
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $method === 'create'
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ? $products->create($params)
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                : $products->update(Fixtures::PRODUCT_ID, $params),
            $message,
            'PARAMETER_INVALID',
        );
        self::assertSame(InvalidRequestException::class, $error::class);
        self::assertSame($field, $error->getParam());
        self::assertSame($params, $this->api->lastJson());
        self::assertCount(1, $this->api->requests); // los 4xx no se reintentan
    }

    public function testProductRetrieve(): void
    {
        $this->api->add(200, Fixtures::PRODUCT_WITH_IMAGE);
        $product = $this->api->client()->products->retrieve(Fixtures::PRODUCT_ID);
        self::assertSame(Product::class, $product::class);
        self::assertSame(Fixtures::PRODUCT_WITH_IMAGE, $product->toArray());
        self::assertSame(Fixtures::PRODUCT_IMAGE_URL, $product->image_url);
        $request = $this->api->last();
        self::assertSame(
            ['GET', 'https://api.raya.cash/v1/products/' . Fixtures::PRODUCT_ID],
            [$request->method, $request->url],
        );
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertNull($request->header('idempotency-key'));
        self::assertNull($request->header('content-type'));
        self::assertNull($request->body);
    }

    public function testProductList(): void
    {
        $this->api->add(200, Fixtures::PRODUCT_LIST);
        $products = $this->api->client()->products;
        // Los filtros en cualquier orden: la query sale en el de la API.
        $page = $products->list(['cursor' => 'c1', 'limit' => 10, 'status' => 'active']);
        self::assertSame(ListObject::class, $page::class);
        $classes = [];
        foreach ($page as $product) {
            $classes[] = $product::class;
        }
        self::assertSame([Product::class, Product::class], $classes);
        self::assertSame(
            [Product::STATUS_ARCHIVED, 15000.5, '2026-12-24T12:00:00Z'],
            [$page->data[1]->status, $page->data[1]->unit_price, $page->data[1]->archived_at],
        );
        self::assertFalse($page->has_more);
        self::assertNull($page->next_cursor);
        $request = $this->api->last();
        self::assertSame(
            ['GET', 'https://api.raya.cash/v1/products?status=active&limit=10&cursor=c1'],
            [$request->method, $request->url],
        );
        self::assertNull($request->body);
        self::assertNull($request->header('idempotency-key'));
        // Sin filtros, la URL pelada.
        $this->api->add(200, Fixtures::PRODUCT_LIST);
        $products->list();
        self::assertSame('https://api.raya.cash/v1/products', $this->api->last()->url);
        self::assertCount(2, $this->api->requests);
    }

    /**
     * POST /v1/products/:id: solo lo que vino, en el orden de la API, con una Idempotency-Key por
     * llamada.
     */
    public function testProductUpdate(): void
    {
        $products = $this->api->client()->products;
        $this->api->add(200, [...Fixtures::PRODUCT, 'unit_price' => 16500]);
        $product = $products->update(Fixtures::PRODUCT_ID, ['unit_price' => 16500]);
        self::assertSame(Product::class, $product::class);
        self::assertSame(16500, $product->unit_price);
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/products/' . Fixtures::PRODUCT_ID],
            [$request->method, $request->url],
        );
        self::assertSame('{"unit_price":16500}', $request->body);
        self::assertSame('application/json', $request->header('content-type'));
        $key = $request->header('idempotency-key') ?? '';
        self::assertMatchesRegularExpression(self::UUID_V4, $key);
        self::assertSame($key, $product->getLastResponse()?->idempotencyKey);

        $this->api->add(200, Fixtures::PRODUCT);
        $products->update(
            Fixtures::PRODUCT_ID,
            [
                'status' => 'active',
                'image_url' => 'https://tienda.example.com/otra.png',
                'description' => 'Talle único.',
                'unit_price' => new FakeDecimal('16500.50'),
                'name' => 'Remera negra lisa',
            ],
            ['idempotency_key' => 'cambio-1'],
        );
        $description = json_encode('Talle único.', JSON_THROW_ON_ERROR); // la ú, escapada
        self::assertSame(
            '{"name":"Remera negra lisa","unit_price":16500.5,"description":' . $description
                . ',"image_url":"https://tienda.example.com/otra.png","status":"active"}',
            $this->api->last()->body,
        );
        self::assertSame('cambio-1', $this->api->last()->header('idempotency-key'));
        self::assertCount(2, $this->api->requests);
    }

    /** Un '' viaja: borra la descripción o la imagen. Un null no viaja: queda como está. */
    public function testProductUpdateClearsWithAnEmptyStringAndSkipsNull(): void
    {
        $products = $this->api->client()->products;
        $this->api->add(200, [...Fixtures::PRODUCT, 'description' => null]);
        $product = $products->update(
            Fixtures::PRODUCT_ID,
            ['description' => '', 'image_url' => ''],
        );
        self::assertSame('{"description":"","image_url":""}', $this->api->last()->body);
        self::assertSame([null, null], [$product->description, $product->image_url]);

        // Todo en null (o nada): el body es {} y no cambia nada.
        $nothing = [
            'name' => null,
            'unit_price' => null,
            'description' => null,
            'image_url' => null,
            'status' => null,
        ];
        foreach ([$nothing, []] as $params) {
            $this->api->add(200, Fixtures::PRODUCT);
            $products->update(Fixtures::PRODUCT_ID, $params);
            self::assertSame('{}', $this->api->last()->body);
            self::assertSame('application/json', $this->api->last()->header('content-type'));
        }
        self::assertCount(3, $this->api->requests);
    }

    /** Un producto no se elimina: se archiva con update, y se puede volver a activar. */
    public function testProductArchiveAndActivate(): void
    {
        $products = $this->api->client()->products;
        self::assertNotContains('delete', get_class_methods($products));
        $this->api->add(200, Fixtures::PRODUCT_ARCHIVED);
        $product = $products->update(
            Fixtures::PRODUCT_ID,
            ['status' => Product::STATUS_ARCHIVED],
        );
        self::assertSame('{"status":"archived"}', $this->api->last()->body);
        self::assertSame(
            [Product::STATUS_ARCHIVED, '2026-12-24T12:00:00Z'],
            [$product->status, $product->archived_at],
        );
        $this->api->add(200, Fixtures::PRODUCT);
        $product = $products->update(Fixtures::PRODUCT_ID, ['status' => Product::STATUS_ACTIVE]);
        self::assertSame('{"status":"active"}', $this->api->last()->body);
        self::assertSame(
            [Product::STATUS_ACTIVE, null],
            [$product->status, $product->archived_at],
        );
    }

    /** Lo que update no acepta falla antes de mandar nada, con el nombre del parámetro. */
    public function testProductUpdateRejectsWhatCannotWork(): void
    {
        $products = $this->api->client()->products;
        self::assertThrows(
            \TypeError::class,
            static fn() => $products->update(Fixtures::PRODUCT_ID, ['currency' => 'USD']),
            'products->update no acepta "currency": los parámetros son name, unit_price, '
                . 'description, image_url y status.',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $products->update(Fixtures::PRODUCT_ID, ['Remera negra']),
            'products->update recibe un array con los nombres de los parámetros, como '
                . "['unit_price' => 18000], no una lista.",
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $products->update(
                Fixtures::PRODUCT_ID,
                ['name' => 'Remera', 'idempotencyKey' => 'k'],
            ),
            'products->update no acepta idempotencyKey entre los parámetros: va en las opciones',
        );
        self::assertSame([], $this->api->requests);
    }

    /** POST /v1/payment_links con un producto tuyo: vuelve 201 con el link y su checkout_url. */
    public function testPaymentLinkCreateWithAProduct(): void
    {
        $this->api->add(201, Fixtures::PAYMENT_LINK);
        $link = $this->api->client()->paymentLinks->create(
            ['items' => [['product' => Fixtures::PRODUCT_ID]]],
            ['idempotency_key' => self::IDEMPOTENCY_KEY],
        );
        self::assertSame(PaymentLink::class, $link::class);
        self::assertSame(Fixtures::PAYMENT_LINK, $link->toArray());
        self::assertSame(
            [Fixtures::PAYMENT_LINK_ID, PaymentLink::STATUS_ACTIVE],
            [$link->id, $link->status],
        );
        self::assertSame(Fixtures::PAYMENT_LINK_CHECKOUT_URL, $link->checkout_url);
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/payment_links'],
            [$request->method, $request->url],
        );
        self::assertSame(
            '{"items":[{"product":"prod_8kJ2mNq4RsTuVwXyZaBcDeFg"}]}',
            $request->body,
        );
        self::assertSame('application/json', $request->header('content-type'));
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertSame(self::IDEMPOTENCY_KEY, $request->header('idempotency-key'));
        $response = $link->getLastResponse();
        self::assertNotNull($response);
        self::assertSame(
            [self::IDEMPOTENCY_KEY, 201],
            [$response->idempotencyKey, $response->httpStatus],
        );
    }

    /**
     * Con todo: el body va en el orden de la API, no en el de tu array, también adentro de cada
     * ítem y de cada objeto.
     */
    public function testPaymentLinkCreateWithEveryParam(): void
    {
        $this->api->add(201, Fixtures::PAYMENT_LINK_SUBSCRIPTION);
        $link = $this->api->client()->paymentLinks->create([
            'after_payment' => ['message' => '¡Bienvenido al club!', 'type' => 'message'],
            'collect' => ['dni' => true, 'email' => true],
            'max_payments' => 100,
            'max_quantity' => 6,
            'recurring' => true,
            'promotion' => ['name' => '3x2', 'pay' => 2, 'buy' => 3],
            'open_amount' => false,
            'title' => 'Club de vinos y 1 más',
            'items' => [
                ['product' => 'prod_4CdEfGhJkLmNpQrStUvWxYzA'],
                ['product' => Fixtures::PRODUCT_ID],
            ],
        ]);
        // El JSON en ASCII: la á y el ¡ viajan escapados.
        $title = json_encode('Club de vinos y 1 más', JSON_THROW_ON_ERROR);
        $message = json_encode('¡Bienvenido al club!', JSON_THROW_ON_ERROR);
        self::assertSame(
            '{"items":[{"product":"prod_4CdEfGhJkLmNpQrStUvWxYzA"},'
                . '{"product":"prod_8kJ2mNq4RsTuVwXyZaBcDeFg"}],"title":' . $title
                . ',"open_amount":false,"promotion":{"buy":3,"pay":2,"name":"3x2"},'
                . '"recurring":true,"max_quantity":6,"max_payments":100,'
                . '"collect":{"email":true,"dni":true},'
                . '"after_payment":{"type":"message","message":' . $message . '}}',
            $this->api->last()->body,
        );
        self::assertMatchesRegularExpression(
            self::UUID_V4,
            $this->api->last()->header('idempotency-key') ?? '',
        );
        self::assertSame(
            ['Club de vinos', 'Club de cafés'],
            array_map(static fn(PaymentLink\Item $item): string => $item->name, $link->items),
        );
        self::assertSame(
            ['3x2', 3, 2],
            [$link->promotion?->name, $link->promotion?->buy, $link->promotion?->pay],
        );
        self::assertSame([12, 372000], [$link->paid_count, $link->paid_amount]);
    }

    /** Un link por pedido: un ítem suelto (no crea un producto). Se agota con el primer pago. */
    public function testPaymentLinkCreateForAnOrder(): void
    {
        $this->api->add(201, Fixtures::PAYMENT_LINK_ORDER);
        $link = $this->api->client()->paymentLinks->create(
            [
                'items' => [
                    [
                        'name' => 'Pedido 1042',
                        'unit_price' => new FakeDecimal('48500.50'),
                        'description' => '3 remeras y envío',
                    ],
                ],
                'max_quantity' => 1,
                'max_payments' => 1,
                'collect' => ['email' => true, 'phone' => true, 'address' => true],
                'after_payment' => [
                    'type' => 'redirect',
                    'url' => 'https://tienda.example.com/pedidos/1042',
                ],
            ],
            ['idempotency_key' => 'pedido-1042-link'],
        );
        $description = json_encode('3 remeras y envío', JSON_THROW_ON_ERROR); // la í, escapada
        self::assertSame(
            '{"items":[{"name":"Pedido 1042","unit_price":48500.5,"description":' . $description
                . '}],"max_quantity":1,"max_payments":1,'
                . '"collect":{"email":true,"phone":true,"address":true},'
                . '"after_payment":{"type":"redirect",'
                . '"url":"https://tienda.example.com/pedidos/1042"}}',
            $this->api->last()->body,
        );
        self::assertSame('pedido-1042-link', $this->api->last()->header('idempotency-key'));
        self::assertNull($link->items[0]->product);
        self::assertSame([1, 1], [$link->max_quantity, $link->max_payments]);
        self::assertSame(PaymentLink::AFTER_PAYMENT_REDIRECT, $link->after_payment->type);
        self::assertSame('https://tienda.example.com/pedidos/1042', $link->after_payment->url);
    }

    /** De monto abierto: sin items. Un null no viaja; un false, sí. */
    public function testPaymentLinkCreateWithAnOpenAmount(): void
    {
        $paymentLinks = $this->api->client()->paymentLinks;
        $this->api->add(201, Fixtures::PAYMENT_LINK_OPEN_AMOUNT);
        $link = $paymentLinks->create(
            ['open_amount' => true, 'title' => 'Donación', 'items' => null],
        );
        $title = json_encode('Donación', JSON_THROW_ON_ERROR);
        self::assertSame(
            '{"title":' . $title . ',"open_amount":true}',
            $this->api->last()->body,
        );
        self::assertSame([true, []], [$link->open_amount, $link->items]);

        $this->api->add(201, Fixtures::PAYMENT_LINK);
        $paymentLinks->create([
            'items' => [['product' => Fixtures::PRODUCT_ID]],
            'title' => null,
            'promotion' => null,
            'recurring' => false,
            'max_quantity' => null,
            'max_payments' => null,
            'collect' => null,
            'after_payment' => null,
        ]);
        self::assertSame(
            '{"items":[{"product":"prod_8kJ2mNq4RsTuVwXyZaBcDeFg"}],"recurring":false}',
            $this->api->last()->body,
        );
    }

    /**
     * Adentro de un ítem o de un objeto, lo mismo: un null no viaja y un '' sí. Un objeto vacío
     * viaja como {} (un [] de PHP sería una lista, y la API la rechaza) y tu array no cambia.
     */
    public function testPaymentLinkNestedObjectsTravelAsObjects(): void
    {
        $paymentLinks = $this->api->client()->paymentLinks;
        $items = [['name' => 'Remera', 'unit_price' => '15000.50', 'description' => null]];
        $before = $items;
        $this->api->add(201, Fixtures::PAYMENT_LINK_ORDER);
        $paymentLinks->create([
            'items' => $items,
            'collect' => [],
            'after_payment' => ['type' => 'message', 'message' => ''],
        ]);
        self::assertSame(
            '{"items":[{"name":"Remera","unit_price":15000.5}],"collect":{},'
                . '"after_payment":{"type":"message","message":""}}',
            $this->api->last()->body,
        );
        self::assertSame($before, $items);

        $this->api->add(200, Fixtures::PAYMENT_LINK);
        $paymentLinks->update(
            Fixtures::PAYMENT_LINK_ID,
            ['collect' => ['email' => null, 'phone' => false]],
        );
        self::assertSame('{"collect":{"phone":false}}', $this->api->last()->body);
    }

    /**
     * Lo que nunca puede andar falla antes de mandar nada: unos items que no son una lista, un
     * product que no es un string, un objeto que no es un array y una clave que no es de la API.
     */
    public function testPaymentLinkCreateRejectsWhatCannotWork(): void
    {
        $paymentLinks = $this->api->client()->paymentLinks;
        // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan: los casos de abajo)
        $create = static fn(array $params): PaymentLink => $paymentLinks->create($params);
        $item = ['product' => Fixtures::PRODUCT_ID];
        $product = Product::constructFrom(Fixtures::PRODUCT);
        $list = "items tiene que ser una lista de ítems, como [['product' => 'prod_…']], no ";
        $shape = "tiene que ser un array con product o con name y unit_price, como ['product' => "
            . "'prod_…'] o ['name' => 'Pedido 1042', 'unit_price' => 48500.5], no ";
        $id = 'tiene que ser un string con el id de un producto (prod_…), no ';
        $names = 'los parámetros son items, title, open_amount, promotion, recurring, '
            . 'max_quantity, max_payments, collect y after_payment.';
        $cases = [
            [
                [$item],
                'paymentLinks->create recibe un array con los nombres de los parámetros, como '
                    . "['items' => [['product' => 'prod_…']]], no una lista.",
            ],
            [['items' => $item], "{$list}array."],
            [['items' => Fixtures::PRODUCT_ID], "{$list}string."],
            [['items' => [Fixtures::PRODUCT_ID]], "items[0] {$shape}string."],
            [['items' => [$item, [Fixtures::PRODUCT_ID]]], "items[1] {$shape}array."],
            [['items' => [$item, ['product' => 1042]]], "items[1].product {$id}int."],
            // El error más común: el Product entero en vez de su id.
            [['items' => [['product' => $product]]], "items[0].product {$id}RayaCash\Product."],
            [
                ['items' => [[...$item, 'quantity' => 2]]],
                'items[0] no acepta "quantity": los parámetros son product, name, unit_price y '
                    . 'description.',
            ],
            [
                ['items' => [['name' => 'Remera', 'unitPrice' => 15000]]],
                'items[0] no acepta "unitPrice" (¿quisiste decir unit_price?): los parámetros son '
                    . 'product, name, unit_price y description.',
            ],
            [
                ['items' => [$item], 'promotion' => '3x2'],
                "promotion tiene que ser un array, como ['buy' => 3, 'pay' => 2], no string.",
            ],
            [
                ['items' => [$item], 'promotion' => [3, 2]],
                'promotion recibe un array con los nombres de los parámetros, como '
                    . "['buy' => 3, 'pay' => 2], no una lista.",
            ],
            [
                ['items' => [$item], 'collect' => ['email']],
                "collect recibe un array con los nombres de los parámetros, como ['email' => "
                    . 'true], no una lista.',
            ],
            [
                ['items' => [$item], 'collect' => ['telefono' => true]],
                'collect no acepta "telefono": los parámetros son email, dni, dni_each, phone y '
                    . 'address.',
            ],
            [
                ['items' => [$item], 'collect' => ['dniEach' => true]],
                'collect no acepta "dniEach" (¿quisiste decir dni_each?): los parámetros son '
                    . 'email, dni, dni_each, phone y address.',
            ],
            [
                ['items' => [$item], 'after_payment' => 'https://tienda.example.com'],
                "after_payment tiene que ser un array, como ['type' => 'message', 'message' => "
                    . "'¡Gracias!'], no string.",
            ],
            [
                ['items' => [$item], 'after_payment' => ['redirect' => 'https://x.example']],
                'after_payment no acepta "redirect": los parámetros son type, message y url.',
            ],
            // Lo que el alta no recibe y los nombres de Node.js.
            [
                ['items' => [$item], 'status' => 'active'],
                "paymentLinks->create no acepta \"status\": {$names}",
            ],
            [
                ['items' => [$item], 'metadata' => ['pedido' => '1042']],
                "paymentLinks->create no acepta \"metadata\": {$names}",
            ],
            [
                ['items' => [$item], 'maxPayments' => 1],
                'paymentLinks->create no acepta "maxPayments" (¿quisiste decir max_payments?): '
                    . $names,
            ],
            [
                ['items' => [$item], 'idempotency_key' => 'k'],
                'paymentLinks->create no acepta idempotency_key entre los parámetros: va en las '
                    . "opciones, el último argumento (['idempotency_key' => …]).",
            ],
        ];
        foreach ($cases as [$params, $message]) {
            $error = self::assertThrows(\TypeError::class, static fn() => $create($params));
            self::assertSame($message, $error->getMessage());
        }
        self::assertThrows(
            \ValueError::class,
            static fn() => $paymentLinks->create(['items' => [$item]], ['idempotency_key' => '']),
            'idempotency_key tiene que tener de 1 a 255 caracteres ASCII visibles',
        );
        self::assertSame([], $this->api->requests);
    }

    /**
     * @return iterable<string, array{
     *     'create'|'update',
     *     string,
     *     array<string, mixed>,
     *     string,
     * }>
     */
    public static function paymentLinkRules(): iterable
    {
        $item = ['product' => Fixtures::PRODUCT_ID];
        $itemMessage = 'Cada ítem lleva product (el id de un producto), o name y unit_price.';
        yield 'sin items' => [
            'create',
            'items',
            ['items' => []],
            'items tiene que ser una lista de 1 a 20 productos.',
        ];
        yield 'un ítem con las dos formas' => [
            'create',
            'items[0]',
            ['items' => [[...$item, 'name' => 'Remera']]],
            $itemMessage,
        ];
        yield 'max_quantity en 11' => [
            'create',
            'max_quantity',
            ['items' => [$item], 'max_quantity' => 11],
            'max_quantity tiene que ser un número entero de 1 a 10.',
        ];
        yield 'collect.dni_each sin dni' => [
            'create',
            'collect.dni_each',
            ['items' => [$item], 'collect' => ['dni_each' => true]],
            'Para pedir collect.dni_each, mandá también collect.dni en true.',
        ];
        yield 'after_payment.url en http' => [
            'create',
            'after_payment.url',
            [
                'items' => [$item],
                'after_payment' => ['type' => 'redirect', 'url' => 'http://tienda.example.com'],
            ],
            'after_payment.url tiene que ser una URL https:// de hasta 2048 caracteres, sin '
                . 'usuario, contraseña ni espacios.',
        ];
        yield 'max_payments en 0' => [
            'update',
            'max_payments',
            ['max_payments' => 0],
            'max_payments tiene que ser un número entero de 1 a 100000.',
        ];
        yield 'status de más' => [
            'update',
            'status',
            ['status' => 'deleted'],
            'status tiene que ser active o inactive.',
        ];
    }

    /**
     * Ni rangos ni reglas: viajan tal cual y responde la API, que nombra el campo entero en
     * getParam().
     *
     * @param 'create'|'update' $method
     * @param array<string, mixed> $params
     */
    #[DataProvider('paymentLinkRules')]
    public function testPaymentLinkRulesAreLeftToTheApi(
        string $method,
        string $field,
        array $params,
        string $message,
    ): void {
        $paymentLinks = $this->api->client()->paymentLinks;
        $this->api->addError(400, 'PARAMETER_INVALID', $message, ['field' => $field]);
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $method === 'create'
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ? $paymentLinks->create($params)
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                : $paymentLinks->update(Fixtures::PAYMENT_LINK_ID, $params),
            $message,
            'PARAMETER_INVALID',
        );
        self::assertSame($field, $error->getParam());
        self::assertSame($params, $this->api->lastJson());
        self::assertCount(1, $this->api->requests);
    }

    /** Un ítem sin un campo viaja sin él: lo reclama la API, que nombra el ítem. */
    public function testPaymentLinkItemsWithAMissingFieldAreLeftToTheApi(): void
    {
        $paymentLinks = $this->api->client()->paymentLinks;
        $this->api->addError(
            400,
            'PARAMETER_MISSING',
            'Falta el parámetro items[1].unit_price.',
            ['field' => 'items[1].unit_price'],
        );
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $paymentLinks->create(
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['items' => [['product' => Fixtures::PRODUCT_ID], ['name' => 'Remera'], []]],
            ),
            errorCode: 'PARAMETER_MISSING',
        );
        self::assertSame('items[1].unit_price', $error->getParam());
        self::assertSame(
            '{"items":[{"product":"prod_8kJ2mNq4RsTuVwXyZaBcDeFg"},{"name":"Remera"},{}]}',
            $this->api->last()->body,
        );
    }

    /**
     * @return iterable<string, array{
     *     int,
     *     string,
     *     string,
     *     array<string, mixed>|null,
     *     class-string<RayaException>,
     * }>
     */
    public static function paymentLinkCreateErrors(): iterable
    {
        yield 'PRODUCT_NOT_FOUND' => [
            404,
            'PRODUCT_NOT_FOUND',
            'No encontramos ese producto.',
            ['field' => 'items[0].product'],
            NotFoundException::class,
        ];
        yield 'PRODUCT_ARCHIVED' => [
            409,
            'PRODUCT_ARCHIVED',
            'Ese producto está archivado. Volvé a activarlo o usá otro.',
            ['field' => 'items[0].product'],
            ConflictException::class,
        ];
        yield 'MERCHANT_NOT_CONFIGURED' => [
            403,
            'MERCHANT_NOT_CONFIGURED',
            'Debes configurar los datos de tu negocio (industria, sitio web y descripción del '
                . "producto) en 'https://raya.cash/dashboard/settings/business' para usar este "
                . 'endpoint',
            ['missing' => ['website']],
            PermissionDeniedException::class,
        ];
        yield 'BUSINESS_NAME_REQUIRED' => [
            403,
            'BUSINESS_NAME_REQUIRED',
            'Debes configurar tu nombre comercial en '
                . "'https://raya.cash/dashboard/settings/business' para usar este endpoint",
            ['missing' => ['business_name']],
            PermissionDeniedException::class,
        ];
        yield 'LIMIT_EXCEEDED' => [
            422,
            'LIMIT_EXCEEDED',
            'Llegaste al máximo de links de pago activos. Eliminá los que ya no uses.',
            ['limit' => 'payment_links', 'max' => 10000],
            UnprocessableEntityException::class,
        ];
        yield 'IDEMPOTENCY_KEY_REUSED' => [
            409,
            'IDEMPOTENCY_KEY_REUSED',
            'Ya usaste esta Idempotency-Key con otros datos. Usá una clave nueva para cada '
                . 'operación.',
            null,
            IdempotencyException::class,
        ];
        yield 'API_UNAVAILABLE' => [
            503,
            'API_UNAVAILABLE',
            'La API no está disponible en este momento. Probá de nuevo más tarde.',
            null,
            ApiException::class,
        ];
    }

    /**
     * @param array<string, mixed>|null $data
     * @param class-string<RayaException> $class
     */
    #[DataProvider('paymentLinkCreateErrors')]
    public function testPaymentLinkCreateErrorsAreNotRetried(
        int $status,
        string $code,
        string $message,
        ?array $data,
        string $class,
    ): void {
        $this->api->addError($status, $code, $message, $data);
        $paymentLinks = $this->api->client()->paymentLinks;
        $error = self::assertThrows(
            $class,
            static fn() => $paymentLinks->create(
                ['items' => [['product' => Fixtures::PRODUCT_ID]]],
                ['idempotency_key' => 'link-1'],
            ),
            errorCode: $code,
        );
        // La clase exacta: un 409 de un producto archivado no es un IdempotencyException.
        self::assertSame($class, $error::class);
        self::assertSame($status, $error->getHttpStatus());
        self::assertSame($message, $error->getMessage());
        self::assertSame($data, $error->getData());
        if ($error instanceof InvalidRequestException) {
            self::assertSame('items[0].product', $error->getParam());
        }
        self::assertSame('link-1', $error->getIdempotencyKey());
        self::assertCount(1, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testPaymentLinkCreateRetriesWithTheSameKey(): void
    {
        $this->api->addError(503, 'TEMPORARILY_UNAVAILABLE', headers: ['Retry-After' => '5']);
        $this->api->failWith(TransportException::network('cortado'));
        $this->api->add(201, Fixtures::PAYMENT_LINK);
        $link = $this->api->client()->paymentLinks->create(
            ['items' => [['product' => Fixtures::PRODUCT_ID]]],
        );
        self::assertSame(Fixtures::PAYMENT_LINK_ID, $link->id);
        self::assertCount(3, $this->api->requests);
        $keys = [];
        $bodies = [];
        foreach ($this->api->requests as $request) {
            $keys[] = $request->header('idempotency-key') ?? '';
            $bodies[] = $request->body;
        }
        self::assertMatchesRegularExpression(self::UUID_V4, $keys[0]);
        self::assertCount(1, array_unique($keys));
        self::assertCount(1, array_unique($bodies));
        self::assertSame([5.0, 1.0], $this->sleeps);
    }

    public function testPaymentLinkRetrieve(): void
    {
        $this->api->add(200, Fixtures::PAYMENT_LINK);
        $link = $this->api->client()->paymentLinks->retrieve(Fixtures::PAYMENT_LINK_ID);
        self::assertSame(PaymentLink::class, $link::class);
        self::assertSame(Fixtures::PAYMENT_LINK, $link->toArray());
        $request = $this->api->last();
        self::assertSame(
            ['GET', 'https://api.raya.cash/v1/payment_links/' . Fixtures::PAYMENT_LINK_ID],
            [$request->method, $request->url],
        );
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertNull($request->header('idempotency-key'));
        self::assertNull($request->header('content-type'));
        self::assertNull($request->body);
    }

    public function testPaymentLinkList(): void
    {
        $this->api->add(200, Fixtures::PAYMENT_LINK_LIST);
        $paymentLinks = $this->api->client()->paymentLinks;
        $page = $paymentLinks->list(['cursor' => 'c1', 'limit' => 10, 'status' => 'inactive']);
        self::assertSame(ListObject::class, $page::class);
        $classes = [];
        foreach ($page as $link) {
            $classes[] = $link::class;
        }
        self::assertSame([PaymentLink::class, PaymentLink::class], $classes);
        // Del más nuevo al más viejo.
        self::assertSame(
            [Fixtures::PAYMENT_LINK_ORDER['id'], Fixtures::PAYMENT_LINK_ID],
            [$page->data[0]->id, $page->data[1]->id],
        );
        $request = $this->api->last();
        self::assertSame(
            ['GET', 'https://api.raya.cash/v1/payment_links?status=inactive&limit=10&cursor=c1'],
            [$request->method, $request->url],
        );
        self::assertNull($request->body);
        self::assertNull($request->header('idempotency-key'));
        // Sin filtros, la URL pelada.
        $this->api->add(200, Fixtures::PAYMENT_LINK_LIST);
        $paymentLinks->list();
        self::assertSame('https://api.raya.cash/v1/payment_links', $this->api->last()->url);
        self::assertCount(2, $this->api->requests);
    }

    /** Las tres listas aceptan status, limit y cursor, y nada más. */
    public function testProductAndLinkListsRejectWhatCannotWork(): void
    {
        $client = $this->api->client();
        // Lo que haría alguien sin PHPStan: los casos de abajo.
        $lists = [
            'products->list' => static fn(array $filters): mixed => $client->products->list(
                $filters, // @phpstan-ignore argument.type
            ),
            'paymentLinks->list' => static fn(array $filters): mixed => $client->paymentLinks->list(
                $filters, // @phpstan-ignore argument.type
            ),
            'paymentLinks->listPayments' => static fn(array $filters): mixed => $client
                ->paymentLinks->listPayments(
                    Fixtures::PAYMENT_LINK_ID,
                    $filters, // @phpstan-ignore argument.type
                ),
        ];
        foreach ($lists as $method => $list) {
            foreach (['title' => 'Remera', 'created_gte' => '2026-12-01'] as $name => $value) {
                self::assertThrows(
                    \TypeError::class,
                    static fn() => $list([$name => $value]),
                    "{$method} no acepta \"{$name}\": los parámetros son status, limit y cursor.",
                );
            }
            $invalid = [
                [['status' => true], 'status no puede ser un bool.'],
                [['status' => ['active', 'inactive']], 'status no acepta un array.'],
                [['limit' => 1.5], 'limit no acepta un float.'],
            ];
            foreach ($invalid as [$filters, $message]) {
                $error = self::assertThrows(\TypeError::class, static fn() => $list($filters));
                self::assertSame($message, $error->getMessage());
            }
        }
        self::assertSame([], $this->api->requests);
    }

    /**
     * POST /v1/payment_links/:id: solo lo que vino, en el orden de la API, con una Idempotency-Key
     * por llamada.
     */
    public function testPaymentLinkUpdate(): void
    {
        $paymentLinks = $this->api->client()->paymentLinks;
        $this->api->add(200, [...Fixtures::PAYMENT_LINK, 'title' => 'Remera negra lisa']);
        $link = $paymentLinks->update(
            Fixtures::PAYMENT_LINK_ID,
            ['title' => 'Remera negra lisa'],
        );
        self::assertSame(PaymentLink::class, $link::class);
        self::assertSame('Remera negra lisa', $link->title);
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/payment_links/' . Fixtures::PAYMENT_LINK_ID],
            [$request->method, $request->url],
        );
        self::assertSame('{"title":"Remera negra lisa"}', $request->body);
        self::assertSame('application/json', $request->header('content-type'));
        self::assertMatchesRegularExpression(
            self::UUID_V4,
            $request->header('idempotency-key') ?? '',
        );

        $this->api->add(200, Fixtures::PAYMENT_LINK);
        $paymentLinks->update(
            Fixtures::PAYMENT_LINK_ID,
            [
                'status' => 'active',
                'after_payment' => [
                    'url' => 'https://tienda.example.com/gracias',
                    'type' => 'redirect',
                ],
                'collect' => ['phone' => true],
                'max_payments' => 50,
                'max_quantity' => 2,
                'title' => 'Remera negra',
            ],
            ['idempotency_key' => 'cambio-1'],
        );
        self::assertSame(
            '{"title":"Remera negra","max_quantity":2,"max_payments":50,"collect":{"phone":true},'
                . '"after_payment":{"type":"redirect",'
                . '"url":"https://tienda.example.com/gracias"},"status":"active"}',
            $this->api->last()->body,
        );
        self::assertSame('cambio-1', $this->api->last()->header('idempotency-key'));
        self::assertCount(2, $this->api->requests);
    }

    /** max_payments en '' viaja: saca el tope de pagos. Un null no viaja: queda como está. */
    public function testPaymentLinkUpdateClearsMaxPaymentsWithAnEmptyString(): void
    {
        $paymentLinks = $this->api->client()->paymentLinks;
        $this->api->add(200, Fixtures::PAYMENT_LINK);
        $link = $paymentLinks->update(Fixtures::PAYMENT_LINK_ID, ['max_payments' => '']);
        self::assertSame('{"max_payments":""}', $this->api->last()->body);
        self::assertNull($link->max_payments);

        // Todo en null (o nada): el body es {} y no cambia nada.
        $nothing = [
            'title' => null,
            'max_quantity' => null,
            'max_payments' => null,
            'collect' => null,
            'after_payment' => null,
            'status' => null,
        ];
        foreach ([$nothing, []] as $params) {
            $this->api->add(200, Fixtures::PAYMENT_LINK);
            $paymentLinks->update(Fixtures::PAYMENT_LINK_ID, $params);
            self::assertSame('{}', $this->api->last()->body);
            self::assertSame('application/json', $this->api->last()->header('content-type'));
        }
        self::assertCount(3, $this->api->requests);
    }

    /**
     * Los ítems, la promoción, recurring y open_amount no se cambian (para eso, un link nuevo):
     * fallan antes de mandar nada, como cualquier parámetro que no es de la API.
     */
    public function testPaymentLinkUpdateRejectsWhatCannotWork(): void
    {
        $paymentLinks = $this->api->client()->paymentLinks;
        $fixed = [
            'items' => [['product' => Fixtures::PRODUCT_ID]],
            'promotion' => ['buy' => 2, 'pay' => 1],
            'recurring' => true,
            'open_amount' => true,
        ];
        foreach ($fixed as $name => $value) {
            $error = self::assertThrows(
                \TypeError::class,
                static fn() => $paymentLinks->update(Fixtures::PAYMENT_LINK_ID, [$name => $value]),
            );
            self::assertSame(
                "paymentLinks->update no acepta \"{$name}\": los parámetros son title, "
                    . 'max_quantity, max_payments, collect, after_payment y status.',
                $error->getMessage(),
            );
        }
        self::assertThrows(
            \TypeError::class,
            static fn() => $paymentLinks->update(Fixtures::PAYMENT_LINK_ID, ['Remera negra']),
            'paymentLinks->update recibe un array con los nombres de los parámetros, como '
                . "['max_payments' => 100], no una lista.",
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $paymentLinks->update(
                Fixtures::PAYMENT_LINK_ID,
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                ['collect' => 'email'],
            ),
            "collect tiene que ser un array, como ['email' => true], no string.",
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $paymentLinks->update(
                Fixtures::PAYMENT_LINK_ID,
                ['title' => 'Remera', 'idempotency_key' => 'k'],
            ),
            'paymentLinks->update no acepta idempotency_key entre los parámetros: va en las '
                . 'opciones',
        );
        self::assertSame([], $this->api->requests);
    }

    /**
     * DELETE /v1/payment_links/:id: el único DELETE. Sin body y, como un GET, sin
     * Idempotency-Key. Vuelve 200 con el link inactive.
     */
    public function testPaymentLinkDelete(): void
    {
        $this->api->add(200, Fixtures::PAYMENT_LINK_INACTIVE);
        $link = $this->api->client()->paymentLinks->delete(Fixtures::PAYMENT_LINK_ID);
        self::assertSame(PaymentLink::class, $link::class);
        self::assertSame(Fixtures::PAYMENT_LINK_INACTIVE, $link->toArray());
        self::assertSame(
            [PaymentLink::STATUS_INACTIVE, '2026-12-24T12:00:00Z'],
            [$link->status, $link->deactivated_at],
        );
        $request = $this->api->last();
        self::assertSame(
            ['DELETE', 'https://api.raya.cash/v1/payment_links/' . Fixtures::PAYMENT_LINK_ID],
            [$request->method, $request->url],
        );
        self::assertNull($request->body);
        self::assertSame(
            ['Authorization', 'Accept', 'User-Agent'],
            array_keys($request->headers()),
        );
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        $response = $link->getLastResponse();
        self::assertNotNull($response);
        self::assertSame([200, null], [$response->httpStatus, $response->idempotencyKey]);
    }

    /** Eliminar uno inactive lo devuelve igual, y se vuelve a activar con la misma URL. */
    public function testPaymentLinkDeleteTwiceAndActivateAgain(): void
    {
        $paymentLinks = $this->api->client()->paymentLinks;
        $this->api->add(200, Fixtures::PAYMENT_LINK_INACTIVE);
        $this->api->add(200, Fixtures::PAYMENT_LINK_INACTIVE);
        $first = $paymentLinks->delete(Fixtures::PAYMENT_LINK_ID);
        $second = $paymentLinks->delete(Fixtures::PAYMENT_LINK_ID);
        self::assertSame($first->toArray(), $second->toArray());
        $this->api->add(200, Fixtures::PAYMENT_LINK);
        $link = $paymentLinks->update(
            Fixtures::PAYMENT_LINK_ID,
            ['status' => PaymentLink::STATUS_ACTIVE],
        );
        self::assertSame('{"status":"active"}', $this->api->last()->body);
        self::assertSame(
            [PaymentLink::STATUS_ACTIVE, null, $first->checkout_url],
            [$link->status, $link->deactivated_at, $link->checkout_url],
        );
        self::assertSame(
            ['DELETE', 'DELETE', 'POST'],
            array_map(static fn($request): string => $request->method, $this->api->requests),
        );
    }

    /**
     * delete recibe el id y las opciones: una idempotency_key es el mismo error que en un GET, y
     * un motivo o un filtro no existen.
     */
    public function testPaymentLinkDeleteTakesOnlyTheId(): void
    {
        $paymentLinks = $this->api->client()->paymentLinks;
        $error = self::assertThrows(
            \ValueError::class,
            static fn() => $paymentLinks->delete(
                Fixtures::PAYMENT_LINK_ID,
                ['idempotency_key' => 'k'],
            ),
        );
        self::assertSame('La Idempotency-Key solo va en los POST.', $error->getMessage());
        // Un null, como en cualquier opción, es no pasarla.
        $this->api->add(200, Fixtures::PAYMENT_LINK_INACTIVE);
        $paymentLinks->delete(Fixtures::PAYMENT_LINK_ID, ['idempotency_key' => null]);
        self::assertNull($this->api->last()->header('idempotency-key'));
        self::assertThrows(
            \TypeError::class,
            static fn() => $paymentLinks->delete(
                Fixtures::PAYMENT_LINK_ID,
                ['reason' => 'cierre'],
            ),
            'options no acepta "reason"',
        );
        self::assertCount(1, $this->api->requests);
    }

    /**
     * GET /v1/payment_links/:id/payments: cada uno es el Payment de siempre, con el link, el ítem
     * y las unidades en metadata.
     */
    public function testPaymentLinkListPayments(): void
    {
        $this->api->add(200, Fixtures::LINK_PAYMENT_LIST);
        $paymentLinks = $this->api->client()->paymentLinks;
        $page = $paymentLinks->listPayments(
            Fixtures::PAYMENT_LINK_ID,
            ['cursor' => 'c1', 'limit' => 10, 'status' => 'succeeded'],
        );
        self::assertSame(ListObject::class, $page::class);
        $classes = [];
        foreach ($page as $payment) {
            $classes[] = $payment::class;
        }
        self::assertSame([Payment::class, Payment::class], $classes);
        self::assertSame(Fixtures::LINK_PAYMENT_SUCCEEDED, $page->data[1]->toArray());
        self::assertSame(
            [
                'payment_link' => Fixtures::PAYMENT_LINK_ID,
                'item' => Fixtures::PAYMENT_LINK_ITEM_ID,
                'quantity' => 1,
            ],
            $page->data[1]->metadata,
        );
        $request = $this->api->last();
        $url = 'https://api.raya.cash/v1/payment_links/' . Fixtures::PAYMENT_LINK_ID . '/payments';
        self::assertSame(
            ['GET', "{$url}?status=succeeded&limit=10&cursor=c1"],
            [$request->method, $request->url],
        );
        self::assertNull($request->body);
        self::assertNull($request->header('idempotency-key'));
        // Sin filtros, la URL pelada.
        $this->api->add(200, Fixtures::LINK_PAYMENT_LIST);
        $paymentLinks->listPayments(Fixtures::PAYMENT_LINK_ID);
        self::assertSame($url, $this->api->last()->url);
        self::assertCount(2, $this->api->requests);
    }

    /** Un pago de un link se reembolsa como cualquiera, con el cliente del que vino. */
    public function testAPaymentOfALinkIsRefundedWithTheSameClient(): void
    {
        $this->api->add(200, Fixtures::LINK_PAYMENT_LIST);
        $client = $this->api->client(Fixtures::OTHER_KEY);
        $payment = $client->paymentLinks->listPayments(Fixtures::PAYMENT_LINK_ID)->data[1];
        $this->api->add(200, Fixtures::PAYMENT_REFUNDED);
        $refunded = $payment->refund(['idempotency_key' => 'r-1']);
        self::assertSame(Payment::STATUS_REFUNDED, $refunded->status);
        $request = $this->api->last();
        self::assertSame(
            ['POST', '/v1/payments/' . Fixtures::PAYMENT_ID . '/refund'],
            [$request->method, $request->path],
        );
        self::assertSame('Bearer ' . Fixtures::OTHER_KEY, $request->header('authorization'));
    }

    /**
     * Cada método que lleva un id: el de un producto o el de un link.
     *
     * @return iterable<string, array{\Closure(RayaClient, string): mixed, string, string, string}>
     */
    public static function productAndLinkIds(): iterable
    {
        yield 'products->retrieve' => [
            static fn(RayaClient $client, string $id): mixed => $client->products->retrieve($id),
            'productId',
            'PRODUCT_NOT_FOUND',
            '/v1/products/',
        ];
        yield 'products->update' => [
            static fn(RayaClient $client, string $id): mixed => $client->products->update(
                $id,
                ['name' => 'Remera'],
            ),
            'productId',
            'PRODUCT_NOT_FOUND',
            '/v1/products/',
        ];
        yield 'paymentLinks->retrieve' => [
            static fn(RayaClient $client, string $id): mixed => $client->paymentLinks->retrieve(
                $id,
            ),
            'paymentLinkId',
            'PAYMENT_LINK_NOT_FOUND',
            '/v1/payment_links/',
        ];
        yield 'paymentLinks->update' => [
            static fn(RayaClient $client, string $id): mixed => $client->paymentLinks->update(
                $id,
                ['title' => 'Remera'],
            ),
            'paymentLinkId',
            'PAYMENT_LINK_NOT_FOUND',
            '/v1/payment_links/',
        ];
        yield 'paymentLinks->delete' => [
            static fn(RayaClient $client, string $id): mixed => $client->paymentLinks->delete($id),
            'paymentLinkId',
            'PAYMENT_LINK_NOT_FOUND',
            '/v1/payment_links/',
        ];
        yield 'paymentLinks->listPayments' => [
            static fn(RayaClient $client, string $id): mixed => $client->paymentLinks
                ->listPayments($id),
            'paymentLinkId',
            'PAYMENT_LINK_NOT_FOUND',
            '/v1/payment_links/',
        ];
    }

    /**
     * Los ids, como en el resto: nunca vacíos ni "." o ".." (un DELETE iría a la lista). Ajeno,
     * inexistente o mal formado: el mismo 404, sin data, con el id codificado en la ruta.
     *
     * @param \Closure(RayaClient, string): mixed $call
     */
    #[DataProvider('productAndLinkIds')]
    public function testProductAndLinkIdsAreEncodedAndNeverEmpty(
        \Closure $call,
        string $name,
        string $code,
        string $path,
    ): void {
        $client = $this->api->client();
        $invalid = [
            '' => "{$name} no puede estar vacío.",
            '   ' => "{$name} no puede estar vacío.",
            '.' => "{$name} no puede ser \".\" ni \"..\".",
            '..' => "{$name} no puede ser \".\" ni \"..\".",
        ];
        foreach ($invalid as $id => $message) {
            $error = self::assertThrows(\ValueError::class, static fn() => $call($client, $id));
            self::assertSame($message, $error->getMessage());
        }
        self::assertSame([], $this->api->requests);

        $message = $code === 'PRODUCT_NOT_FOUND'
            ? 'No encontramos ese producto.'
            : 'No encontramos ese link de pago.';
        $this->api->addError(404, $code, $message);
        $error = self::assertThrows(
            NotFoundException::class,
            static fn() => $call($client, '../balance'),
            $message,
            $code,
        );
        self::assertSame(NotFoundException::class, $error::class);
        self::assertSame([null, null], [$error->getData(), $error->getParam()]);
        self::assertStringStartsWith("{$path}..%2Fbalance", $this->api->last()->path);
        self::assertCount(1, $this->api->requests);
    }

    /** El id es un string: ni un número ni el objeto entero (con strict_types, un TypeError). */
    public function testProductAndLinkIdsAreStrings(): void
    {
        $client = $this->api->client();
        $link = PaymentLink::constructFrom(Fixtures::PAYMENT_LINK);
        $calls = [
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn(mixed $id): mixed => $client->products->retrieve($id),
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn(mixed $id): mixed => $client->products->update($id, []),
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn(mixed $id): mixed => $client->paymentLinks->retrieve($id),
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn(mixed $id): mixed => $client->paymentLinks->update($id, []),
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn(mixed $id): mixed => $client->paymentLinks->delete($id),
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn(mixed $id): mixed => $client->paymentLinks->listPayments($id),
        ];
        foreach ($calls as $call) {
            foreach ([1042, null, $link] as $id) {
                self::assertThrows(
                    \TypeError::class,
                    static fn() => $call($id),
                    'must be of type string, ' . get_debug_type($id) . ' given',
                );
            }
        }
        self::assertSame([], $this->api->requests);
    }

    /** @return iterable<string, array{string, string}> */
    public static function productLimits(): iterable
    {
        yield 'products' => [
            'products',
            'Llegaste al máximo de productos (los archivados también cuentan). Podés crear el link '
                . 'con un ítem suelto: name y unit_price.',
        ];
        yield 'product_images' => [
            'product_images',
            'Llegaste al máximo de imágenes de productos por hoy. Probá de nuevo mañana.',
        ];
    }

    /** Cuál es y cuánto vale, en getData(): no se arregla reintentando. */
    #[DataProvider('productLimits')]
    public function testProductLimits(string $limit, string $message): void
    {
        $data = ['limit' => $limit, 'max' => 500];
        $this->api->addError(422, 'LIMIT_EXCEEDED', $message, $data);
        $products = $this->api->client()->products;
        $error = self::assertThrows(
            UnprocessableEntityException::class,
            static fn() => $products->create(['name' => 'Remera negra', 'unit_price' => 15000]),
            $message,
            'LIMIT_EXCEEDED',
        );
        self::assertSame($data, $error->getData());
        self::assertCount(1, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /** Los GET no llevan Idempotency-Key: pasar una falla antes de mandar nada. */
    public function testProductAndLinkGetsTakeNoIdempotencyKey(): void
    {
        $client = $this->api->client();
        $key = ['idempotency_key' => 'k'];
        $calls = [
            static fn(): mixed => $client->products->retrieve(Fixtures::PRODUCT_ID, $key),
            static fn(): mixed => $client->products->list([], $key),
            static fn(): mixed => $client->paymentLinks->retrieve(Fixtures::PAYMENT_LINK_ID, $key),
            static fn(): mixed => $client->paymentLinks->list([], $key),
            static fn(): mixed => $client->paymentLinks->listPayments(
                Fixtures::PAYMENT_LINK_ID,
                [],
                $key,
            ),
        ];
        foreach ($calls as $call) {
            $error = self::assertThrows(\ValueError::class, $call);
            self::assertSame('La Idempotency-Key solo va en los POST.', $error->getMessage());
        }
        self::assertSame([], $this->api->requests);
    }

    /** Cada POST sin clave propia lleva la suya: un UUID v4 nuevo. */
    public function testEachProductAndLinkPostGetsItsOwnKey(): void
    {
        $client = $this->api->client();
        $this->api->add(201, Fixtures::PRODUCT);
        $this->api->add(200, Fixtures::PRODUCT);
        $this->api->add(201, Fixtures::PAYMENT_LINK);
        $this->api->add(200, Fixtures::PAYMENT_LINK);
        $client->products->create(['name' => 'Remera negra', 'unit_price' => 15000]);
        $client->products->update(Fixtures::PRODUCT_ID, ['name' => 'Remera']);
        $client->paymentLinks->create(['items' => [['product' => Fixtures::PRODUCT_ID]]]);
        $client->paymentLinks->update(Fixtures::PAYMENT_LINK_ID, ['title' => 'Remera']);
        $keys = [];
        foreach ($this->api->requests as $request) {
            $key = $request->header('idempotency-key') ?? '';
            self::assertMatchesRegularExpression(self::UUID_V4, $key);
            $keys[] = $key;
        }
        self::assertCount(4, array_unique($keys));
    }

    /** Las opciones de siempre, por llamada: la clave de otra cuenta, timeout y reintentos. */
    public function testPaymentLinkOptionsPerCall(): void
    {
        $this->api->addError(503, 'TEMPORARILY_UNAVAILABLE', headers: ['Retry-After' => '5']);
        $paymentLinks = $this->api->client()->paymentLinks;
        self::assertThrows(
            ApiException::class,
            static fn() => $paymentLinks->delete(Fixtures::PAYMENT_LINK_ID, [
                'api_key' => Fixtures::OTHER_KEY,
                'timeout' => 10,
                'max_network_retries' => 0,
            ]),
            errorCode: 'TEMPORARILY_UNAVAILABLE',
        );
        $request = $this->api->last();
        self::assertSame('Bearer ' . Fixtures::OTHER_KEY, $request->header('authorization'));
        self::assertSame([10.0, 10.0], [$request->timeout, $request->connectTimeout]);
        self::assertCount(1, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /** Los productos y los links todavía no existen en un sandbox: 403 en los 10 métodos. */
    public function testProductsAndPaymentLinksAreNotInTheSandbox(): void
    {
        $sandbox = $this->api->client(Fixtures::SANDBOX_KEY);
        $calls = [
            static fn(): mixed => $sandbox->products->create(
                ['name' => 'Remera negra', 'unit_price' => 15000],
            ),
            static fn(): mixed => $sandbox->products->retrieve(Fixtures::PRODUCT_ID),
            static fn(): mixed => $sandbox->products->list(),
            static fn(): mixed => $sandbox->products->update(
                Fixtures::PRODUCT_ID,
                ['name' => 'Remera'],
            ),
            static fn(): mixed => $sandbox->paymentLinks->create(
                ['items' => [['product' => Fixtures::PRODUCT_ID]]],
            ),
            static fn(): mixed => $sandbox->paymentLinks->retrieve(Fixtures::PAYMENT_LINK_ID),
            static fn(): mixed => $sandbox->paymentLinks->list(),
            static fn(): mixed => $sandbox->paymentLinks->update(
                Fixtures::PAYMENT_LINK_ID,
                ['title' => 'Remera'],
            ),
            static fn(): mixed => $sandbox->paymentLinks->delete(Fixtures::PAYMENT_LINK_ID),
            static fn(): mixed => $sandbox->paymentLinks->listPayments(Fixtures::PAYMENT_LINK_ID),
        ];
        $message = 'Este endpoint todavía no está disponible en un sandbox.';
        foreach ($calls as $call) {
            $this->api->addError(403, 'SANDBOX_NOT_SUPPORTED', $message);
            self::assertThrows(
                PermissionDeniedException::class,
                $call,
                $message,
                'SANDBOX_NOT_SUPPORTED',
            );
            self::assertSame(
                'Bearer ' . Fixtures::SANDBOX_KEY,
                $this->api->last()->header('authorization'),
            );
        }
        self::assertCount(10, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    // --- Cuentas dedicadas: un CVU fijo por cliente, con la clave secreta ---------------------

    /**
     * POST /v1/dedicated_accounts: el body en el orden de la API (publicapi/dedicated_params.py:
     * alias, amount, single_use, description, external_reference y metadata), no en el de tu
     * array, con una Idempotency-Key por llamada. Vuelve 201 con la cuenta active, su cvu y su
     * alias.
     */
    public function testDedicatedAccountCreate(): void
    {
        $this->api->add(201, Fixtures::DEDICATED_ACCOUNT);
        $dedicatedAccount = $this->api->client()->dedicatedAccounts->create([
            'metadata' => ['cliente_id' => '8812'],
            'external_reference' => 'cliente-8812',
            'description' => 'Cuenta del cliente 8812',
            'amount' => 45000,
        ]);
        self::assertSame(DedicatedAccount::class, $dedicatedAccount::class);
        self::assertSame(Fixtures::DEDICATED_ACCOUNT, $dedicatedAccount->toArray());
        self::assertSame(
            [Fixtures::DEDICATED_ACCOUNT_CVU, 'cliente_ejemplo_8812', 'active', 45000],
            [
                $dedicatedAccount->cvu,
                $dedicatedAccount->alias,
                $dedicatedAccount->status,
                $dedicatedAccount->amount,
            ],
        );
        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/dedicated_accounts'],
            [$request->method, $request->url],
        );
        self::assertSame(
            '{"amount":45000,"description":"Cuenta del cliente 8812","external_reference":'
                . '"cliente-8812","metadata":{"cliente_id":"8812"}}',
            $request->body,
        );
        self::assertSame('application/json', $request->header('content-type'));
        // Con tu clave secreta, y sin clave propia, un UUID v4 para esta llamada.
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        $key = $request->header('idempotency-key') ?? '';
        self::assertMatchesRegularExpression(self::UUID_V4, $key);
        $response = $dedicatedAccount->getLastResponse();
        self::assertNotNull($response);
        self::assertSame([$key, 201], [$response->idempotencyKey, $response->httpStatus]);

        // Con un alias y con tu clave (la del ejemplo de la referencia): primero el alias, y la
        // misma clave en el header y en la respuesta.
        $this->api->add(201, Fixtures::DEDICATED_ACCOUNT);
        $dedicatedAccount = $this->api->client()->dedicatedAccounts->create(
            ['external_reference' => 'cliente-8812', 'alias' => 'socio.8812'],
            ['idempotency_key' => '6c1f9a2e-7b4d-4e85-9a3c-2d8e5f1b7a64'],
        );
        self::assertSame(
            '{"alias":"socio.8812","external_reference":"cliente-8812"}',
            $this->api->last()->body,
        );
        self::assertSame(
            '6c1f9a2e-7b4d-4e85-9a3c-2d8e5f1b7a64',
            $this->api->last()->header('idempotency-key'),
        );
        self::assertSame(
            '6c1f9a2e-7b4d-4e85-9a3c-2d8e5f1b7a64',
            $dedicatedAccount->getLastResponse()?->idempotencyKey,
        );
        self::assertCount(2, $this->api->requests);
    }

    /**
     * Todos los parámetros son opcionales: sin ninguno (o con todos en null) el body es {} y la
     * cuenta acepta cualquier monto. Un null no viaja, y la metadata va siempre como objeto JSON
     * (también vacía, o con claves "0", "1"… como stdClass).
     */
    public function testDedicatedAccountCreateSendsOnlyWhatYouPass(): void
    {
        $accounts = $this->api->client()->dedicatedAccounts;
        $this->api->add(201, Fixtures::DEDICATED_ACCOUNT_ANY_AMOUNT);
        $dedicatedAccount = $accounts->create();
        self::assertSame('{}', $this->api->last()->body);
        self::assertSame('application/json', $this->api->last()->header('content-type'));
        self::assertMatchesRegularExpression(
            self::UUID_V4,
            $this->api->last()->header('idempotency-key') ?? '',
        );
        self::assertSame(
            [null, null, null, null, []],
            [
                $dedicatedAccount->alias,
                $dedicatedAccount->amount,
                $dedicatedAccount->description,
                $dedicatedAccount->external_reference,
                $dedicatedAccount->metadata,
            ],
        );

        $this->api->add(201, Fixtures::DEDICATED_ACCOUNT_ANY_AMOUNT);
        $accounts->create([
            'alias' => null,
            'amount' => null,
            'single_use' => null,
            'description' => null,
            'external_reference' => null,
            'metadata' => null,
        ]);
        self::assertSame('{}', $this->api->last()->body);

        $this->api->add(201, Fixtures::DEDICATED_ACCOUNT_ANY_AMOUNT);
        $accounts->create(['description' => 'Cuenta del cliente 8812', 'metadata' => []]);
        self::assertSame(
            '{"description":"Cuenta del cliente 8812","metadata":{}}',
            $this->api->last()->body,
        );

        $this->api->add(201, Fixtures::DEDICATED_ACCOUNT_ANY_AMOUNT);
        $accounts->create(['metadata' => (object) ['sku-1', 'sku-2']]);
        self::assertSame('{"metadata":{"0":"sku-1","1":"sku-2"}}', $this->api->last()->body);

        // Un 0 viaja tal cual: no es «cualquier monto» (eso es sin amount) y lo rechaza la API.
        $this->api->addError(
            400,
            'PARAMETER_INVALID',
            'amount tiene que ser un número con hasta 2 decimales (por ejemplo, 1500 o 1500.5).',
            ['field' => 'amount'],
        );
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $accounts->create(['amount' => 0]),
            errorCode: 'PARAMETER_INVALID',
        );
        self::assertSame('amount', $error->getParam());
        self::assertSame('{"amount":0}', $this->api->last()->body);
        self::assertCount(5, $this->api->requests);
    }

    /**
     * single_use, para una cuenta de un solo uso: viaja entre amount y description (el orden de la
     * API, aunque llegue en otro) y solo si lo pasás. true y false viajan tal cual (false, para la
     * API, es como no mandarlo) y un null no viaja. La cuenta vuelve active, con single_use en
     * true: la cerramos con la primera transferencia que aceptamos.
     */
    public function testDedicatedAccountCreateSingleUse(): void
    {
        $accounts = $this->api->client()->dedicatedAccounts;
        // La del ejemplo de la referencia, recién creada: todavía no la usaron.
        $created = [
            ...Fixtures::DEDICATED_ACCOUNT_SINGLE_USE,
            'status' => 'active',
            'closed_at' => null,
            'closed_by' => null,
        ];
        $this->api->add(201, $created);
        $dedicatedAccount = $accounts->create([
            'metadata' => ['cliente_id' => '9031'],
            'external_reference' => 'cliente-9031',
            'description' => 'Pago único del cliente 9031',
            'single_use' => true,
            'amount' => 45000,
            'alias' => 'socio.9031',
        ]);
        // El body en ASCII (la ú viaja escapada): el comienzo, crudo, y el resto, decodificado.
        self::assertStringStartsWith(
            '{"alias":"socio.9031","amount":45000,"single_use":true,"description":"Pago ',
            $this->api->last()->body ?? '',
        );
        self::assertSame(
            [
                'alias' => 'socio.9031',
                'amount' => 45000,
                'single_use' => true,
                'description' => 'Pago único del cliente 9031',
                'external_reference' => 'cliente-9031',
                'metadata' => ['cliente_id' => '9031'],
            ],
            $this->api->lastJson(),
        );
        self::assertSame(DedicatedAccount::class, $dedicatedAccount::class);
        self::assertSame($created, $dedicatedAccount->toArray());
        self::assertSame(
            [true, DedicatedAccount::STATUS_ACTIVE, null, null],
            [
                $dedicatedAccount->single_use,
                $dedicatedAccount->status,
                $dedicatedAccount->closed_at,
                $dedicatedAccount->closed_by,
            ],
        );

        // true y false viajan como booleanos JSON, en su lugar del body.
        $this->api->add(201, Fixtures::DEDICATED_ACCOUNT);
        $accounts->create([
            'description' => 'Cuenta del cliente 8812',
            'single_use' => false,
            'amount' => 45000,
        ]);
        self::assertSame(
            '{"amount":45000,"single_use":false,"description":"Cuenta del cliente 8812"}',
            $this->api->last()->body,
        );
        $this->api->add(201, Fixtures::DEDICATED_ACCOUNT_ANY_AMOUNT);
        $accounts->create(['single_use' => false]);
        self::assertSame('{"single_use":false}', $this->api->last()->body);
        $this->api->add(201, $created);
        $accounts->create(['single_use' => true]);
        self::assertSame('{"single_use":true}', $this->api->last()->body);

        // Un null no viaja: es como no pasarlo (sin nada más, el body es {}).
        $this->api->add(201, Fixtures::DEDICATED_ACCOUNT_ANY_AMOUNT);
        $accounts->create(['single_use' => null]);
        self::assertSame('{}', $this->api->last()->body);
        $this->api->add(201, Fixtures::DEDICATED_ACCOUNT);
        $accounts->create(['amount' => 45000, 'single_use' => null]);
        self::assertSame('{"amount":45000}', $this->api->last()->body);
        self::assertCount(6, $this->api->requests);
    }

    #[DataProvider('amountForms')]
    public function testDedicatedAccountAmountForms(
        int|float|string|\Stringable $amount,
        string $expected,
    ): void {
        $this->api->add(201, Fixtures::DEDICATED_ACCOUNT);
        $this->api->client()->dedicatedAccounts->create(['amount' => $amount]);
        self::assertSame('{"amount":' . $expected . '}', $this->api->last()->body);
    }

    /**
     * Lo que nunca puede andar falla antes de mandar nada: los parámetros en una lista, uno que no
     * es de la API (con «¿quisiste decir…?» en camelCase), una opción entre los parámetros, una
     * metadata que no es un objeto y un amount que no es un número.
     */
    public function testDedicatedAccountCreateRejectsWhatCannotWork(): void
    {
        $accounts = $this->api->client()->dedicatedAccounts;
        // Una lista: PHPStan la deja pasar (todos los parámetros son opcionales), el SDK no.
        self::assertThrows(
            \TypeError::class,
            static fn() => $accounts->create(['cliente.8812', 45000]),
            'dedicatedAccounts->create recibe un array con los nombres de los parámetros, como '
                . "['amount' => 45000, 'external_reference' => 'cliente-8812'], no una lista.",
        );
        // El cvu, el status y el titular los pone la API: no se mandan.
        foreach (['cvu', 'status', 'holder_name'] as $name) {
            self::assertThrows(
                \TypeError::class,
                static fn() => $accounts->create([$name => 'x']),
                "dedicatedAccounts->create no acepta \"{$name}\": los parámetros son alias, "
                    . 'amount, single_use, description, external_reference y metadata.',
            );
        }
        self::assertThrows(
            \TypeError::class,
            static fn() => $accounts->create(['externalReference' => 'cliente-8812']),
            'no acepta "externalReference" (¿quisiste decir external_reference?)',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $accounts->create(['singleUse' => true]),
            'no acepta "singleUse" (¿quisiste decir single_use?)',
        );
        foreach (['idempotency_key', 'idempotencyKey', 'api_key'] as $name) {
            self::assertThrows(
                \TypeError::class,
                static fn() => $accounts->create(['amount' => 45000, $name => 'k']),
                "dedicatedAccounts->create no acepta {$name} entre los parámetros: va en las "
                    . 'opciones',
            );
        }
        $error = self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $accounts->create(['metadata' => ['8812']]),
        );
        self::assertStringStartsWith(
            "metadata tiene que ser un array de string a string, como ['cliente_id' => '8812'], "
                . 'no una lista.',
            $error->getMessage(),
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $accounts->create(['amount' => true]),
            'amount no puede ser un bool',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $accounts->create(['amount' => '45.000,50']),
            'amount "45.000,50" no es un número',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $accounts->create([], ['idempotencyKey' => 'k']),
            'options no acepta "idempotencyKey" (¿quisiste decir idempotency_key?)',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $accounts->create([], ['idempotency_key' => 'con espacios']),
            'idempotency_key tiene que tener de 1 a 255 caracteres ASCII visibles',
        );
        self::assertSame([], $this->api->requests);
    }

    /**
     * El formato del alias, que single_use sea true o false, los largos, los montos y los textos
     * los valida la API, no el SDK: llegan tal como vinieron y vuelven con el campo en getParam().
     * Un alias que no está disponible es ALIAS_UNAVAILABLE (422), con alias en data.field.
     */
    public function testDedicatedAccountCreateLeavesTheRulesToTheApi(): void
    {
        $accounts = $this->api->client()->dedicatedAccounts;
        $alias = 'alias tiene que tener de 6 a 20 caracteres: letras sin tildes ni ñ, números, '
            . 'punto o guion, y empezar y terminar con una letra o un número.';
        // Un monto que no vale (de más o con más de 2 decimales) tiene un solo mensaje en la API.
        $amount = 'amount tiene que ser un número con hasta 2 decimales '
            . '(por ejemplo, 1500 o 1500.5).';
        // Los parámetros, el campo que vuelve en getParam() y el body tal como viajó (el SDK
        // nunca redondea ni corta: el monto en texto viaja como número JSON).
        $cases = [
            [['alias' => 'Cliente 8812'], 'alias', $alias, '{"alias":"Cliente 8812"}'],
            [['alias' => 'ab1'], 'alias', $alias, '{"alias":"ab1"}'],
            [['alias' => 'cliente_8812'], 'alias', $alias, '{"alias":"cliente_8812"}'],
            [['amount' => '100000000'], 'amount', $amount, '{"amount":100000000}'],
            [['amount' => '0.001'], 'amount', $amount, '{"amount":0.001}'],
        ];
        foreach ($cases as [$params, $field, $message, $body]) {
            $this->api->addError(400, 'PARAMETER_INVALID', $message, ['field' => $field]);
            $error = self::assertThrows(
                InvalidRequestException::class,
                static fn() => $accounts->create($params),
                $message,
                'PARAMETER_INVALID',
            );
            self::assertSame($field, $error->getParam());
            self::assertSame($body, $this->api->last()->body);
        }
        // single_use es un booleano JSON: "true", 1 o 0 (lo que haría alguien sin PHPStan) viajan
        // tal cual y los rechaza la API, con su mensaje.
        $singleUse = 'single_use tiene que ser true o false.';
        foreach ([['true', '"true"'], [1, '1'], [0, '0']] as [$value, $json]) {
            $this->api->addError(400, 'PARAMETER_INVALID', $singleUse, ['field' => 'single_use']);
            $error = self::assertThrows(
                InvalidRequestException::class,
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                static fn() => $accounts->create(['single_use' => $value]),
                $singleUse,
                'PARAMETER_INVALID',
            );
            self::assertSame('single_use', $error->getParam());
            self::assertSame('{"single_use":' . $json . '}', $this->api->last()->body);
        }
        $this->api->addError(
            422,
            'ALIAS_UNAVAILABLE',
            'Ese alias no está disponible. Probá con otro.',
            ['field' => 'alias'],
        );
        $error = self::assertThrows(
            UnprocessableEntityException::class,
            static fn() => $accounts->create(['alias' => 'cliente.8812']),
            'Ese alias no está disponible. Probá con otro.',
            'ALIAS_UNAVAILABLE',
        );
        self::assertSame(['field' => 'alias'], $error->getData());
        self::assertCount(9, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * Un 503 que se puede reintentar (TEMPORARILY_UNAVAILABLE, con Retry-After: 5: varias altas a
     * la vez) sale otra vez con la misma Idempotency-Key y el mismo body. BANK_UNAVAILABLE llega
     * con Retry-After: 120 (más de los 60 s que espera el SDK): una sola request, con la clave en
     * el error, porque reintentar sería otro intento. El tope diario (429 con data.limit en daily
     * y un Retry-After de más de 60 s), ALIAS_UNAVAILABLE y API_UNAVAILABLE tampoco se reintentan.
     */
    public function testDedicatedAccountCreateRetries(): void
    {
        $accounts = $this->api->client()->dedicatedAccounts;
        $params = ['amount' => 45000, 'external_reference' => 'cliente-8812'];
        $this->api->addError(503, 'TEMPORARILY_UNAVAILABLE', headers: ['Retry-After' => '5']);
        $this->api->add(201, Fixtures::DEDICATED_ACCOUNT);
        $dedicatedAccount = $accounts->create($params);
        self::assertSame(DedicatedAccount::STATUS_ACTIVE, $dedicatedAccount->status);
        self::assertSame([5.0], $this->sleeps);
        [$first, $second] = $this->api->requests;
        self::assertSame($first->header('idempotency-key'), $second->header('idempotency-key'));
        self::assertSame($first->body, $second->body);

        $this->api->addError(
            503,
            'BANK_UNAVAILABLE',
            'No pudimos completar la operación. Probá de nuevo en unos minutos.',
            null,
            ['Retry-After' => '120'],
        );
        $error = self::assertThrows(
            ApiException::class,
            static fn() => $accounts->create($params, ['idempotency_key' => 'cuenta-8812']),
            errorCode: 'BANK_UNAVAILABLE',
        );
        self::assertSame(ApiException::class, $error::class);
        self::assertSame([503, 120.0], [$error->getHttpStatus(), $error->getRetryAfter()]);
        self::assertSame('cuenta-8812', $error->getIdempotencyKey());
        self::assertCount(3, $this->api->requests);

        $this->api->addError(
            429,
            'RATE_LIMITED',
            'Hiciste demasiadas requests. Esperá unos segundos y probá de nuevo.',
            ['limit' => 'daily'],
            ['Retry-After' => '41234'],
        );
        $error = self::assertThrows(
            RateLimitException::class,
            static fn() => $accounts->create($params),
            errorCode: 'RATE_LIMITED',
        );
        self::assertSame(41234.0, $error->getRetryAfter());
        self::assertSame(['limit' => 'daily'], $error->getData());
        $this->api->addError(422, 'ALIAS_UNAVAILABLE', data: ['field' => 'alias']);
        self::assertThrows(
            UnprocessableEntityException::class,
            static fn() => $accounts->create(['alias' => 'cliente.8812']),
            errorCode: 'ALIAS_UNAVAILABLE',
        );
        $this->api->addError(503, 'API_UNAVAILABLE');
        self::assertThrows(
            ApiException::class,
            static fn() => $accounts->create($params),
            errorCode: 'API_UNAVAILABLE',
        );
        self::assertCount(6, $this->api->requests);
        self::assertSame([5.0], $this->sleeps);
    }

    /** GET /v1/dedicated_accounts/:cvu: sin body, sin Idempotency-Key y con el CVU en la ruta. */
    public function testDedicatedAccountRetrieve(): void
    {
        $this->api->add(200, Fixtures::DEDICATED_ACCOUNT_CLOSED);
        $dedicatedAccount = $this->api->client()->dedicatedAccounts->retrieve(
            Fixtures::DEDICATED_ACCOUNT_CVU,
        );
        self::assertSame(DedicatedAccount::class, $dedicatedAccount::class);
        self::assertSame(
            [DedicatedAccount::STATUS_CLOSED, DedicatedAccount::CLOSED_BY_ACCOUNT],
            [$dedicatedAccount->status, $dedicatedAccount->closed_by],
        );
        $request = $this->api->last();
        self::assertSame(
            ['GET', '/v1/dedicated_accounts/' . Fixtures::DEDICATED_ACCOUNT_CVU],
            [$request->method, $request->path],
        );
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertNull($request->header('idempotency-key'));
        self::assertNull($request->header('content-type'));
        self::assertNull($request->body);
        self::assertSame([], $request->query);
    }

    /**
     * POST /v1/dedicated_accounts/:cvu/close, sin body y con su Idempotency-Key (una nueva por
     * llamada, si no pasás la tuya). Cerrar una cerrada la devuelve igual.
     */
    public function testDedicatedAccountClose(): void
    {
        $accounts = $this->api->client()->dedicatedAccounts;
        $path = '/v1/dedicated_accounts/' . Fixtures::DEDICATED_ACCOUNT_CVU . '/close';
        $this->api->add(200, Fixtures::DEDICATED_ACCOUNT_CLOSED);
        $closed = $accounts->close(Fixtures::DEDICATED_ACCOUNT_CVU);
        self::assertSame(DedicatedAccount::class, $closed::class);
        self::assertSame(
            [DedicatedAccount::STATUS_CLOSED, '2026-10-24T18:40:00Z', 'account'],
            [$closed->status, $closed->closed_at, $closed->closed_by],
        );
        $this->api->add(200, Fixtures::DEDICATED_ACCOUNT_CLOSED);
        $this->api->add(200, Fixtures::DEDICATED_ACCOUNT_CLOSED);
        $accounts->close(Fixtures::DEDICATED_ACCOUNT_CVU);
        $accounts->close(
            Fixtures::DEDICATED_ACCOUNT_CVU,
            ['idempotency_key' => 'b8e2d4f6-1a3c-4b57-8d9e-0f2a4c6e8b13'],
        );
        $keys = [];
        foreach ($this->api->requests as $request) {
            self::assertSame(['POST', $path], [$request->method, $request->path]);
            self::assertNull($request->body);
            self::assertNull($request->header('content-type'));
            self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
            $keys[] = $request->header('idempotency-key') ?? '';
        }
        foreach (array_slice($keys, 0, 2) as $key) {
            self::assertMatchesRegularExpression(self::UUID_V4, $key);
        }
        self::assertNotSame($keys[0], $keys[1]);
        self::assertSame('b8e2d4f6-1a3c-4b57-8d9e-0f2a4c6e8b13', $keys[2]);
    }

    /**
     * Una de un solo uso, ya usada: retrieve la trae closed, con closed_by en single_use, y
     * cerrarla (sin body, como cualquier close) la devuelve como está.
     */
    public function testDedicatedAccountSingleUseAlreadyUsed(): void
    {
        $path = '/v1/dedicated_accounts/' . Fixtures::DEDICATED_ACCOUNT_SINGLE_USE_CVU;
        $this->api->add(200, Fixtures::DEDICATED_ACCOUNT_SINGLE_USE);
        $used = $this->api->client()->dedicatedAccounts->retrieve(
            Fixtures::DEDICATED_ACCOUNT_SINGLE_USE_CVU,
        );
        self::assertSame(
            [true, DedicatedAccount::STATUS_CLOSED, DedicatedAccount::CLOSED_BY_SINGLE_USE],
            [$used->single_use, $used->status, $used->closed_by],
        );
        self::assertSame(['GET', $path], [$this->api->last()->method, $this->api->last()->path]);
        $this->api->add(200, Fixtures::DEDICATED_ACCOUNT_SINGLE_USE);
        $closed = $used->close();
        self::assertSame(Fixtures::DEDICATED_ACCOUNT_SINGLE_USE, $closed->toArray());
        self::assertSame(
            ['POST', $path . '/close'],
            [$this->api->last()->method, $this->api->last()->path],
        );
        self::assertNull($this->api->last()->body);
        self::assertCount(2, $this->api->requests);
    }

    /**
     * El CVU, como cualquier id: nunca vacío ni "." o "..", y codificado en la ruta. Sus dígitos
     * los valida la API: uno que no tiene 22 dígitos viaja igual y vuelve como
     * DEDICATED_ACCOUNT_NOT_FOUND, como uno que no es tuyo.
     */
    public function testDedicatedAccountCvusAreEncodedAndNeverEmpty(): void
    {
        $accounts = $this->api->client()->dedicatedAccounts;
        $notFound = 'No encontramos esa cuenta dedicada.';
        $this->api->addError(404, 'DEDICATED_ACCOUNT_NOT_FOUND', $notFound);
        self::assertThrows(
            NotFoundException::class,
            static fn() => $accounts->retrieve('../' . Fixtures::DEDICATED_ACCOUNT_CVU),
            $notFound,
            'DEDICATED_ACCOUNT_NOT_FOUND',
        );
        self::assertSame(
            '/v1/dedicated_accounts/..%2F' . Fixtures::DEDICATED_ACCOUNT_CVU,
            $this->api->last()->path,
        );
        $this->api->addError(404, 'DEDICATED_ACCOUNT_NOT_FOUND', $notFound);
        self::assertThrows(
            NotFoundException::class,
            static fn() => $accounts->close('1234'),
            errorCode: 'DEDICATED_ACCOUNT_NOT_FOUND',
        );
        self::assertSame('/v1/dedicated_accounts/1234/close', $this->api->last()->path);
        $calls = [
            static fn(string $cvu): mixed => $accounts->retrieve($cvu),
            static fn(string $cvu): mixed => $accounts->close($cvu),
            static fn(string $cvu): mixed => DedicatedAccount::constructFrom(
                ['object' => 'dedicated_account', 'cvu' => $cvu],
            )->close(),
        ];
        $invalid = [
            ['   ', 'cvu no puede estar vacío.'],
            ['.', 'cvu no puede ser "." ni "..".'],
            ['..', 'cvu no puede ser "." ni "..".'],
        ];
        foreach ($calls as $call) {
            foreach ($invalid as [$cvu, $message]) {
                self::assertThrows(\ValueError::class, static fn() => $call($cvu), $message);
            }
        }
        foreach (array_slice($calls, 0, 2) as $call) {
            self::assertThrows(
                \ValueError::class,
                static fn() => $call(''),
                'cvu no puede estar vacío.',
            );
        }
        self::assertThrows(
            \ValueError::class,
            static fn() => $accounts->retrieve(
                Fixtures::DEDICATED_ACCOUNT_CVU,
                ['idempotency_key' => 'k'],
            ),
            'La Idempotency-Key solo va en los POST.',
        );
        self::assertCount(2, $this->api->requests);
    }

    /**
     * @return iterable<string, array{
     *     \Closure(RayaClient): mixed,
     *     int,
     *     string,
     *     array<string, string>|null,
     *     class-string<RayaException>,
     * }>
     */
    public static function dedicatedAccountErrors(): iterable
    {
        $create = static fn(RayaClient $client): mixed => $client->dedicatedAccounts->create(
            ['amount' => 45000, 'external_reference' => 'cliente-8812'],
        );
        $retrieve = static fn(RayaClient $client): mixed => $client->dedicatedAccounts->retrieve(
            Fixtures::DEDICATED_ACCOUNT_CVU,
        );
        $close = static fn(RayaClient $client): mixed => $client->dedicatedAccounts->close(
            Fixtures::DEDICATED_ACCOUNT_CVU,
        );
        // Tu cuenta todavía no tiene las cuentas dedicadas habilitadas.
        yield 'API_NOT_ENABLED' => [
            $create,
            403,
            'API_NOT_ENABLED',
            null,
            PermissionDeniedException::class,
        ];
        // Sin tu negocio configurado (solo al crear).
        yield 'MERCHANT_NOT_CONFIGURED' => [
            $create,
            403,
            'MERCHANT_NOT_CONFIGURED',
            null,
            PermissionDeniedException::class,
        ];
        yield 'DEDICATED_ACCOUNT_NOT_FOUND en retrieve' => [
            $retrieve,
            404,
            'DEDICATED_ACCOUNT_NOT_FOUND',
            null,
            NotFoundException::class,
        ];
        yield 'DEDICATED_ACCOUNT_NOT_FOUND en close' => [
            $close,
            404,
            'DEDICATED_ACCOUNT_NOT_FOUND',
            null,
            NotFoundException::class,
        ];
        yield 'ALIAS_UNAVAILABLE' => [
            static fn(RayaClient $client): mixed => $client->dedicatedAccounts->create(
                ['alias' => 'cliente.8812'],
            ),
            422,
            'ALIAS_UNAVAILABLE',
            ['field' => 'alias'],
            UnprocessableEntityException::class,
        ];
        yield 'PARAMETER_UNKNOWN en close' => [
            $close,
            400,
            'PARAMETER_UNKNOWN',
            ['field' => 'reason'],
            InvalidRequestException::class,
        ];
        // La misma clave con otro alta (o con un cierre): una clave por operación.
        yield 'IDEMPOTENCY_KEY_REUSED en create' => [
            $create,
            409,
            'IDEMPOTENCY_KEY_REUSED',
            null,
            IdempotencyException::class,
        ];
        yield 'IDEMPOTENCY_KEY_REUSED en close' => [
            $close,
            409,
            'IDEMPOTENCY_KEY_REUSED',
            null,
            IdempotencyException::class,
        ];
    }

    /**
     * @param \Closure(RayaClient): mixed $call
     * @param array<string, string>|null $data
     * @param class-string<RayaException> $class
     */
    #[DataProvider('dedicatedAccountErrors')]
    public function testDedicatedAccountErrors(
        \Closure $call,
        int $status,
        string $code,
        ?array $data,
        string $class,
    ): void {
        $this->api->addError($status, $code, 'Mensaje de prueba.', $data);
        $client = $this->api->client();
        $error = self::assertThrows($class, static fn() => $call($client), errorCode: $code);
        self::assertSame($class, $error::class);
        self::assertSame($status, $error->getHttpStatus());
        self::assertSame('Mensaje de prueba.', $error->getMessage());
        self::assertSame($data, $error->getData());
        self::assertCount(1, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * Todavía no están disponibles en un sandbox: con la clave secreta de prueba, las 3 llamadas
     * responden 403 SANDBOX_NOT_SUPPORTED (y el SDK no las frena: lo decide la API).
     */
    public function testDedicatedAccountsSandboxNotSupported(): void
    {
        $message = 'Este endpoint todavía no está disponible en un sandbox.';
        $accounts = $this->api->client(Fixtures::SANDBOX_KEY)->dedicatedAccounts;
        $calls = [
            static fn(): mixed => $accounts->create(['amount' => 45000]),
            static fn(): mixed => $accounts->retrieve(Fixtures::DEDICATED_ACCOUNT_CVU),
            static fn(): mixed => $accounts->close(Fixtures::DEDICATED_ACCOUNT_CVU),
        ];
        foreach ($calls as $call) {
            $this->api->addError(403, 'SANDBOX_NOT_SUPPORTED', $message);
            self::assertThrows(
                PermissionDeniedException::class,
                $call,
                $message,
                'SANDBOX_NOT_SUPPORTED',
            );
            self::assertSame(
                'Bearer ' . Fixtures::SANDBOX_KEY,
                $this->api->last()->header('authorization'),
            );
        }
        self::assertCount(3, $this->api->requests);
    }

    // --- Conciliación: dónde está una transferencia, con la clave secreta ---------------------

    /**
     * POST /v1/reconciliations: el COELSA ID solo en el body, con la clave secreta y los headers
     * de cualquier POST, salvo la Idempotency-Key (es solo una consulta: la API no la usa).
     * Vuelve 200 con la conciliación: acá, una transferencia que ya está en un pago (listed), con
     * el Payment donde quedó.
     */
    public function testReconciliationCreate(): void
    {
        $this->api->add(200, Fixtures::RECONCILIATION_LISTED_PAYMENT);
        $reconciliation = $this->api->client()->reconciliations->create(
            ['coelsa_id' => Fixtures::RECONCILIATION_COELSA_ID],
        );
        self::assertSame(Reconciliation::class, $reconciliation::class);
        self::assertSame(Fixtures::RECONCILIATION_LISTED_PAYMENT, $reconciliation->toArray());
        self::assertSame(
            [
                'reconciliation',
                Fixtures::RECONCILIATION_COELSA_ID,
                Reconciliation::STATUS_LISTED,
                Reconciliation::DESTINATION_PAYMENT,
            ],
            [
                $reconciliation->object,
                $reconciliation->coelsa_id,
                $reconciliation->status,
                $reconciliation->destination,
            ],
        );
        self::assertSame(
            [null, null, null],
            [
                $reconciliation->dedicated_account,
                $reconciliation->transfer,
                $reconciliation->returned,
            ],
        );
        // El pago donde quedó, con su clase y las de sus objetos, como en payments->retrieve().
        $payment = $reconciliation->listed;
        self::assertSame(Payment::class, get_debug_type($payment));
        self::assertInstanceOf(Payment::class, $payment);
        self::assertSame(
            [Fixtures::PAYMENT_ID, Payment::STATUS_SUCCEEDED, 15000, null],
            [$payment->id, $payment->status, $payment->amount_received, $payment->merchant],
        );
        self::assertSame(Payment\Payer::class, get_debug_type($payment->payer));
        self::assertSame(Payment\BankTransfer::class, get_debug_type($payment->bank_transfer));
        self::assertSame(['cliente_id' => '8812'], $payment->metadata);
        self::assertSame(Fixtures::RECONCILIATION_LISTED_PAYMENT['listed'], $payment->toArray());

        $request = $this->api->last();
        self::assertSame(
            ['POST', 'https://api.raya.cash/v1/reconciliations'],
            [$request->method, $request->url],
        );
        // El COELSA ID va en el body: nunca en la ruta ni en la query.
        self::assertSame('{"coelsa_id":"M8R2T5W1Z4C7F0H3K6N9PQ"}', $request->body);
        self::assertSame([], $request->query);
        self::assertSame(
            ['Authorization', 'Accept', 'User-Agent', 'Content-Type'],
            array_keys($request->headers()),
        );
        self::assertSame('Bearer ' . Fixtures::TEST_KEY, $request->header('authorization'));
        self::assertSame('application/json', $request->header('accept'));
        self::assertSame('application/json', $request->header('content-type'));
        self::assertStringStartsWith(
            'rayacash-php/' . RayaCash::VERSION . ' PHP/',
            $request->header('user-agent') ?? '',
        );
        self::assertNull($request->header('idempotency-key'));
        $response = $reconciliation->getLastResponse();
        self::assertNotNull($response);
        self::assertSame(
            ['req_test00000000000000000001', 200, null],
            [$response->requestId, $response->httpStatus, $response->idempotencyKey],
        );
        // El pago es parte de la respuesta: no trae una propia.
        self::assertNull($payment->getLastResponse());

        // Las opciones de siempre, por llamada: la clave de otra cuenta, el timeout y los
        // reintentos. Una opción en null no cuenta, tampoco la idempotency_key.
        $this->api->add(200, Fixtures::RECONCILIATION_NOT_FOUND);
        $this->api->client()->reconciliations->create(
            ['coelsa_id' => 'Z9X8C7V6B5N4M3L2K1J0HG'],
            [
                'api_key' => Fixtures::OTHER_KEY,
                'timeout' => 5,
                'max_network_retries' => 0,
                'idempotency_key' => null,
            ],
        );
        $request = $this->api->last();
        self::assertSame('Bearer ' . Fixtures::OTHER_KEY, $request->header('authorization'));
        self::assertSame([5.0, 5.0], [$request->timeout, $request->connectTimeout]);
        self::assertSame('{"coelsa_id":"Z9X8C7V6B5N4M3L2K1J0HG"}', $request->body);
        self::assertNull($request->header('idempotency-key'));
        self::assertCount(2, $this->api->requests);
    }

    /**
     * Los 7 ejemplos de la referencia, con la clase de listed (la de su "object"), de transfer y
     * de returned (o null, donde no corresponde).
     *
     * @return iterable<string, array{
     *     array<string, mixed>,
     *     class-string|null,
     *     class-string|null,
     *     class-string|null,
     * }>
     */
    public static function reconciliations(): iterable
    {
        yield 'listed en un pago' => [
            Fixtures::RECONCILIATION_LISTED_PAYMENT,
            Payment::class,
            null,
            null,
        ];
        yield 'listed en tu cuenta' => [
            Fixtures::RECONCILIATION_LISTED_ACCOUNT,
            Transfer::class,
            null,
            null,
        ];
        yield 'listed en una cuenta dedicada' => [
            Fixtures::RECONCILIATION_LISTED_DEDICATED_ACCOUNT,
            DedicatedAccountTransfer::class,
            null,
            null,
        ];
        yield 'received en un pago' => [
            Fixtures::RECONCILIATION_RECEIVED_PAYMENT,
            null,
            Reconciliation\Transfer::class,
            null,
        ];
        yield 'received en una cuenta dedicada' => [
            Fixtures::RECONCILIATION_RECEIVED_DEDICATED_ACCOUNT,
            null,
            Reconciliation\Transfer::class,
            null,
        ];
        yield 'returned en un pago' => [
            Fixtures::RECONCILIATION_RETURNED_PAYMENT,
            null,
            Reconciliation\Transfer::class,
            Reconciliation\Returned::class,
        ];
        yield 'not_found' => [Fixtures::RECONCILIATION_NOT_FOUND, null, null, null];
    }

    /**
     * Cada ejemplo vuelve como una Reconciliation con las 8 claves, siempre y en el orden de la
     * API, y con la clase que le toca a cada objeto de adentro; el COELSA ID viajó solo en el
     * body y sin Idempotency-Key.
     *
     * @param array<string, mixed> $json
     * @param class-string|null $listed
     * @param class-string|null $transfer
     * @param class-string|null $returned
     */
    #[DataProvider('reconciliations')]
    public function testReconciliationExamples(
        array $json,
        ?string $listed,
        ?string $transfer,
        ?string $returned,
    ): void {
        $coelsaId = $json['coelsa_id'];
        self::assertIsString($coelsaId);
        $this->api->add(200, $json);
        $reconciliation = $this->api->client()->reconciliations->create(['coelsa_id' => $coelsaId]);
        self::assertSame(Reconciliation::class, $reconciliation::class);
        self::assertSame(
            [
                'object',
                'coelsa_id',
                'status',
                'destination',
                'dedicated_account',
                'transfer',
                'listed',
                'returned',
            ],
            array_keys($reconciliation->toArray()),
        );
        self::assertSame($json, $reconciliation->toArray());
        self::assertSame(
            json_encode($json, JSON_THROW_ON_ERROR),
            json_encode($reconciliation, JSON_THROW_ON_ERROR),
        );
        self::assertSame(
            [$listed ?? 'null', $transfer ?? 'null', $returned ?? 'null'],
            [
                get_debug_type($reconciliation->listed),
                get_debug_type($reconciliation->transfer),
                get_debug_type($reconciliation->returned),
            ],
        );
        // Sin id: una conciliación no se guarda.
        self::assertFalse(isset($reconciliation->id));
        $request = $this->api->last();
        self::assertSame(['POST', '/v1/reconciliations'], [$request->method, $request->path]);
        self::assertSame(['coelsa_id' => $coelsaId], $this->api->lastJson());
        self::assertNull($request->header('idempotency-key'));
    }

    /**
     * Lo que no está en ninguna lista: received y returned, con lo que dice la red de
     * transferencias (Reconciliation\Transfer) y la devolución (Reconciliation\Returned), con el
     * CVU de la cuenta dedicada en dedicated_account; y not_found, que no es un error: un 200 con
     * todo lo demás en null.
     */
    public function testReconciliationOutsideTheLists(): void
    {
        $reconciliations = $this->api->client()->reconciliations;
        $this->api->add(200, Fixtures::RECONCILIATION_RECEIVED_DEDICATED_ACCOUNT);
        $received = $reconciliations->create(['coelsa_id' => 'H5J2K8L4M1N7P3Q9R6S0TU']);
        self::assertSame(
            [
                Reconciliation::STATUS_RECEIVED,
                Reconciliation::DESTINATION_DEDICATED_ACCOUNT,
                Fixtures::DEDICATED_ACCOUNT_CVU,
            ],
            [$received->status, $received->destination, $received->dedicated_account],
        );
        self::assertSame(
            [45000, '2026-10-24T16:03:27Z', 'Juan Ejemplo'],
            [
                $received->transfer?->amount,
                $received->transfer?->created_at,
                $received->transfer?->payer_name,
            ],
        );
        self::assertSame([null, null], [$received->listed, $received->returned]);

        $this->api->add(200, Fixtures::RECONCILIATION_RETURNED_PAYMENT);
        $returned = $reconciliations->create(['coelsa_id' => 'Q2W8E4R6T1Y9U3I7O5P0AS']);
        self::assertSame(
            [Reconciliation::STATUS_RETURNED, Reconciliation::DESTINATION_PAYMENT, null],
            [$returned->status, $returned->destination, $returned->dedicated_account],
        );
        self::assertSame(
            [
                Reconciliation\Returned::STATUS_RETURNED,
                Reconciliation\Returned::REASON_EXPIRED_UNPAID,
                '2026-10-25T15:40:03Z',
            ],
            [
                $returned->returned?->status,
                $returned->returned?->reason,
                $returned->returned?->returned_at,
            ],
        );
        self::assertSame(
            [15000, 'María Ejemplo'],
            [$returned->transfer?->amount, $returned->transfer?->payer_name],
        );

        $this->api->add(200, Fixtures::RECONCILIATION_NOT_FOUND);
        $notFound = $reconciliations->create(['coelsa_id' => 'Z9X8C7V6B5N4M3L2K1J0HG']);
        self::assertSame(
            ['Z9X8C7V6B5N4M3L2K1J0HG', Reconciliation::STATUS_NOT_FOUND],
            [$notFound->coelsa_id, $notFound->status],
        );
        self::assertSame(
            [null, null, null, null, null],
            [
                $notFound->destination,
                $notFound->dedicated_account,
                $notFound->transfer,
                $notFound->listed,
                $notFound->returned,
            ],
        );
        // Los campos en null están (no faltan): leerlos no falla, aunque isset() dé false.
        self::assertFalse(isset($notFound->destination));
        self::assertArrayHasKey('destination', $notFound->toArray());
        self::assertCount(3, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * coelsa_id viaja tal como vino: con espacios y en minúsculas (la API los saca y lo pasa a
     * mayúsculas, y así vuelve). Su formato lo valida la API, no el SDK: vacío, de otro largo,
     * solo dígitos (un CBU), el de una transferencia simulada en un sandbox o con letras que no
     * son ASCII vuelven como PARAMETER_INVALID, con coelsa_id en getParam() y el mensaje de la
     * API. Un 400 no se reintenta.
     */
    public function testReconciliationSendsTheIdAsGivenAndLeavesTheFormatToTheApi(): void
    {
        $reconciliations = $this->api->client()->reconciliations;
        $this->api->add(200, Fixtures::RECONCILIATION_RECEIVED_PAYMENT);
        $reconciliation = $reconciliations->create(
            ['coelsa_id' => ' m8r2 t5w1 z4c7 f0h3 k6n9 pq '],
        );
        self::assertSame(
            '{"coelsa_id":" m8r2 t5w1 z4c7 f0h3 k6n9 pq "}',
            $this->api->last()->body,
        );
        self::assertSame(Fixtures::RECONCILIATION_COELSA_ID, $reconciliation->coelsa_id);

        $format = 'coelsa_id tiene que tener 22 letras y números.';
        $digits = 'coelsa_id tiene que tener 22 letras y números: eso parece un CBU, un CVU o un '
            . 'número de operación.';
        $sandbox = 'coelsa_id es de una transferencia simulada en un sandbox, no de una '
            . 'transferencia real.';
        $cases = [
            ['', $format, '""'],
            ['   ', $format, '"   "'],
            ['M8R2T5W1Z4C7F0H3K6N9P', $format, '"M8R2T5W1Z4C7F0H3K6N9P"'],
            ['M8R2T5W1Z4C7F0H3K6N9PÑ', $format, '"M8R2T5W1Z4C7F0H3K6N9P\u00d1"'],
            ['0000123360268641645335', $digits, '"0000123360268641645335"'],
            ['SBX-M8R2T5W1Z4C7F0H3K6N9PQ', $sandbox, '"SBX-M8R2T5W1Z4C7F0H3K6N9PQ"'],
        ];
        foreach ($cases as [$coelsaId, $message, $json]) {
            $this->api->addError(400, 'PARAMETER_INVALID', $message, ['field' => 'coelsa_id']);
            $error = self::assertThrows(
                InvalidRequestException::class,
                static fn() => $reconciliations->create(['coelsa_id' => $coelsaId]),
                $message,
                'PARAMETER_INVALID',
            );
            self::assertSame(InvalidRequestException::class, $error::class);
            self::assertSame(['coelsa_id', 400], [$error->getParam(), $error->getHttpStatus()]);
            self::assertSame('{"coelsa_id":' . $json . '}', $this->api->last()->body);
        }
        self::assertCount(7, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * Lo que nunca puede andar falla antes de mandar nada: una idempotency_key (en las opciones o
     * entre los parámetros: es solo una consulta), un coelsa_id que falta o no es un string, los
     * parámetros en una lista, uno que no es de la API (con «¿quisiste decir…?» en camelCase),
     * una opción entre los parámetros y la clave pública.
     */
    public function testReconciliationRejectsWhatCannotWork(): void
    {
        $reconciliations = $this->api->client()->reconciliations;
        $params = ['coelsa_id' => Fixtures::RECONCILIATION_COELSA_ID];
        // Sin Idempotency-Key: es solo una consulta. Ni en las opciones…
        self::assertThrows(
            \TypeError::class,
            static fn() => $reconciliations->create($params, ['idempotency_key' => 'k']),
            'reconciliations->create no acepta idempotency_key: no lleva Idempotency-Key, es solo '
                . 'una consulta (no acredita ni devuelve nada).',
        );
        // …ni entre los parámetros (con un mensaje que no la manda a las opciones).
        foreach (['idempotency_key', 'idempotencyKey'] as $name) {
            $error = self::assertThrows(
                \TypeError::class,
                static fn() => $reconciliations->create([...$params, $name => 'k']),
            );
            self::assertSame(
                "reconciliations->create no acepta {$name} entre los parámetros: no lleva "
                    . 'Idempotency-Key, es solo una consulta (no acredita ni devuelve nada).',
                $error->getMessage(),
            );
        }
        // coelsa_id es obligatorio y es un string (el formato lo valida la API).
        $notAString = [
            'sin coelsa_id' => [[], 'null'],
            'en null' => [['coelsa_id' => null], 'null'],
            'un int' => [['coelsa_id' => 8812], 'int'],
            'una lista' => [['coelsa_id' => [Fixtures::RECONCILIATION_COELSA_ID]], 'array'],
            'un objeto' => [['coelsa_id' => new \stdClass()], 'stdClass'],
        ];
        foreach ($notAString as $case => [$given, $type]) {
            $error = self::assertThrows(
                \TypeError::class,
                // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
                static fn() => $reconciliations->create($given),
            );
            self::assertSame(
                'coelsa_id tiene que ser un string con el COELSA ID de la transferencia (22 '
                    . "letras y números, como 'M8R2T5W1Z4C7F0H3K6N9PQ'), no {$type}.",
                $error->getMessage(),
                $case,
            );
        }
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (una lista, a propósito)
            static fn() => $reconciliations->create([Fixtures::RECONCILIATION_COELSA_ID]),
            'reconciliations->create recibe un array con los nombres de los parámetros, como '
                . "['coelsa_id' => 'M8R2T5W1Z4C7F0H3K6N9PQ'], no una lista.",
        );
        // coelsa_id es el único parámetro: ni en camelCase ni con el nombre del dashboard.
        self::assertThrows(
            \TypeError::class,
            static fn() => $reconciliations->create([...$params, 'coelsaId' => 'x']),
            'reconciliations->create no acepta "coelsaId" (¿quisiste decir coelsa_id?): los '
                . 'parámetros son coelsa_id.',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $reconciliations->create([...$params, 'id_coelsa' => 'x']),
            'reconciliations->create no acepta "id_coelsa": los parámetros son coelsa_id.',
        );
        // La clave va en las opciones, como en los demás métodos.
        self::assertThrows(
            \TypeError::class,
            static fn() => $reconciliations->create([...$params, 'api_key' => Fixtures::OTHER_KEY]),
            'reconciliations->create no acepta api_key entre los parámetros: va en las opciones',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $reconciliations->create($params, ['maxNetworkRetries' => 0]),
            'options no acepta "maxNetworkRetries" (¿quisiste decir max_network_retries?)',
        );
        // La clave pública no sirve: es para Raya.js.
        self::assertThrows(
            AuthenticationException::class,
            static fn() => $reconciliations->create(
                $params,
                ['api_key' => 'raya_pk_live_' . str_repeat('a', 48)],
            ),
            errorCode: 'API_KEY_PUBLISHABLE_NOT_ALLOWED',
        );
        self::assertSame([], $this->api->requests);
    }

    /**
     * Sin Idempotency-Key, un corte se reintenta igual (es solo una consulta: repetirla no cambia
     * nada) y el error no dice que se reintente con la misma. BANK_UNAVAILABLE (503, con
     * Retry-After: 5: no pudimos consultar la red de transferencias) y TEMPORARILY_UNAVAILABLE
     * se reintentan como cualquier 503, y un 429, después de su Retry-After; ninguno lleva clave.
     */
    public function testReconciliationRetriesWithoutAnIdempotencyKey(): void
    {
        $params = ['coelsa_id' => Fixtures::RECONCILIATION_COELSA_ID];
        $this->api->failWith(TransportException::network('sin red'));
        $reconciliations = $this->api->client(config: ['max_network_retries' => 0])
            ->reconciliations;
        $error = self::assertThrows(
            ApiConnectionException::class,
            static fn() => $reconciliations->create($params),
            errorCode: 'NETWORK_ERROR',
        );
        self::assertSame(
            'No pudimos conectarnos con la API de Raya (sin red).',
            $error->getMessage(),
        );
        self::assertNull($error->getIdempotencyKey());

        $bank = 'No pudimos completar la operación. Probá de nuevo en unos minutos.';
        $reconciliations = $this->api->client()->reconciliations;
        $this->api->failWith(TransportException::network('sin red'));
        $this->api->addError(503, 'BANK_UNAVAILABLE', $bank, null, ['Retry-After' => '5']);
        $this->api->add(200, Fixtures::RECONCILIATION_RECEIVED_PAYMENT);
        $reconciliation = $reconciliations->create($params);
        self::assertSame(Reconciliation::STATUS_RECEIVED, $reconciliation->status);
        self::assertSame([0.5, 5.0], $this->sleeps);

        // Si sigue sin poder consultarla: el error después de los 2 reintentos, sin clave.
        for ($i = 0; $i < 3; $i++) {
            $this->api->addError(503, 'BANK_UNAVAILABLE', $bank, null, ['Retry-After' => '5']);
        }
        $error = self::assertThrows(
            ApiException::class,
            static fn() => $reconciliations->create($params),
            $bank,
            'BANK_UNAVAILABLE',
        );
        self::assertSame(ApiException::class, $error::class);
        self::assertSame([503, 5.0, null], [
            $error->getHttpStatus(),
            $error->getRetryAfter(),
            $error->getIdempotencyKey(),
        ]);

        $this->api->addError(503, 'TEMPORARILY_UNAVAILABLE', headers: ['Retry-After' => '5']);
        $this->api->addError(429, 'RATE_LIMITED', headers: ['Retry-After' => '2']);
        $this->api->add(200, Fixtures::RECONCILIATION_NOT_FOUND);
        self::assertSame(
            Reconciliation::STATUS_NOT_FOUND,
            $reconciliations->create($params)->status,
        );
        self::assertSame([0.5, 5.0, 5.0, 5.0, 5.0, 2.0], $this->sleeps);
        self::assertCount(10, $this->api->requests);
        foreach ($this->api->requests as $request) {
            self::assertSame(['POST', '/v1/reconciliations'], [$request->method, $request->path]);
            self::assertSame('{"coelsa_id":"M8R2T5W1Z4C7F0H3K6N9PQ"}', $request->body);
            self::assertNull($request->header('idempotency-key'));
        }
    }

    /**
     * @return iterable<string, array{
     *     int,
     *     string,
     *     array<string, string>|null,
     *     class-string<RayaException>,
     * }>
     */
    public static function reconciliationErrors(): iterable
    {
        yield 'PARAMETER_INVALID' => [
            400,
            'PARAMETER_INVALID',
            ['field' => 'coelsa_id'],
            InvalidRequestException::class,
        ];
        yield 'API_KEY_INVALID' => [401, 'API_KEY_INVALID', null, AuthenticationException::class];
        // Tu cuenta todavía no tiene la API habilitada.
        yield 'API_NOT_ENABLED' => [403, 'API_NOT_ENABLED', null, PermissionDeniedException::class];
        // Una API que todavía no tiene la ruta: el 404 de una ruta que no existe.
        yield 'NOT_FOUND' => [404, 'NOT_FOUND', null, NotFoundException::class];
        // El mantenimiento (503 API_UNAVAILABLE) no se reintenta.
        yield 'API_UNAVAILABLE' => [503, 'API_UNAVAILABLE', null, ApiException::class];
    }

    /**
     * Los errores, con la clase de su status y sin reintentos (ninguno es un código nuevo).
     *
     * @param array<string, string>|null $data
     * @param class-string<RayaException> $class
     */
    #[DataProvider('reconciliationErrors')]
    public function testReconciliationErrors(
        int $status,
        string $code,
        ?array $data,
        string $class,
    ): void {
        $this->api->addError($status, $code, 'Mensaje de prueba.', $data);
        $reconciliations = $this->api->client()->reconciliations;
        $error = self::assertThrows(
            $class,
            static fn() => $reconciliations->create(
                ['coelsa_id' => Fixtures::RECONCILIATION_COELSA_ID],
            ),
            errorCode: $code,
        );
        self::assertSame($class, $error::class);
        self::assertSame($status, $error->getHttpStatus());
        self::assertSame('Mensaje de prueba.', $error->getMessage());
        self::assertSame($data, $error->getData());
        self::assertNull($error->getIdempotencyKey());
        self::assertCount(1, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * Todavía no está disponible en un sandbox: con la clave secreta de prueba responde 403
     * SANDBOX_NOT_SUPPORTED. Y va con tu clave secreta: el access_token de una cuenta conectada
     * no sirve (401 API_KEY_INVALID). El SDK no frena ninguno de los dos: lo decide la API.
     */
    public function testReconciliationNeedsYourLiveSecretKey(): void
    {
        $params = ['coelsa_id' => Fixtures::RECONCILIATION_COELSA_ID];
        $message = 'Este endpoint todavía no está disponible en un sandbox.';
        $this->api->addError(403, 'SANDBOX_NOT_SUPPORTED', $message);
        $sandbox = $this->api->client(Fixtures::SANDBOX_KEY)->reconciliations;
        self::assertThrows(
            PermissionDeniedException::class,
            static fn() => $sandbox->create($params),
            $message,
            'SANDBOX_NOT_SUPPORTED',
        );
        self::assertSame(
            'Bearer ' . Fixtures::SANDBOX_KEY,
            $this->api->last()->header('authorization'),
        );

        $this->api->addError(401, 'API_KEY_INVALID');
        $connected = $this->api->client(Fixtures::ACCESS_TOKEN)->reconciliations;
        self::assertThrows(
            AuthenticationException::class,
            static fn() => $connected->create($params),
            errorCode: 'API_KEY_INVALID',
        );
        self::assertSame(
            'Bearer ' . Fixtures::ACCESS_TOKEN,
            $this->api->last()->header('authorization'),
        );
        self::assertCount(2, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * Otro tipo de objeto conocido no se puede devolver: INVALID_RESPONSE («…no es una
     * conciliación»), con la respuesta y sin Idempotency-Key. Sin "object", se arma una
     * Reconciliation.
     */
    public function testReconciliationOtherObjectIsAnInvalidResponse(): void
    {
        $reconciliations = $this->api->client()->reconciliations;
        $params = ['coelsa_id' => Fixtures::RECONCILIATION_COELSA_ID];
        // El pago de adentro de un listed no es la conciliación.
        $this->api->add(200, Fixtures::PAYMENT_SUCCEEDED);
        $error = self::assertThrows(
            ApiException::class,
            static fn() => $reconciliations->create($params),
            'La API respondió algo que no es una conciliación.',
            'INVALID_RESPONSE',
        );
        self::assertSame(
            [200, 'req_test00000000000000000001', null],
            [$error->getHttpStatus(), $error->getRequestId(), $error->getIdempotencyKey()],
        );
        self::assertSame(
            json_encode(Fixtures::PAYMENT_SUCCEEDED, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            $error->getHttpBody(),
        );

        $withoutObject = Fixtures::RECONCILIATION_NOT_FOUND;
        unset($withoutObject['object']);
        $this->api->add(200, $withoutObject);
        $reconciliation = $reconciliations->create($params);
        self::assertSame(Reconciliation::class, $reconciliation::class);
        self::assertSame(Reconciliation::STATUS_NOT_FOUND, $reconciliation->status);
        self::assertCount(2, $this->api->requests);
    }

    // --- Sandbox: los test helpers, con la clave secreta de prueba ----------------------------

    /**
     * POST /v1/test/payments/:id/simulate_transfer, con la clave secreta de prueba en
     * Authorization y sin Idempotency-Key: sin amount, sin body (el monto exacto); con amount,
     * {"amount": …} como número JSON.
     */
    public function testSandboxSimulateTransfer(): void
    {
        $sandbox = $this->api->client(Fixtures::SANDBOX_KEY);
        $path = '/v1/test/payments/' . Fixtures::SANDBOX_PAYMENT_ID . '/simulate_transfer';

        $this->api->add(200, Fixtures::SANDBOX_PAYMENT_SUCCEEDED);
        $payment = $sandbox->testHelpers->payments->simulateTransfer(Fixtures::SANDBOX_PAYMENT_ID);
        self::assertSame(Payment::class, $payment::class);
        self::assertSame(['succeeded', 2500], [$payment->status, $payment->amount_received]);
        self::assertSame('Pagador de prueba', $payment->payer?->name);
        self::assertSame(Fixtures::SANDBOX_ALIAS, $payment->bank_transfer->alias);
        $request = $this->api->last();
        self::assertSame(
            ['POST', "https://api.raya.cash{$path}"],
            [$request->method, $request->url],
        );
        self::assertSame('Bearer ' . Fixtures::SANDBOX_KEY, $request->header('authorization'));
        // Sin amount no va body, como en un reembolso, y nunca Idempotency-Key.
        self::assertNull($request->body);
        self::assertNull($request->header('content-type'));
        self::assertNull($request->header('idempotency-key'));
        self::assertArrayNotHasKey('Idempotency-Key', $request->headers());
        $response = $payment->getLastResponse();
        self::assertNotNull($response);
        self::assertSame(['req_test00000000000000000001', null], [
            $response->requestId,
            $response->idempotencyKey,
        ]);

        // Con menos que el pago: failed, con amount_mismatch (sin el reembolso automático).
        $this->api->add(200, Fixtures::SANDBOX_PAYMENT_FAILED);
        $failed = $sandbox->testHelpers->payments->simulateTransfer(
            Fixtures::SANDBOX_PAYMENT_ID,
            ['amount' => 1000],
        );
        self::assertSame(
            ['failed', Payment::FAILURE_CODE_AMOUNT_MISMATCH, 1000, null],
            [$failed->status, $failed->failure_code, $failed->amount_received, $failed->paid_at],
        );
        $request = $this->api->last();
        self::assertSame(['POST', $path], [$request->method, $request->path]);
        self::assertSame('{"amount":1000}', $request->body);
        self::assertSame(['amount' => 1000], $this->api->lastJson());
        self::assertSame('application/json', $request->header('content-type'));
        self::assertNull($request->header('idempotency-key'));

        // Con más: succeeded, con lo simulado en amount_received.
        $this->api->add(200, Fixtures::SANDBOX_PAYMENT_OVERPAID);
        $overpaid = $sandbox->testHelpers->payments->simulateTransfer(
            Fixtures::SANDBOX_PAYMENT_ID,
            ['amount' => '4000.00'],
        );
        self::assertSame(['succeeded', 4000], [$overpaid->status, $overpaid->amount_received]);
        self::assertSame('{"amount":4000}', $this->api->last()->body);

        // amount en null es como no mandarlo; las opciones de siempre valen.
        $this->api->add(200, Fixtures::SANDBOX_PAYMENT_SUCCEEDED);
        $sandbox->testHelpers->payments->simulateTransfer(
            Fixtures::SANDBOX_PAYMENT_ID,
            ['amount' => null],
            ['timeout' => 5, 'max_network_retries' => 0],
        );
        $request = $this->api->last();
        self::assertNull($request->body);
        self::assertNull($request->header('idempotency-key'));
        self::assertSame([5.0, 5.0], [$request->timeout, $request->connectTimeout]);
        self::assertCount(4, $this->api->requests);
    }

    /**
     * Un pago de monto abierto no tiene monto exacto: sin amount, la API responde
     * PARAMETER_MISSING (el SDK no sabe si el pago es de monto abierto y manda lo de siempre, sin
     * body). Con amount, succeeded por lo simulado, nunca failed.
     */
    public function testSandboxSimulateTransferOfAnOpenAmountPaymentNeedsAnAmount(): void
    {
        $sandbox = $this->api->client(Fixtures::SANDBOX_KEY);
        $this->api->add(201, Fixtures::SANDBOX_PAYMENT_OPEN_PENDING);
        $payment = $sandbox->payments->create(['description' => 'Donación']);
        self::assertNull($payment->amount);
        self::assertSame(
            'https://raya.cash/sandbox/pay/' . Fixtures::SANDBOX_PAYMENT_ID,
            $payment->checkout_url,
        );

        $this->api->addError(
            400,
            'PARAMETER_MISSING',
            'Falta el parámetro amount.',
            ['field' => 'amount'],
        );
        $error = self::assertThrows(
            InvalidRequestException::class,
            static fn() => $sandbox->testHelpers->payments->simulateTransfer($payment->id),
            errorCode: 'PARAMETER_MISSING',
        );
        self::assertSame(['amount', 400], [$error->getParam(), $error->getHttpStatus()]);
        self::assertNull($this->api->last()->body);

        $this->api->add(200, Fixtures::SANDBOX_PAYMENT_OPEN_SUCCEEDED);
        $paid = $sandbox->testHelpers->payments->simulateTransfer(
            $payment->id,
            ['amount' => '1500.50'],
        );
        self::assertSame('{"amount":1500.5}', $this->api->last()->body);
        self::assertNull($this->api->last()->header('idempotency-key'));
        self::assertSame(Payment::class, $paid::class);
        self::assertSame(
            [Payment::STATUS_SUCCEEDED, null, 1500.5, 1500.5],
            [$paid->status, $paid->failure_code, $paid->amount, $paid->amount_received],
        );
        self::assertSame(Fixtures::SANDBOX_PAYMENT_OPEN_SUCCEEDED, $paid->toArray());
        self::assertCount(3, $this->api->requests); // el 400 no se reintenta
    }

    /**
     * En PHP el nombre de un parámetro es parte de la API (los argumentos con nombre): las
     * opciones se llaman $options en todos los métodos de servicio, también en el helper.
     */
    public function testSandboxSimulateTransferTakesTheOptionsByName(): void
    {
        $this->api->add(200, Fixtures::SANDBOX_PAYMENT_SUCCEEDED);
        $this->api->client(Fixtures::SANDBOX_KEY)->testHelpers->payments->simulateTransfer(
            Fixtures::SANDBOX_PAYMENT_ID,
            options: ['timeout' => 5, 'max_network_retries' => 0],
        );
        $request = $this->api->last();
        self::assertSame([5.0, 5.0], [$request->timeout, $request->connectTimeout]);
        self::assertNull($request->body);

        $names = [];
        foreach (glob(dirname(__DIR__) . '/src/Service/*.php') ?: [] as $file) {
            $class = 'RayaCash\\Service\\' . basename($file, '.php');
            if (str_starts_with(basename($file), 'Checkout')) {
                continue; // los alias deprecados de la 1.1.0: son las mismas clases de Connect
            }
            if (!class_exists($class)) {
                self::fail($class);
            }
            $methods = (new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC);
            foreach ($methods as $method) {
                foreach ($method->getParameters() as $parameter) {
                    if (str_starts_with($parameter->getName(), 'opt')) {
                        $names["{$class}::{$method->getName()}"] = $parameter->getName();
                    }
                }
            }
        }
        self::assertArrayHasKey(
            'RayaCash\Service\SandboxPaymentHelpersService::simulateTransfer',
            $names,
        );
        self::assertArrayHasKey('RayaCash\Service\ReconciliationService::create', $names);
        self::assertSame(array_fill_keys(array_keys($names), 'options'), $names);
    }

    #[DataProvider('amountForms')]
    public function testSandboxSimulateTransferAmountForms(
        int|float|string|\Stringable $amount,
        string $expected,
    ): void {
        $this->api->add(200, Fixtures::SANDBOX_PAYMENT_OVERPAID);
        $this->api->client(Fixtures::SANDBOX_KEY)->testHelpers->payments->simulateTransfer(
            Fixtures::SANDBOX_PAYMENT_ID,
            ['amount' => $amount],
        );
        self::assertSame('{"amount":' . $expected . '}', $this->api->last()->body);
    }

    /**
     * El id de un pago de Raya Connect de una app del sandbox, con la clave secreta de prueba de
     * la cuenta dueña de la app: devuelve el ConnectOrder (el registro de clases sigue a
     * "object").
     */
    public function testSandboxSimulateTransferOfAConnectOrder(): void
    {
        $this->api->add(200, Fixtures::SANDBOX_ORDER_SUCCEEDED);
        $sandbox = $this->api->client(Fixtures::SANDBOX_KEY);
        $order = $sandbox->testHelpers->payments->simulateTransfer(Fixtures::SANDBOX_ORDER_ID);
        self::assertSame(ConnectOrder::class, $order::class);
        self::assertInstanceOf(ConnectOrder::class, $order);
        self::assertSame(
            ['succeeded', 10, 1490, Fixtures::SANDBOX_TEST_USER_ID],
            [$order->status, $order->fee, $order->net_amount, $order->account],
        );
        self::assertInstanceOf(ConnectOrder\Payer::class, $order->payer);
        self::assertSame('Pagador de prueba', $order->payer->name);
        $request = $this->api->last();
        self::assertSame(
            ['POST', '/v1/test/payments/' . Fixtures::SANDBOX_ORDER_ID . '/simulate_transfer'],
            [$request->method, $request->path],
        );
        self::assertSame('Bearer ' . Fixtures::SANDBOX_KEY, $request->header('authorization'));
        self::assertNull($request->header('idempotency-key'));
    }

    /**
     * Los errores propios, con su clase por status y sin reintentos: 404 PAYMENT_NOT_FOUND, 409
     * PAYMENT_NOT_PENDING (con el estado en getData()) y 403 SANDBOX_ONLY con una clave real.
     */
    public function testSandboxSimulateTransferErrors(): void
    {
        $payments = $this->api->client(Fixtures::SANDBOX_KEY)->testHelpers->payments;
        $this->api->addError(404, 'PAYMENT_NOT_FOUND', 'No encontramos ese pago.');
        $error = self::assertThrows(
            NotFoundException::class,
            static fn() => $payments->simulateTransfer(Fixtures::PAYMENT_ID),
            'No encontramos ese pago.',
            'PAYMENT_NOT_FOUND',
        );
        self::assertSame(NotFoundException::class, $error::class);
        self::assertNull($error->getIdempotencyKey());

        $message = 'Solo podés simular la transferencia de un pago pendiente.';
        $this->api->addError(409, 'PAYMENT_NOT_PENDING', $message, ['status' => 'succeeded']);
        $error = self::assertThrows(
            ConflictException::class,
            static fn() => $payments->simulateTransfer(Fixtures::SANDBOX_PAYMENT_ID),
            $message,
            'PAYMENT_NOT_PENDING',
        );
        // Un ConflictException y no un IdempotencyException: el código no es IDEMPOTENCY_KEY_*.
        self::assertSame(ConflictException::class, $error::class);
        self::assertSame(['status' => 'succeeded'], $error->getData());
        self::assertSame(409, $error->getHttpStatus());
        self::assertNull($error->getIdempotencyKey());

        // Con una clave real, la API responde 403 SANDBOX_ONLY.
        $message = 'Este endpoint solo funciona en un sandbox: usá una credencial de prueba.';
        $this->api->addError(403, 'SANDBOX_ONLY', $message);
        $live = $this->api->client()->testHelpers->payments;
        $error = self::assertThrows(
            PermissionDeniedException::class,
            static fn() => $live->simulateTransfer(Fixtures::PAYMENT_ID),
            $message,
            'SANDBOX_ONLY',
        );
        self::assertSame(PermissionDeniedException::class, $error::class);
        self::assertSame(
            'Bearer ' . Fixtures::TEST_KEY,
            $this->api->last()->header('authorization'),
        );
        self::assertCount(3, $this->api->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * Sin Idempotency-Key, un corte se reintenta igual (como oauth->token), y el error no dice
     * que se reintente con la misma. Si el intento cortado llegó, el reintento da
     * PAYMENT_NOT_PENDING: el pago ya se simuló.
     */
    public function testSandboxSimulateTransferRetriesWithoutAnIdempotencyKey(): void
    {
        $this->api->failWith(TransportException::network('sin red'));
        $payments = $this->api->client(Fixtures::SANDBOX_KEY, ['max_network_retries' => 0])
            ->testHelpers->payments;
        $error = self::assertThrows(
            ApiConnectionException::class,
            static fn() => $payments->simulateTransfer(Fixtures::SANDBOX_PAYMENT_ID),
            errorCode: 'NETWORK_ERROR',
        );
        self::assertSame(
            'No pudimos conectarnos con la API de Raya (sin red).',
            $error->getMessage(),
        );
        self::assertNull($error->getIdempotencyKey());

        $this->api->failWith(TransportException::network('sin red'));
        $this->api->addError(409, 'PAYMENT_NOT_PENDING', data: ['status' => 'succeeded']);
        $payments = $this->api->client(Fixtures::SANDBOX_KEY)->testHelpers->payments;
        self::assertThrows(
            ConflictException::class,
            static fn() => $payments->simulateTransfer(Fixtures::SANDBOX_PAYMENT_ID),
            errorCode: 'PAYMENT_NOT_PENDING',
        );
        self::assertCount(3, $this->api->requests);
        self::assertCount(1, $this->sleeps);
        foreach ($this->api->requests as $request) {
            self::assertNull($request->header('idempotency-key'));
        }
    }

    /**
     * Otro tipo de objeto conocido no se puede devolver: INVALID_RESPONSE, con la respuesta. Sin
     * "object", se arma un Payment.
     */
    public function testSandboxSimulateTransferOtherObjectIsAnInvalidResponse(): void
    {
        $payments = $this->api->client(Fixtures::SANDBOX_KEY)->testHelpers->payments;
        $this->api->add(200, Fixtures::TRANSFER_INBOUND);
        $error = self::assertThrows(
            ApiException::class,
            static fn() => $payments->simulateTransfer(Fixtures::SANDBOX_PAYMENT_ID),
            'La API respondió algo que no es un pago ni un pago de Connect.',
            'INVALID_RESPONSE',
        );
        self::assertSame(
            [200, 'req_test00000000000000000001', null],
            [$error->getHttpStatus(), $error->getRequestId(), $error->getIdempotencyKey()],
        );
        self::assertSame(
            json_encode(Fixtures::TRANSFER_INBOUND, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            $error->getHttpBody(),
        );

        $this->api->add(200, ['id' => Fixtures::SANDBOX_PAYMENT_ID, 'status' => 'succeeded']);
        $payment = $payments->simulateTransfer(Fixtures::SANDBOX_PAYMENT_ID);
        self::assertSame(Payment::class, $payment::class);
        self::assertCount(2, $this->api->requests);
    }

    public function testSandboxSimulateTransferRejectsWhatCannotWork(): void
    {
        $payments = $this->api->client(Fixtures::SANDBOX_KEY)->testHelpers->payments;
        $id = Fixtures::SANDBOX_PAYMENT_ID;
        // Sin Idempotency-Key: un pago se simula una sola vez. Ni en las opciones…
        self::assertThrows(
            \TypeError::class,
            static fn() => $payments->simulateTransfer($id, [], ['idempotency_key' => 'k']),
            'testHelpers->payments->simulateTransfer no acepta idempotency_key: no lleva '
                . 'Idempotency-Key, un pago se simula una sola vez (repetirlo responde '
                . 'PAYMENT_NOT_PENDING).',
        );
        // …ni entre los parámetros (con un mensaje que no la manda a las opciones).
        foreach (['idempotency_key', 'idempotencyKey'] as $name) {
            $error = self::assertThrows(
                \TypeError::class,
                static fn() => $payments->simulateTransfer($id, [$name => 'k']),
            );
            self::assertSame(
                "testHelpers->payments->simulateTransfer no acepta {$name} entre los parámetros: "
                    . 'no lleva Idempotency-Key, un pago se simula una sola vez (repetirlo '
                    . 'responde PAYMENT_NOT_PENDING).',
                $error->getMessage(),
            );
        }
        // amount es el único parámetro, y es un monto.
        self::assertThrows(
            \TypeError::class,
            static fn() => $payments->simulateTransfer($id, ['monto' => 1500]),
            'testHelpers->payments->simulateTransfer no acepta "monto": los parámetros son '
                . 'amount.',
        );
        self::assertThrows(
            \TypeError::class,
            static fn() => $payments->simulateTransfer($id, [1500]),
            'testHelpers->payments->simulateTransfer recibe un array con los nombres de los '
                . "parámetros, como ['amount' => 1500], no una lista.",
        );
        self::assertThrows(
            \TypeError::class,
            // @phpstan-ignore argument.type (lo que haría alguien sin PHPStan)
            static fn() => $payments->simulateTransfer($id, ['amount' => true]),
            'amount no puede ser un bool',
        );
        // La clave va en las opciones, como en los demás métodos.
        self::assertThrows(
            \TypeError::class,
            static fn() => $payments->simulateTransfer($id, ['api_key' => Fixtures::SANDBOX_KEY]),
            'testHelpers->payments->simulateTransfer no acepta api_key entre los parámetros: va '
                . 'en las opciones',
        );
        // El id, como en payments->retrieve().
        self::assertThrows(
            \ValueError::class,
            static fn() => $payments->simulateTransfer(' '),
            'paymentId no puede estar vacío.',
        );
        self::assertThrows(
            \ValueError::class,
            static fn() => $payments->simulateTransfer('..'),
            'paymentId no puede ser "." ni "..".',
        );
        // La clave pública no sirve: es para Raya.js.
        self::assertThrows(
            AuthenticationException::class,
            static fn() => $payments->simulateTransfer(
                $id,
                [],
                ['api_key' => 'raya_pk_test_' . str_repeat('a', 48)],
            ),
            errorCode: 'API_KEY_PUBLISHABLE_NOT_ALLOWED',
        );
        self::assertSame([], $this->api->requests);
    }

    public function testErrorsComeWithTheRequestId(): void
    {
        $this->api->addError(422, 'INSUFFICIENT_BALANCE', 'El monto supera tu saldo disponible.');
        $client = $this->api->client();
        $error = self::assertThrows(
            UnprocessableEntityException::class,
            static fn() => $client->transfers->create(
                ['amount' => 10 ** 9, 'destination' => 'alias.prueba'],
                ['idempotency_key' => 'k'],
            ),
        );
        self::assertSame('INSUFFICIENT_BALANCE', $error->getErrorCode());
        self::assertSame('req_test00000000000000000001', $error->getRequestId());
        self::assertSame('k', $error->getIdempotencyKey());
        self::assertCount(1, $this->api->requests); // los 4xx no se reintentan
    }

    /**
     * PHP descarta en silencio los argumentos de más: retrieve($id, [], $opciones) mandaría la
     * request sin esas opciones (con la clave de otra cuenta, por ejemplo). Acá fallan antes.
     * PHPStan no los marca (func_num_args() vuelve variádico al método): solo queda este chequeo.
     *
     * @return iterable<string, array{\Closure(RayaClient): mixed, string}>
     */
    public static function extraArguments(): iterable
    {
        $options = ['api_key' => Fixtures::OTHER_KEY];
        $params = ['amount' => 1, 'destination' => 'x'];
        $key = ['idempotency_key' => 'k'];
        yield 'balance->retrieve' => [
            static fn(RayaClient $client): mixed => $client->balance->retrieve([], $options),
            'balance->retrieve recibe 1 argumento (options), no 2: las opciones van en el '
                . "primero, como ['api_key' => …].",
        ];
        yield 'transfers->create' => [
            static fn(RayaClient $client): mixed => $client->transfers->create(
                $params,
                $key,
                $options,
            ),
            'transfers->create recibe 2 argumentos (params y options), no 3: las opciones van en '
                . "el segundo, como ['api_key' => …].",
        ];
        yield 'transfers->retrieve' => [
            static fn(RayaClient $client): mixed => $client->transfers->retrieve('t', [], $options),
            'transfers->retrieve recibe 2 argumentos (transferId y options), no 3: las opciones '
                . "van en el segundo, como ['api_key' => …].",
        ];
        yield 'transfers->list' => [
            static fn(RayaClient $client): mixed => $client->transfers->list([], [], $options),
            'transfers->list recibe 2 argumentos (params y options), no 3: las opciones van en '
                . "el segundo, como ['api_key' => …].",
        ];
        yield 'payments->create' => [
            static fn(RayaClient $client): mixed => $client->payments->create(
                $params,
                [],
                $options,
            ),
            'payments->create recibe 2 argumentos (params y options), no 3: las opciones van en '
                . "el segundo, como ['api_key' => …].",
        ];
        yield 'payments->retrieve' => [
            static fn(RayaClient $client): mixed => $client->payments->retrieve('p', [], $options),
            'payments->retrieve recibe 2 argumentos (paymentId y options), no 3: las opciones '
                . "van en el segundo, como ['api_key' => …].",
        ];
        yield 'payments->refund' => [
            static fn(RayaClient $client): mixed => $client->payments->refund('p', [], $options),
            'payments->refund recibe 2 argumentos (paymentId y options), no 3: las opciones van '
                . "en el segundo, como ['api_key' => …].",
        ];
        yield 'oauth->token' => [
            static fn(RayaClient $client): mixed => $client->oauth->token(
                self::TOKEN_PARAMS,
                [],
                $options,
            ),
            'oauth->token recibe 2 argumentos (params y options), no 3: las opciones van en el '
                . "segundo, como ['api_key' => …].",
        ];
        yield 'users->retrieve' => [
            static fn(RayaClient $client): mixed => $client->users->retrieve('u', [], $options),
            'users->retrieve recibe 2 argumentos (userId y options), no 3: las opciones van en el '
                . "segundo, como ['api_key' => …].",
        ];
        yield 'connect->orders->create' => [
            static fn(RayaClient $client): mixed => $client->connect->orders->create(
                ['items' => [self::ITEM]],
                [],
                $options,
            ),
            'connect->orders->create recibe 2 argumentos (params y options), no 3: las opciones '
                . "van en el segundo, como ['api_key' => …].",
        ];
        yield 'connect->orders->retrieve' => [
            static fn(RayaClient $client): mixed => $client->connect->orders->retrieve(
                'c',
                [],
                $options,
            ),
            'connect->orders->retrieve recibe 2 argumentos (orderId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'connect->orders->refund' => [
            static fn(RayaClient $client): mixed => $client->connect->orders->refund(
                'c',
                [],
                $options,
            ),
            'connect->orders->refund recibe 2 argumentos (orderId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'connect->payouts->create' => [
            static fn(RayaClient $client): mixed => $client->connect->payouts->create(
                $params,
                $key,
                $options,
            ),
            'connect->payouts->create recibe 2 argumentos (params y options), no 3: las opciones '
                . "van en el segundo, como ['api_key' => …].",
        ];
        yield 'connect->payouts->retrieve' => [
            static fn(RayaClient $client): mixed => $client->connect->payouts->retrieve(
                'p',
                [],
                $options,
            ),
            'connect->payouts->retrieve recibe 2 argumentos (payoutId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'connect->payouts->list' => [
            static fn(RayaClient $client): mixed => $client->connect->payouts->list(
                [],
                [],
                $options,
            ),
            'connect->payouts->list recibe 2 argumentos (params y options), no 3: las opciones '
                . "van en el segundo, como ['api_key' => …].",
        ];
        yield 'identity->verifications->create' => [
            static fn(RayaClient $client): mixed => $client->identity->verifications->create(
                ['type' => 'document'],
                [],
                $options,
            ),
            'identity->verifications->create recibe 2 argumentos (params y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'identity->verifications->retrieve' => [
            static fn(RayaClient $client): mixed => $client->identity->verifications->retrieve(
                'idv_x',
                [],
                $options,
            ),
            'identity->verifications->retrieve recibe 2 argumentos (verificationId y options), no '
                . "3: las opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'identity->verifications->list' => [
            static fn(RayaClient $client): mixed => $client->identity->verifications->list(
                [],
                [],
                $options,
            ),
            'identity->verifications->list recibe 2 argumentos (params y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'identity->verifications->cancel' => [
            static fn(RayaClient $client): mixed => $client->identity->verifications->cancel(
                'idv_x',
                [],
                $options,
            ),
            'identity->verifications->cancel recibe 2 argumentos (verificationId y options), no 3: '
                . "las opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'identity->verifications->files' => [
            static fn(RayaClient $client): mixed => $client->identity->verifications->files(
                'idv_x',
                [],
                $options,
            ),
            'identity->verifications->files recibe 2 argumentos (verificationId y options), no 3: '
                . "las opciones van en el segundo, como ['api_key' => …].",
        ];
        $person = ['identity_verification' => Fixtures::VERIFICATION_ID];
        yield 'psp->customers->create' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->create(
                $person,
                [],
                $options,
            ),
            'psp->customers->create recibe 2 argumentos (params y options), no 3: las opciones '
                . "van en el segundo, como ['api_key' => …].",
        ];
        yield 'psp->customers->retrieve' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->retrieve(
                'pspc_x',
                [],
                $options,
            ),
            'psp->customers->retrieve recibe 2 argumentos (customerId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'psp->customers->list' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->list([], [], $options),
            'psp->customers->list recibe 2 argumentos (params y options), no 3: las opciones van '
                . "en el segundo, como ['api_key' => …].",
        ];
        yield 'psp->customers->retrieveBalance' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->retrieveBalance(
                'pspc_x',
                [],
                $options,
            ),
            'psp->customers->retrieveBalance recibe 2 argumentos (customerId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'psp->customers->block' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->block(
                'pspc_x',
                [],
                $options,
            ),
            'psp->customers->block recibe 2 argumentos (customerId y options), no 3: las opciones '
                . "van en el segundo, como ['api_key' => …].",
        ];
        yield 'psp->customers->unblock' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->unblock(
                'pspc_x',
                [],
                $options,
            ),
            'psp->customers->unblock recibe 2 argumentos (customerId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'psp->customers->close' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->close(
                'pspc_x',
                [],
                $options,
            ),
            'psp->customers->close recibe 2 argumentos (customerId y options), no 3: las opciones '
                . "van en el segundo, como ['api_key' => …].",
        ];
        yield 'psp->customers->recreate' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->recreate(
                'pspc_x',
                [],
                $options,
            ),
            'psp->customers->recreate recibe 2 argumentos (customerId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'psp->transfers->create' => [
            static fn(RayaClient $client): mixed => $client->psp->transfers->create(
                ['customer' => 'pspc_x', 'amount' => 1, 'destination' => 'x'],
                $key,
                $options,
            ),
            'psp->transfers->create recibe 2 argumentos (params y options), no 3: las opciones van '
                . "en el segundo, como ['api_key' => …].",
        ];
        yield 'psp->transfers->retrieve' => [
            static fn(RayaClient $client): mixed => $client->psp->transfers->retrieve(
                'pspt_x',
                [],
                $options,
            ),
            'psp->transfers->retrieve recibe 2 argumentos (transferId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'psp->transfers->list' => [
            static fn(RayaClient $client): mixed => $client->psp->transfers->list([], [], $options),
            'psp->transfers->list recibe 2 argumentos (params y options), no 3: las opciones van '
                . "en el segundo, como ['api_key' => …].",
        ];
        yield 'psp->balance->retrieve' => [
            static fn(RayaClient $client): mixed => $client->psp->balance->retrieve([], $options),
            'psp->balance->retrieve recibe 1 argumento (options), no 2: las opciones van en el '
                . "primero, como ['api_key' => …].",
        ];
        yield 'invoices->create' => [
            static fn(RayaClient $client): mixed => $client->invoices->create(
                ['dni' => Fixtures::INVOICE_DNI, 'amount' => 15000],
                $key,
                $options,
            ),
            'invoices->create recibe 2 argumentos (params y options), no 3: las opciones van en el '
                . "segundo, como ['api_key' => …].",
        ];
        yield 'invoices->retrieve' => [
            static fn(RayaClient $client): mixed => $client->invoices->retrieve(
                'inv_x',
                [],
                $options,
            ),
            'invoices->retrieve recibe 2 argumentos (invoiceId y options), no 3: las opciones van '
                . "en el segundo, como ['api_key' => …].",
        ];
        yield 'invoices->list' => [
            static fn(RayaClient $client): mixed => $client->invoices->list([], [], $options),
            'invoices->list recibe 2 argumentos (params y options), no 3: las opciones van en el '
                . "segundo, como ['api_key' => …].",
        ];
        $merchant = ['name' => 'Panadería Ejemplo', 'descriptor' => 'X', 'tax_id' => '1'];
        yield 'payments->merchants->create' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->create(
                $merchant,
                [],
                $options,
            ),
            'payments->merchants->create recibe 2 argumentos (params y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'payments->merchants->retrieve' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->retrieve(
                'mch_x',
                [],
                $options,
            ),
            'payments->merchants->retrieve recibe 2 argumentos (merchantId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'payments->merchants->list' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->list(
                [],
                [],
                $options,
            ),
            'payments->merchants->list recibe 2 argumentos (params y options), no 3: las opciones '
                . "van en el segundo, como ['api_key' => …].",
        ];
        yield 'payments->merchants->deactivate' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->deactivate(
                'mch_x',
                [],
                $options,
            ),
            'payments->merchants->deactivate recibe 2 argumentos (merchantId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'payments->merchants->reactivate' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->reactivate(
                'mch_x',
                [],
                $options,
            ),
            'payments->merchants->reactivate recibe 2 argumentos (merchantId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'dedicatedAccounts->create' => [
            static fn(RayaClient $client): mixed => $client->dedicatedAccounts->create(
                ['amount' => 45000],
                [],
                $options,
            ),
            'dedicatedAccounts->create recibe 2 argumentos (params y options), no 3: las opciones '
                . "van en el segundo, como ['api_key' => …].",
        ];
        yield 'dedicatedAccounts->retrieve' => [
            static fn(RayaClient $client): mixed => $client->dedicatedAccounts->retrieve(
                Fixtures::DEDICATED_ACCOUNT_CVU,
                [],
                $options,
            ),
            'dedicatedAccounts->retrieve recibe 2 argumentos (cvu y options), no 3: las opciones '
                . "van en el segundo, como ['api_key' => …].",
        ];
        yield 'dedicatedAccounts->close' => [
            static fn(RayaClient $client): mixed => $client->dedicatedAccounts->close(
                Fixtures::DEDICATED_ACCOUNT_CVU,
                [],
                $options,
            ),
            'dedicatedAccounts->close recibe 2 argumentos (cvu y options), no 3: las opciones van '
                . "en el segundo, como ['api_key' => …].",
        ];
        yield 'reconciliations->create' => [
            static fn(RayaClient $client): mixed => $client->reconciliations->create(
                ['coelsa_id' => Fixtures::RECONCILIATION_COELSA_ID],
                [],
                $options,
            ),
            'reconciliations->create recibe 2 argumentos (params y options), no 3: las opciones '
                . "van en el segundo, como ['api_key' => …].",
        ];
        yield 'products->create' => [
            static fn(RayaClient $client): mixed => $client->products->create(
                ['name' => 'Remera negra', 'unit_price' => 15000],
                [],
                $options,
            ),
            'products->create recibe 2 argumentos (params y options), no 3: las opciones van en el '
                . "segundo, como ['api_key' => …].",
        ];
        yield 'products->retrieve' => [
            static fn(RayaClient $client): mixed => $client->products->retrieve(
                'prod_x',
                [],
                $options,
            ),
            'products->retrieve recibe 2 argumentos (productId y options), no 3: las opciones van '
                . "en el segundo, como ['api_key' => …].",
        ];
        yield 'products->list' => [
            static fn(RayaClient $client): mixed => $client->products->list([], [], $options),
            'products->list recibe 2 argumentos (params y options), no 3: las opciones van en el '
                . "segundo, como ['api_key' => …].",
        ];
        yield 'paymentLinks->create' => [
            static fn(RayaClient $client): mixed => $client->paymentLinks->create(
                ['items' => [['product' => 'prod_x']]],
                [],
                $options,
            ),
            'paymentLinks->create recibe 2 argumentos (params y options), no 3: las opciones van '
                . "en el segundo, como ['api_key' => …].",
        ];
        yield 'paymentLinks->retrieve' => [
            static fn(RayaClient $client): mixed => $client->paymentLinks->retrieve(
                'plink_x',
                [],
                $options,
            ),
            'paymentLinks->retrieve recibe 2 argumentos (paymentLinkId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        yield 'paymentLinks->list' => [
            static fn(RayaClient $client): mixed => $client->paymentLinks->list([], [], $options),
            'paymentLinks->list recibe 2 argumentos (params y options), no 3: las opciones van en '
                . "el segundo, como ['api_key' => …].",
        ];
        yield 'paymentLinks->delete' => [
            static fn(RayaClient $client): mixed => $client->paymentLinks->delete(
                'plink_x',
                [],
                $options,
            ),
            'paymentLinks->delete recibe 2 argumentos (paymentLinkId y options), no 3: las '
                . "opciones van en el segundo, como ['api_key' => …].",
        ];
        // Los que tienen tres: el id, los parámetros y las opciones.
        yield 'products->update' => [
            static fn(RayaClient $client): mixed => $client->products->update(
                'prod_x',
                ['name' => 'Remera negra'],
                [],
                $options,
            ),
            'products->update recibe 3 argumentos (productId, params y options), no 4: las '
                . "opciones van en el tercero, como ['api_key' => …].",
        ];
        yield 'paymentLinks->update' => [
            static fn(RayaClient $client): mixed => $client->paymentLinks->update(
                'plink_x',
                ['title' => 'Remera negra'],
                [],
                $options,
            ),
            'paymentLinks->update recibe 3 argumentos (paymentLinkId, params y options), no 4: las '
                . "opciones van en el tercero, como ['api_key' => …].",
        ];
        yield 'paymentLinks->listPayments' => [
            static fn(RayaClient $client): mixed => $client->paymentLinks->listPayments(
                'plink_x',
                [],
                [],
                $options,
            ),
            'paymentLinks->listPayments recibe 3 argumentos (paymentLinkId, params y options), no '
                . "4: las opciones van en el tercero, como ['api_key' => …].",
        ];
        yield 'payments->merchants->update' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->update(
                'mch_x',
                ['name' => 'Panadería Ejemplo'],
                [],
                $options,
            ),
            'payments->merchants->update recibe 3 argumentos (merchantId, params y options), no 4: '
                . "las opciones van en el tercero, como ['api_key' => …].",
        ];
        yield 'testHelpers->payments->simulateTransfer' => [
            static fn(RayaClient $client): mixed => $client->testHelpers->payments
                ->simulateTransfer('p', [], [], $options),
            'testHelpers->payments->simulateTransfer recibe 3 argumentos (paymentId, params y '
                . "options), no 4: las opciones van en el tercero, como ['api_key' => …].",
        ];
    }

    /** @param \Closure(RayaClient): mixed $call */
    #[DataProvider('extraArguments')]
    public function testExtraArgumentsFailBeforeSending(\Closure $call, string $message): void
    {
        $client = $this->api->client();
        $error = self::assertThrows(\ArgumentCountError::class, static fn() => $call($client));
        self::assertSame($message, $error->getMessage());
        self::assertSame([], $this->api->requests);
    }

    /**
     * Las opciones en una lista, sin nombres (retrieve($id, [$otraClave])), fallan antes de
     * mandar nada, como el «options tiene que ser un dict» de Python, y sin mostrar la clave.
     *
     * @return iterable<string, array{\Closure(RayaClient): mixed}>
     */
    public static function optionsInAList(): iterable
    {
        $options = [Fixtures::OTHER_KEY];
        yield 'balance->retrieve' => [
            static fn(RayaClient $client): mixed => $client->balance->retrieve($options),
        ];
        yield 'transfers->create' => [
            static fn(RayaClient $client): mixed => $client->transfers->create(
                ['amount' => 1, 'destination' => 'x'],
                // @phpstan-ignore argument.type (una lista, a propósito)
                $options,
            ),
        ];
        yield 'transfers->retrieve' => [
            static fn(RayaClient $client): mixed => $client->transfers->retrieve('t', $options),
        ];
        yield 'transfers->list' => [
            static fn(RayaClient $client): mixed => $client->transfers->list([], $options),
        ];
        yield 'payments->create' => [
            static fn(RayaClient $client): mixed => $client->payments->create(
                ['amount' => 1],
                $options,
            ),
        ];
        yield 'payments->retrieve' => [
            static fn(RayaClient $client): mixed => $client->payments->retrieve('p', $options),
        ];
        yield 'payments->refund' => [
            static fn(RayaClient $client): mixed => $client->payments->refund('p', $options),
        ];
        yield 'oauth->token' => [
            static fn(RayaClient $client): mixed => $client->oauth->token(
                self::TOKEN_PARAMS,
                $options,
            ),
        ];
        yield 'users->retrieve' => [
            static fn(RayaClient $client): mixed => $client->users->retrieve('u', $options),
        ];
        yield 'connect->orders->create' => [
            static fn(RayaClient $client): mixed => $client->connect->orders->create(
                ['items' => [self::ITEM]],
                $options,
            ),
        ];
        yield 'connect->orders->retrieve' => [
            static fn(RayaClient $client): mixed => $client->connect->orders->retrieve(
                'c',
                $options,
            ),
        ];
        yield 'connect->orders->refund' => [
            static fn(RayaClient $client): mixed => $client->connect->orders->refund(
                'c',
                $options,
            ),
        ];
        yield 'connect->payouts->create' => [
            static fn(RayaClient $client): mixed => $client->connect->payouts->create(
                ['amount' => 1, 'destination' => 'x'],
                // @phpstan-ignore argument.type (una lista, a propósito)
                $options,
            ),
        ];
        yield 'connect->payouts->retrieve' => [
            static fn(RayaClient $client): mixed => $client->connect->payouts->retrieve(
                'p',
                $options,
            ),
        ];
        yield 'connect->payouts->list' => [
            static fn(RayaClient $client): mixed => $client->connect->payouts->list([], $options),
        ];
        yield 'identity->verifications->create' => [
            static fn(RayaClient $client): mixed => $client->identity->verifications->create(
                ['type' => 'document'],
                $options,
            ),
        ];
        yield 'identity->verifications->retrieve' => [
            static fn(RayaClient $client): mixed => $client->identity->verifications->retrieve(
                'idv_x',
                $options,
            ),
        ];
        yield 'identity->verifications->list' => [
            static fn(RayaClient $client): mixed => $client->identity->verifications->list(
                [],
                $options,
            ),
        ];
        yield 'identity->verifications->cancel' => [
            static fn(RayaClient $client): mixed => $client->identity->verifications->cancel(
                'idv_x',
                $options,
            ),
        ];
        yield 'identity->verifications->files' => [
            static fn(RayaClient $client): mixed => $client->identity->verifications->files(
                'idv_x',
                $options,
            ),
        ];
        $person = ['identity_verification' => Fixtures::VERIFICATION_ID];
        yield 'psp->customers->create' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->create(
                $person,
                $options,
            ),
        ];
        yield 'psp->customers->retrieve' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->retrieve(
                'pspc_x',
                $options,
            ),
        ];
        yield 'psp->customers->list' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->list([], $options),
        ];
        yield 'psp->customers->retrieveBalance' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->retrieveBalance(
                'pspc_x',
                $options,
            ),
        ];
        yield 'psp->customers->block' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->block(
                'pspc_x',
                $options,
            ),
        ];
        yield 'psp->customers->unblock' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->unblock(
                'pspc_x',
                $options,
            ),
        ];
        yield 'psp->customers->close' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->close(
                'pspc_x',
                $options,
            ),
        ];
        yield 'psp->customers->recreate' => [
            static fn(RayaClient $client): mixed => $client->psp->customers->recreate(
                'pspc_x',
                $options,
            ),
        ];
        yield 'psp->transfers->create' => [
            static fn(RayaClient $client): mixed => $client->psp->transfers->create(
                ['customer' => 'pspc_x', 'amount' => 1, 'destination' => 'x'],
                // @phpstan-ignore argument.type (una lista, a propósito)
                $options,
            ),
        ];
        yield 'psp->transfers->retrieve' => [
            static fn(RayaClient $client): mixed => $client->psp->transfers->retrieve(
                'pspt_x',
                $options,
            ),
        ];
        yield 'psp->transfers->list' => [
            static fn(RayaClient $client): mixed => $client->psp->transfers->list([], $options),
        ];
        yield 'psp->balance->retrieve' => [
            static fn(RayaClient $client): mixed => $client->psp->balance->retrieve($options),
        ];
        yield 'invoices->create' => [
            static fn(RayaClient $client): mixed => $client->invoices->create(
                ['dni' => Fixtures::INVOICE_DNI, 'amount' => 15000],
                // @phpstan-ignore argument.type (una lista, a propósito)
                $options,
            ),
        ];
        yield 'invoices->retrieve' => [
            static fn(RayaClient $client): mixed => $client->invoices->retrieve('inv_x', $options),
        ];
        yield 'invoices->list' => [
            static fn(RayaClient $client): mixed => $client->invoices->list([], $options),
        ];
        yield 'payments->merchants->create' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->create(
                ['name' => 'Panadería Ejemplo', 'descriptor' => 'X', 'tax_id' => '1'],
                $options,
            ),
        ];
        yield 'payments->merchants->retrieve' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->retrieve(
                'mch_x',
                $options,
            ),
        ];
        yield 'payments->merchants->list' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->list(
                [],
                $options,
            ),
        ];
        yield 'payments->merchants->update' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->update(
                'mch_x',
                ['name' => 'Panadería Ejemplo'],
                $options,
            ),
        ];
        yield 'payments->merchants->deactivate' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->deactivate(
                'mch_x',
                $options,
            ),
        ];
        yield 'payments->merchants->reactivate' => [
            static fn(RayaClient $client): mixed => $client->payments->merchants->reactivate(
                'mch_x',
                $options,
            ),
        ];
        yield 'dedicatedAccounts->create' => [
            static fn(RayaClient $client): mixed => $client->dedicatedAccounts->create(
                ['amount' => 45000],
                $options,
            ),
        ];
        yield 'dedicatedAccounts->retrieve' => [
            static fn(RayaClient $client): mixed => $client->dedicatedAccounts->retrieve(
                Fixtures::DEDICATED_ACCOUNT_CVU,
                $options,
            ),
        ];
        yield 'dedicatedAccounts->close' => [
            static fn(RayaClient $client): mixed => $client->dedicatedAccounts->close(
                Fixtures::DEDICATED_ACCOUNT_CVU,
                $options,
            ),
        ];
        yield 'reconciliations->create' => [
            static fn(RayaClient $client): mixed => $client->reconciliations->create(
                ['coelsa_id' => Fixtures::RECONCILIATION_COELSA_ID],
                $options,
            ),
        ];
        yield 'products->create' => [
            static fn(RayaClient $client): mixed => $client->products->create(
                ['name' => 'Remera negra', 'unit_price' => 15000],
                $options,
            ),
        ];
        yield 'products->retrieve' => [
            static fn(RayaClient $client): mixed => $client->products->retrieve('prod_x', $options),
        ];
        yield 'products->list' => [
            static fn(RayaClient $client): mixed => $client->products->list([], $options),
        ];
        yield 'products->update' => [
            static fn(RayaClient $client): mixed => $client->products->update(
                'prod_x',
                ['name' => 'Remera negra'],
                $options,
            ),
        ];
        yield 'paymentLinks->create' => [
            static fn(RayaClient $client): mixed => $client->paymentLinks->create(
                ['items' => [['product' => 'prod_x']]],
                $options,
            ),
        ];
        yield 'paymentLinks->retrieve' => [
            static fn(RayaClient $client): mixed => $client->paymentLinks->retrieve(
                'plink_x',
                $options,
            ),
        ];
        yield 'paymentLinks->list' => [
            static fn(RayaClient $client): mixed => $client->paymentLinks->list([], $options),
        ];
        yield 'paymentLinks->update' => [
            static fn(RayaClient $client): mixed => $client->paymentLinks->update(
                'plink_x',
                ['title' => 'Remera negra'],
                $options,
            ),
        ];
        yield 'paymentLinks->delete' => [
            static fn(RayaClient $client): mixed => $client->paymentLinks->delete(
                'plink_x',
                $options,
            ),
        ];
        yield 'paymentLinks->listPayments' => [
            static fn(RayaClient $client): mixed => $client->paymentLinks->listPayments(
                'plink_x',
                [],
                $options,
            ),
        ];
        yield 'testHelpers->payments->simulateTransfer' => [
            static fn(RayaClient $client): mixed => $client->testHelpers->payments
                ->simulateTransfer('p', [], $options),
        ];
    }

    /** @param \Closure(RayaClient): mixed $call */
    #[DataProvider('optionsInAList')]
    public function testOptionsInAListFailBeforeSending(\Closure $call): void
    {
        $client = $this->api->client();
        $error = self::assertThrows(\TypeError::class, static fn() => $call($client));
        self::assertSame(
            "options tiene que ser un array con nombres, como ['timeout' => 90], no una lista.",
            $error->getMessage(),
        );
        self::assertStringNotContainsString(Fixtures::OTHER_KEY, $error->getMessage());
        self::assertSame([], $this->api->requests);
    }
}
