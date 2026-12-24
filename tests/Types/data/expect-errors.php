<?php

declare(strict_types=1);

// Lo que PHPStan tiene que rechazar de la API pública, como los @ts-expect-error de
// test/types.test-d.ts en Node. Cada «// error: <identificador>[: <parte del mensaje>]» espera
// ese error en la próxima línea de código (uno por comentario), y ninguna otra línea de
// tests/Types/data puede dar errores: lo comprueba TypesTest::testPhpstanReportsTheExpectedErrors.
// Nunca se ejecuta.
//
// Lo que PHPStan no ve lo frena el SDK al llamar, antes de mandar nada:
// - la idempotency_key entre los parámetros, en un GET o en camelCase (los dos @ts-expect-error
//   de Node que no tienen par): las formas de array de PHPStan aceptan claves de más;
// - una opción desconocida de RayaClient, o un parámetro que no es de la API (como gender en
//   psp->customers->create, que ya no existe), por lo mismo;
// - los argumentos de más, como retrieve($id, [], $opciones): func_num_args() vuelve variádicos
//   a esos métodos para PHPStan;
// - un bool en RayaCash::setTimeout() o setMaxNetworkRetries(), y un float (1.5) en
//   setMaxNetworkRetries(): la firma los acepta para rechazarlos también sin strict_types, y
//   PHPStan suma al @param los tipos de la firma.
// Esos casos están en EndpointsTest, ClientTest y GlobalTest.

namespace RayaCash\Tests\Types\Data;

use RayaCash\Checkout;
use RayaCash\ConnectOrder;
use RayaCash\DedicatedAccount;
use RayaCash\IdentityVerification;
use RayaCash\Invoice;
use RayaCash\Merchant;
use RayaCash\Payment;
use RayaCash\PaymentLink;
use RayaCash\Product;
use RayaCash\PspCustomer;
use RayaCash\RayaClient;
use RayaCash\Reconciliation;
use RayaCash\Webhook;

function expectErrors(RayaClient $client, Payment $payment, ?string $header, string $secret): void
{
    $key = ['idempotency_key' => 'k'];

    // La idempotency_key es obligatoria en transfers->create (Node): sin las opciones…
    // error: arguments.count: TransferService::create() invoked with 1 parameter
    $client->transfers->create(['amount' => 1, 'destination' => 'x']);

    // …o con las opciones, pero sin la clave.
    // error: argument.type: Parameter #2 $options
    $client->transfers->create(['amount' => 1, 'destination' => 'x'], []);

    // amount no acepta bool (Node).
    // error: argument.type: Parameter #1 $params
    $client->payments->create(['amount' => true]);

    // destination va como string: un CBU como número pierde los ceros de adelante.
    // error: argument.type: Parameter #1 $params
    $client->transfers->create(['amount' => 1, 'destination' => 123], $key);

    // Los filtros de la lista son los de la API: direction es inbound u outbound.
    // error: argument.type: Parameter #1 $params
    $client->transfers->list(['direction' => 'entrante']);

    // metadata es de string a string.
    // error: argument.type: Parameter #1 $params
    $client->payments->create(['amount' => 1, 'metadata' => ['cliente_id' => 8812]]);

    // La metadata de un pago puede volver con claves int (y con "0", "1"…, como lista, que
    // create rechaza): se manda de vuelta como objeto, (object) $payment->metadata.
    // error: argument.type: Parameter #1 $params
    $client->payments->create(['amount' => 1, 'metadata' => $payment->metadata]);

    // Por id, con el estilo global, es Payment::refundById(): refund() es del pago que ya tenés.
    // error: method.staticCall: Static call to instance method RayaCash\Payment::refund()
    // error: argument.type: Parameter #1 $options
    Payment::refund('id');

    // Los campos se documentan de solo lectura (@property-read), aunque el objeto sea mutable.
    // error: assign.propertyReadOnly: Property RayaCash\Payment::$status is not writable
    $payment->status = Payment::STATUS_REFUNDED;

    // Los webhooks se verifican sobre el body crudo, no sobre el JSON ya parseado.
    // error: argument.type: Parameter #1 $payload
    Webhook::constructEvent(['id' => 'evt_x'], $header, $secret);

    // La clave también puede ir en config: (sin el primer argumento), y es un string.
    // error: argument.type: $config
    new RayaClient(config: ['api_key' => 8812]);

    // client_id es el número de la aplicación, pero va entre comillas: como string.
    // error: argument.type: Parameter #1 $params
    $client->oauth->token([
        'client_id' => 7650337728110670,
        'client_secret' => 'raya_cs_live_x',
        'code' => 'c0d3',
        'redirect_uri' => 'https://tienda.example.com/raya/callback',
    ]);

    // items es una lista de ítems, no un solo ítem.
    // error: argument.type: Parameter #1 $params
    $client->connect->orders->create(['items' => ['title' => 'x', 'quantity' => 1]]);

    // fee es un monto, no un bool.
    // error: argument.type: Parameter #1 $params
    $client->connect->orders->create(['items' => [], 'fee' => true]);

    // Por id, con el estilo global, es ConnectOrder::refundById(): refund() es del pago que ya
    // tenés.
    // error: method.staticCall: Static call to instance method RayaCash\ConnectOrder::refund()
    // error: argument.type: Parameter #1 $options
    ConnectOrder::refund('id');

    // La idempotency_key también es obligatoria en connect->payouts->create (como en transfers):
    // sin las opciones…
    // error: arguments.count: ConnectPayoutService::create() invoked with 1 parameter
    $client->connect->payouts->create(['amount' => 1, 'destination' => 'x']);

    // …o con las opciones, pero sin la clave.
    // error: argument.type: Parameter #2 $options
    $client->connect->payouts->create(['amount' => 1, 'destination' => 'x'], []);

    // destination va como string: un CBU como número pierde los ceros de adelante.
    // error: argument.type: Parameter #1 $params
    $client->connect->payouts->create(['amount' => 1, 'destination' => 123], $key);

    // Los filtros de la lista son los de la API: status es uno de los estados de un payout.
    // error: argument.type: Parameter #1 $params
    $client->connect->payouts->list(['status' => 'succeeded']);

    // Identidad: type es obligatorio en identity->verifications->create…
    // error: argument.type: Parameter #1 $params
    $client->identity->verifications->create([]);

    // …y es document o biometric.
    // error: argument.type: Parameter #1 $params
    $client->identity->verifications->create(['type' => 'selfie']);

    // La metadata de una verificación también es de string a string.
    // error: argument.type: Parameter #1 $params
    $client->identity->verifications->create(['type' => 'document', 'metadata' => ['plan' => 1]]);

    // Los filtros de la lista son los de la API: open no es un estado de la lista pública…
    // error: argument.type: Parameter #1 $params
    $client->identity->verifications->list(['status' => 'open']);

    // …y limit es un número.
    // error: argument.type: Parameter #1 $params
    $client->identity->verifications->list(['limit' => '10']);

    // Por id, con el estilo global, es IdentityVerification::cancelById(): cancel() es de la
    // verificación que ya tenés.
    // error: method.staticCall: RayaCash\IdentityVerification::cancel()
    // error: argument.type: Parameter #1 $options
    IdentityVerification::cancel('id');

    // El test helper del sandbox: amount es un monto, no un bool…
    // error: argument.type: Parameter #2 $params
    $client->testHelpers->payments->simulateTransfer('id', ['amount' => true]);

    // …y el id es un string.
    // error: argument.type: Parameter #1 $paymentId
    Payment::simulateTransfer(1042);

    // Raya PSP: la idempotency_key es obligatoria en psp->transfers->create, como en las
    // transferencias: sin las opciones…
    // error: arguments.count: PspTransferService::create() invoked with 1 parameter
    $client->psp->transfers->create(['customer' => 'pspc_x', 'amount' => 1, 'destination' => 'x']);

    // …o con las opciones, pero sin la clave.
    // error: argument.type: Parameter #2 $options
    $client->psp->transfers->create(['customer' => 'c', 'amount' => 1, 'destination' => 'x'], []);

    // customer, el id del cliente, va como string.
    // error: argument.type: Parameter #1 $params
    $client->psp->transfers->create(['customer' => 1, 'amount' => 1, 'destination' => 'x'], $key);

    // Crear un cliente tiene tres formas. Con Raya Identity va solo identity_verification: el
    // CUIL, el nombre y el tipo de persona salen de la verificación…
    // error: argument.type: Parameter #1 $params
    $client->psp->customers->create(['identity_verification' => 'idv_x', 'tax_id' => '1']);

    // …y las fotos tampoco van…
    // error: argument.type: Parameter #1 $params
    $client->psp->customers->create(['identity_verification' => 'idv_x', 'selfie_url' => 'x']);

    // …e identity_verification es el id, un string (no la IdentityVerification entera).
    // error: argument.type: Parameter #1 $params
    $client->psp->customers->create(['identity_verification' => 8812]);

    // Sin Raya Identity, tax_id va como string: el CUIL o CUIT, sin guiones…
    // error: argument.type: Parameter #1 $params
    $client->psp->customers->create(['tax_id' => 30712345672, 'name' => 'x', 'person_type' => 'J']);

    // …name y person_type son obligatorios…
    // error: argument.type: Parameter #1 $params
    $client->psp->customers->create(['tax_id' => '27123456781']);

    // …person_type es F o J…
    // error: argument.type: Parameter #1 $params
    $client->psp->customers->create(['tax_id' => '1', 'name' => 'x', 'person_type' => 'H']);

    // …una persona humana lleva las tres fotos…
    // error: argument.type: Parameter #1 $params
    $client->psp->customers->create(['tax_id' => '1', 'name' => 'x', 'person_type' => 'F']);

    // …y una persona jurídica, ninguna.
    $company = ['tax_id' => '30712345672', 'name' => 'Ejemplo S. A.', 'person_type' => 'J'];
    // error: argument.type: Parameter #1 $params
    $client->psp->customers->create([...$company, 'document_front_url' => 'https://x']);

    // Sin nada no hay forma.
    // error: argument.type: Parameter #1 $params
    $client->psp->customers->create([]);

    // PspCustomer::create() (estilo global) tiene el mismo tipo: tampoco mezcla las formas.
    // error: argument.type: Parameter #1 $params
    PspCustomer::create(['identity_verification' => 'idv_x', 'name' => 'x']);

    // Los filtros de la lista son los de la API: open no es un estado de un cliente.
    // error: argument.type: Parameter #1 $params
    $client->psp->customers->list(['status' => 'open']);

    // Por id, con el estilo global, es PspCustomer::blockById(): block() es del cliente que ya
    // tenés.
    // error: method.staticCall: RayaCash\PspCustomer::block()
    // error: argument.type: Parameter #1 $options
    PspCustomer::block('pspc_x');

    // El Facturador: la idempotency_key es obligatoria en invoices->create, como en las
    // transferencias (una venta, una factura): sin las opciones…
    // error: arguments.count: InvoiceService::create() invoked with 1 parameter
    $client->invoices->create(['dni' => '12345678', 'amount' => 15000]);

    // …o con las opciones, pero sin la clave.
    // error: argument.type: Parameter #2 $options
    $client->invoices->create(['dni' => '12345678', 'amount' => 15000], []);

    // El dni va como string: '12345678'.
    // error: argument.type: Parameter #1 $params
    $client->invoices->create(['dni' => 12345678, 'amount' => 15000], $key);

    // El total es obligatorio…
    // error: argument.type: Parameter #1 $params
    $client->invoices->create(['dni' => '12345678'], $key);

    // …y metadata es de string a string.
    // error: argument.type: Parameter #1 $params
    $client->invoices->create(['dni' => '1', 'amount' => 1, 'metadata' => ['n' => 1042]], $key);

    // Los filtros de la lista son los de la API: voided no es un estado de una factura.
    // error: argument.type: Parameter #1 $params
    $client->invoices->list(['status' => 'voided']);

    // Invoice::create() (estilo global) también exige la clave.
    // error: argument.type: Parameter #2 $options
    Invoice::create(['dni' => '12345678', 'amount' => 15000], []);

    // Los merchants: name, descriptor y tax_id son obligatorios…
    // error: argument.type: Parameter #1 $params
    $client->payments->merchants->create(['name' => 'Ejemplo', 'descriptor' => 'EJEMPLO']);

    // …y el CUIT o CUIL va como string: '30715986423'.
    // error: argument.type: Parameter #1 $params
    $client->payments->merchants->create(['name' => 'x', 'descriptor' => 'X', 'tax_id' => 1]);

    // update cambia name o descriptor, siempre como string.
    // error: argument.type: Parameter #2 $params
    $client->payments->merchants->update('mch_x', ['name' => 1042]);

    // update necesita los parámetros (aunque sean []).
    // error: arguments.count: MerchantService::update() invoked with 1 parameter
    $client->payments->merchants->update('mch_x');

    // Los filtros de la lista son los de la API: pending no es un estado visible de un merchant.
    // error: argument.type: Parameter #1 $params
    $client->payments->merchants->list(['status' => 'pending']);

    // merchant, en un pago, es el id (mch_…), no el Merchant entero.
    $merchant = Merchant::retrieve('mch_x');
    // error: argument.type: Parameter #1 $params
    $client->payments->create(['amount' => 8500, 'merchant' => $merchant]);

    // Por id, con el estilo global, es Merchant::deactivateById(): deactivate() es del merchant
    // que ya tenés.
    // error: method.staticCall: RayaCash\Merchant::deactivate()
    // error: argument.type: Parameter #1 $options
    Merchant::deactivate('mch_x');

    // Los campos se documentan de solo lectura (@property-read).
    // error: assign.propertyReadOnly: Property RayaCash\Merchant::$descriptor is not writable
    $merchant->descriptor = 'OTRO';

    // Los productos: name y unit_price son obligatorios…
    // error: argument.type: Parameter #1 $params
    $client->products->create(['name' => 'Remera negra']);
    // error: argument.type: Parameter #1 $params
    $client->products->create(['unit_price' => 15000]);

    // …y unit_price es un monto, no un bool.
    // error: argument.type: Parameter #1 $params
    $client->products->create(['name' => 'Remera negra', 'unit_price' => true]);

    // inactive es de los links: un producto se archiva, con status en archived…
    // error: argument.type: Parameter #2 $params
    $client->products->update('prod_x', ['status' => 'inactive']);
    // error: argument.type: Parameter #1 $params
    $client->products->list(['status' => 'inactive']);

    // …y no se elimina.
    // error: method.notFound: Call to an undefined method RayaCash\Service\ProductService::delete()
    $client->products->delete('prod_x');

    // update necesita los parámetros (aunque sean []).
    // error: arguments.count: ProductService::update() invoked with 1 parameter
    $client->products->update('prod_x');

    // Por id, con el estilo global, es Product::updateById(): update() es del producto que ya
    // tenés.
    // error: method.staticCall: Static call to instance method RayaCash\Product::update()
    // error: argument.type: Parameter #1 $params
    Product::update('prod_x', ['name' => 'x']);

    // Los links de pago: product es el id (prod_…), no el Product entero…
    $product = Product::retrieve('prod_x');
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->create(['items' => [['product' => $product]]]);

    // …un ítem lleva product, o name y unit_price…
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->create(['items' => [[]]]);
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->create(['items' => [['name' => 'Pedido 1042']]]);

    // …nunca las dos cosas: el nombre y el precio son los del producto…
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->create(['items' => [['product' => 'prod_x', 'name' => 'Remera']]]);

    // …unit_price es un monto, no un bool…
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->create(['items' => [['name' => 'x', 'unit_price' => true]]]);

    // …e items es una lista de ítems, no un solo ítem.
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->create(['items' => ['product' => 'prod_x']]);

    // Una promoción lleva buy y pay…
    $items = [['product' => 'prod_x']];
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->create(['items' => $items, 'promotion' => ['buy' => 3]]);

    // …collect lleva bools…
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->create(['items' => $items, 'collect' => ['email' => 'sí']]);

    // …y after_payment, su type: con redirect, url es obligatoria, y con message no va.
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->create(['items' => $items, 'after_payment' => ['message' => 'x']]);
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->create(['items' => $items, 'after_payment' => ['type' => 'redirect']]);
    $afterPayment = ['type' => 'message', 'url' => 'https://tienda.example.com/gracias'];
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->create(['items' => $items, 'after_payment' => $afterPayment]);

    // max_payments en '' le saca el tope a un link que ya existe: al crear, no lo mandes…
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->create(['items' => $items, 'max_payments' => '']);

    // …y al cambiarlo es un int o '', no otro texto.
    // error: argument.type: Parameter #2 $params
    $client->paymentLinks->update('plink_x', ['max_payments' => '100']);

    // archived es de los productos: un link queda inactive.
    // error: argument.type: Parameter #2 $params
    $client->paymentLinks->update('plink_x', ['status' => 'archived']);
    // error: argument.type: Parameter #1 $params
    $client->paymentLinks->list(['status' => 'archived']);

    // update necesita los parámetros (aunque sean []).
    // error: arguments.count: PaymentLinkService::update() invoked with 1 parameter
    $client->paymentLinks->update('plink_x');

    // El id va siempre, y es un string, no el PaymentLink entero.
    $paymentLink = PaymentLink::retrieve('plink_x');
    // error: arguments.count: PaymentLinkService::delete() invoked with 0 parameters
    $client->paymentLinks->delete();
    // error: argument.type: Parameter #1 $paymentLinkId
    $client->paymentLinks->delete($paymentLink);

    // Los estados de los pagos de un link son los de un pago: active es de los links.
    // error: argument.type: Parameter #2 $params
    $client->paymentLinks->listPayments('plink_x', ['status' => 'active']);

    // Por id, con el estilo global, son PaymentLink::deleteById() y listPaymentsById(): delete() y
    // listPayments() son del link que ya tenés.
    // error: method.staticCall: Static call to instance method RayaCash\PaymentLink::delete()
    // error: argument.type: Parameter #1 $options
    PaymentLink::delete('plink_x');
    // error: method.staticCall: RayaCash\PaymentLink::listPayments()
    // error: argument.type: Parameter #1 $params
    PaymentLink::listPayments('plink_x');

    // Los campos se documentan de solo lectura (@property-read).
    // error: assign.propertyReadOnly: Property RayaCash\Product::$status is not writable
    $product->status = 'archived';
    // error: assign.propertyReadOnly: Property RayaCash\PaymentLink::$status is not writable
    $paymentLink->status = 'inactive';

    // Las cuentas dedicadas: amount es un monto, no un bool…
    // error: argument.type: Parameter #1 $params
    $client->dedicatedAccounts->create(['amount' => true]);

    // …metadata es de string a string…
    // error: argument.type: Parameter #1 $params
    $client->dedicatedAccounts->create(['metadata' => ['cliente_id' => 8812]]);

    // …single_use es un bool, no el texto 'true' ni un 1…
    // error: argument.type: Parameter #1 $params
    $client->dedicatedAccounts->create(['single_use' => 'true']);
    // error: argument.type: Parameter #1 $params
    $client->dedicatedAccounts->create(['single_use' => 1]);

    // …y el CVU va como string: como número pierde los ceros de adelante.
    // error: argument.type: Parameter #1 $cvu
    $client->dedicatedAccounts->retrieve(123360268641645335);

    // Por CVU, con el estilo global, es DedicatedAccount::closeByCvu(): close() es de la cuenta
    // que ya tenés.
    // error: method.staticCall: RayaCash\DedicatedAccount::close()
    // error: argument.type: Parameter #1 $options
    DedicatedAccount::close('0000123360268641645335');

    // Los campos se documentan de solo lectura (@property-read).
    $dedicatedAccount = DedicatedAccount::retrieve('0000123360268641645335');
    // error: assign.propertyReadOnly: Property RayaCash\DedicatedAccount::$status is not writable
    $dedicatedAccount->status = 'closed';

    // La conciliación: coelsa_id es obligatorio…
    // error: argument.type: Parameter #1 $params
    $client->reconciliations->create([]);

    // …y es un string: el COELSA ID tiene letras.
    // error: argument.type: Parameter #1 $params
    $client->reconciliations->create(['coelsa_id' => 8812]);

    // Los parámetros van siempre, también con el estilo global.
    // error: arguments.count: Reconciliation::create() invoked with 0 parameters
    Reconciliation::create();

    // Los campos se documentan de solo lectura (@property-read).
    $reconciliation = Reconciliation::create(['coelsa_id' => 'M8R2T5W1Z4C7F0H3K6N9PQ']);
    // error: assign.propertyReadOnly: Property RayaCash\Reconciliation::$status is not writable
    $reconciliation->status = 'listed';

    // Los nombres de la 1.1.0 (alias deprecados) piden lo mismo que los nuevos: fee es un monto…
    // error: argument.type: Parameter #1 $params
    $client->checkout->orders->create(['items' => [], 'fee' => true]);

    // …y el id se llama $orderId, como en PHP: checkoutId (el de la 1.1.0) no tiene alias.
    // error: argument.missing: Missing parameter $orderId
    // error: argument.unknown: Unknown parameter $checkoutId
    Checkout::retrieve(checkoutId: 'id');
}
