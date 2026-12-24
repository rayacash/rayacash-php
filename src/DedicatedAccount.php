<?php

declare(strict_types=1);

namespace RayaCash;

use RayaCash\Internal\GlobalState;
use RayaCash\Internal\Params;
use RayaCash\Service\DedicatedAccountService;

/**
 * Una cuenta dedicada: un CVU fijo, con su alias, solo para un cliente que te paga. Toda
 * transferencia que llega a una cuenta active (y, si tiene amount, por exactamente ese monto) se
 * suma a tu saldo como un cobro y te avisamos con dedicated_account.transfer_received; la que no
 * aceptamos se la devolvemos a quien la hizo y te avisamos con
 * dedicated_account.transfer_returned (las transferencias son DedicatedAccountTransfer, solo en
 * los webhooks). Una de un solo uso (single_use) acepta una sola: con la primera que aceptamos la
 * cerramos, con closed_by en single_use.
 *
 * La creás desde tu servidor, con tu clave secreta, y la identifica su cvu: no tiene id. status
 * y closed_by pueden sumar valores: tu código tiene que ignorarlos.
 *
 * @property-read string $cvu El CVU: 22 dígitos, siempre como string. No se reusa, tampoco después
 *     de cerrarla, salvo que tu negocio tenga vencimiento: después de expires_at puede pasar a otra
 *     cuenta tuya. Con vencimiento, una cuenta la identifican su cvu y su created_at.
 * @property-read 'dedicated_account' $object
 * @property-read string|null $alias El alias del CVU: el que pediste o uno que generamos. null si
 *     no pediste uno y no lo pudimos registrar. No se reusa, tampoco después de cerrarla, salvo que
 *     tu negocio tenga vencimiento: después de expires_at puede pasar a otra cuenta tuya.
 * @property-read string $holder_name El titular que ve quien transfiere: tu nombre comercial cuando
 *     creaste la cuenta. No cambia después.
 * @property-read string $status active (acepta transferencias) o closed (las que llegan se las
 *     devolvemos a quien las hizo; closed_by dice quién la cerró). Pueden sumarse valores.
 * @property-read int|float|null $amount El monto que acepta, en pesos: una transferencia por otro
 *     monto se devuelve. null si acepta cualquier monto.
 * @property-read bool $single_use true si es de un solo uso: con la primera transferencia que
 *     aceptamos la cerramos (closed_by en single_use). false si no se cierra sola.
 * @property-read string $currency Siempre 'ARS'.
 * @property-read string|null $description
 * @property-read string|null $external_reference Tu identificador (por ejemplo, el de tu cliente).
 * @property-read array<array-key, string> $metadata Tus pares clave-valor ([] si no mandaste).
 *     PHP convierte las claves que parecen enteros ('8812') en int, y "0", "1"… en una lista:
 *     para mandarla de vuelta, (object) $dedicatedAccount->metadata.
 * @property-read string $created_at Fecha ISO 8601 en UTC, como '2026-10-24T13:05:12Z'.
 * @property-read string|null $expires_at Hasta cuándo el CVU es de esta cuenta, si tu negocio
 *     tiene vencimiento; null si no (también en las que creás con alias, que no vencen). Si a esa
 *     hora sigue active, la cerramos, con closed_by en expired. Después, su CVU y su alias pueden
 *     pasar a otra cuenta tuya que crees sin alias. Puede cambiar, si cambia el vencimiento de tu
 *     negocio: el vigente es el que devuelve retrieve(). Un evento de antes de que la API sumara
 *     el campo no lo trae: leelo con `$dedicatedAccount->expires_at ?? null`.
 * @property-read string|null $closed_at Cuándo se cerró. null si está active.
 * @property-read string|null $closed_by Quién la cerró: account (vos), raya (nosotros), single_use
 *     (era de un solo uso y la cerramos con la transferencia que aceptamos) o expired (venció:
 *     seguía active a su expires_at y la cerramos). null si está active. Pueden sumarse valores.
 */
final class DedicatedAccount extends RayaObject
{
    public const OBJECT_NAME = 'dedicated_account';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_CLOSED = 'closed';

    public const CLOSED_BY_ACCOUNT = 'account';
    public const CLOSED_BY_RAYA = 'raya';
    public const CLOSED_BY_SINGLE_USE = 'single_use';
    public const CLOSED_BY_EXPIRED = 'expired';

    protected const PLAIN_FIELDS = ['metadata'];

    /**
     * Cierra esta cuenta dedicada por su CVU, con el cliente del que vino (o con el estilo global,
     * si la armaste a mano o la deserializaste). Si ya venció, no la cierres: cerrarías la que hoy
     * lo tiene. Devuelve la cuenta cerrada: este objeto no cambia.
     *
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public function close(#[\SensitiveParameter] array $options = []): DedicatedAccount
    {
        Params::arguments('$dedicatedAccount->close', func_num_args(), ['options']);
        $cvu = $this->rawValue('cvu');
        if (!is_string($cvu) || $cvu === '') {
            throw new \ValueError('Esta DedicatedAccount no tiene cvu: no se puede cerrar.');
        }
        return (new DedicatedAccountService($this->resolveRequestor()))->close($cvu, $options);
    }

    // --- Estilo global (create/retrieve y closeByCvu); ver DedicatedAccountService. ---

    /**
     * Crea una cuenta dedicada, con tu clave secreta (RayaCash::setApiKey() o api_key). Ver
     * `$client->dedicatedAccounts->create()`.
     *
     * @param array{
     *     alias?: string|null,
     *     amount?: int|float|string|\Stringable|null,
     *     single_use?: bool|null,
     *     description?: string|null,
     *     external_reference?: string|null,
     *     metadata?: array<string, string>|\stdClass|null,
     * } $params
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function create(
        array $params = [],
        #[\SensitiveParameter]
        array $options = [],
    ): DedicatedAccount {
        Params::arguments('DedicatedAccount::create', func_num_args(), ['params', 'options']);
        return (new DedicatedAccountService(GlobalState::requestor()))->create($params, $options);
    }

    /**
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function retrieve(
        string $cvu,
        #[\SensitiveParameter]
        array $options = [],
    ): DedicatedAccount {
        Params::arguments('DedicatedAccount::retrieve', func_num_args(), ['cvu', 'options']);
        return (new DedicatedAccountService(GlobalState::requestor()))->retrieve($cvu, $options);
    }

    /**
     * Cierra una cuenta dedicada por su CVU, con el estilo global. Desde una cuenta que ya tenés,
     * usá `$dedicatedAccount->close()`: PHP no deja tener un close() estático y otro de
     * instancia, y una cuenta dedicada no tiene id (la identifica su CVU).
     *
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function closeByCvu(
        string $cvu,
        #[\SensitiveParameter]
        array $options = [],
    ): DedicatedAccount {
        Params::arguments('DedicatedAccount::closeByCvu', func_num_args(), ['cvu', 'options']);
        return (new DedicatedAccountService(GlobalState::requestor()))->close($cvu, $options);
    }
}
