<?php

declare(strict_types=1);

namespace RayaCash\Internal;

use RayaCash\Balance;
use RayaCash\ConnectOrder;
use RayaCash\ConnectPayout;
use RayaCash\DedicatedAccount;
use RayaCash\DedicatedAccountTransfer;
use RayaCash\Event;
use RayaCash\IdentityVerification;
use RayaCash\IdentityVerificationFiles;
use RayaCash\Invoice;
use RayaCash\ListObject;
use RayaCash\Merchant;
use RayaCash\OAuthToken;
use RayaCash\Payment;
use RayaCash\PaymentLink;
use RayaCash\Product;
use RayaCash\PspBalance;
use RayaCash\PspCustomer;
use RayaCash\PspCustomerBalance;
use RayaCash\PspDocumentRequest;
use RayaCash\PspTransfer;
use RayaCash\RayaObject;
use RayaCash\Reconciliation;
use RayaCash\Transfer;
use RayaCash\User;

/**
 * @internal Qué clase le toca a cada valor de "object", entero (con su punto, como
 * 'connect.order'). Lo que no está acá queda como RayaObject: la API puede sumar tipos y tu código
 * tiene que ignorarlos.
 */
final class ObjectTypes
{
    private const CLASSES = [
        'balance' => Balance::class,
        // El nombre de la 1.1.0: la API ya no lo manda, pero lo trae un evento de antes del
        // cambio si se reenvía.
        'checkout' => ConnectOrder::class,
        'connect.order' => ConnectOrder::class,
        'connect.payout' => ConnectPayout::class,
        'dedicated_account' => DedicatedAccount::class,
        'dedicated_account.transfer' => DedicatedAccountTransfer::class,
        'event' => Event::class,
        'identity.verification' => IdentityVerification::class,
        'identity.verification_files' => IdentityVerificationFiles::class,
        'invoice' => Invoice::class,
        'list' => ListObject::class,
        'merchant' => Merchant::class,
        'oauth_token' => OAuthToken::class,
        'payment' => Payment::class,
        'payment_link' => PaymentLink::class,
        'product' => Product::class,
        'psp.balance' => PspBalance::class,
        'psp.customer' => PspCustomer::class,
        'psp.customer_balance' => PspCustomerBalance::class,
        'psp.document_request' => PspDocumentRequest::class,
        'psp.transfer' => PspTransfer::class,
        'reconciliation' => Reconciliation::class,
        'transfer' => Transfer::class,
        'user' => User::class,
    ];

    // Para el error de un endpoint que respondió otra cosa («…no es una lista»).
    private const NOUNS = [
        Balance::class => 'un saldo',
        ConnectOrder::class => 'un pago de Connect',
        ConnectPayout::class => 'un payout',
        DedicatedAccount::class => 'una cuenta dedicada',
        DedicatedAccountTransfer::class => 'una transferencia a una cuenta dedicada',
        IdentityVerification::class => 'una verificación',
        IdentityVerificationFiles::class => 'el objeto de las imágenes de una verificación',
        Invoice::class => 'una factura',
        ListObject::class => 'una lista',
        Merchant::class => 'un merchant',
        OAuthToken::class => 'un access_token',
        Payment::class => 'un pago',
        PaymentLink::class => 'un link de pago',
        Product::class => 'un producto',
        PspBalance::class => 'el saldo de Raya PSP',
        PspCustomer::class => 'un cliente de Raya PSP',
        PspCustomerBalance::class => 'el saldo de un cliente',
        PspDocumentRequest::class => 'un pedido de documentación',
        PspTransfer::class => 'una transferencia de un cliente',
        Reconciliation::class => 'una conciliación',
        Transfer::class => 'una transferencia',
        User::class => 'un usuario',
    ];

    /** @codeCoverageIgnore No se instancia: solo tiene métodos estáticos. */
    private function __construct() {}

    /** @return class-string<RayaObject>|null */
    public static function get(mixed $objectName): ?string
    {
        return is_string($objectName) ? self::CLASSES[$objectName] ?? null : null;
    }

    public static function noun(string $class): string
    {
        return self::NOUNS[$class] ?? 'un ' . Text::shortName($class);
    }
}
