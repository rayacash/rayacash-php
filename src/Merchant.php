<?php

declare(strict_types=1);

namespace RayaCash;

use RayaCash\Internal\GlobalState;
use RayaCash\Internal\Params;
use RayaCash\Service\MerchantService;

/**
 * Un merchant: una empresa (o una persona) que es tu cliente y en cuyo nombre cobrás. El CVU de
 * cada pago que creás con su id (merchant, en `$client->payments->create()`) sale a nombre de su
 * descriptor: es lo que ve quien paga en su banco o billetera y en la página de pago. La plata se
 * acredita en tu cuenta, como en cualquier pago.
 *
 * Lo creás desde tu servidor, con tu clave secreta: antes verificamos el descriptor con el banco.
 * status y deactivated_by pueden sumar valores: tu código tiene que ignorarlos.
 *
 * @property-read string $id mch_ y 24 letras o números.
 * @property-read 'merchant' $object
 * @property-read string $name El nombre de la empresa o de la persona, como lo mandaste: es para
 *     vos (quien paga ve el descriptor).
 * @property-read string $descriptor El nombre que ve quien paga: el titular del CVU de cada pago
 *     con este merchant, en mayúsculas y sin tildes, como lo registró el banco.
 * @property-read string $tax_id Su CUIT o CUIL: 11 dígitos, sin guiones.
 * @property-read 'active'|'inactive' $status active: acepta pagos nuevos. inactive: lo
 *     desactivaste vos o nosotros (deactivated_by dice quién), y un pago nuevo con él da
 *     MERCHANT_STATUS_CONFLICT; los que ya creaste se pueden pagar hasta que vencen.
 * @property-read 'account'|'raya'|null $deactivated_by Quién lo desactivó: account (vos) o raya
 *     (nosotros: no lo podés reactivar ni actualizar). null si está active.
 * @property-read string $created_at Fecha ISO 8601 en UTC, como '2026-11-27T14:00:00Z'.
 */
final class Merchant extends RayaObject
{
    public const OBJECT_NAME = 'merchant';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    public const DEACTIVATED_BY_ACCOUNT = 'account';
    public const DEACTIVATED_BY_RAYA = 'raya';

    /**
     * Cambia el nombre o el descriptor de este merchant, con el cliente del que vino (o con el
     * estilo global, si lo armaste a mano o lo deserializaste). Devuelve el merchant actualizado:
     * este objeto no cambia.
     *
     * @param array{
     *     name?: string|null,
     *     descriptor?: string|null,
     * } $params
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public function update(array $params, #[\SensitiveParameter] array $options = []): Merchant
    {
        Params::arguments('$merchant->update', func_num_args(), ['params', 'options']);
        $id = $this->idFor('actualizar');
        return (new MerchantService($this->resolveRequestor()))->update($id, $params, $options);
    }

    /**
     * Desactiva este merchant, con el cliente del que vino (o con el estilo global). Devuelve el
     * merchant actualizado: este objeto no cambia.
     *
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public function deactivate(#[\SensitiveParameter] array $options = []): Merchant
    {
        Params::arguments('$merchant->deactivate', func_num_args(), ['options']);
        $id = $this->idFor('desactivar');
        return (new MerchantService($this->resolveRequestor()))->deactivate($id, $options);
    }

    /**
     * Reactiva este merchant, con el cliente del que vino (o con el estilo global). Devuelve el
     * merchant actualizado: este objeto no cambia.
     *
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public function reactivate(#[\SensitiveParameter] array $options = []): Merchant
    {
        Params::arguments('$merchant->reactivate', func_num_args(), ['options']);
        $id = $this->idFor('reactivar');
        return (new MerchantService($this->resolveRequestor()))->reactivate($id, $options);
    }

    // --- Estilo global (create/retrieve/list y updateById/deactivateById/reactivateById); ver
    // MerchantService. ---

    /**
     * Crea un merchant, con tu clave secreta (RayaCash::setApiKey() o api_key). Ver
     * `$client->payments->merchants->create()`.
     *
     * @param array{
     *     name: string,
     *     descriptor: string,
     *     tax_id: string,
     * } $params
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function create(
        array $params,
        #[\SensitiveParameter]
        array $options = [],
    ): Merchant {
        Params::arguments('Merchant::create', func_num_args(), ['params', 'options']);
        return (new MerchantService(GlobalState::requestor()))->create($params, $options);
    }

    /**
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function retrieve(
        string $merchantId,
        #[\SensitiveParameter]
        array $options = [],
    ): Merchant {
        Params::arguments('Merchant::retrieve', func_num_args(), ['merchantId', 'options']);
        return (new MerchantService(GlobalState::requestor()))->retrieve($merchantId, $options);
    }

    /**
     * @param array{
     *     status?: 'active'|'inactive'|null,
     *     limit?: int|null,
     *     cursor?: string|null,
     * } $params
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @return ListObject<Merchant>
     */
    public static function list(
        array $params = [],
        #[\SensitiveParameter]
        array $options = [],
    ): ListObject {
        Params::arguments('Merchant::list', func_num_args(), ['params', 'options']);
        return (new MerchantService(GlobalState::requestor()))->list($params, $options);
    }

    /**
     * Cambia el nombre o el descriptor de un merchant por id, con el estilo global. Desde un
     * merchant que ya tenés, usá `$merchant->update()`.
     *
     * @param array{
     *     name?: string|null,
     *     descriptor?: string|null,
     * } $params
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function updateById(
        string $merchantId,
        array $params,
        #[\SensitiveParameter]
        array $options = [],
    ): Merchant {
        Params::arguments(
            'Merchant::updateById',
            func_num_args(),
            ['merchantId', 'params', 'options'],
        );
        return (new MerchantService(GlobalState::requestor()))->update(
            $merchantId,
            $params,
            $options,
        );
    }

    /**
     * Desactiva un merchant por id, con el estilo global. Desde un merchant que ya tenés, usá
     * `$merchant->deactivate()`.
     *
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function deactivateById(
        string $merchantId,
        #[\SensitiveParameter]
        array $options = [],
    ): Merchant {
        Params::arguments('Merchant::deactivateById', func_num_args(), ['merchantId', 'options']);
        return (new MerchantService(GlobalState::requestor()))->deactivate($merchantId, $options);
    }

    /**
     * Reactiva un merchant por id, con el estilo global. Desde un merchant que ya tenés, usá
     * `$merchant->reactivate()`.
     *
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function reactivateById(
        string $merchantId,
        #[\SensitiveParameter]
        array $options = [],
    ): Merchant {
        Params::arguments('Merchant::reactivateById', func_num_args(), ['merchantId', 'options']);
        return (new MerchantService(GlobalState::requestor()))->reactivate($merchantId, $options);
    }

    /** El id de este merchant, para una acción: sin id, no hay a quién. */
    private function idFor(string $action): string
    {
        $id = $this->rawValue('id');
        if (!is_string($id) || $id === '') {
            throw new \ValueError("Este Merchant no tiene id: no se puede {$action}.");
        }
        return $id;
    }
}
