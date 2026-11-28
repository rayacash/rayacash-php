<?php

declare(strict_types=1);

namespace RayaCash\Service;

use RayaCash\Internal\Encoding;
use RayaCash\Internal\Params;
use RayaCash\Internal\RequestOptions;
use RayaCash\Internal\Requestor;
use RayaCash\ListObject;
use RayaCash\Merchant;

/**
 * `$client->payments->merchants`: las empresas (o personas) que son tus clientes y en cuyo nombre
 * cobrás. El CVU de cada pago que creás con merchant (`$client->payments->create()`) sale a nombre
 * de su descriptor, y la plata se acredita en tu cuenta, como en cualquier pago.
 *
 * Con tu clave secreta (raya_sk_live_…), desde tu servidor; también con la de prueba de un sandbox
 * (raya_sk_test_…), donde se crean al instante, sin verificar el descriptor: ahí create y update
 * nunca dan DESCRIPTOR_REJECTED ni BANK_UNAVAILABLE. Si tu cuenta todavía no tiene los merchants
 * habilitados, cada llamada da PermissionDeniedException con getErrorCode() === 'API_NOT_ENABLED'
 * (escribinos a soporte@raya.cash).
 *
 * Un merchant que no existe o no es tuyo (también un id que no es mch_…) da NotFoundException con
 * getErrorCode() === 'MERCHANT_NOT_FOUND'. Una operación que su estado no permite da
 * ConflictException con getErrorCode() === 'MERCHANT_STATUS_CONFLICT', con su status y su
 * deactivated_by en getData().
 *
 * @final
 */
class MerchantService
{
    private const PATH = '/v1/payments/merchants';

    // El espejo de la API (publicapi/merchant_params.py): en este orden viaja el body…
    private const CREATE_PARAMS = ['name', 'descriptor', 'tax_id'];
    private const UPDATE_PARAMS = ['name', 'descriptor'];
    // …y en este, la query. No se filtra por tax_id: sería un dato personal en la URL.
    private const LIST_PARAMS = ['status', 'limit', 'cursor'];

    // Qué va en cada parámetro, para el \TypeError de uno que no es un string (el formato lo
    // valida la API), con el mismo texto que en Node.
    private const WHAT = [
        'name' => 'el nombre del merchant',
        'descriptor' => 'el descriptor del merchant (el nombre que ve quien paga)',
        'tax_id' => 'el CUIT o CUIL del merchant, 11 dígitos sin guiones (como "30715986423")',
    ];

    /** @internal Lo arma PaymentService (o el estilo global). */
    public function __construct(private readonly Requestor $requestor) {}

    /**
     * Crea un merchant con su nombre, su descriptor y su CUIT o CUIL (POST
     * /v1/payments/merchants). Antes verificamos el descriptor, así que puede tardar hasta 45 s
     * (el timeout por defecto, 65 s, alcanza). Vuelve active (HTTP 201), con el descriptor como lo
     * guardamos: en mayúsculas y sin tildes.
     *
     * Si no aceptamos el descriptor, no se crea nada y da UnprocessableEntityException con
     * getErrorCode() === 'DESCRIPTOR_REJECTED': probá con otro. Si no pudimos verificar el
     * descriptor, ApiException con getErrorCode() === 'BANK_UNAVAILABLE' y getRetryAfter() en 120:
     * el SDK no reintenta solo y no se creó nada (reintentar más tarde, también con la misma
     * idempotency_key, es un intento nuevo). Cada alta cuenta para un tope diario: al llegar,
     * RateLimitException con getData()['limit'] === 'daily' y getRetryAfter().
     *
     * Antes de mandar nada fallan un parámetro que no es de la API y un name, un descriptor o un
     * tax_id que no son strings (también si faltan). Los largos, los caracteres del descriptor,
     * los nombres reservados y el CUIT o CUIL los valida la API (PARAMETER_MISSING o
     * PARAMETER_INVALID, con el campo en getParam()).
     *
     * La idempotency_key es opcional pero recomendada: guardala con el alta y reusala si
     * reintentás. Si no la pasás, generamos una que protege los reintentos de esta llamada.
     *
     * @param array{
     *     name: string,
     *     descriptor: string,
     *     tax_id: string,
     * } $params name, el nombre de la empresa o de la persona, de 2 a 120 caracteres, en una línea
     *     (es para vos: quien paga ve el descriptor). descriptor, el nombre que ve quien paga en su
     *     banco o billetera y en la página de pago, de 3 a 40 caracteres (letras, números, espacios
     *     y . & -), con al menos una letra y sin números de 6 cifras o más. tax_id, su CUIT o CUIL
     *     (11 dígitos, sin guiones, siempre como string): no puede ser el de tu cuenta.
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function create(array $params, #[\SensitiveParameter] array $options = []): Merchant
    {
        Params::arguments('payments->merchants->create', func_num_args(), ['params', 'options']);
        $values = Params::check(
            'payments->merchants->create',
            $params,
            self::CREATE_PARAMS,
            "['name' => 'Panadería Ejemplo', 'descriptor' => 'PANADERIA EJEMPLO', 'tax_id' => "
                . "'30715986423']",
        );
        $body = [
            'name' => self::requireString('name', $values['name'] ?? null),
            'descriptor' => self::requireString('descriptor', $values['descriptor'] ?? null),
            'tax_id' => self::requireString('tax_id', $values['tax_id'] ?? null),
        ];
        return $this->requestor->requestAs(
            Merchant::class,
            'POST',
            self::PATH,
            body: $body,
            options: RequestOptions::check($options),
        );
    }

    /**
     * Un merchant de tu cuenta (GET /v1/payments/merchants/:id). Si no existe o no es tuyo, da
     * NotFoundException con getErrorCode() === 'MERCHANT_NOT_FOUND'.
     *
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function retrieve(
        string $merchantId,
        #[\SensitiveParameter]
        array $options = [],
    ): Merchant {
        Params::arguments(
            'payments->merchants->retrieve',
            func_num_args(),
            ['merchantId', 'options'],
        );
        return $this->requestor->requestAs(
            Merchant::class,
            'GET',
            self::path($merchantId),
            options: RequestOptions::check($options),
        );
    }

    /**
     * Tus merchants, del más nuevo al más viejo (GET /v1/payments/merchants).
     *
     * Devuelve una página. Para recorrer todos: `foreach ($page->autoPagingIter() as $merchant)`.
     * No se filtra por CUIT o CUIL: sería un dato personal en la URL.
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
     * @return ListObject<Merchant>
     * @throws \RayaCash\Exception\RayaException
     */
    public function list(array $params = [], #[\SensitiveParameter] array $options = []): ListObject
    {
        Params::arguments('payments->merchants->list', func_num_args(), ['params', 'options']);
        $values = Params::check(
            'payments->merchants->list',
            $params,
            self::LIST_PARAMS,
            "['status' => 'active']",
        );
        $filters = [];
        foreach (self::LIST_PARAMS as $name) {
            $filters[$name] = $values[$name] ?? null;
        }
        $query = Encoding::query($filters);
        $opts = RequestOptions::check($options);
        /** @var ListObject<Merchant> $page */
        $page = $this->requestor->requestList(self::PATH, $query, $opts);
        return $page;
    }

    /**
     * Cambia el nombre o el descriptor de un merchant (POST /v1/payments/merchants/:id). Un
     * descriptor nuevo lo verificamos, como al crear (hasta 45 s, y si da DESCRIPTOR_REJECTED o
     * BANK_UNAVAILABLE no cambia nada, tampoco name): los pagos nuevos salen con él y los que ya
     * creaste conservan su CVU. Sin cambios ([] o los mismos valores), lo devuelve igual. Uno
     * inactive da ConflictException con getErrorCode() === 'MERCHANT_STATUS_CONFLICT'.
     *
     * Antes de mandar nada fallan un parámetro que no es de la API (también tax_id, que no
     * cambia) y un name o un descriptor que no son strings; un null es como no mandarlo. La
     * idempotency_key es opcional pero recomendada.
     *
     * @param array{
     *     name?: string|null,
     *     descriptor?: string|null,
     * } $params name, el nombre nuevo; descriptor, el nuevo, con las mismas reglas que al crear.
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function update(
        string $merchantId,
        array $params,
        #[\SensitiveParameter]
        array $options = [],
    ): Merchant {
        Params::arguments(
            'payments->merchants->update',
            func_num_args(),
            ['merchantId', 'params', 'options'],
        );
        $values = Params::check(
            'payments->merchants->update',
            $params,
            self::UPDATE_PARAMS,
            "['descriptor' => 'PANADERIA EJEMPLO']",
        );
        $body = [];
        foreach (self::UPDATE_PARAMS as $name) {
            $value = $values[$name] ?? null;
            // Un null no cambia nada: no viaja. Sin ninguno, el body es {}.
            $body[$name] = $value === null ? null : self::requireString($name, $value);
        }
        return $this->requestor->requestAs(
            Merchant::class,
            'POST',
            self::path($merchantId),
            body: $body,
            options: RequestOptions::check($options),
        );
    }

    /**
     * Desactiva un merchant (POST /v1/payments/merchants/:id/deactivate, sin body): queda
     * inactive, con deactivated_by en account, y crear un pago con él da ConflictException con
     * getErrorCode() === 'MERCHANT_STATUS_CONFLICT'. Los pagos que ya creaste con él no cambian:
     * se pueden pagar hasta que vencen. Desactivar uno inactive lo devuelve igual.
     *
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function deactivate(
        string $merchantId,
        #[\SensitiveParameter]
        array $options = [],
    ): Merchant {
        Params::arguments(
            'payments->merchants->deactivate',
            func_num_args(),
            ['merchantId', 'options'],
        );
        return $this->action($merchantId, 'deactivate', $options);
    }

    /**
     * Reactiva un merchant que desactivaste vos (POST /v1/payments/merchants/:id/reactivate, sin
     * body). Reactivar uno active lo devuelve igual. Si lo desactivamos nosotros (deactivated_by
     * en raya), o su descriptor ya no se puede usar, da ConflictException con getErrorCode() ===
     * 'MERCHANT_STATUS_CONFLICT': escribinos a soporte@raya.cash.
     *
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function reactivate(
        string $merchantId,
        #[\SensitiveParameter]
        array $options = [],
    ): Merchant {
        Params::arguments(
            'payments->merchants->reactivate',
            func_num_args(),
            ['merchantId', 'options'],
        );
        return $this->action($merchantId, 'reactivate', $options);
    }

    /**
     * Las dos acciones: un POST sin body, con su Idempotency-Key (la tuya o una por llamada).
     *
     * @param array<array-key, mixed> $options
     */
    private function action(
        string $merchantId,
        string $action,
        #[\SensitiveParameter]
        array $options,
    ): Merchant {
        return $this->requestor->requestAs(
            Merchant::class,
            'POST',
            self::path($merchantId) . '/' . $action,
            options: RequestOptions::check($options),
        );
    }

    private static function path(string $merchantId): string
    {
        return self::PATH . '/' . Encoding::pathId('merchantId', $merchantId);
    }

    /**
     * Un string, o un \TypeError que dice qué va: el formato lo valida la API.
     *
     * @param 'name'|'descriptor'|'tax_id' $name
     */
    private static function requireString(string $name, mixed $value): string
    {
        if (!is_string($value)) {
            throw new \TypeError(
                "{$name} tiene que ser un string con " . self::WHAT[$name] . ', no '
                . get_debug_type($value) . '.',
            );
        }
        return $value;
    }
}
