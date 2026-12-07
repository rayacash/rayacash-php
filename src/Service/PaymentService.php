<?php

declare(strict_types=1);

namespace RayaCash\Service;

use RayaCash\Internal\Encoding;
use RayaCash\Internal\Params;
use RayaCash\Internal\RequestOptions;
use RayaCash\Internal\Requestor;
use RayaCash\Payment;

/**
 * `$client->payments`: cobrar por transferencia, con un CVU exclusivo por pago.
 *
 * @final
 */
class PaymentService
{
    // El espejo de la API (publicapi/payment_params.py): en este orden viaja el body.
    private const CREATE_PARAMS = [
        'amount',
        'description',
        'external_reference',
        'return_url',
        'metadata',
        'merchant',
    ];

    /**
     * `$client->payments->merchants->create/retrieve/list/update/deactivate/reactivate()`: las
     * empresas (o personas) en cuyo nombre cobrás (el CVU de cada pago sale a nombre de su
     * descriptor).
     */
    public readonly MerchantService $merchants;

    /** @internal Lo arma RayaClient (o el estilo global). */
    public function __construct(private readonly Requestor $requestor)
    {
        $this->merchants = new MerchantService($requestor);
    }

    /**
     * Crea un pago pending con un CVU y un alias exclusivos (POST /v1/payments).
     *
     * Mostrale a quien paga bank_transfer->cvu y bank_transfer->alias, o mandalo a checkout_url.
     * Te avisamos con payment.succeeded cuando llega la transferencia. Puede tardar hasta 40 s si
     * damos de alta un CVU nuevo (el timeout por defecto es de 65 s).
     *
     * Con merchant (el id de uno de tus merchants), el CVU sale a nombre de su descriptor (si en
     * ese momento no hay uno, a nombre de tu negocio o de Raya Cash) y el pago lo trae en
     * `$payment->merchant`. Uno que no existe o no es tuyo da NotFoundException con
     * getErrorCode() === 'MERCHANT_NOT_FOUND' (y merchant en getParam()); uno inactive,
     * ConflictException con getErrorCode() === 'MERCHANT_STATUS_CONFLICT'. Antes de mandar nada
     * falla un merchant que no es un string (por ejemplo, el Merchant entero en vez de su id).
     *
     * Sin amount (o con amount en null), el pago es de monto abierto: quien paga transfiere el
     * monto que quiera, la primera transferencia lo deja succeeded (nunca falla por monto) y lo
     * que llegó es su monto. Hasta entonces `$payment->amount` es null; después, es igual a
     * amount_received. Como cualquier monto lo paga, mirá amount_received antes de entregar. Para
     * pedirlo, nunca mandes 'amount' => 0: da InvalidRequestException con getErrorCode() ===
     * 'PARAMETER_INVALID'.
     *
     * La idempotency_key es opcional pero recomendada: guardala con el pedido y reusala si
     * reintentás. Si no la pasás, generamos una que protege los reintentos de esta llamada.
     *
     * @param array{
     *     amount?: int|float|string|\Stringable|null,
     *     description?: string|null,
     *     external_reference?: string|null,
     *     return_url?: string|null,
     *     metadata?: array<string, string>|\stdClass|null,
     *     merchant?: string|null,
     * } $params amount en pesos, hasta 2 decimales, entre 0.01 y 99999999.99 (sin él, o en null,
     *     monto abierto); description, hasta 255 caracteres; external_reference, tu identificador
     *     (el número de pedido); return_url, a dónde vuelve quien paga desde checkout_url;
     *     metadata, hasta 20 pares de texto; merchant, el id del merchant en cuyo nombre cobrás
     *     (mch_…), active.
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function create(array $params, #[\SensitiveParameter] array $options = []): Payment
    {
        Params::arguments('payments->create', func_num_args(), ['params', 'options']);
        $values = Params::check(
            'payments->create',
            $params,
            self::CREATE_PARAMS,
            "['amount' => 15000]",
        );
        // El id, no el Merchant entero. Su formato (mch_ y 24 letras y números) lo valida la API.
        $merchant = $values['merchant'] ?? null;
        if ($merchant !== null && !is_string($merchant)) {
            throw new \TypeError(
                'merchant tiene que ser un string con el id de un merchant (mch_…), no '
                . get_debug_type($merchant) . '.',
            );
        }
        // Sin amount (o en null), un pago de monto abierto: amount no viaja y el body puede quedar
        // en {}, que la API toma igual que {"amount": null}. El null se resuelve acá y no en
        // Encoding::canonicalAmount(), que lo sigue rechazando: la comparten transferencias,
        // payouts, facturas y Raya PSP, donde el monto es obligatorio. Un 0 viaja tal cual (no es
        // monto abierto) y lo rechaza la API.
        $amount = $values['amount'] ?? null;
        $body = [
            'amount' => $amount === null ? null : Encoding::canonicalAmount($amount),
            'description' => $values['description'] ?? null,
            'external_reference' => $values['external_reference'] ?? null,
            'return_url' => $values['return_url'] ?? null,
            // Siempre como objeto JSON: [] vacío sería una lista, y la API la rechaza.
            'metadata' => Params::metadata($values['metadata'] ?? null),
            'merchant' => $merchant,
        ];
        return $this->requestor->requestAs(
            Payment::class,
            'POST',
            '/v1/payments',
            body: $body,
            options: RequestOptions::check($options),
        );
    }

    /**
     * Un pago de tu negocio (GET /v1/payments/:id).
     *
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function retrieve(string $paymentId, #[\SensitiveParameter] array $options = []): Payment
    {
        Params::arguments('payments->retrieve', func_num_args(), ['paymentId', 'options']);
        return $this->requestor->requestAs(
            Payment::class,
            'GET',
            '/v1/payments/' . Encoding::pathId('paymentId', $paymentId),
            options: RequestOptions::check($options),
        );
    }

    /**
     * Devuelve todo lo recibido a la cuenta desde la que se pagó (POST /v1/payments/:id/refund).
     *
     * Solo pagos succeeded, hasta 30 días después de paid_at. Es total: no hay reembolsos
     * parciales. Si la confirmación tarda, sale ApiException con getErrorCode() ===
     * 'BANK_UNAVAILABLE': reintentá más tarde con la misma idempotency_key (nunca se manda dos
     * veces) o esperá el webhook payment.refunded.
     *
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function refund(string $paymentId, #[\SensitiveParameter] array $options = []): Payment
    {
        Params::arguments('payments->refund', func_num_args(), ['paymentId', 'options']);
        return $this->requestor->requestAs(
            Payment::class,
            'POST',
            '/v1/payments/' . Encoding::pathId('paymentId', $paymentId) . '/refund',
            options: RequestOptions::check($options),
        );
    }
}
