<?php

declare(strict_types=1);

namespace RayaCash\Service;

use RayaCash\Internal\Encoding;
use RayaCash\Internal\Params;
use RayaCash\Internal\RequestOptions;
use RayaCash\Internal\Requestor;
use RayaCash\ListObject;
use RayaCash\Payment;
use RayaCash\PaymentLink;

/**
 * `$client->paymentLinks`: los links de pago, los mismos que ves en Negocios › Links de pago, en
 * el dashboard. Creás uno con lo que vendés y compartís su checkout_url, nuestra página, donde tu
 * cliente elige qué lleva y paga por transferencia. El mismo link sirve para muchas personas; para
 * cobrar un pedido, creá uno con un ítem suelto por el total y con max_quantity y max_payments en
 * 1: se agota con el primer pago.
 *
 * Cada pago de un link es un Payment, como los de `$client->payments`: te avisamos con
 * payment.succeeded, con el id del link en metadata['payment_link'], y se reembolsa igual. Los
 * datos que pide collect los ves en Negocios › Links de pago: no llegan por la API ni por los
 * webhooks.
 *
 * Con tu clave secreta (raya_sk_live_…), desde tu servidor. Todavía no están disponibles en un
 * sandbox: con una clave de prueba (raya_sk_test_…), cada llamada da PermissionDeniedException con
 * getErrorCode() === 'SANDBOX_NOT_SUPPORTED'.
 *
 * Un link que no existe o no es tuyo (también un id que no es plink_…) da NotFoundException con
 * getErrorCode() === 'PAYMENT_LINK_NOT_FOUND'.
 *
 * PaymentLinkCreateParams y PaymentLinkUpdateParams son los tipos de los parámetros de create y de
 * update. Los usa también PaymentLink, y tu código los puede importar.
 *
 * @phpstan-type PaymentLinkCollectParams array{
 *     email?: bool|null,
 *     dni?: bool|null,
 *     dni_each?: bool|null,
 *     phone?: bool|null,
 *     address?: bool|null,
 * }
 * @phpstan-type PaymentLinkAfterPaymentParams (
 *     array{type: 'message', message?: string|null, url?: null}
 *     |array{type: 'redirect', url: string, message?: null}
 * )
 * @phpstan-type PaymentLinkItemParams (
 *     array{product: string, name?: null, unit_price?: null, description?: null}
 *     |array{
 *         product?: null,
 *         name: string,
 *         unit_price: int|float|string|\Stringable,
 *         description?: string|null,
 *     }
 * )
 * @phpstan-type PaymentLinkCreateParams array{
 *     items?: list<PaymentLinkItemParams>|null,
 *     title?: string|null,
 *     open_amount?: bool|null,
 *     promotion?: array{buy: int, pay: int, name?: string|null}|null,
 *     recurring?: bool|null,
 *     max_quantity?: int|null,
 *     max_payments?: int|null,
 *     collect?: PaymentLinkCollectParams|null,
 *     after_payment?: PaymentLinkAfterPaymentParams|null,
 * }
 * @phpstan-type PaymentLinkUpdateParams array{
 *     title?: string|null,
 *     max_quantity?: int|null,
 *     max_payments?: int|''|null,
 *     collect?: PaymentLinkCollectParams|null,
 *     after_payment?: PaymentLinkAfterPaymentParams|null,
 *     status?: 'active'|'inactive'|null,
 * }
 * @final
 */
class PaymentLinkService
{
    private const PATH = '/v1/payment_links';

    // En el orden de la API: el body…
    private const CREATE_PARAMS = [
        'items',
        'title',
        'open_amount',
        'promotion',
        'recurring',
        'max_quantity',
        'max_payments',
        'collect',
        'after_payment',
    ];
    private const UPDATE_PARAMS = [
        'title',
        'max_quantity',
        'max_payments',
        'collect',
        'after_payment',
        'status',
    ];
    // …lo que va adentro de cada objeto…
    private const ITEM_PARAMS = ['product', 'name', 'unit_price', 'description'];
    private const PROMOTION_PARAMS = ['buy', 'pay', 'name'];
    private const COLLECT_PARAMS = ['email', 'dni', 'dni_each', 'phone', 'address'];
    private const AFTER_PAYMENT_PARAMS = ['type', 'message', 'url'];
    // …y la query, la misma en las dos listas.
    private const LIST_PARAMS = ['status', 'limit', 'cursor'];

    private const ITEM_EXAMPLE = "['product' => 'prod_…']";
    private const LOOSE_ITEM_EXAMPLE = "['name' => 'Pedido 1042', 'unit_price' => 48500.5]";

    /** @internal Lo arma RayaClient (o el estilo global). */
    public function __construct(private readonly Requestor $requestor) {}

    /**
     * Crea un link de pago (POST /v1/payment_links). Vuelve active: compartí su checkout_url por
     * donde vendas (redes, email, un QR).
     *
     * Lleva items: productos tuyos (`$client->products->create()`), ítems sueltos o los dos. Quien
     * paga elige uno y cuántas unidades lleva. Con open_amount en true no lleva ninguno: quien
     * paga elige el monto. Los ítems, la promoción, recurring y open_amount no cambian después:
     * para cambiarlos, creá un link nuevo.
     *
     * La página del link es pública: cualquiera que tenga la URL ve el nombre, la descripción y el
     * precio, y los buscadores la pueden mostrar. No pongas datos personales de tu cliente en el
     * name ni en la description de un ítem.
     *
     * Tu negocio tiene que estar configurado y con su nombre comercial, en Configuración ›
     * Negocio: si no, da PermissionDeniedException con getErrorCode() === 'MERCHANT_NOT_CONFIGURED'
     * o 'BUSINESS_NAME_REQUIRED'. Un producto que no existe o no es tuyo da NotFoundException con
     * getErrorCode() === 'PRODUCT_NOT_FOUND', y uno archived, ConflictException con getErrorCode()
     * === 'PRODUCT_ARCHIVED': getData()['field'] dice cuál es, como items[0].product. Si llegaste
     * al máximo de links active, UnprocessableEntityException con getErrorCode() ===
     * 'LIMIT_EXCEEDED'.
     *
     * Antes de mandar nada fallan un parámetro que no es de la API (también adentro de un ítem o
     * de un objeto), unos items que no son una lista, un product que no es un string (por ejemplo,
     * el Product entero en vez de su id) y un unit_price que no es un monto. Lo demás lo valida la
     * API (PARAMETER_MISSING o PARAMETER_INVALID, con el campo en getParam(), como
     * items[0].unit_price).
     *
     * La idempotency_key es opcional pero recomendada: guardala con el pedido y reusala si
     * reintentás. Si no la pasás, generamos una que protege los reintentos de esta llamada.
     *
     * @param PaymentLinkCreateParams $params items, de 1 a 20 (obligatorio salvo con open_amount):
     *     cada uno, con product (el id de un producto tuyo, active) o suelto, con name, unit_price
     *     (en pesos, hasta 2 decimales) y description. Uno suelto queda solo en este link: no crea
     *     un producto. title, cómo se llama en tu dashboard, hasta 120 caracteres: sin él, el name
     *     del ítem (con varios, «<name> y N más»). No pongas nada interno: puede verse en la vista
     *     previa al compartirlo. Con open_amount es obligatorio: es el concepto que ve quien paga.
     *     promotion, la promoción «llevá buy y pagá pay»: ['buy' => 3, 'pay' => 2], y su name si
     *     no querés que sea «3x2». recurring, true para una suscripción mensual (siempre pide el
     *     email). max_quantity, cuántas unidades puede llevar quien paga, de 1 a 10 (por defecto,
     *     10). max_payments, cuántas veces se puede pagar el link, de 1 a 100000 (sin él, sin tope;
     *     las cuotas de una suscripción no cuentan). collect, qué datos le pedís a quien paga, en
     *     true: email, dni, dni_each (el DNI de cada persona si lleva varias unidades: va con dni),
     *     phone y address. after_payment, qué ve cuando se acredita el pago: un mensaje, ['type' =>
     *     'message', 'message' => …], o un botón a tu sitio, ['type' => 'redirect', 'url' => …].
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function create(array $params, #[\SensitiveParameter] array $options = []): PaymentLink
    {
        Params::arguments('paymentLinks->create', func_num_args(), ['params', 'options']);
        $values = Params::check(
            'paymentLinks->create',
            $params,
            self::CREATE_PARAMS,
            "['items' => [" . self::ITEM_EXAMPLE . ']]',
        );
        $body = [
            'items' => self::items($values['items'] ?? null),
            'title' => $values['title'] ?? null,
            'open_amount' => $values['open_amount'] ?? null,
            'promotion' => self::promotion($values['promotion'] ?? null),
            'recurring' => $values['recurring'] ?? null,
            'max_quantity' => $values['max_quantity'] ?? null,
            'max_payments' => $values['max_payments'] ?? null,
            'collect' => self::collect($values['collect'] ?? null),
            'after_payment' => self::afterPayment($values['after_payment'] ?? null),
        ];
        return $this->requestor->requestAs(
            PaymentLink::class,
            'POST',
            self::PATH,
            body: $body,
            options: RequestOptions::check($options),
        );
    }

    /**
     * Un link de pago tuyo (GET /v1/payment_links/:id), con cuántos pagos tiene acreditados
     * (paid_count) y por cuánto (paid_amount). Si no existe o no es tuyo, da NotFoundException con
     * getErrorCode() === 'PAYMENT_LINK_NOT_FOUND'.
     *
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function retrieve(
        string $paymentLinkId,
        #[\SensitiveParameter]
        array $options = [],
    ): PaymentLink {
        Params::arguments('paymentLinks->retrieve', func_num_args(), ['paymentLinkId', 'options']);
        return $this->requestor->requestAs(
            PaymentLink::class,
            'GET',
            self::path($paymentLinkId),
            options: RequestOptions::check($options),
        );
    }

    /**
     * Tus links de pago, del más nuevo al más viejo (GET /v1/payment_links).
     *
     * Devuelve una página. Para recorrer todos: `foreach ($page->autoPagingIter() as $link)`.
     *
     * @param array{
     *     status?: 'active'|'inactive'|null,
     *     limit?: int|null,
     *     cursor?: string|null,
     * } $params status, active o inactive (sin él, los dos); limit va de 1 a 100 (por defecto,
     *     20); cursor es el next_cursor de la página anterior.
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @return ListObject<PaymentLink>
     * @throws \RayaCash\Exception\RayaException
     */
    public function list(array $params = [], #[\SensitiveParameter] array $options = []): ListObject
    {
        Params::arguments('paymentLinks->list', func_num_args(), ['params', 'options']);
        $values = Params::check(
            'paymentLinks->list',
            $params,
            self::LIST_PARAMS,
            "['status' => 'active']",
        );
        $query = self::listQuery($values);
        $opts = RequestOptions::check($options);
        /** @var ListObject<PaymentLink> $page */
        $page = $this->requestor->requestList(self::PATH, $query, $opts);
        return $page;
    }

    /**
     * Cambia un link de pago (POST /v1/payment_links/:id): solo lo que mandás. Un null es como no
     * mandarlo; para sacarle el tope de pagos, mandá max_payments en ''.
     *
     * status en inactive lo apaga, como delete(); en active, lo vuelve a activar con la misma
     * checkout_url (como al crearlo, necesita tu negocio configurado, con su nombre comercial
     * aprobado, y no haber llegado al máximo de links activos, con los mismos errores). Los ítems,
     * la promoción, recurring y open_amount no cambian: creá un link nuevo.
     *
     * La idempotency_key es opcional pero recomendada.
     *
     * @param PaymentLinkUpdateParams $params title y max_quantity, como al crear (max_quantity,
     *     nunca menos que el buy de la promoción). max_payments, también, y cuenta los pagos que ya
     *     tiene. collect, solo lo que cambia: ['phone' => true] no toca lo demás (sin dni tampoco
     *     hay dni_each, y una suscripción siempre pide el email). after_payment reemplaza al
     *     anterior entero (con su type).
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function update(
        string $paymentLinkId,
        array $params,
        #[\SensitiveParameter]
        array $options = [],
    ): PaymentLink {
        Params::arguments(
            'paymentLinks->update',
            func_num_args(),
            ['paymentLinkId', 'params', 'options'],
        );
        $values = Params::check(
            'paymentLinks->update',
            $params,
            self::UPDATE_PARAMS,
            "['max_payments' => 100]",
        );
        // Un null no cambia nada: no viaja (sin ninguno, el body es {}). Un '' sí: le saca el tope.
        $body = [
            'title' => $values['title'] ?? null,
            'max_quantity' => $values['max_quantity'] ?? null,
            'max_payments' => $values['max_payments'] ?? null,
            'collect' => self::collect($values['collect'] ?? null),
            'after_payment' => self::afterPayment($values['after_payment'] ?? null),
            'status' => $values['status'] ?? null,
        ];
        return $this->requestor->requestAs(
            PaymentLink::class,
            'POST',
            self::path($paymentLinkId),
            body: $body,
            options: RequestOptions::check($options),
        );
    }

    /**
     * Elimina un link de pago (DELETE /v1/payment_links/:id): queda inactive y su página deja de
     * aceptar pagos en el momento. Los pagos que ya tiene no cambian (los seguís viendo con
     * listPayments()) y los que estaban en curso se acreditan igual. Eliminar uno inactive lo
     * devuelve igual.
     *
     * Para volver a activarlo, con la misma checkout_url: `update($paymentLinkId, ['status' =>
     * 'active'])`. No lleva idempotency_key: eliminar dos veces es lo mismo que una, así que se
     * reintenta como una lectura.
     *
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function delete(
        string $paymentLinkId,
        #[\SensitiveParameter]
        array $options = [],
    ): PaymentLink {
        Params::arguments('paymentLinks->delete', func_num_args(), ['paymentLinkId', 'options']);
        return $this->requestor->requestAs(
            PaymentLink::class,
            'DELETE',
            self::path($paymentLinkId),
            options: RequestOptions::check($options),
        );
    }

    /**
     * Los pagos de un link, del más nuevo al más viejo (GET /v1/payment_links/:id/payments),
     * también las cuotas de sus suscripciones. Cada uno es un Payment, como el de
     * `$client->payments->retrieve()`, con qué se pagó en su metadata: payment_link (el id del
     * link), item (el del ítem; no viene en uno de monto abierto) y quantity.
     *
     * Devuelve una página. Para recorrer todos: `foreach ($page->autoPagingIter() as $payment)`.
     *
     * @param array{
     *     status?: 'pending'|'succeeded'|'expired'|'failed'|'refunded'|null,
     *     limit?: int|null,
     *     cursor?: string|null,
     * } $params status, uno de los del pago (sin él, todos); limit va de 1 a 100 (por defecto,
     *     20); cursor es el next_cursor de la página anterior.
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @return ListObject<Payment>
     * @throws \RayaCash\Exception\RayaException
     */
    public function listPayments(
        string $paymentLinkId,
        array $params = [],
        #[\SensitiveParameter]
        array $options = [],
    ): ListObject {
        Params::arguments(
            'paymentLinks->listPayments',
            func_num_args(),
            ['paymentLinkId', 'params', 'options'],
        );
        $values = Params::check(
            'paymentLinks->listPayments',
            $params,
            self::LIST_PARAMS,
            "['status' => 'succeeded']",
        );
        $path = self::path($paymentLinkId) . '/payments';
        $query = self::listQuery($values);
        $opts = RequestOptions::check($options);
        /** @var ListObject<Payment> $page */
        $page = $this->requestor->requestList($path, $query, $opts);
        return $page;
    }

    private static function path(string $paymentLinkId): string
    {
        return self::PATH . '/' . Encoding::pathId('paymentLinkId', $paymentLinkId);
    }

    /**
     * La query de las dos listas, en el orden de la API.
     *
     * @param array<array-key, mixed> $values
     * @return array<string, string>
     */
    private static function listQuery(array $values): array
    {
        $filters = [];
        foreach (self::LIST_PARAMS as $name) {
            $filters[$name] = $values[$name] ?? null;
        }
        return Encoding::query($filters);
    }

    /**
     * Los ítems, cada uno con su product o suelto, con unit_price como número JSON exacto (igual
     * que amount); null si no vinieron (con open_amount no van). Lo demás (cuántos, los rangos, un
     * campo que falta o que sobra) lo valida la API, que nombra el ítem: items[0].name.
     *
     * @return list<\stdClass>|null
     */
    private static function items(mixed $items): ?array
    {
        if ($items === null) {
            return null;
        }
        if (!is_array($items) || ($items !== [] && !array_is_list($items))) {
            throw new \TypeError(
                'items tiene que ser una lista de ítems, como [' . self::ITEM_EXAMPLE . '], no '
                . get_debug_type($items) . '.',
            );
        }
        $result = [];
        foreach ($items as $index => $item) {
            $name = "items[{$index}]";
            if (!is_array($item) || ($item !== [] && array_is_list($item))) {
                throw new \TypeError(
                    "{$name} tiene que ser un array con product o con name y unit_price, como "
                    . self::ITEM_EXAMPLE . ' o ' . self::LOOSE_ITEM_EXAMPLE . ', no '
                    . get_debug_type($item) . '.',
                );
            }
            $values = Params::check($name, $item, self::ITEM_PARAMS, self::ITEM_EXAMPLE);
            // El id, no el Product entero. Su formato (prod_ y 24 letras o números) lo valida la
            // API.
            $product = $values['product'] ?? null;
            if ($product !== null && !is_string($product)) {
                throw new \TypeError(
                    "{$name}.product tiene que ser un string con el id de un producto (prod_…), no "
                    . get_debug_type($product) . '.',
                );
            }
            $unitPrice = $values['unit_price'] ?? null;
            if ($unitPrice !== null) {
                $values['unit_price'] = Encoding::canonicalAmount($unitPrice, "{$name}.unit_price");
            }
            $result[] = self::present($values, self::ITEM_PARAMS);
        }
        return $result;
    }

    private static function promotion(mixed $promotion): ?\stdClass
    {
        $example = "['buy' => 3, 'pay' => 2]";
        return self::nested('promotion', $promotion, self::PROMOTION_PARAMS, $example);
    }

    private static function collect(mixed $collect): ?\stdClass
    {
        return self::nested('collect', $collect, self::COLLECT_PARAMS, "['email' => true]");
    }

    private static function afterPayment(mixed $afterPayment): ?\stdClass
    {
        return self::nested(
            'after_payment',
            $afterPayment,
            self::AFTER_PAYMENT_PARAMS,
            "['type' => 'message', 'message' => '¡Gracias!']",
        );
    }

    /**
     * Un objeto del body (promotion, collect o after_payment); null si no vino. Sus reglas las
     * valida la API, que nombra el campo entero: after_payment.url.
     *
     * @param non-empty-list<string> $allowed
     */
    private static function nested(
        string $name,
        mixed $value,
        array $allowed,
        string $example,
    ): ?\stdClass {
        if ($value === null) {
            return null;
        }
        if (!is_array($value)) {
            throw new \TypeError(
                "{$name} tiene que ser un array, como {$example}, no " . get_debug_type($value)
                . '.',
            );
        }
        return self::present(Params::check($name, $value, $allowed, $example), $allowed);
    }

    /**
     * Lo que vino, en el orden de la API: un null no viaja y un '' sí. Siempre como objeto JSON:
     * un [] vacío sería una lista, y la API la rechaza.
     *
     * @param array<array-key, mixed> $values
     * @param non-empty-list<string> $names
     */
    private static function present(array $values, array $names): \stdClass
    {
        $present = [];
        foreach ($names as $name) {
            $value = $values[$name] ?? null;
            if ($value !== null) {
                $present[$name] = $value;
            }
        }
        return (object) $present;
    }
}
