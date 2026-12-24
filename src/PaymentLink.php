<?php

declare(strict_types=1);

namespace RayaCash;

use RayaCash\Internal\GlobalState;
use RayaCash\Internal\Params;
use RayaCash\Service\PaymentLinkService;

/**
 * Un link de pago: compartís su checkout_url, nuestra página, y tu cliente elige qué lleva y paga
 * por transferencia. Cada pago es un Payment: te avisamos con payment.succeeded, con el id de este
 * link en metadata['payment_link'].
 *
 * Lo creás desde tu servidor, con tu clave secreta. status puede sumar valores: tu código tiene
 * que ignorarlos.
 *
 * @phpstan-import-type PaymentLinkCreateParams from PaymentLinkService
 * @phpstan-import-type PaymentLinkUpdateParams from PaymentLinkService
 * @property-read string $id plink_ y 24 letras o números.
 * @property-read 'payment_link' $object
 * @property-read 'active'|'inactive' $status active: se puede pagar, salvo que esté sold_out o que
 *     tu negocio se quede sin nombre comercial aprobado. inactive: lo eliminaste o lo apagaste, y
 *     se puede volver a activar. Pueden sumarse valores.
 * @property-read string $title Cómo se llama en tu dashboard: el que mandaste o, sin uno, el nombre
 *     de lo que vendés. Puede verse en la vista previa al compartirlo. En uno de monto abierto es
 *     el concepto que ve quien paga.
 * @property-read string $checkout_url La página de pago, para compartir. No cambia, tampoco si lo
 *     apagás y lo volvés a activar.
 * @property-read bool $open_amount true si quien paga elige el monto (items es []).
 * @property-read list<PaymentLink\Item> $items Lo que vendés: quien paga elige uno.
 * @property-read string $currency Siempre 'ARS'.
 * @property-read PaymentLink\Promotion|null $promotion null si no tiene.
 * @property-read bool $recurring true si es una suscripción mensual.
 * @property-read int $max_quantity Cuántas unidades puede llevar quien paga.
 * @property-read int|null $max_payments Cuántos pagos acepta. null si no tiene tope.
 * @property-read PaymentLink\Collect $collect Qué datos le pide a quien paga.
 * @property-read PaymentLink\AfterPayment $after_payment Qué ve quien paga cuando se acredita.
 * @property-read bool $sold_out true si llegó a max_payments: nadie más puede empezar a pagarlo.
 *     Cuentan los pagos acreditados (también los que reembolsaste) y los que están en curso (si uno
 *     no se paga a tiempo, libera su lugar), pero no las cuotas de una suscripción.
 * @property-read int $paid_count Cuántos pagos tiene acreditados, sin los reembolsados.
 * @property-read int|float $paid_amount Por cuánto, en pesos, sin descontar comisiones.
 * @property-read string $created_at Fecha ISO 8601 en UTC, como '2026-12-23T15:04:05Z'.
 * @property-read string|null $deactivated_at Cuándo lo apagaste. null si está active.
 */
final class PaymentLink extends RayaObject
{
    public const OBJECT_NAME = 'payment_link';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    /** Los dos after_payment->type: un mensaje o un botón a tu sitio. */
    public const AFTER_PAYMENT_MESSAGE = 'message';
    public const AFTER_PAYMENT_REDIRECT = 'redirect';

    protected const INNER_CLASSES = [
        'items' => PaymentLink\Item::class,
        'promotion' => PaymentLink\Promotion::class,
        'collect' => PaymentLink\Collect::class,
        'after_payment' => PaymentLink\AfterPayment::class,
    ];

    /**
     * Cambia este link, con el cliente del que vino (o con el estilo global, si lo armaste a mano
     * o lo deserializaste). Para sacarle el tope de pagos, mandá max_payments en ''. Devuelve el
     * link actualizado: este objeto no cambia.
     *
     * @param PaymentLinkUpdateParams $params
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public function update(array $params, #[\SensitiveParameter] array $options = []): PaymentLink
    {
        Params::arguments('$paymentLink->update', func_num_args(), ['params', 'options']);
        $id = $this->idFor('no se puede actualizar');
        return (new PaymentLinkService($this->resolveRequestor()))->update($id, $params, $options);
    }

    /**
     * Elimina este link, con el cliente del que vino (o con el estilo global): queda inactive y su
     * página deja de aceptar pagos. Devuelve el link actualizado: este objeto no cambia.
     *
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public function delete(#[\SensitiveParameter] array $options = []): PaymentLink
    {
        Params::arguments('$paymentLink->delete', func_num_args(), ['options']);
        $id = $this->idFor('no se puede eliminar');
        return (new PaymentLinkService($this->resolveRequestor()))->delete($id, $options);
    }

    /**
     * Los pagos de este link, del más nuevo al más viejo, con el cliente del que vino (o con el
     * estilo global).
     *
     * @param array{
     *     status?: 'pending'|'succeeded'|'expired'|'failed'|'refunded'|null,
     *     limit?: int|null,
     *     cursor?: string|null,
     * } $params
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @return ListObject<Payment>
     */
    public function listPayments(
        array $params = [],
        #[\SensitiveParameter]
        array $options = [],
    ): ListObject {
        Params::arguments('$paymentLink->listPayments', func_num_args(), ['params', 'options']);
        $id = $this->idFor('no se pueden listar sus pagos');
        $service = new PaymentLinkService($this->resolveRequestor());
        return $service->listPayments($id, $params, $options);
    }

    // --- Estilo global (create/retrieve/list y updateById/deleteById/listPaymentsById); ver
    // PaymentLinkService. ---

    /**
     * Crea un link de pago, con tu clave secreta (RayaCash::setApiKey() o api_key). Ver
     * `$client->paymentLinks->create()`.
     *
     * @param PaymentLinkCreateParams $params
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
    ): PaymentLink {
        Params::arguments('PaymentLink::create', func_num_args(), ['params', 'options']);
        return (new PaymentLinkService(GlobalState::requestor()))->create($params, $options);
    }

    /**
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function retrieve(
        string $paymentLinkId,
        #[\SensitiveParameter]
        array $options = [],
    ): PaymentLink {
        Params::arguments('PaymentLink::retrieve', func_num_args(), ['paymentLinkId', 'options']);
        return (new PaymentLinkService(GlobalState::requestor()))->retrieve(
            $paymentLinkId,
            $options,
        );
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
     * @return ListObject<PaymentLink>
     */
    public static function list(
        array $params = [],
        #[\SensitiveParameter]
        array $options = [],
    ): ListObject {
        Params::arguments('PaymentLink::list', func_num_args(), ['params', 'options']);
        return (new PaymentLinkService(GlobalState::requestor()))->list($params, $options);
    }

    /**
     * Cambia un link de pago por id, con el estilo global. Desde un link que ya tenés, usá
     * `$paymentLink->update()`.
     *
     * @param PaymentLinkUpdateParams $params
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function updateById(
        string $paymentLinkId,
        array $params,
        #[\SensitiveParameter]
        array $options = [],
    ): PaymentLink {
        Params::arguments(
            'PaymentLink::updateById',
            func_num_args(),
            ['paymentLinkId', 'params', 'options'],
        );
        return (new PaymentLinkService(GlobalState::requestor()))->update(
            $paymentLinkId,
            $params,
            $options,
        );
    }

    /**
     * Elimina un link de pago por id, con el estilo global. Desde un link que ya tenés, usá
     * `$paymentLink->delete()`.
     *
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function deleteById(
        string $paymentLinkId,
        #[\SensitiveParameter]
        array $options = [],
    ): PaymentLink {
        Params::arguments('PaymentLink::deleteById', func_num_args(), ['paymentLinkId', 'options']);
        return (new PaymentLinkService(GlobalState::requestor()))->delete($paymentLinkId, $options);
    }

    /**
     * Los pagos de un link por id, con el estilo global. Desde un link que ya tenés, usá
     * `$paymentLink->listPayments()`.
     *
     * @param array{
     *     status?: 'pending'|'succeeded'|'expired'|'failed'|'refunded'|null,
     *     limit?: int|null,
     *     cursor?: string|null,
     * } $params
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @return ListObject<Payment>
     */
    public static function listPaymentsById(
        string $paymentLinkId,
        array $params = [],
        #[\SensitiveParameter]
        array $options = [],
    ): ListObject {
        Params::arguments(
            'PaymentLink::listPaymentsById',
            func_num_args(),
            ['paymentLinkId', 'params', 'options'],
        );
        return (new PaymentLinkService(GlobalState::requestor()))->listPayments(
            $paymentLinkId,
            $params,
            $options,
        );
    }

    /** El id de este link, para una acción: sin id, no hay a quién. */
    private function idFor(string $problem): string
    {
        $id = $this->rawValue('id');
        if (!is_string($id) || $id === '') {
            throw new \ValueError("Este PaymentLink no tiene id: {$problem}.");
        }
        return $id;
    }
}
