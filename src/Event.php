<?php

declare(strict_types=1);

namespace RayaCash;

/**
 * Un evento de webhook. Armalo con `Webhook::constructEvent(…)` o `$client->constructEvent(…)`.
 *
 * `$event->data->object` es el Transfer, el Payment, el ConnectOrder, la IdentityVerification,
 * la Invoice, el PspCustomer, la PspTransfer, el PspDocumentRequest, la DedicatedAccount o la
 * DedicatedAccountTransfer tal como estaba cuando ocurrió el evento. Los connect.order.* le
 * llegan al dueño de la app (la cuenta conectada recibe sus payment.*), y los
 * identity.verification.* traen la verificación con person siempre en null: para leerlo, pedí la
 * verificación con retrieve(). Los invoice.* son de las facturas que emitís con el Facturador,
 * los psp.*, de los clientes de tu empresa en Raya PSP, y los dedicated_account.*, de tus cuentas
 * dedicadas: la cuenta (created y closed) o una transferencia que le llegó (transfer_received y
 * transfer_returned). webhook.test (el botón «Enviar evento de prueba») trae
 * `{"object": "test", …}`: respondé 2xx e ignoralo. Pueden sumarse tipos nuevos: tu código tiene
 * que ignorarlos.
 *
 * @property-read string $id evt_…: el mismo valor que el header Raya-Event-Id. Procesalo una vez.
 * @property-read 'event' $object
 * @property-read (
 *     'transfer.received'|'transfer.sent'|'transfer.failed'|'payment.created'
 *     |'payment.succeeded'|'payment.failed'|'payment.refunded'
 *     |'dedicated_account.created'|'dedicated_account.transfer_received'
 *     |'dedicated_account.transfer_returned'|'dedicated_account.closed'|'connect.order.created'
 *     |'connect.order.succeeded'|'connect.order.failed'|'connect.order.refunded'
 *     |'identity.verification.verified'|'identity.verification.declined'
 *     |'identity.verification.expired'|'identity.verification.canceled'|'invoice.issued'
 *     |'invoice.rejected'|'invoice.failed'
 *     |'psp.customer.activated'|'psp.customer.updated'|'psp.customer.failed'
 *     |'psp.customer.rejected'|'psp.customer.blocked'|'psp.customer.unblocked'
 *     |'psp.customer.closed'|'psp.transfer.received'|'psp.transfer.sent'
 *     |'psp.transfer.failed'|'psp.document_request.created'|'psp.document_request.closed'
 *     |'webhook.test'|'checkout.created'|'checkout.succeeded'|'checkout.failed'
 *     |'checkout.refunded'
 * ) $type Los checkout.* son los nombres de la 1.1.0 de los connect.order.*: la API ya no los
 *     manda (los trae un evento de antes del cambio, si se reenvía).
 * @property-read string $api_version Versión del formato del evento, por ahora '2026-10-23'.
 * @property-read string $created_at Cuándo ocurrió (ISO 8601 en UTC).
 * @property-read bool $livemode true en tu cuenta real y false en un sandbox. Un evento creado
 *     antes de que la API sumara el campo no lo trae si se reenvía: leelo con
 *     `$event->livemode ?? true` (sin él es de tu cuenta real).
 * @property-read Event\Data $data
 */
final class Event extends RayaObject
{
    public const OBJECT_NAME = 'event';

    public const TYPE_TRANSFER_RECEIVED = 'transfer.received';
    public const TYPE_TRANSFER_SENT = 'transfer.sent';
    public const TYPE_TRANSFER_FAILED = 'transfer.failed';
    public const TYPE_PAYMENT_CREATED = 'payment.created';
    public const TYPE_PAYMENT_SUCCEEDED = 'payment.succeeded';
    public const TYPE_PAYMENT_FAILED = 'payment.failed';
    public const TYPE_PAYMENT_REFUNDED = 'payment.refunded';
    public const TYPE_DEDICATED_ACCOUNT_CREATED = 'dedicated_account.created';
    public const TYPE_DEDICATED_ACCOUNT_TRANSFER_RECEIVED = 'dedicated_account.transfer_received';
    public const TYPE_DEDICATED_ACCOUNT_TRANSFER_RETURNED = 'dedicated_account.transfer_returned';
    public const TYPE_DEDICATED_ACCOUNT_CLOSED = 'dedicated_account.closed';
    public const TYPE_CONNECT_ORDER_CREATED = 'connect.order.created';
    public const TYPE_CONNECT_ORDER_SUCCEEDED = 'connect.order.succeeded';
    public const TYPE_CONNECT_ORDER_FAILED = 'connect.order.failed';
    public const TYPE_CONNECT_ORDER_REFUNDED = 'connect.order.refunded';
    public const TYPE_IDENTITY_VERIFICATION_VERIFIED = 'identity.verification.verified';
    public const TYPE_IDENTITY_VERIFICATION_DECLINED = 'identity.verification.declined';
    public const TYPE_IDENTITY_VERIFICATION_EXPIRED = 'identity.verification.expired';
    public const TYPE_IDENTITY_VERIFICATION_CANCELED = 'identity.verification.canceled';
    public const TYPE_INVOICE_ISSUED = 'invoice.issued';
    public const TYPE_INVOICE_REJECTED = 'invoice.rejected';
    public const TYPE_INVOICE_FAILED = 'invoice.failed';
    public const TYPE_PSP_CUSTOMER_ACTIVATED = 'psp.customer.activated';
    public const TYPE_PSP_CUSTOMER_UPDATED = 'psp.customer.updated';
    public const TYPE_PSP_CUSTOMER_FAILED = 'psp.customer.failed';
    public const TYPE_PSP_CUSTOMER_REJECTED = 'psp.customer.rejected';
    public const TYPE_PSP_CUSTOMER_BLOCKED = 'psp.customer.blocked';
    public const TYPE_PSP_CUSTOMER_UNBLOCKED = 'psp.customer.unblocked';
    public const TYPE_PSP_CUSTOMER_CLOSED = 'psp.customer.closed';
    public const TYPE_PSP_TRANSFER_RECEIVED = 'psp.transfer.received';
    public const TYPE_PSP_TRANSFER_SENT = 'psp.transfer.sent';
    public const TYPE_PSP_TRANSFER_FAILED = 'psp.transfer.failed';
    public const TYPE_PSP_DOCUMENT_REQUEST_CREATED = 'psp.document_request.created';
    public const TYPE_PSP_DOCUMENT_REQUEST_CLOSED = 'psp.document_request.closed';
    public const TYPE_WEBHOOK_TEST = 'webhook.test';

    // Los nombres de la 1.1.0, con los valores nuevos: el código que compara $event->type con
    // ellos sigue reconociendo los eventos de Raya Connect.

    /** @deprecated Desde la 1.2.0: usá TYPE_CONNECT_ORDER_CREATED. Se elimina en la 2.0.0. */
    public const TYPE_CHECKOUT_CREATED = self::TYPE_CONNECT_ORDER_CREATED;
    /** @deprecated Desde la 1.2.0: usá TYPE_CONNECT_ORDER_SUCCEEDED. Se elimina en la 2.0.0. */
    public const TYPE_CHECKOUT_SUCCEEDED = self::TYPE_CONNECT_ORDER_SUCCEEDED;
    /** @deprecated Desde la 1.2.0: usá TYPE_CONNECT_ORDER_FAILED. Se elimina en la 2.0.0. */
    public const TYPE_CHECKOUT_FAILED = self::TYPE_CONNECT_ORDER_FAILED;
    /** @deprecated Desde la 1.2.0: usá TYPE_CONNECT_ORDER_REFUNDED. Se elimina en la 2.0.0. */
    public const TYPE_CHECKOUT_REFUNDED = self::TYPE_CONNECT_ORDER_REFUNDED;

    protected const INNER_CLASSES = ['data' => Event\Data::class];
}
