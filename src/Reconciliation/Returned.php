<?php

declare(strict_types=1);

namespace RayaCash\Reconciliation;

use RayaCash\RayaObject;

/**
 * Qué pasa con una transferencia que llegó y no se acreditó (ningún pago la tomó): solo en
 * returned. No suma a tu saldo. Normalmente se la devolvemos automáticamente a quien la hizo:
 * status dice en qué está. status y reason pueden sumar valores: tu código tiene que ignorarlos.
 *
 * @property-read string $status returning (se la estamos devolviendo), returned (se la
 *     devolvimos: returned_at dice cuándo), review (la estamos revisando antes de devolverla) o
 *     closed (no la devolvemos automáticamente: si tenés dudas, escribinos a soporte@raya.cash).
 *     Pueden sumarse valores (Returned::STATUS_*).
 * @property-read string|null $reason Por qué no se acreditó, solo si llegó al CVU de un pago:
 *     no_payment (el CVU no esperaba ningún pago), expired_unpaid (llegó después del vencimiento
 *     del pago), canceled (el pago ya estaba cancelado), paid (ya estaba pagado), failed (ya había
 *     fallado) o refunded (ya estaba reembolsado). null si no lo sabemos, y siempre en una cuenta
 *     dedicada. Pueden sumarse valores (Returned::REASON_*).
 * @property-read string|null $returned_at Cuándo se la devolvimos (ISO 8601 en UTC): solo con
 *     status en returned.
 */
final class Returned extends RayaObject
{
    /** Se la estamos devolviendo. */
    public const STATUS_RETURNING = 'returning';
    /** Se la devolvimos (returned_at dice cuándo). */
    public const STATUS_RETURNED = 'returned';
    /** La estamos revisando antes de devolverla. */
    public const STATUS_REVIEW = 'review';
    /** No la devolvemos automáticamente: si tenés dudas, escribinos a soporte@raya.cash. */
    public const STATUS_CLOSED = 'closed';

    public const REASON_NO_PAYMENT = 'no_payment';
    public const REASON_EXPIRED_UNPAID = 'expired_unpaid';
    public const REASON_CANCELED = 'canceled';
    public const REASON_PAID = 'paid';
    public const REASON_FAILED = 'failed';
    public const REASON_REFUNDED = 'refunded';
}
