<?php

declare(strict_types=1);

namespace RayaCash\Service;

use RayaCash\DedicatedAccount;
use RayaCash\Internal\Encoding;
use RayaCash\Internal\Params;
use RayaCash\Internal\RequestOptions;
use RayaCash\Internal\Requestor;

/**
 * `$client->dedicatedAccounts`: las cuentas dedicadas, un CVU fijo (con su alias) para cada
 * cliente que te paga. Toda transferencia que llega a una cuenta active (y, si la creaste con
 * amount, por exactamente ese monto) se suma a tu saldo como un cobro, con el plazo de
 * liquidación de tu cuenta, y te avisamos con dedicated_account.transfer_received; la que no
 * aceptamos se la devolvemos a quien la hizo y te avisamos con
 * dedicated_account.transfer_returned. No hay listado: los webhooks son el registro de lo que
 * aceptamos y de lo que devolvemos.
 *
 * Con tu clave secreta (raya_sk_live_…), desde tu servidor. Si tu cuenta todavía no tiene las
 * cuentas dedicadas habilitadas, la API responde PermissionDeniedException con getErrorCode() ===
 * 'API_NOT_ENABLED': escribinos a soporte@raya.cash. Todavía no están disponibles en un sandbox:
 * con una clave de prueba (raya_sk_test_…), cada llamada da PermissionDeniedException con
 * getErrorCode() === 'SANDBOX_NOT_SUPPORTED'.
 *
 * Una cuenta que no existe o no es tuya (también un CVU que no es de una cuenta dedicada) da
 * NotFoundException con getErrorCode() === 'DEDICATED_ACCOUNT_NOT_FOUND'.
 *
 * @final
 */
class DedicatedAccountService
{
    private const PATH = '/v1/dedicated_accounts';

    // El espejo de la API: en ese orden viaja el body.
    private const CREATE_PARAMS = [
        'alias',
        'amount',
        'single_use',
        'description',
        'external_reference',
        'metadata',
    ];

    /** @internal Lo arma RayaClient (o el estilo global). */
    public function __construct(private readonly Requestor $requestor) {}

    /**
     * Crea una cuenta dedicada (POST /v1/dedicated_accounts): un CVU solo para esa cuenta, con su
     * alias (el que pediste o uno que generamos; si no pediste uno y no lo pudimos registrar, alias
     * queda en null). Vuelve active (HTTP 201). Puede tardar hasta 45 s (el timeout por defecto,
     * 65 s, alcanza).
     *
     * Necesita tu negocio configurado y con su nombre comercial aprobado, en Configuración ›
     * Negocio: si no, da PermissionDeniedException con getErrorCode() === 'MERCHANT_NOT_CONFIGURED'
     * o, si solo falta el nombre comercial, 'BUSINESS_NAME_REQUIRED'.
     *
     * Con amount, la cuenta acepta solo transferencias por exactamente ese monto: una por otro
     * monto (más o menos) se la devolvemos a quien la hizo. Sin amount (o en null), acepta
     * cualquier monto, hasta 99999999.99 por transferencia.
     *
     * Con single_use en true, la cuenta es de un solo uso: acepta una sola transferencia. Con la
     * primera que aceptamos (si tiene amount, solo una por exactamente ese monto) la cerramos, con
     * closed_by en single_use, y te avisamos con dedicated_account.transfer_received y
     * dedicated_account.closed (pueden llegar en cualquier orden). Las que no aceptamos no la
     * usan (se devuelven y sigue active), y las que llegan después de usada se devuelven
     * (account_closed). Sin single_use (o en false o null), no se cierra sola: sigue aceptando
     * las que cumplen sus reglas (como amount) hasta que se cierra.
     *
     * Si pediste un alias que no está disponible, da UnprocessableEntityException con
     * getErrorCode() === 'ALIAS_UNAVAILABLE' (y alias en getData()['field']): no se creó nada,
     * probá con otro. Si no pudimos crearla, ApiException con getErrorCode() ===
     * 'BANK_UNAVAILABLE' y getRetryAfter() en 120: el SDK no reintenta solo y no se creó nada
     * (reintentar más tarde, también con la misma idempotency_key, es un intento nuevo). En
     * cambio, si no te llegó la respuesta (ApiConnectionException) o da ApiException con
     * getErrorCode() === 'INTERNAL_ERROR', la cuenta pudo haberse creado: reintentá con la misma
     * idempotency_key, nunca con otra, y si se creó te la devolvemos. Cada alta que intentás,
     * también las que no se crearon, suma a un tope por día: al llegar, RateLimitException con
     * getData()['limit'] === 'daily' y getRetryAfter(). Creá de a una: varias a la vez pueden dar
     * ApiException con getErrorCode() === 'TEMPORARILY_UNAVAILABLE' y su Retry-After.
     *
     * Antes de mandar nada fallan, con \TypeError, un parámetro que no es de la API, una metadata
     * que no es un array asociativo (o un stdClass) y un amount de un tipo que no es un monto (un
     * bool, un array); y con \ValueError, un amount en texto que no es un número (como
     * '45.000,50') o un float no finito. El formato del alias, que single_use sea true o false,
     * los largos, los valores de la metadata y los montos los valida la API (PARAMETER_INVALID,
     * con el campo en getParam()).
     *
     * La idempotency_key es opcional pero recomendada: guardala con tu cliente antes de llamar y
     * reusala si reintentás. Cada cuenta nueva lleva su propia clave: con otros parámetros, la
     * misma da IdempotencyException (IDEMPOTENCY_KEY_REUSED). Si no la pasás, generamos una que
     * protege los reintentos de esta llamada.
     *
     * @param array{
     *     alias?: string|null,
     *     amount?: int|float|string|\Stringable|null,
     *     single_use?: bool|null,
     *     description?: string|null,
     *     external_reference?: string|null,
     *     metadata?: array<string, string>|\stdClass|null,
     * } $params Todos opcionales. alias, el del CVU: de 6 a 20 caracteres (letras sin tildes ni ñ,
     *     números, punto o guion), empieza y termina con una letra o un número, y lo guardamos en
     *     minúsculas (sin él, generamos uno); amount, el monto que acepta, en pesos con hasta 2
     *     decimales (sin él, o en null, cualquier monto); single_use, true para que acepte una
     *     sola transferencia (sin él, no se cierra sola); description, hasta 255 caracteres;
     *     external_reference, tu identificador (el de tu cliente); metadata, hasta 20 pares de
     *     texto. description, external_reference y metadata vuelven en la cuenta (y los dos
     *     últimos, en los eventos de sus transferencias).
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function create(
        array $params = [],
        #[\SensitiveParameter]
        array $options = [],
    ): DedicatedAccount {
        Params::arguments('dedicatedAccounts->create', func_num_args(), ['params', 'options']);
        $values = Params::check(
            'dedicatedAccounts->create',
            $params,
            self::CREATE_PARAMS,
            "['amount' => 45000, 'external_reference' => 'cliente-8812']",
        );
        // Todos opcionales: un null no viaja, y sin ninguno el body es {}. amount se valida solo
        // si vino (sin él, la cuenta acepta cualquier monto).
        $amount = $values['amount'] ?? null;
        $body = [
            'alias' => $values['alias'] ?? null,
            'amount' => $amount === null ? null : Encoding::canonicalAmount($amount),
            // Tal cual vino: false también viaja (para la API es lo mismo que no mandarlo).
            'single_use' => $values['single_use'] ?? null,
            'description' => $values['description'] ?? null,
            'external_reference' => $values['external_reference'] ?? null,
            // Siempre como objeto JSON: [] vacío sería una lista, y la API la rechaza.
            'metadata' => Params::metadata($values['metadata'] ?? null),
        ];
        return $this->requestor->requestAs(
            DedicatedAccount::class,
            'POST',
            self::PATH,
            body: $body,
            options: RequestOptions::check($options),
        );
    }

    /**
     * Una cuenta dedicada tuya, por su CVU (GET /v1/dedicated_accounts/:cvu). Si no existe o no
     * es tuya, da NotFoundException con getErrorCode() === 'DEDICATED_ACCOUNT_NOT_FOUND'. El CVU
     * va siempre como string: como número pierde los ceros de adelante.
     *
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function retrieve(
        string $cvu,
        #[\SensitiveParameter]
        array $options = [],
    ): DedicatedAccount {
        Params::arguments('dedicatedAccounts->retrieve', func_num_args(), ['cvu', 'options']);
        return $this->requestor->requestAs(
            DedicatedAccount::class,
            'GET',
            self::path($cvu),
            options: RequestOptions::check($options),
        );
    }

    /**
     * Cierra una cuenta dedicada (POST /v1/dedicated_accounts/:cvu/close, sin body): queda
     * closed, con closed_by en account, y te avisamos con dedicated_account.closed. Es definitivo:
     * no se puede reabrir, y las transferencias que lleguen después se las devolvemos a quien las
     * hizo (dedicated_account.transfer_returned, con return_reason en account_closed). Cerrar una
     * cerrada la devuelve igual.
     *
     * Su CVU y su alias no se reusan, salvo que tu negocio tenga vencimiento: después de expires_at
     * pueden pasar a otra cuenta tuya. Si ya venció, no la cierres por su CVU: cerrarías la que hoy
     * lo tiene.
     *
     * La idempotency_key es opcional pero recomendada.
     *
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function close(
        string $cvu,
        #[\SensitiveParameter]
        array $options = [],
    ): DedicatedAccount {
        Params::arguments('dedicatedAccounts->close', func_num_args(), ['cvu', 'options']);
        return $this->requestor->requestAs(
            DedicatedAccount::class,
            'POST',
            self::path($cvu) . '/close',
            options: RequestOptions::check($options),
        );
    }

    /** La ruta de una cuenta: su CVU, como cualquier id (los dígitos los valida la API). */
    private static function path(string $cvu): string
    {
        return self::PATH . '/' . Encoding::pathId('cvu', $cvu);
    }
}
