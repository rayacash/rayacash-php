<?php

declare(strict_types=1);

namespace RayaCash;

/**
 * Una transferencia que llegó al CVU (o al alias) de una de tus cuentas dedicadas. Llega en los
 * webhooks dedicated_account.transfer_received (la aceptamos: se suma a tu saldo como un cobro) y
 * dedicated_account.transfer_returned (no la aceptamos y se la devolvimos a quien la hizo: el
 * motivo, en return_reason), y en el listed de una conciliación
 * ($client->reconciliations->create(), desde la 1.7.0). No tiene un endpoint para leerla por su
 * id ni hay un listado: los webhooks son el registro de lo que aceptamos y de lo que devolvemos.
 * El mismo evento puede llegar más de una vez: deduplicá por su id (dat_…). Si alguien te dice
 * que transfirió a una cuenta dedicada y no tenés su evento, consultala con
 * $client->reconciliations->create(); si no la encontramos, escribinos a soporte@raya.cash con el
 * CVU, la fecha y el monto. status y return_reason pueden sumar valores: tu código tiene que
 * ignorarlos.
 *
 * @property-read string $id dat_ y 24 letras o números: la clave para procesarla una sola vez.
 * @property-read 'dedicated_account.transfer' $object
 * @property-read string $dedicated_account El CVU de la cuenta dedicada a la que llegó.
 * @property-read string $status received (la aceptamos) o returned (se la devolvimos a quien la
 *     hizo). Pueden sumarse valores.
 * @property-read int|float|null $amount Lo que transfirieron, en pesos. null solo si no pudimos
 *     leer el importe.
 * @property-read string $currency Siempre 'ARS'.
 * @property-read DedicatedAccountTransfer\Payer|null $payer Quién transfirió: datos personales.
 * @property-read string|null $reference El identificador de la transferencia en la red de
 *     transferencias. null si vino desde una cuenta de Raya.
 * @property-read string|null $external_reference El de la cuenta dedicada.
 * @property-read array<array-key, string> $metadata La de la cuenta dedicada ([] si no tiene).
 * @property-read string|null $return_reason Por qué se la devolvimos: amount_mismatch (otro monto
 *     que el de la cuenta), account_closed (la cuenta estaba cerrada), account_unavailable (tu
 *     cuenta de Raya no podía recibir en ese momento) o amount_not_supported (más de
 *     99999999.99 o un importe que no pudimos leer). null si la aceptamos. Pueden sumarse
 *     valores.
 * @property-read string $created_at Cuándo la procesamos (ISO 8601 en UTC).
 * @property-read string|null $returned_at Cuándo salió la devolución. null si la aceptamos.
 */
final class DedicatedAccountTransfer extends RayaObject
{
    public const OBJECT_NAME = 'dedicated_account.transfer';

    public const STATUS_RECEIVED = 'received';
    public const STATUS_RETURNED = 'returned';

    public const RETURN_REASON_AMOUNT_MISMATCH = 'amount_mismatch';
    public const RETURN_REASON_ACCOUNT_CLOSED = 'account_closed';
    public const RETURN_REASON_ACCOUNT_UNAVAILABLE = 'account_unavailable';
    public const RETURN_REASON_AMOUNT_NOT_SUPPORTED = 'amount_not_supported';

    protected const INNER_CLASSES = ['payer' => DedicatedAccountTransfer\Payer::class];
    protected const PLAIN_FIELDS = ['metadata'];
}
