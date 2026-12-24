<?php

declare(strict_types=1);

// Los tipos de la API pública, como los ve PHPStan en el código de quien integra. Port de
// tests/typecheck/check_types.py (mypy y pyright) y de test/types.test-d.ts (tsc): si un tipo de
// retorno cambia sin querer, falla su assertType(). Lo lee tests/Types/TypesTest.php y nunca se
// ejecuta; lo que PHPStan tiene que rechazar está en expect-errors.php.
//
// Los nombres de las funciones son los de Python. Las de async (async_style y
// global_async_style) no tienen par: PHP es sincrónico.

namespace RayaCash\Tests\Types\Data;

use RayaCash\Balance;
use RayaCash\Checkout;
use RayaCash\ConnectOrder;
use RayaCash\ConnectPayout;
use RayaCash\DedicatedAccount;
use RayaCash\DedicatedAccountTransfer;
use RayaCash\Event;
use RayaCash\Exception\ApiConnectionException;
use RayaCash\Exception\ApiException;
use RayaCash\Exception\InvalidRequestException;
use RayaCash\Exception\RayaException;
use RayaCash\Exception\SignatureVerificationException;
use RayaCash\HttpClient\HttpClientInterface;
use RayaCash\HttpClient\Request;
use RayaCash\HttpClient\Response;
use RayaCash\IdentityVerification;
use RayaCash\Invoice;
use RayaCash\Merchant;
use RayaCash\OAuth;
use RayaCash\Payment;
use RayaCash\PaymentLink;
use RayaCash\Product;
use RayaCash\PspBalance;
use RayaCash\PspCustomer;
use RayaCash\PspDocumentRequest;
use RayaCash\PspTransfer;
use RayaCash\RayaCash;
use RayaCash\RayaClient;
use RayaCash\RayaObject;
use RayaCash\Reconciliation;
use RayaCash\Service\CheckoutOrderService;
use RayaCash\Service\CheckoutService;
use RayaCash\Transfer;
use RayaCash\User;
use RayaCash\Util\Uuid;
use RayaCash\Webhook;
use RayaCash\WebhookSignature;

use function PHPStan\Testing\assertType;

/** $decimal: un decimal exacto (BcMath\Number, BigDecimal), como el Decimal de Python. */
function clientStyle(RayaClient $client, \Stringable $decimal): void
{
    assertType('RayaCash\Balance', $client->balance->retrieve());
    // Python: float. Los montos son los del JSON: int o float.
    assertType('float|int', $client->balance->retrieve()->available);
    // Node: lastResponse.
    assertType('RayaCash\RayaResponse|null', $client->balance->retrieve()->getLastResponse());

    $transfer = $client->transfers->create(
        ['amount' => $decimal, 'destination' => '0000123380736153041182'],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\Transfer', $transfer);
    assertType('RayaCash\Transfer\Counterparty', $transfer->counterparty);
    assertType('string|null', $transfer->counterparty->tax_id);
    // Node: la unión de los status (pueden sumarse valores).
    assertType("'completed'|'failed'|'pending'|'reversed'", $transfer->status);
    assertType('RayaCash\Transfer', $client->transfers->retrieve('id'));

    // Node suma created_gte con una fecha.
    $page = $client->transfers->list([
        'direction' => 'inbound',
        'limit' => 100,
        'created_gte' => new \DateTimeImmutable(),
    ]);
    assertType('RayaCash\ListObject<RayaCash\Transfer>', $page);
    assertType('list<RayaCash\Transfer>', $page->data);
    assertType('string|null', $page->next_cursor);
    foreach ($page as $item) {
        assertType('RayaCash\Transfer', $item);
    }
    foreach ($page->autoPagingIter() as $item) {
        assertType('RayaCash\Transfer', $item);
    }
    // Python: next_page_async(), en async_style.
    assertType('RayaCash\ListObject<RayaCash\Transfer>', $page->nextPage());

    $payment = $client->payments->create([
        'amount' => 15000,
        'metadata' => ['cliente_id' => '8812'],
    ]);
    assertType('RayaCash\Payment', $payment);
    assertType('string|null', $payment->bank_transfer->alias);
    assertType('RayaCash\Payment\Payer|null', $payment->payer);
    // Claves int o string (array<string> es array<array-key, string>): PHP convierte las que
    // parecen enteros ('8812') en int. Se manda de vuelta como objeto: con claves "0", "1"…
    // sería una lista, y create no acepta listas.
    assertType('array<string>', $payment->metadata);
    $client->payments->create(['amount' => 1, 'metadata' => (object) $payment->metadata]);
    // Monto abierto (1.6.0): amount es opcional al crear y el de un pago puede ser null (hasta
    // que llega la transferencia de un pago de monto abierto).
    assertType('RayaCash\Payment', $client->payments->create([]));
    assertType('RayaCash\Payment', $client->payments->create(['amount' => null]));
    assertType(
        'RayaCash\Payment',
        $client->payments->create(['description' => 'Donación'], ['idempotency_key' => 'k']),
    );
    assertType('RayaCash\Payment', $client->payments->retrieve('id'));
    assertType('RayaCash\Payment', $client->payments->refund('id', ['idempotency_key' => 'r']));
    // Node: payment.refund().
    assertType('RayaCash\Payment', $payment->refund());
    assertType('RayaCash\RayaObject', $client->rawRequest('get', '/v1/balance'));
    assertType(
        'RayaCash\RayaObject',
        $client->rawRequest('delete', '/v1/payment_links/plink_x', ['timeout' => 5]),
    );

    $event = $client->constructEvent('{}', 't=1,v1=x', 'whsec_x');
    assertType('RayaCash\Event', $event);
    // Python: Union[Transfer, Payment, RayaObject]. PHPStan la reduce a RayaObject (Transfer y
    // Payment son subclases): el tipo concreto sale con instanceof.
    assertType('RayaCash\RayaObject', $event->data->object);
    $object = $event->data->object;
    if ($object instanceof Payment) {
        assertType('RayaCash\Payment', $object);
    } elseif ($object instanceof Transfer) {
        assertType('RayaCash\Transfer', $object);
    } elseif ($object instanceof ConnectOrder) {
        assertType('RayaCash\ConnectOrder', $object);
    }
}

/** Raya Connect: los payouts, desde tu saldo y con tu clave secreta. */
function connectPayouts(RayaClient $client, \Stringable $decimal): void
{
    $payout = $client->connect->payouts->create(
        ['amount' => $decimal, 'destination' => '0000123305838495183140'],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\ConnectPayout', $payout);
    assertType("'connect.payout'", $payout->object);
    assertType("'connect.payout'", ConnectPayout::OBJECT_NAME);
    assertType("'completed'|'failed'|'pending'|'reversed'", $payout->status);
    assertType("'completed'", ConnectPayout::STATUS_COMPLETED);
    assertType('float|int', $payout->amount);
    assertType('float|int', $payout->processing_fee);
    assertType('float|int', $payout->net_amount);
    assertType('string', $payout->currency);
    assertType('RayaCash\ConnectPayout\Origin', $payout->origin);
    assertType('string', $payout->origin->account);
    assertType('string|null', $payout->origin->alias);
    assertType('string', $payout->origin->name);
    assertType('RayaCash\ConnectPayout\Counterparty', $payout->counterparty);
    assertType('string|null', $payout->counterparty->tax_id);
    assertType('string|null', $payout->reference);
    assertType('string', $payout->created_at);
    assertType('RayaCash\ConnectPayout', $client->connect->payouts->retrieve('id'));
    $page = $client->connect->payouts->list([
        'status' => 'completed',
        'limit' => 100,
        'created_gte' => new \DateTimeImmutable(),
    ]);
    assertType('RayaCash\ListObject<RayaCash\ConnectPayout>', $page);
    assertType('list<RayaCash\ConnectPayout>', $page->data);
    foreach ($page->autoPagingIter() as $item) {
        assertType('RayaCash\ConnectPayout', $item);
    }
}

/** Identidad: las verificaciones, con tu clave secreta (types.test-d.ts de su SDK de Node). */
function identityVerifications(RayaClient $client): void
{
    assertType('RayaCash\Service\IdentityService', $client->identity);
    assertType('RayaCash\Service\IdentityVerificationService', $client->identity->verifications);
    $verification = $client->identity->verifications->create(
        [
            'type' => 'document',
            'external_reference' => 'cliente-8812',
            'metadata' => ['plan' => 'pro'],
            'return_url' => 'https://tienda.example.com/cuenta',
            'expires_in' => 86400,
        ],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\IdentityVerification', $verification);
    assertType('RayaCash\RayaResponse|null', $verification->getLastResponse());
    assertType("'identity.verification'", $verification->object);
    assertType("'identity.verification'", IdentityVerification::OBJECT_NAME);
    assertType("'biometric'|'document'", $verification->type);
    assertType("'document'", IdentityVerification::TYPE_DOCUMENT);
    assertType(
        "'canceled'|'declined'|'expired'|'in_progress'|'pending'|'processing'|'verified'",
        $verification->status,
    );
    assertType("'verified'", IdentityVerification::STATUS_VERIFIED);
    assertType("'registry_unavailable'", IdentityVerification::DECLINE_CODE_REGISTRY_UNAVAILABLE);
    assertType('string', $verification->url);
    assertType('string|null', $verification->external_reference);
    assertType('array<string>', $verification->metadata);
    assertType('string|null', $verification->reference);
    assertType('RayaCash\IdentityVerification\Person|null', $verification->person);
    assertType('string|null', $verification->person?->cuil);
    assertType('string|null', $verification->person?->address->city);
    assertType('string|null', $verification->person?->document->expiry_date);
    assertType('RayaCash\IdentityVerification\Checks', $verification->checks);
    assertType(
        "'failed'|'not_applicable'|'passed'|'pending'|'unavailable'",
        $verification->checks->registry->status,
    );
    assertType("'accepted'|'failed'|'hit'|null", $verification->checks->registry->face_match);
    assertType('bool|null', $verification->checks->registry->data_match);
    assertType('float|int|null', $verification->checks->liveness->confidence);
    assertType('float|int|null', $verification->checks->face_match->similarity);
    assertType('RayaCash\IdentityVerification\DeclineReason|null', $verification->decline_reason);
    assertType(
        "'attempts_exhausted'|'face_mismatch'|'registry_data_mismatch'|'registry_not_found'"
        . "|'registry_unavailable'|null",
        $verification->decline_reason?->code,
    );
    assertType('float|int|null', $verification->amount);
    assertType('string', $verification->currency);
    assertType('string|null', $verification->completed_at);
    assertType('string', $verification->expires_at);

    assertType('RayaCash\IdentityVerification', $client->identity->verifications->retrieve('id'));
    assertType(
        'RayaCash\IdentityVerification',
        $client->identity->verifications->create(['type' => 'biometric', 'reference' => 'idv_x']),
    );
    $page = $client->identity->verifications->list([
        'status' => 'verified',
        'type' => 'document',
        'external_reference' => 'cliente-8812',
        'created_gte' => new \DateTimeImmutable(),
        'created_lt' => '2026-11-11T00:00:00Z',
        'limit' => 100,
        'cursor' => 'c',
    ]);
    assertType('RayaCash\ListObject<RayaCash\IdentityVerification>', $page);
    assertType('list<RayaCash\IdentityVerification>', $page->data);
    foreach ($page->autoPagingIter() as $item) {
        assertType('RayaCash\IdentityVerification', $item);
    }
    assertType('RayaCash\ListObject<RayaCash\IdentityVerification>', $page->nextPage());
    assertType(
        'RayaCash\IdentityVerification',
        $client->identity->verifications->cancel('id', ['idempotency_key' => 'c']),
    );
    assertType('RayaCash\IdentityVerification', $verification->cancel());
    assertType('RayaCash\IdentityVerification', $verification->cancel(['idempotency_key' => 'c']));

    $files = $client->identity->verifications->files('id');
    assertType('RayaCash\IdentityVerificationFiles', $files);
    assertType('RayaCash\IdentityVerificationFiles\File|null', $files->front);
    assertType('RayaCash\IdentityVerificationFiles\File|null', $files->back);
    assertType('RayaCash\IdentityVerificationFiles\File|null', $files->selfie);
    assertType('string|null', $files->selfie?->url);

    // En los webhooks, la verificación sale con instanceof.
    $object = $client->constructEvent('{}', 't=1,v1=x', 'whsec_x')->data->object;
    if ($object instanceof IdentityVerification) {
        assertType('RayaCash\IdentityVerification', $object);
        assertType('RayaCash\IdentityVerification\Person|null', $object->person);
    }
}

/** Raya PSP: los clientes de tu empresa, sus transferencias y el saldo, con tu clave secreta. */
function rayaPsp(RayaClient $client, \Stringable $decimal): void
{
    assertType('RayaCash\Service\PspService', $client->psp);
    assertType('RayaCash\Service\PspCustomerService', $client->psp->customers);
    assertType('RayaCash\Service\PspTransferService', $client->psp->transfers);
    assertType('RayaCash\Service\PspBalanceService', $client->psp->balance);
    // Con Raya Identity, solo identity_verification: los datos salen de la verificación.
    $pspCustomer = $client->psp->customers->create(
        [
            'identity_verification' => 'idv_3kT9vQ2mXw7Lp0aBcD4eF6gH',
            'external_reference' => 'cliente-8812',
            'metadata' => ['plan' => 'pro'],
        ],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\PspCustomer', $pspCustomer);
    assertType('RayaCash\RayaResponse|null', $pspCustomer->getLastResponse());
    assertType("'psp.customer'", $pspCustomer->object);
    assertType("'psp.customer'", PspCustomer::OBJECT_NAME);
    assertType(
        "'active'|'blocked'|'closed'|'failed'|'pending'|'rejected'|'verifying'",
        $pspCustomer->status,
    );
    assertType("'active'", PspCustomer::STATUS_ACTIVE);
    assertType("'F'|'J'", $pspCustomer->person_type);
    assertType("'J'", PspCustomer::PERSON_TYPE_J);
    assertType('string', $pspCustomer->tax_id);
    assertType('float|int', $pspCustomer->balance);
    assertType('RayaCash\PspCustomer\Cvu|null', $pspCustomer->cvu);
    assertType('string|null', $pspCustomer->cvu?->alias);
    assertType("'active'|'closed'|'closing'|null", $pspCustomer->cvu?->status);
    assertType("'account'|'raya'|null", $pspCustomer->blocked_by);
    assertType('string|null', $pspCustomer->identity_verification);
    assertType('RayaCash\PspCustomer\DeclineReason|null', $pspCustomer->decline_reason);
    assertType(
        "'bank_rejected'|'document_mismatch'|'document_sides_mismatch'|'document_unreadable'"
        . "|'face_mismatch'|'identity_not_verified'|'image_invalid'|'image_unavailable'"
        . "|'name_mismatch'|'not_approved'|'psp_disabled'|'selfie_invalid'"
        . "|'verification_unavailable'|null",
        $pspCustomer->decline_reason?->code,
    );
    assertType('array<string>', $pspCustomer->metadata);
    assertType('string', $pspCustomer->created_at);
    // Sin Raya Identity: una persona humana con las fotos (sin gender: el sexo sale del DNI) y
    // una persona jurídica, sin fotos. Los null valen como «no lo mando».
    assertType(
        'RayaCash\PspCustomer',
        $client->psp->customers->create([
            'tax_id' => '27123456781',
            'name' => 'María Laura Ejemplo',
            'person_type' => PspCustomer::PERSON_TYPE_F,
            'document_front_url' => 'https://archivos.example.com/kyc/frente.jpg',
            'document_back_url' => 'https://archivos.example.com/kyc/dorso.jpg',
            'selfie_url' => 'https://archivos.example.com/kyc/selfie.jpg',
            'external_reference' => 'cliente-8812',
        ]),
    );
    assertType(
        'RayaCash\PspCustomer',
        $client->psp->customers->create(
            ['tax_id' => '30712345672', 'name' => 'Ejemplo S. A.', 'person_type' => 'J'],
        ),
    );
    assertType(
        'RayaCash\PspCustomer',
        $client->psp->customers->create([
            'identity_verification' => null,
            'tax_id' => '30712345672',
            'name' => 'Ejemplo S. A.',
            'person_type' => 'J',
            'selfie_url' => null,
            'metadata' => (object) ['plan' => 'pro'],
        ]),
    );
    assertType(
        'RayaCash\PspCustomer',
        $client->psp->customers->create(['identity_verification' => 'idv_x', 'tax_id' => null]),
    );
    assertType('RayaCash\PspCustomer', $client->psp->customers->retrieve('pspc_x'));
    $page = $client->psp->customers->list([
        'status' => 'active',
        'external_reference' => 'cliente-8812',
        'created_gte' => new \DateTimeImmutable(),
        'created_lt' => '2026-11-11T00:00:00Z',
        'limit' => 100,
        'cursor' => 'c',
    ]);
    assertType('RayaCash\ListObject<RayaCash\PspCustomer>', $page);
    assertType('list<RayaCash\PspCustomer>', $page->data);
    foreach ($page->autoPagingIter() as $item) {
        assertType('RayaCash\PspCustomer', $item);
    }
    $customerBalance = $client->psp->customers->retrieveBalance('pspc_x');
    assertType('RayaCash\PspCustomerBalance', $customerBalance);
    assertType("'psp.customer_balance'", $customerBalance->object);
    assertType('string', $customerBalance->customer);
    assertType('float|int', $customerBalance->available);
    assertType('float|int', $customerBalance->transferable);
    // Las acciones, por el servicio y desde el cliente.
    assertType('RayaCash\PspCustomer', $client->psp->customers->block('pspc_x'));
    assertType('RayaCash\PspCustomer', $client->psp->customers->unblock('pspc_x'));
    assertType(
        'RayaCash\PspCustomer',
        $client->psp->customers->close('pspc_x', ['idempotency_key' => 'c']),
    );
    assertType('RayaCash\PspCustomer', $client->psp->customers->recreate('pspc_x'));
    assertType('RayaCash\PspCustomer', $pspCustomer->block());
    assertType('RayaCash\PspCustomer', $pspCustomer->unblock(['idempotency_key' => 'u']));
    assertType('RayaCash\PspCustomer', $pspCustomer->close());
    assertType('RayaCash\PspCustomer', $pspCustomer->recreate());

    $pspTransfer = $client->psp->transfers->create(
        ['customer' => 'pspc_x', 'amount' => $decimal, 'destination' => '0000123380736153041182'],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\PspTransfer', $pspTransfer);
    assertType("'psp.transfer'", $pspTransfer->object);
    assertType('string', $pspTransfer->customer);
    assertType("'inbound'|'outbound'", $pspTransfer->direction);
    assertType("'completed'|'failed'|'pending'|'reversed'", $pspTransfer->status);
    assertType("'reversed'", PspTransfer::STATUS_REVERSED);
    assertType('float|int', $pspTransfer->amount);
    assertType('float|int', $pspTransfer->fee);
    assertType('float|int', $pspTransfer->net_amount);
    assertType('string', $pspTransfer->account);
    assertType('RayaCash\PspTransfer\Counterparty', $pspTransfer->counterparty);
    assertType('string|null', $pspTransfer->counterparty->name);
    assertType('string|null', $pspTransfer->description);
    assertType('string|null', $pspTransfer->reference);
    assertType('RayaCash\PspTransfer', $client->psp->transfers->retrieve('pspt_x'));
    $transfers = $client->psp->transfers->list([
        'customer' => 'pspc_x',
        'direction' => 'inbound',
        'status' => 'completed',
        'created_gte' => new \DateTimeImmutable(),
        'limit' => 100,
    ]);
    assertType('RayaCash\ListObject<RayaCash\PspTransfer>', $transfers);
    foreach ($transfers->autoPagingIter() as $item) {
        assertType('RayaCash\PspTransfer', $item);
    }
    $pspBalance = $client->psp->balance->retrieve();
    assertType('RayaCash\PspBalance', $pspBalance);
    assertType("'psp.balance'", $pspBalance->object);
    assertType('float|int', $pspBalance->available);
    assertType('float|int', $pspBalance->customers_balance);

    // En los webhooks, el objeto sale con instanceof.
    $object = $client->constructEvent('{}', 't=1,v1=x', 'whsec_x')->data->object;
    if ($object instanceof PspCustomer) {
        assertType('RayaCash\PspCustomer', $object);
    } elseif ($object instanceof PspTransfer) {
        assertType('RayaCash\PspTransfer', $object);
    } elseif ($object instanceof PspDocumentRequest) {
        assertType("'closed'|'open'|'submitted'", $object->status);
        assertType('string', $object->customer);
        assertType('string|null', $object->closed_at);
    }
}

/** El Facturador: facturas electrónicas de ARCA, con tu clave secreta. */
function invoices(RayaClient $client, \Stringable $decimal): void
{
    assertType('RayaCash\Service\InvoiceService', $client->invoices);
    $invoice = $client->invoices->create(
        ['dni' => '12345678', 'amount' => $decimal, 'metadata' => ['pedido' => '1042']],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\Invoice', $invoice);
    assertType('RayaCash\RayaResponse|null', $invoice->getLastResponse());
    assertType("'invoice'", $invoice->object);
    assertType("'invoice'", Invoice::OBJECT_NAME);
    assertType("'B'|'C'", $invoice->type);
    assertType("'C'", Invoice::TYPE_C);
    assertType("'failed'|'issued'|'pending'|'rejected'", $invoice->status);
    assertType("'issued'", Invoice::STATUS_ISSUED);
    assertType('float|int', $invoice->amount);
    assertType('float|int', $invoice->net_amount);
    assertType('float|int|null', $invoice->vat_amount);
    assertType('string', $invoice->currency);
    assertType('string', $invoice->dni);
    assertType('int', $invoice->point_of_sale);
    assertType('int|null', $invoice->number);
    assertType("'products'|'products_and_services'|'services'", $invoice->concept);
    assertType("'products_and_services'", Invoice::CONCEPT_PRODUCTS_AND_SERVICES);
    assertType('string|null', $invoice->cae);
    assertType('string|null', $invoice->cae_expires_on);
    assertType('string|null', $invoice->issued_on);
    assertType('RayaCash\Invoice\FailureReason|null', $invoice->failure_reason);
    assertType(
        "'account_unavailable'|'arca_rejected'|'facturador_not_ready'|'not_issued'"
        . "|'numbering_conflict'|null",
        $invoice->failure_reason?->code,
    );
    assertType("'numbering_conflict'", Invoice::FAILURE_CODE_NUMBERING_CONFLICT);
    assertType('string|null', $invoice->failure_reason?->message);
    assertType('list<RayaCash\Invoice\ArcaMessage>', $invoice->arca_messages);
    foreach ($invoice->arca_messages as $message) {
        assertType("'error'|'observation'", $message->type);
        assertType('int', $message->code);
        assertType('string', $message->message);
    }
    assertType("'observation'", Invoice\ArcaMessage::TYPE_OBSERVATION);
    assertType('array<string>', $invoice->metadata);
    assertType('string|null', $invoice->issued_at);
    assertType('string', $invoice->created_at);
    // La metadata como stdClass, el monto en texto y otras opciones de la llamada.
    assertType(
        'RayaCash\Invoice',
        $client->invoices->create(
            ['dni' => '12345678', 'amount' => '15000.50', 'metadata' => (object) ['a' => 'b']],
            ['idempotency_key' => 'k', 'timeout' => 90, 'max_network_retries' => 0],
        ),
    );
    assertType('RayaCash\Invoice', $client->invoices->retrieve('inv_x'));
    $page = $client->invoices->list([
        'status' => 'issued',
        'created_gte' => new \DateTimeImmutable(),
        'created_lt' => '2026-12-01T00:00:00-03:00',
        'limit' => 100,
        'cursor' => 'c',
    ]);
    assertType('RayaCash\ListObject<RayaCash\Invoice>', $page);
    assertType('list<RayaCash\Invoice>', $page->data);
    foreach ($page->autoPagingIter() as $item) {
        assertType('RayaCash\Invoice', $item);
    }

    // En los webhooks, el objeto sale con instanceof.
    $object = $client->constructEvent('{}', 't=1,v1=x', 'whsec_x')->data->object;
    if ($object instanceof Invoice) {
        assertType('RayaCash\Invoice', $object);
        assertType('int|null', $object->number);
    }
}

/** Los merchants: cobrar en nombre de tus clientes, con tu clave secreta. */
function merchants(RayaClient $client, Payment $payment): void
{
    assertType('RayaCash\Service\MerchantService', $client->payments->merchants);
    $merchant = $client->payments->merchants->create(
        ['name' => 'Panadería Ejemplo', 'descriptor' => 'PANADERIA EJEMPLO', 'tax_id' => '1'],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\Merchant', $merchant);
    assertType('RayaCash\RayaResponse|null', $merchant->getLastResponse());
    assertType("'merchant'", $merchant->object);
    assertType("'merchant'", Merchant::OBJECT_NAME);
    assertType('string', $merchant->id);
    assertType('string', $merchant->name);
    assertType('string', $merchant->descriptor);
    assertType('string', $merchant->tax_id);
    assertType("'active'|'inactive'", $merchant->status);
    assertType("'inactive'", Merchant::STATUS_INACTIVE);
    assertType("'account'|'raya'|null", $merchant->deactivated_by);
    assertType("'raya'", Merchant::DEACTIVATED_BY_RAYA);
    assertType('string', $merchant->created_at);
    // La clave de idempotencia es opcional, y las opciones de siempre valen.
    assertType(
        'RayaCash\Merchant',
        $client->payments->merchants->create(
            ['name' => 'x', 'descriptor' => 'X', 'tax_id' => '1'],
            ['timeout' => 90, 'max_network_retries' => 0],
        ),
    );
    assertType('RayaCash\Merchant', $client->payments->merchants->retrieve('mch_x'));
    $page = $client->payments->merchants->list(['status' => 'active', 'limit' => 100]);
    assertType('RayaCash\ListObject<RayaCash\Merchant>', $page);
    assertType('list<RayaCash\Merchant>', $page->data);
    foreach ($page->autoPagingIter() as $item) {
        assertType('RayaCash\Merchant', $item);
    }
    assertType(
        'RayaCash\ListObject<RayaCash\Merchant>',
        $client->payments->merchants->list(['status' => null, 'cursor' => 'c']),
    );
    // update, con name, descriptor, los dos o ninguno; los null valen como «no lo mando».
    assertType(
        'RayaCash\Merchant',
        $client->payments->merchants->update('mch_x', ['descriptor' => 'PANADERIA EJEMPLO']),
    );
    assertType(
        'RayaCash\Merchant',
        $client->payments->merchants->update(
            'mch_x',
            ['name' => 'Panadería Ejemplo', 'descriptor' => null],
            ['idempotency_key' => 'k'],
        ),
    );
    assertType('RayaCash\Merchant', $client->payments->merchants->update('mch_x', []));
    assertType('RayaCash\Merchant', $client->payments->merchants->deactivate('mch_x'));
    assertType(
        'RayaCash\Merchant',
        $client->payments->merchants->reactivate('mch_x', ['idempotency_key' => 'k']),
    );
    // Desde el merchant que ya tenés.
    assertType('RayaCash\Merchant', $merchant->update(['name' => 'Panadería Ejemplo']));
    assertType('RayaCash\Merchant', $merchant->deactivate());
    assertType('RayaCash\Merchant', $merchant->reactivate(['idempotency_key' => 'k']));

    // Un pago en su nombre: merchant es su id, y vuelve en el pago (o null).
    assertType(
        'RayaCash\Payment',
        $client->payments->create(['amount' => 8500, 'merchant' => $merchant->id]),
    );
    assertType('RayaCash\Payment', $client->payments->create(['amount' => 1, 'merchant' => null]));
    assertType('string|null', $payment->merchant);
    // Un pago de antes de que la API lo sumara no lo trae: ??.
    assertType('string|null', $payment->merchant ?? null);
}

/** Los productos: lo que vendés en tus links de pago, con tu clave secreta. */
function products(RayaClient $client, \Stringable $decimal): void
{
    assertType('RayaCash\Service\ProductService', $client->products);
    $product = $client->products->create(
        [
            'name' => 'Remera negra',
            'unit_price' => $decimal,
            'description' => 'Algodón peinado, talle único.',
            'image_url' => 'https://tienda.example.com/remera-negra.jpg',
        ],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\Product', $product);
    assertType('RayaCash\RayaResponse|null', $product->getLastResponse());
    assertType("'product'", $product->object);
    assertType("'product'", Product::OBJECT_NAME);
    assertType('string', $product->id);
    assertType("'active'|'archived'", $product->status);
    assertType("'active'", Product::STATUS_ACTIVE);
    assertType("'archived'", Product::STATUS_ARCHIVED);
    assertType('string', $product->name);
    assertType('string|null', $product->description);
    assertType('float|int', $product->unit_price);
    assertType('string', $product->currency);
    assertType('string|null', $product->image_url);
    assertType('string', $product->created_at);
    assertType('string|null', $product->archived_at);
    // El precio, en cualquiera de las formas de un monto; un null vale como «no lo mando».
    assertType(
        'RayaCash\Product',
        $client->products->create(['name' => 'x', 'unit_price' => 15000]),
    );
    assertType(
        'RayaCash\Product',
        $client->products->create(['name' => 'x', 'unit_price' => 15000.5]),
    );
    assertType(
        'RayaCash\Product',
        $client->products->create(
            ['name' => 'x', 'unit_price' => '15000.50', 'description' => null, 'image_url' => null],
            ['timeout' => 90, 'max_network_retries' => 0],
        ),
    );
    assertType('RayaCash\Product', $client->products->retrieve('prod_x'));
    assertType('RayaCash\Product', $client->products->retrieve('prod_x', ['timeout' => 10]));
    $page = $client->products->list(['status' => 'active', 'limit' => 100, 'cursor' => 'c']);
    assertType('RayaCash\ListObject<RayaCash\Product>', $page);
    assertType('list<RayaCash\Product>', $page->data);
    foreach ($page as $item) {
        assertType('RayaCash\Product', $item);
    }
    foreach ($page->autoPagingIter() as $item) {
        assertType('RayaCash\Product', $item);
    }
    assertType('RayaCash\ListObject<RayaCash\Product>', $page->nextPage());
    assertType('RayaCash\ListObject<RayaCash\Product>', $client->products->list());
    // update: '' borra la descripción o la imagen, status lo archiva y sin nada no cambia nada.
    assertType(
        'RayaCash\Product',
        $client->products->update('prod_x', ['description' => '', 'image_url' => '']),
    );
    assertType(
        'RayaCash\Product',
        $client->products->update(
            'prod_x',
            ['name' => 'x', 'unit_price' => $decimal, 'status' => Product::STATUS_ARCHIVED],
            ['idempotency_key' => 'k'],
        ),
    );
    assertType('RayaCash\Product', $client->products->update('prod_x', ['unit_price' => null]));
    assertType('RayaCash\Product', $client->products->update('prod_x', []));
    // Desde el producto que ya tenés.
    assertType('RayaCash\Product', $product->update(['unit_price' => 16500]));
    assertType(
        'RayaCash\Product',
        $product->update(['status' => 'active'], ['idempotency_key' => 'k']),
    );
}

/** Los links de pago, con tu clave secreta. Sus pagos son los Payment de siempre. */
function paymentLinks(RayaClient $client, \Stringable $decimal): void
{
    assertType('RayaCash\Service\PaymentLinkService', $client->paymentLinks);
    $paymentLink = $client->paymentLinks->create(
        [
            // Un producto o un ítem suelto, los dos en la misma lista.
            'items' => [
                ['product' => 'prod_x'],
                ['name' => 'Envío', 'unit_price' => $decimal, 'description' => 'A todo el país'],
            ],
            'title' => 'Remeras',
            'open_amount' => false,
            'promotion' => ['buy' => 3, 'pay' => 2, 'name' => '3x2'],
            'recurring' => false,
            'max_quantity' => 6,
            'max_payments' => 100,
            'collect' => [
                'email' => true,
                'dni' => true,
                'dni_each' => false,
                'phone' => true,
                'address' => null,
            ],
            'after_payment' => ['type' => 'message', 'message' => '¡Gracias!'],
        ],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\PaymentLink', $paymentLink);
    assertType('RayaCash\RayaResponse|null', $paymentLink->getLastResponse());
    assertType("'payment_link'", $paymentLink->object);
    assertType("'payment_link'", PaymentLink::OBJECT_NAME);
    assertType('string', $paymentLink->id);
    assertType("'active'|'inactive'", $paymentLink->status);
    assertType("'active'", PaymentLink::STATUS_ACTIVE);
    assertType("'inactive'", PaymentLink::STATUS_INACTIVE);
    assertType('string', $paymentLink->title);
    assertType('string', $paymentLink->checkout_url);
    assertType('bool', $paymentLink->open_amount);
    assertType('string', $paymentLink->currency);
    assertType('bool', $paymentLink->recurring);
    assertType('int', $paymentLink->max_quantity);
    assertType('int|null', $paymentLink->max_payments);
    assertType('bool', $paymentLink->sold_out);
    assertType('int', $paymentLink->paid_count);
    assertType('float|int', $paymentLink->paid_amount);
    assertType('string', $paymentLink->created_at);
    assertType('string|null', $paymentLink->deactivated_at);
    assertType('list<RayaCash\PaymentLink\Item>', $paymentLink->items);
    foreach ($paymentLink->items as $item) {
        assertType('string', $item->id);
        assertType('string|null', $item->product);
        assertType('string', $item->name);
        assertType('string|null', $item->description);
        assertType('float|int', $item->unit_price);
        assertType('string|null', $item->image_url);
    }
    assertType('RayaCash\PaymentLink\Promotion|null', $paymentLink->promotion);
    assertType('string|null', $paymentLink->promotion?->name);
    assertType('int|null', $paymentLink->promotion?->buy);
    assertType('int|null', $paymentLink->promotion?->pay);
    assertType('RayaCash\PaymentLink\Collect', $paymentLink->collect);
    assertType('bool', $paymentLink->collect->email);
    assertType('bool', $paymentLink->collect->dni);
    assertType('bool', $paymentLink->collect->dni_each);
    assertType('bool', $paymentLink->collect->phone);
    assertType('bool', $paymentLink->collect->address);
    assertType('RayaCash\PaymentLink\AfterPayment', $paymentLink->after_payment);
    assertType("'message'|'redirect'", $paymentLink->after_payment->type);
    assertType("'message'", PaymentLink::AFTER_PAYMENT_MESSAGE);
    assertType("'redirect'", PaymentLink::AFTER_PAYMENT_REDIRECT);
    assertType('string|null', $paymentLink->after_payment->message);
    assertType('string|null', $paymentLink->after_payment->url);

    // Una lista que ya tenés armada, un link por pedido y uno de monto abierto (sin ítems).
    $items = [];
    foreach (['prod_x', 'prod_y'] as $id) {
        $items[] = ['product' => $id];
    }
    assertType('RayaCash\PaymentLink', $client->paymentLinks->create(['items' => $items]));
    assertType(
        'RayaCash\PaymentLink',
        $client->paymentLinks->create([
            'items' => [['name' => 'Pedido 1042', 'unit_price' => 48500.5]],
            'max_quantity' => 1,
            'max_payments' => 1,
            'after_payment' => [
                'type' => PaymentLink::AFTER_PAYMENT_REDIRECT,
                'url' => 'https://tienda.example.com/pedidos/1042',
            ],
        ]),
    );
    assertType(
        'RayaCash\PaymentLink',
        $client->paymentLinks->create(['title' => 'Donación', 'open_amount' => true]),
    );
    // Los null valen como «no lo mando».
    assertType(
        'RayaCash\PaymentLink',
        $client->paymentLinks->create([
            'items' => [['product' => 'prod_x', 'name' => null, 'unit_price' => null]],
            'promotion' => null,
            'max_payments' => null,
            'collect' => null,
            'after_payment' => null,
        ]),
    );
    assertType('RayaCash\PaymentLink', $client->paymentLinks->retrieve('plink_x'));
    $page = $client->paymentLinks->list(['status' => 'inactive', 'limit' => 100, 'cursor' => 'c']);
    assertType('RayaCash\ListObject<RayaCash\PaymentLink>', $page);
    assertType('list<RayaCash\PaymentLink>', $page->data);
    foreach ($page->autoPagingIter() as $item) {
        assertType('RayaCash\PaymentLink', $item);
    }
    assertType('RayaCash\ListObject<RayaCash\PaymentLink>', $page->nextPage());
    assertType('RayaCash\ListObject<RayaCash\PaymentLink>', $client->paymentLinks->list());
    // update: max_payments es un int o '' (le saca el tope).
    assertType(
        'RayaCash\PaymentLink',
        $client->paymentLinks->update(
            'plink_x',
            [
                'title' => 'Remeras de verano',
                'max_quantity' => 4,
                'max_payments' => '',
                'collect' => ['phone' => false],
                'after_payment' => ['type' => 'message'],
                'status' => PaymentLink::STATUS_ACTIVE,
            ],
            ['idempotency_key' => 'k'],
        ),
    );
    assertType(
        'RayaCash\PaymentLink',
        $client->paymentLinks->update('plink_x', ['max_payments' => 100]),
    );
    assertType(
        'RayaCash\PaymentLink',
        $client->paymentLinks->update('plink_x', ['max_payments' => null]),
    );
    assertType('RayaCash\PaymentLink', $client->paymentLinks->update('plink_x', []));
    // delete devuelve el link, ya inactive. No lleva idempotency_key: las demás opciones, sí.
    assertType('RayaCash\PaymentLink', $client->paymentLinks->delete('plink_x'));
    assertType(
        'RayaCash\PaymentLink',
        $client->paymentLinks->delete('plink_x', ['timeout' => 5, 'max_network_retries' => 0]),
    );
    // Los pagos de un link: los Payment de siempre.
    $payments = $client->paymentLinks->listPayments(
        'plink_x',
        ['status' => 'succeeded', 'limit' => 100, 'cursor' => 'c'],
    );
    assertType('RayaCash\ListObject<RayaCash\Payment>', $payments);
    assertType('list<RayaCash\Payment>', $payments->data);
    foreach ($payments->autoPagingIter() as $payment) {
        assertType('RayaCash\Payment', $payment);
    }
    assertType(
        'RayaCash\ListObject<RayaCash\Payment>',
        $client->paymentLinks->listPayments('plink_x'),
    );
    // Desde el link que ya tenés.
    assertType('RayaCash\PaymentLink', $paymentLink->update(['max_payments' => '']));
    assertType(
        'RayaCash\PaymentLink',
        $paymentLink->update(['status' => 'active'], ['idempotency_key' => 'k']),
    );
    assertType('RayaCash\PaymentLink', $paymentLink->delete());
    assertType('RayaCash\PaymentLink', $paymentLink->delete(['timeout' => 5]));
    assertType('RayaCash\ListObject<RayaCash\Payment>', $paymentLink->listPayments());
    assertType(
        'RayaCash\ListObject<RayaCash\Payment>',
        $paymentLink->listPayments(['status' => 'refunded'], ['timeout' => 5]),
    );
}

/**
 * Las cuentas dedicadas: un CVU fijo por cliente, con tu clave secreta. status, closed_by y
 * return_reason son strings abiertos (pueden sumarse valores); single_use, un bool.
 */
function dedicatedAccounts(RayaClient $client, \Stringable $decimal): void
{
    assertType('RayaCash\Service\DedicatedAccountService', $client->dedicatedAccounts);
    $dedicatedAccount = $client->dedicatedAccounts->create(
        [
            'alias' => 'socio.8812',
            'amount' => 45000,
            'single_use' => true,
            'description' => 'Cuenta del cliente 8812',
            'external_reference' => 'cliente-8812',
            'metadata' => ['cliente_id' => '8812'],
        ],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\DedicatedAccount', $dedicatedAccount);
    assertType('RayaCash\RayaResponse|null', $dedicatedAccount->getLastResponse());
    assertType("'dedicated_account'", $dedicatedAccount->object);
    assertType("'dedicated_account'", DedicatedAccount::OBJECT_NAME);
    assertType('string', $dedicatedAccount->cvu);
    assertType('string|null', $dedicatedAccount->alias);
    assertType('string', $dedicatedAccount->holder_name);
    assertType('string', $dedicatedAccount->status);
    assertType("'closed'", DedicatedAccount::STATUS_CLOSED);
    assertType('float|int|null', $dedicatedAccount->amount);
    assertType('bool', $dedicatedAccount->single_use);
    assertType('string', $dedicatedAccount->currency);
    assertType('string|null', $dedicatedAccount->description);
    assertType('string|null', $dedicatedAccount->external_reference);
    assertType('array<string>', $dedicatedAccount->metadata);
    assertType('string', $dedicatedAccount->created_at);
    assertType('string|null', $dedicatedAccount->expires_at);
    assertType('string|null', $dedicatedAccount->closed_at);
    assertType('string|null', $dedicatedAccount->closed_by);
    assertType("'raya'", DedicatedAccount::CLOSED_BY_RAYA);
    assertType("'single_use'", DedicatedAccount::CLOSED_BY_SINGLE_USE);
    assertType("'expired'", DedicatedAccount::CLOSED_BY_EXPIRED);
    // Todo es opcional (sin nada, el body es {}): el monto en cualquiera de sus formas o en null,
    // la metadata como stdClass, y las opciones de siempre, sin la clave de idempotencia.
    assertType('RayaCash\DedicatedAccount', $client->dedicatedAccounts->create());
    assertType(
        'RayaCash\DedicatedAccount',
        $client->dedicatedAccounts->create(
            ['amount' => $decimal, 'metadata' => (object) ['a' => 'b']],
            ['timeout' => 90, 'max_network_retries' => 0],
        ),
    );
    assertType(
        'RayaCash\DedicatedAccount',
        $client->dedicatedAccounts->create(['amount' => null, 'alias' => null]),
    );
    // single_use en false o en null es como no mandarlo.
    assertType(
        'RayaCash\DedicatedAccount',
        $client->dedicatedAccounts->create(['amount' => 45000, 'single_use' => false]),
    );
    assertType(
        'RayaCash\DedicatedAccount',
        $client->dedicatedAccounts->create(['single_use' => null]),
    );
    assertType(
        'RayaCash\DedicatedAccount',
        $client->dedicatedAccounts->retrieve('0000123360268641645335'),
    );
    assertType(
        'RayaCash\DedicatedAccount',
        $client->dedicatedAccounts->close('0000123360268641645335', ['idempotency_key' => 'k']),
    );
    // Desde la cuenta que ya tenés.
    assertType('RayaCash\DedicatedAccount', $dedicatedAccount->close());

    // En los webhooks, la cuenta o la transferencia salen con instanceof.
    $object = $client->constructEvent('{}', 't=1,v1=x', 'whsec_x')->data->object;
    if ($object instanceof DedicatedAccountTransfer) {
        assertType("'dedicated_account.transfer'", $object->object);
        assertType('string', $object->id);
        assertType('string', $object->dedicated_account);
        assertType('string', $object->status);
        assertType("'returned'", DedicatedAccountTransfer::STATUS_RETURNED);
        assertType('float|int|null', $object->amount);
        assertType('RayaCash\DedicatedAccountTransfer\Payer|null', $object->payer);
        assertType('string|null', $object->payer?->name);
        assertType('string|null', $object->payer?->tax_id);
        assertType('string|null', $object->payer?->account);
        assertType('string|null', $object->reference);
        assertType('string|null', $object->external_reference);
        assertType('array<string>', $object->metadata);
        assertType('string|null', $object->return_reason);
        assertType(
            "'amount_mismatch'",
            DedicatedAccountTransfer::RETURN_REASON_AMOUNT_MISMATCH,
        );
        assertType('string', $object->created_at);
        assertType('string|null', $object->returned_at);
    } elseif ($object instanceof DedicatedAccount) {
        assertType('RayaCash\DedicatedAccount', $object);
        assertType('string|null', $object->closed_at);
        // dedicated_account.closed de una de un solo uso: closed_by en single_use.
        assertType('bool', $object->single_use);
        assertType('string|null', $object->closed_by);
    }
}

/**
 * La conciliación: dónde está una transferencia, por su COELSA ID, con tu clave secreta. status y
 * destination son strings abiertos (pueden sumarse valores); listed es el objeto donde ya está
 * (un Payment, un Transfer o una DedicatedAccountTransfer), y transfer y returned, sus clases.
 */
function reconciliations(RayaClient $client): void
{
    assertType('RayaCash\Service\ReconciliationService', $client->reconciliations);
    $reconciliation = $client->reconciliations->create(['coelsa_id' => 'M8R2T5W1Z4C7F0H3K6N9PQ']);
    assertType('RayaCash\Reconciliation', $reconciliation);
    assertType('RayaCash\RayaResponse|null', $reconciliation->getLastResponse());
    assertType("'reconciliation'", $reconciliation->object);
    assertType("'reconciliation'", Reconciliation::OBJECT_NAME);
    assertType('string', $reconciliation->coelsa_id);
    assertType('string', $reconciliation->status);
    assertType("'listed'", Reconciliation::STATUS_LISTED);
    assertType("'not_credited'", Reconciliation::STATUS_NOT_CREDITED);
    assertType("'not_found'", Reconciliation::STATUS_NOT_FOUND);
    assertType('string|null', $reconciliation->destination);
    assertType("'dedicated_account'", Reconciliation::DESTINATION_DEDICATED_ACCOUNT);
    assertType('string|null', $reconciliation->dedicated_account);
    assertType('RayaCash\Reconciliation\Transfer|null', $reconciliation->transfer);
    assertType('float|int|null', $reconciliation->transfer?->amount);
    assertType('string|null', $reconciliation->transfer?->created_at);
    assertType('string|null', $reconciliation->transfer?->payer_name);
    assertType(
        'RayaCash\DedicatedAccountTransfer|RayaCash\Payment|RayaCash\Transfer|null',
        $reconciliation->listed,
    );
    assertType('RayaCash\Reconciliation\Returned|null', $reconciliation->returned);
    assertType('string|null', $reconciliation->returned?->status);
    assertType('string|null', $reconciliation->returned?->reason);
    assertType('string|null', $reconciliation->returned?->returned_at);
    assertType("'returning'", Reconciliation\Returned::STATUS_RETURNING);
    assertType("'expired_unpaid'", Reconciliation\Returned::REASON_EXPIRED_UNPAID);
    // Las opciones de siempre, sin la clave de idempotencia (no lleva).
    assertType(
        'RayaCash\Reconciliation',
        $client->reconciliations->create(
            ['coelsa_id' => 'M8R2T5W1Z4C7F0H3K6N9PQ'],
            ['api_key' => 'raya_sk_live_x', 'timeout' => 30, 'max_network_retries' => 0],
        ),
    );
    // listed sale con instanceof, como el data->object de un evento.
    $listed = $reconciliation->listed;
    if ($listed instanceof Payment) {
        assertType('string', $listed->id);
    } elseif ($listed instanceof Transfer) {
        assertType("'inbound'|'outbound'", $listed->direction);
    } elseif ($listed instanceof DedicatedAccountTransfer) {
        assertType('string', $listed->dedicated_account);
    } else {
        assertType('null', $listed);
    }
}

/**
 * Un sandbox, con su clave secreta de prueba: el test helper devuelve un Payment o un
 * ConnectOrder (según el id), y los eventos traen livemode.
 */
function sandbox(RayaClient $client, Event $event, \Stringable $decimal): void
{
    assertType('RayaCash\Service\SandboxHelpersService', $client->testHelpers);
    assertType('RayaCash\Service\SandboxPaymentHelpersService', $client->testHelpers->payments);
    $simulated = $client->testHelpers->payments->simulateTransfer('id');
    assertType('RayaCash\ConnectOrder|RayaCash\Payment', $simulated);
    assertType(
        'RayaCash\ConnectOrder|RayaCash\Payment',
        $client->testHelpers->payments->simulateTransfer(
            'id',
            ['amount' => $decimal],
            ['timeout' => 5, 'max_network_retries' => 0],
        ),
    );
    // El tipo concreto sale con instanceof, como el data->object de un evento.
    if ($simulated instanceof Payment) {
        assertType("'amount_mismatch'|null", $simulated->failure_code);
    } else {
        assertType('RayaCash\ConnectOrder', $simulated);
        assertType('float|int', $simulated->fee);
    }
    // Con el estilo global.
    assertType(
        'RayaCash\ConnectOrder|RayaCash\Payment',
        Payment::simulateTransfer('id', ['amount' => 1500]),
    );
    // true en la cuenta real, false en un sandbox; sin el campo (un evento viejo reenviado), ??.
    assertType('bool', $event->livemode);
    assertType('bool', $event->livemode ?? true);
}

/** Raya Connect: el canje del code, la cuenta y sus pagos. */
function appsStyle(RayaClient $client, \Stringable $decimal): void
{
    $token = $client->oauth->token([
        'client_id' => '7650337728110670',
        'client_secret' => 'raya_cs_live_x',
        'code' => 'c0d3',
        'redirect_uri' => 'https://tienda.example.com/raya/callback',
    ]);
    assertType('RayaCash\OAuthToken', $token);
    assertType('string', $token->access_token);
    assertType('string', $token->user_id);
    assertType('int|null', $token->expires_in);
    assertType('string|null', $token->refresh_token);

    $connected = new RayaClient($token->access_token);
    $user = $connected->users->retrieve($token->user_id);
    assertType('RayaCash\User', $user);
    assertType("'business'|'personal'", $user->type);
    assertType("'personal'", User::TYPE_PERSONAL);
    assertType('RayaCash\User\Identification|null', $user->identification);
    assertType('string|null', $user->identification?->number);
    assertType("'F'|'M'|'X'|null", $user->sex);
    assertType('RayaCash\User\Address|null', $user->address);
    assertType('string|null', $user->address?->city);
    assertType('bool', $user->identity_verified);
    assertType('RayaCash\User\Business|null', $user->business);
    assertType('RayaCash\User\Representative|null', $user->business?->representative);
    assertType('RayaCash\User\Merchant|null', $user->merchant);
    assertType('string|null', $user->merchant?->image);

    $connectOrder = $connected->connect->orders->create([
        'items' => [['title' => 'Pedido 1042', 'quantity' => 1, 'unit_price' => $decimal]],
        'fee' => '500.00',
        'back_urls' => ['success' => 'https://tienda.example.com/pedidos/1042'],
        'auto_return' => 'approved',
        'notification_url' => 'we_x',
        'expires_in' => 3600,
        'metadata' => ['pedido_id' => '1042'],
    ]);
    assertType('RayaCash\ConnectOrder', $connectOrder);
    // 'checkout', el de la 1.1.0: la API ya no lo manda (lo trae un evento viejo reenviado).
    assertType("'checkout'|'connect.order'", $connectOrder->object);
    assertType("'connect.order'", ConnectOrder::OBJECT_NAME);
    assertType("'expired'|'failed'|'pending'|'refunded'|'succeeded'", $connectOrder->status);
    assertType("'succeeded'", ConnectOrder::STATUS_SUCCEEDED);
    assertType('float|int', $connectOrder->fee);
    assertType('float|int', $connectOrder->net_amount);
    assertType('float|int|null', $connectOrder->amount_received);
    assertType('list<RayaCash\ConnectOrder\Item>', $connectOrder->items);
    assertType('string', $connectOrder->account);
    assertType('RayaCash\ConnectOrder\BankTransfer', $connectOrder->bank_transfer);
    assertType('RayaCash\ConnectOrder\BackUrls', $connectOrder->back_urls);
    assertType('string|null', $connectOrder->back_urls->success);
    assertType("'approved'|null", $connectOrder->auto_return);
    assertType("'approved'", ConnectOrder::AUTO_RETURN_APPROVED);
    assertType('string|null', $connectOrder->notification_url);
    assertType('RayaCash\ConnectOrder\Payer|null', $connectOrder->payer);
    assertType('array<string>', $connectOrder->metadata);
    assertType('RayaCash\ConnectOrder', $connected->connect->orders->retrieve('id'));
    assertType(
        'RayaCash\ConnectOrder',
        $connected->connect->orders->refund('id', ['idempotency_key' => 'r']),
    );
    assertType('RayaCash\ConnectOrder', $connectOrder->refund());
    foreach ($connectOrder->items as $item) {
        assertType('RayaCash\ConnectOrder\Item', $item);
        assertType('int', $item->quantity);
        assertType('float|int', $item->unit_price);
    }
}

function globalStyle(): void
{
    // Node: config.apiKey = process.env.RAYA_SECRET_KEY; config.maxNetworkRetries = 4.
    RayaCash::setApiKey(getenv('RAYA_SECRET_KEY') ?: null);
    RayaCash::setMaxNetworkRetries(4);
    assertType('RayaCash\Balance', Balance::retrieve());
    $transfer = Transfer::create(
        ['amount' => 1, 'destination' => 'alias.prueba'],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\Transfer', $transfer);
    assertType('RayaCash\ListObject<RayaCash\Transfer>', Transfer::list());
    $payment = Payment::retrieve('id');
    assertType('RayaCash\Payment', $payment->refund());
    // Python: Payment.refund("id"). PHP no deja tener un refund estático y otro de instancia.
    assertType('RayaCash\Payment', Payment::refundById('id'));
    // Sin amount: un pago de monto abierto, también con el estilo global.
    assertType('RayaCash\Payment', Payment::create([]));
    assertType('RayaCash\Payment', Payment::create(['amount' => null, 'description' => 'Seña']));
    // Node.
    assertType('RayaCash\Payment', Payment::constructFrom(['object' => 'payment']));
    // Raya Connect: OAuth::token no necesita la clave global.
    assertType(
        'RayaCash\OAuthToken',
        OAuth::token([
            'client_id' => '7650337728110670',
            'client_secret' => 'raya_cs_live_x',
            'code' => 'c0d3',
            'redirect_uri' => 'https://tienda.example.com/raya/callback',
        ]),
    );
    assertType('RayaCash\User', User::retrieve('id'));
    $connectOrder = ConnectOrder::create([
        'items' => [['title' => 'Pedido 1042', 'quantity' => 1, 'unit_price' => 45000]],
    ]);
    assertType('RayaCash\ConnectOrder', $connectOrder);
    assertType('RayaCash\ConnectOrder', $connectOrder->refund());
    assertType('RayaCash\ConnectOrder', ConnectOrder::retrieve('id'));
    assertType('RayaCash\ConnectOrder', ConnectOrder::refundById('id'));
    // Los payouts, con la clave secreta global.
    assertType(
        'RayaCash\ConnectPayout',
        ConnectPayout::create(
            ['amount' => 60000, 'destination' => 'ana.ejemplo'],
            ['idempotency_key' => 'k'],
        ),
    );
    assertType('RayaCash\ConnectPayout', ConnectPayout::retrieve('id'));
    assertType('RayaCash\ListObject<RayaCash\ConnectPayout>', ConnectPayout::list());
    // Identidad, con la clave secreta global. Por id, la cancelación es cancelById().
    assertType(
        'RayaCash\IdentityVerification',
        IdentityVerification::create(['type' => 'document'], ['idempotency_key' => 'k']),
    );
    assertType('RayaCash\IdentityVerification', IdentityVerification::retrieve('id'));
    assertType('RayaCash\ListObject<RayaCash\IdentityVerification>', IdentityVerification::list());
    assertType('RayaCash\IdentityVerification', IdentityVerification::cancelById('id'));
    assertType('RayaCash\IdentityVerificationFiles', IdentityVerification::files('id'));
    assertType(
        'RayaCash\IdentityVerification',
        IdentityVerification::constructFrom(['object' => 'identity.verification']),
    );
    // Raya PSP, con la clave secreta global. Por id, las acciones son blockById(),
    // unblockById(), closeById() y recreateById().
    $pspCustomer = PspCustomer::create(
        ['identity_verification' => 'idv_3kT9vQ2mXw7Lp0aBcD4eF6gH'],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\PspCustomer', $pspCustomer);
    // Las mismas tres formas que $client->psp->customers->create().
    assertType(
        'RayaCash\PspCustomer',
        PspCustomer::create([
            'tax_id' => '27123456781',
            'name' => 'María Laura Ejemplo',
            'person_type' => 'F',
            'document_front_url' => 'https://archivos.example.com/kyc/frente.jpg',
            'document_back_url' => 'https://archivos.example.com/kyc/dorso.jpg',
            'selfie_url' => 'https://archivos.example.com/kyc/selfie.jpg',
        ]),
    );
    assertType(
        'RayaCash\PspCustomer',
        PspCustomer::create(['tax_id' => '30712345672', 'name' => 'x', 'person_type' => 'J']),
    );
    assertType('RayaCash\PspCustomer', $pspCustomer->block());
    assertType('RayaCash\PspCustomer', PspCustomer::retrieve('id'));
    assertType('RayaCash\ListObject<RayaCash\PspCustomer>', PspCustomer::list());
    assertType('RayaCash\PspCustomerBalance', PspCustomer::retrieveBalance('id'));
    assertType('RayaCash\PspCustomer', PspCustomer::blockById('id'));
    assertType('RayaCash\PspCustomer', PspCustomer::unblockById('id'));
    assertType('RayaCash\PspCustomer', PspCustomer::closeById('id'));
    assertType('RayaCash\PspCustomer', PspCustomer::recreateById('id'));
    assertType(
        'RayaCash\PspTransfer',
        PspTransfer::create(
            ['customer' => 'pspc_x', 'amount' => 18350.5, 'destination' => 'proveedor.ejemplo'],
            ['idempotency_key' => 'k'],
        ),
    );
    assertType('RayaCash\PspTransfer', PspTransfer::retrieve('id'));
    assertType('RayaCash\ListObject<RayaCash\PspTransfer>', PspTransfer::list());
    assertType('RayaCash\PspBalance', PspBalance::retrieve());
    // El Facturador, con la clave secreta global: la clave de idempotencia, obligatoria.
    assertType(
        'RayaCash\Invoice',
        Invoice::create(['dni' => '12345678', 'amount' => 15000], ['idempotency_key' => 'k']),
    );
    assertType('RayaCash\Invoice', Invoice::retrieve('id'));
    assertType('RayaCash\ListObject<RayaCash\Invoice>', Invoice::list(['status' => 'issued']));
    // Los merchants, con la clave secreta global. Por id, las acciones son updateById(),
    // deactivateById() y reactivateById().
    $merchant = Merchant::create(['name' => 'Ejemplo', 'descriptor' => 'X', 'tax_id' => '1']);
    assertType('RayaCash\Merchant', $merchant);
    assertType('RayaCash\Merchant', Merchant::retrieve('id'));
    assertType('RayaCash\ListObject<RayaCash\Merchant>', Merchant::list(['status' => 'inactive']));
    assertType('RayaCash\Merchant', Merchant::updateById('id', ['descriptor' => 'X']));
    assertType('RayaCash\Merchant', Merchant::deactivateById('id'));
    assertType('RayaCash\Merchant', Merchant::reactivateById('id', ['idempotency_key' => 'k']));
    assertType('RayaCash\Merchant', $merchant->deactivate());
    assertType(
        'RayaCash\Merchant',
        Merchant::constructFrom(['object' => 'merchant', 'id' => 'mch_x']),
    );
    assertType(
        'RayaCash\Payment',
        Payment::create(['amount' => 8500, 'merchant' => 'mch_8fK2nQ4xLz7Rb1Tv9Wc3Yd5H']),
    );
    // Los productos y los links de pago, con la clave secreta global. Por id, las acciones son
    // updateById(), deleteById() y listPaymentsById().
    $product = Product::create(
        ['name' => 'Remera negra', 'unit_price' => 15000],
        ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\Product', $product);
    assertType('RayaCash\Product', Product::retrieve('prod_x'));
    assertType('RayaCash\ListObject<RayaCash\Product>', Product::list(['status' => 'archived']));
    assertType('RayaCash\ListObject<RayaCash\Product>', Product::list());
    assertType('RayaCash\Product', Product::updateById('prod_x', ['image_url' => '']));
    assertType('RayaCash\Product', $product->update(['status' => 'archived']));
    assertType(
        'RayaCash\Product',
        Product::constructFrom(['object' => 'product', 'id' => 'prod_x']),
    );
    $paymentLink = PaymentLink::create(['items' => [['product' => $product->id]]]);
    assertType('RayaCash\PaymentLink', $paymentLink);
    assertType('RayaCash\PaymentLink', PaymentLink::retrieve('plink_x'));
    assertType(
        'RayaCash\ListObject<RayaCash\PaymentLink>',
        PaymentLink::list(['status' => 'active', 'limit' => 10]),
    );
    assertType(
        'RayaCash\PaymentLink',
        PaymentLink::updateById('plink_x', ['max_payments' => ''], ['idempotency_key' => 'k']),
    );
    assertType('RayaCash\PaymentLink', PaymentLink::deleteById('plink_x'));
    assertType('RayaCash\PaymentLink', PaymentLink::deleteById('plink_x', ['timeout' => 5]));
    assertType(
        'RayaCash\ListObject<RayaCash\Payment>',
        PaymentLink::listPaymentsById('plink_x', ['status' => 'succeeded']),
    );
    assertType('RayaCash\PaymentLink', $paymentLink->delete());
    assertType(
        'RayaCash\PaymentLink',
        PaymentLink::constructFrom(['object' => 'payment_link', 'id' => 'plink_x']),
    );
    // Las cuentas dedicadas, con la clave secreta global. Por CVU, el cierre es closeByCvu():
    // close() es de la cuenta que ya tenés.
    $dedicatedAccount = DedicatedAccount::create(['amount' => 45000]);
    assertType('RayaCash\DedicatedAccount', $dedicatedAccount);
    assertType('RayaCash\DedicatedAccount', DedicatedAccount::create());
    assertType('RayaCash\DedicatedAccount', DedicatedAccount::retrieve('0000123360268641645335'));
    assertType(
        'RayaCash\DedicatedAccount',
        DedicatedAccount::closeByCvu('0000123360268641645335', ['idempotency_key' => 'k']),
    );
    assertType('RayaCash\DedicatedAccount', $dedicatedAccount->close());
    // La conciliación, con la clave secreta global.
    assertType(
        'RayaCash\Reconciliation',
        Reconciliation::create(['coelsa_id' => 'M8R2T5W1Z4C7F0H3K6N9PQ']),
    );
    assertType(
        'RayaCash\Reconciliation',
        Reconciliation::create(['coelsa_id' => 'm8r2 t5w1 z4c7 f0h3 k6n9 pq'], ['timeout' => 30]),
    );
}

/**
 * Los nombres de la 1.1.0, alias deprecados hasta la 2.0.0. PHPStan no ve los alias: ve la
 * declaración del if (\false) de cada archivo viejo (src/Checkout.php…), una subclase de la nueva
 * que describe la API de la 1.1.0. Así, lo que devuelven los nombres viejos tiene los tipos de la
 * 1.1.0, y el código de la 1.1.0 con tipos (las funciones legacy*() de abajo) pasa PHPStan.
 */
function deprecatedNames(RayaClient $connected, Event $event): void
{
    assertType('RayaCash\Service\CheckoutService', $connected->checkout);
    assertType('RayaCash\Service\CheckoutOrderService', $connected->checkout->orders);
    $items = [['title' => 'Pedido 1042', 'quantity' => 1, 'unit_price' => 45000]];
    $checkout = $connected->checkout->orders->create(
        ['items' => $items, 'fee' => 500],
        ['idempotency_key' => 'pedido-1042'],
    );
    assertType('RayaCash\Checkout', $checkout);
    assertType('RayaCash\Checkout', $connected->checkout->orders->retrieve('id'));
    assertType('RayaCash\Checkout', $connected->checkout->orders->refund('id'));
    assertType('RayaCash\Checkout', $checkout->refund(['idempotency_key' => 'r']));
    assertType('RayaCash\Checkout', Checkout::create(['items' => $items]));
    assertType('RayaCash\Checkout', Checkout::retrieve('id'));
    assertType('RayaCash\Checkout', Checkout::refundById('id'));
    assertType('RayaCash\Checkout', Checkout::constructFrom(['object' => 'checkout']));
    // Los sub-objetos, con los nombres de la 1.1.0; los campos son los de ConnectOrder.
    assertType('list<RayaCash\Checkout\Item>', $checkout->items);
    assertType('RayaCash\Checkout\BankTransfer', $checkout->bank_transfer);
    assertType('RayaCash\Checkout\BackUrls', $checkout->back_urls);
    assertType('RayaCash\Checkout\Payer|null', $checkout->payer);
    assertType('string', $checkout->bank_transfer->cvu);
    assertType('string|null', $checkout->payer?->account);
    assertType("'checkout'|'connect.order'", $checkout->object);
    assertType("'expired'|'failed'|'pending'|'refunded'|'succeeded'", $checkout->status);
    assertType('string', $checkout->checkout_url);
    // Los nombres nuevos siguen con sus tipos.
    assertType('RayaCash\Service\ConnectService', $connected->connect);
    assertType('RayaCash\ConnectOrder', $connected->connect->orders->retrieve('id'));
    $object = $event->data->object;
    if ($object instanceof Checkout) {
        assertType('RayaCash\Checkout', $object);
    }
    // Las constantes de la 1.1.0 valen lo nuevo.
    assertType("'connect.order'", Checkout::OBJECT_NAME);
    assertType("'succeeded'", Checkout::STATUS_SUCCEEDED);
    assertType("'connect.order.created'", Event::TYPE_CHECKOUT_CREATED);
    assertType("'connect.order.succeeded'", Event::TYPE_CHECKOUT_SUCCEEDED);
    assertType("'connect.order.failed'", Event::TYPE_CHECKOUT_FAILED);
    assertType("'connect.order.refunded'", Event::TYPE_CHECKOUT_REFUNDED);
}

// Código de la 1.1.0 con los nombres viejos en sus firmas, como lo escribió quien integró: pasa
// PHPStan al nivel max sin errores, como con la 1.1.0 (TypesTest lo comprueba).

function legacyCreate(RayaClient $connected, string $idempotencyKey): Checkout
{
    return $connected->checkout->orders->create(
        [
            'items' => [['title' => 'Pedido 1042', 'quantity' => 1, 'unit_price' => 45000]],
            'fee' => 500,
        ],
        ['idempotency_key' => $idempotencyKey],
    );
}

function legacyShow(RayaClient $connected, string $id): string
{
    return legacyRender($connected->checkout->orders->retrieve($id));
}

function legacyRender(Checkout $checkout): string
{
    return "{$checkout->checkout_url} {$checkout->status}";
}

function legacyRefund(RayaClient $connected, string $id): Checkout
{
    return $connected->checkout->orders->refund($id, ['idempotency_key' => "reembolso-{$id}"]);
}

function legacyGlobalStyle(string $id): Checkout
{
    $checkout = Checkout::retrieve($id);
    return $checkout->status === Checkout::STATUS_SUCCEEDED
        ? $checkout->refund()
        : Checkout::refundById($id);
}

function legacyService(RayaClient $connected): CheckoutService
{
    return $connected->checkout;
}

function legacyOrders(CheckoutService $service): CheckoutOrderService
{
    return $service->orders;
}

/** @return list<Checkout\Item> */
function legacyItems(Checkout $checkout): array
{
    return $checkout->items;
}

function legacyBankTransfer(Checkout $checkout): Checkout\BankTransfer
{
    return $checkout->bank_transfer;
}

function legacyBackUrls(Checkout $checkout): Checkout\BackUrls
{
    return $checkout->back_urls;
}

function legacyPayer(Checkout $checkout): ?Checkout\Payer
{
    return $checkout->payer;
}

function legacyWebhook(Event $event): ?string
{
    $object = $event->data->object;
    if ($event->type === Event::TYPE_CHECKOUT_SUCCEEDED && $object instanceof Checkout) {
        return $object->checkout_url;
    }
    return $event->type === 'checkout.refunded' ? 'reembolsado' : null;
}

function errors(
    RayaException $error,
    ApiException $apiError,
    InvalidRequestException $invalid,
): void {
    // Python: error.code y error.request_id.
    assertType('string|null', $error->getErrorCode());
    assertType('string|null', $error->getRequestId());
    if ($error instanceof InvalidRequestException) {
        assertType('string|null', $error->getParam());
    }
    // Node: retryAfter, apiError.headers e invalid.param.
    assertType('float|null', $error->getRetryAfter());
    assertType('RayaCash\HttpClient\Headers', $apiError->getHttpHeaders());
    assertType('string|null', $invalid->getParam());
}

// --- Lo que agrega PHP ---------------------------------------------------------------------------

/** Las formas del constructor y las opciones por llamada: todas pasan PHPStan. */
function clientShapes(string $key, HttpClientInterface $http): void
{
    assertType('RayaCash\RayaClient', new RayaClient());
    assertType('RayaCash\RayaClient', new RayaClient($key, ['timeout' => 90]));
    assertType(
        'RayaCash\RayaClient',
        new RayaClient(['api_key' => $key, 'max_network_retries' => 4, 'http_client' => $http]),
    );
    assertType('RayaCash\RayaClient', new RayaClient(config: ['timeout' => 90.5]));
    assertType('RayaCash\RayaClient', new RayaClient(config: ['api_key' => $key]));
    $appInfo = ['name' => 'mi-plugin', 'version' => '1.2.0', 'url' => 'https://plugin.example'];
    $client = new RayaClient($key, ['app_info' => $appInfo]);
    $options = ['timeout' => 10, 'max_network_retries' => 0, 'api_key' => $key];
    assertType('RayaCash\Balance', $client->balance->retrieve($options));
    $object = $client->rawRequest(
        'post',
        '/v1/algo',
        body: ['a' => 1],
        options: ['idempotency_key' => 'k'],
    );
    assertType('RayaCash\RayaObject', $object);
}

/** Los campos: uniones de literales, constantes y lo que no está en la doc de Python. */
function objects(Payment $payment, Transfer $transfer, Event $event, Balance $balance): void
{
    assertType("'inbound'|'outbound'", $transfer->direction);
    assertType("'inbound'", Transfer::DIRECTION_INBOUND);
    assertType("'expired'|'failed'|'pending'|'refunded'|'succeeded'", $payment->status);
    assertType("'succeeded'", Payment::STATUS_SUCCEEDED);
    assertType("'amount_mismatch'|null", $payment->failure_code);
    // null en un pago de monto abierto, hasta que llega la transferencia (1.6.0).
    assertType('float|int|null', $payment->amount);
    assertType('float|int|null', $payment->amount_received);
    assertType('string|null', $payment->paid_at);
    // Con los checkout.* de la 1.1.0: la API ya no los manda (los trae un evento viejo reenviado).
    assertType(
        "'checkout.created'|'checkout.failed'|'checkout.refunded'|'checkout.succeeded'"
        . "|'connect.order.created'|'connect.order.failed'|'connect.order.refunded'"
        . "|'connect.order.succeeded'|'dedicated_account.closed'|'dedicated_account.created'"
        . "|'dedicated_account.transfer_received'|'dedicated_account.transfer_returned'"
        . "|'identity.verification.canceled'"
        . "|'identity.verification.declined'|'identity.verification.expired'"
        . "|'identity.verification.verified'|'invoice.failed'|'invoice.issued'"
        . "|'invoice.rejected'|'payment.created'|'payment.failed'"
        . "|'payment.refunded'|'payment.succeeded'|'psp.customer.activated'"
        . "|'psp.customer.blocked'|'psp.customer.closed'|'psp.customer.failed'"
        . "|'psp.customer.rejected'|'psp.customer.unblocked'|'psp.customer.updated'"
        . "|'psp.document_request.closed'|'psp.document_request.created'|'psp.transfer.failed'"
        . "|'psp.transfer.received'|'psp.transfer.sent'|'transfer.failed'|'transfer.received'"
        . "|'transfer.sent'|'webhook.test'",
        $event->type,
    );
    assertType("'payment.succeeded'", Event::TYPE_PAYMENT_SUCCEEDED);
    assertType("'connect.order.succeeded'", Event::TYPE_CONNECT_ORDER_SUCCEEDED);
    assertType(
        "'identity.verification.verified'",
        Event::TYPE_IDENTITY_VERIFICATION_VERIFIED,
    );
    assertType("'psp.transfer.received'", Event::TYPE_PSP_TRANSFER_RECEIVED);
    assertType(
        "'psp.document_request.closed'",
        Event::TYPE_PSP_DOCUMENT_REQUEST_CLOSED,
    );
    assertType("'invoice.issued'", Event::TYPE_INVOICE_ISSUED);
    assertType("'invoice.rejected'", Event::TYPE_INVOICE_REJECTED);
    assertType("'invoice.failed'", Event::TYPE_INVOICE_FAILED);
    assertType("'dedicated_account.created'", Event::TYPE_DEDICATED_ACCOUNT_CREATED);
    assertType(
        "'dedicated_account.transfer_received'",
        Event::TYPE_DEDICATED_ACCOUNT_TRANSFER_RECEIVED,
    );
    assertType(
        "'dedicated_account.transfer_returned'",
        Event::TYPE_DEDICATED_ACCOUNT_TRANSFER_RETURNED,
    );
    assertType("'dedicated_account.closed'", Event::TYPE_DEDICATED_ACCOUNT_CLOSED);
    assertType('string', $balance->currency);
    // Lo que no tiene tipo en la doc, por nombre: mixed (un campo nuevo de la API, por ejemplo).
    assertType('mixed', $payment['campo_nuevo']);
    assertType('array<mixed>', $payment->toArray());
    assertType('stdClass', $payment->jsonSerialize());
    assertType('string|null', $payment->getLastResponse()?->requestId);

    $response = $payment->getLastResponse();
    if ($response !== null) {
        assertType('int', $response->httpStatus);
        assertType('string|null', $response->idempotencyKey);
        assertType('string', $response->body);
        assertType('stdClass', $response->data);
        assertType('string|null', $response->headers->get('Retry-After'));
    }
}

/** Las listas: count(), los campos de la página y las claves de autoPagingIter(). */
function lists(RayaClient $client): void
{
    $page = $client->transfers->list();
    assertType('bool', $page->has_more);
    assertType("'list'", $page->object);
    assertType('int<0, max>', count($page));
    foreach ($page->autoPagingIter() as $index => $item) {
        assertType('int', $index);
    }
    assertType('array<int, RayaCash\Transfer>', iterator_to_array($page->autoPagingIter()));
}

/** Los webhooks y la clave de idempotencia. */
function webhooks(RayaClient $client, string $body, ?string $header, ?string $secret): void
{
    assertType('RayaCash\Event', Webhook::constructEvent($body, $header, $secret));
    assertType('RayaCash\Event', $client->constructEvent($body, $header, $secret, tolerance: null));
    assertType('true', WebhookSignature::verifyHeader($body, $header, $secret));
    assertType('string', WebhookSignature::generateHeader($body, $secret, timestamp: 1700000000));
    assertType('string', WebhookSignature::computeSignature($body, $secret, '1700000000'));
    assertType('string', Uuid::v4());
}

/** Todos los getters de los errores, más los propios de cada clase. */
function errorGetters(RayaException $error): void
{
    assertType('int', $error->getCode());
    assertType('int|null', $error->getHttpStatus());
    assertType('array<mixed>|null', $error->getData());
    assertType('string|null', $error->getHttpBody());
    assertType('mixed', $error->getJsonBody());
    assertType('string|null', $error->getIdempotencyKey());
    assertType('string', $error->getUserMessage());
    assertType(
        'array{error_code: string|null, request_id: string|null, http_status: int|null}',
        $error->context(),
    );
    if ($error instanceof ApiConnectionException) {
        assertType('bool', $error->shouldRetry());
    }
    if ($error instanceof SignatureVerificationException) {
        assertType('string|null', $error->getSigHeader());
    }
}

/** Un cliente HTTP falso para los tests de quien integra (el bloque del README). */
function fakeHttpClient(Request $request): Response
{
    assertType('string', $request->method);
    assertType('string', $request->url);
    assertType('string|null', $request->body);
    assertType('float', $request->timeout);
    assertType('array<string, string>', $request->headers());
    assertType('string|null', $request->header('Idempotency-Key'));
    $response = new Response(200, ['Content-Type' => 'application/json'], '{"object":"balance"}');
    assertType('RayaCash\HttpClient\Headers', $response->headers);
    return $response;
}

/** La configuración global: los getters (sin getApiKey). */
function globalGetters(): void
{
    assertType('float|int', RayaCash::getTimeout());
    assertType('int', RayaCash::getMaxNetworkRetries());
    assertType('string', RayaCash::getApiBase());
    assertType("'debug'|'info'|null", RayaCash::getLog());
    assertType(
        'array{name: string, version?: string, url?: string}|null',
        RayaCash::getAppInfo(),
    );
}

/** RayaObject a mano: constructFrom devuelve la clase desde la que se llama. */
function constructFrom(): void
{
    assertType('RayaCash\RayaObject', RayaObject::constructFrom(['a' => 1]));
    assertType('RayaCash\Transfer', Transfer::constructFrom(new \stdClass()));
}
