# rayacash-php

El SDK oficial de PHP para la [API de Raya Cash](https://raya.cash/api). Te deja cobrar por transferencia con un CVU exclusivo por pago, mandar plata a cualquier CBU, CVU o alias, consultar tu saldo, conciliar tus depósitos y verificar los webhooks, con reintentos seguros e idempotencia incluidos. Y si tu aplicación cobra a nombre de otras cuentas de Raya (un marketplace, una plataforma), conectarlas y crear pagos a su nombre con tu comisión, y enviarles pesos a tus vendedores desde tu saldo con payouts ([Raya Connect](#raya-connect)). También te deja verificar la identidad de tus clientes con su DNI, una prueba de vida y el Registro Nacional de las Personas ([Identidad](#identidad)). Y darles a los clientes de tu empresa una cuenta con un CVU a su nombre y transferir en su nombre ([Raya PSP](#raya-psp)), y emitir facturas electrónicas de ARCA a nombre de quien te compró ([Facturador](#facturador)). Y cobrar en nombre de las empresas que son tus clientes, con el CVU de cada pago a nombre de cada una ([Merchants](#merchants)). Y cobrar sin armar una página: creás un link con lo que vendés, lo compartís y quien lo abre paga por transferencia ([Links de pago](#links-de-pago)). Y darle a cada cliente que te paga su propio CVU, fijo, para que te transfiera cuantas veces haga falta ([Cuentas dedicadas](#cuentas-dedicadas)). Y, si alguien te dice que te transfirió, consultar esa transferencia por su COELSA ID para saber dónde está y qué hacer ([Conciliación](#conciliación)).

```php
use RayaCash\RayaClient;

$client = new RayaClient(); // lee tu clave secreta de RAYA_SECRET_KEY

$payment = $client->payments->create(['amount' => 15000, 'description' => 'Pedido #1042']);
echo $payment->bank_transfer->cvu, ' ', $payment->checkout_url, "\n";
```

Versión 1.8.0. Requiere PHP 8.1 o más nuevo, con las extensiones curl y json. Los cambios de cada versión están en [CHANGELOG.md](CHANGELOG.md).

## Contenido

- [Antes de empezar](#antes-de-empezar)
- [Instalación](#instalación)
- [Inicio rápido](#inicio-rápido)
- [Estilo global](#estilo-global)
- [Laravel, Symfony y WordPress](#laravel-symfony-y-wordpress)
- [Montos](#montos)
- [Monto abierto](#monto-abierto)
- [Idempotencia](#idempotencia)
- [Reintentos y timeouts](#reintentos-y-timeouts)
- [Paginación](#paginación)
- [Errores](#errores)
- [Webhooks](#webhooks)
- [Merchants](#merchants)
- [Links de pago](#links-de-pago)
- [Cuentas dedicadas](#cuentas-dedicadas)
- [Conciliación](#conciliación)
- [Raya Connect](#raya-connect)
- [Identidad](#identidad)
- [Raya PSP](#raya-psp)
- [Facturador](#facturador)
- [Sandbox](#sandbox)
- [Tests de tu integración](#tests-de-tu-integración)
- [Configuración avanzada](#configuración-avanzada)
- [Seguridad](#seguridad)
- [Versionado y compatibilidad](#versionado-y-compatibilidad)
- [Desarrollo](#desarrollo)

## Antes de empezar

1. **Tu cuenta de Raya con la identidad verificada** (si no, `API_KEY_ACCOUNT_LOCKED`) y la API habilitada (si no, `API_NOT_ENABLED`: escribinos a soporte@raya.cash).
2. **Tu clave secreta** (`raya_sk_live_…`), de [Developers › API Keys](https://raya.cash/dashboard/developers/api-keys). La vas a ver completa una sola vez: guardala en una variable de entorno de tu servidor. Si tu cuenta tiene [sandbox](#sandbox), cada sandbox tiene además su clave secreta de prueba (`raya_sk_test_…`), para probar sin plata real.
3. **Para cobrar:** tu negocio configurado en [Configuración › Negocio](https://raya.cash/dashboard/settings/business), con su nombre comercial aprobado. Sin eso, crear un pago o un [link de pago](#links-de-pago) da `MERCHANT_NOT_CONFIGURED` o, si solo falta el nombre comercial, `BUSINESS_NAME_REQUIRED`.
4. **Para los webhooks:** un destino en [Developers › Webhooks](https://raya.cash/dashboard/developers/webhooks) y su secreto (`whsec_…`).
5. **Para cobrar a nombre de otras cuentas:** una aplicación en [Developers › Integraciones › Apps](https://raya.cash/dashboard/developers/apps), con su `client_id`, su `client_secret` (`raya_cs_live_…`, que ves una sola vez) y tus URLs de redirección. Ver [Raya Connect](#raya-connect).
6. **Para enviar payouts a tus vendedores:** los payouts activados en tu cuenta (los pedís desde [Transferencias](https://raya.cash/dashboard/connect/payouts), en Negocios › Connect del dashboard: nos contás para qué los vas a usar y revisamos tu solicitud; hasta que la aprobemos, crear un payout da `PAYOUTS_NOT_ACTIVATED`) y el descriptor del comercio configurado en [Configuración › Negocio](https://raya.cash/dashboard/settings/business) (sin eso, da `PAYOUT_ORIGIN_UNAVAILABLE`). Ver [Payouts](#payouts).
7. **Para verificar la identidad de tus clientes:** Identidad activada en tu cuenta (la pedís desde [Identidad](https://raya.cash/dashboard/identity), en el dashboard: nos contás para qué la vas a usar y revisamos tu solicitud; hasta que la aprobemos, crear una verificación da `IDENTITY_NOT_ACTIVATED`) y, para el resultado, un destino de webhooks con los eventos de «Identidad». Identidad todavía no está disponible en el [sandbox](#sandbox): con una clave de prueba (`raya_sk_test_…`) responde 403 `SANDBOX_NOT_SUPPORTED`. Ver [Identidad](#identidad).
8. **Para darles a tus clientes una cuenta con un CVU a su nombre:** una cuenta de empresa con Raya PSP activado (lo pedís desde [Raya PSP](https://raya.cash/dashboard/psp/customers), en el dashboard; hasta que lo aprobemos, crear un cliente da `PSP_NOT_ACTIVATED`) y, para enterarte de lo que reciben, un destino de webhooks con los eventos de «Raya PSP». Ver [Raya PSP](#raya-psp).
9. **Para emitir facturas electrónicas:** el Facturador configurado en [Negocios › Facturador](https://raya.cash/dashboard/invoicing), en el dashboard: tu punto de venta de ARCA, tu certificado y su clave privada, tu condición frente al IVA y el concepto (hasta que esté listo, crear una factura da `FACTURADOR_NOT_READY`) y, para el resultado, un destino de webhooks con los eventos de «Facturador». Solo en tu cuenta real: con una clave de prueba responde 403 `SANDBOX_NOT_SUPPORTED`. Ver [Facturador](#facturador).
10. **Para cobrar en nombre de las empresas que son tus clientes:** los merchants habilitados en tu cuenta: si todavía no los tiene, cada llamada da `API_NOT_ENABLED` (escribinos a soporte@raya.cash). También funcionan en el [sandbox](#sandbox). Ver [Merchants](#merchants).
11. **Para enviar transferencias desde tu saldo:** las transferencias por API habilitadas en tu cuenta (vienen deshabilitadas: escribinos a soporte@raya.cash para habilitarlas; hasta entonces, `transfers->create` da `TRANSFERS_NOT_ENABLED`). Consultar y listar tus transferencias funciona igual.
12. **Para darle a cada cliente que te paga su propio CVU:** tu negocio configurado en [Configuración › Negocio](https://raya.cash/dashboard/settings/business), con su nombre comercial aprobado, y, para enterarte de lo que llega, un destino de webhooks con los eventos de «Cuentas dedicadas». Todavía no están disponibles en el [sandbox](#sandbox): con una clave de prueba (`raya_sk_test_…`) responden 403 `SANDBOX_NOT_SUPPORTED`. Ver [Cuentas dedicadas](#cuentas-dedicadas).

## Instalación

```bash
composer require rayacash/rayacash-php
```

No tiene dependencias: usa las extensiones `curl` y `json` de PHP. `json` viene siempre y `curl`, en casi todas las instalaciones (en Debian y Ubuntu es el paquete `php-curl`).

## Inicio rápido

```php
use RayaCash\Payment;
use RayaCash\RayaClient;

require __DIR__ . '/vendor/autoload.php'; // el de Composer (Laravel y Symfony ya lo cargan)

$client = new RayaClient(); // lee RAYA_SECRET_KEY ($_ENV, $_SERVER o getenv())

// Tu saldo disponible, en pesos.
$balance = $client->balance->retrieve();
echo $balance->available, "\n";

// Cobrar: un pago con un CVU y un alias exclusivos.
$payment = $client->payments->create(
    [
        'amount' => 15000,
        'description' => 'Pedido #1042',
        'external_reference' => 'pedido-1042',
        'return_url' => 'https://tienda.example.com/pedidos/1042',
        'metadata' => ['cliente_id' => '8812'],
    ],
    ['idempotency_key' => $order->payment_idempotency_key], // un UUID v4 guardado con el pedido
);
// Mostrá $payment->bank_transfer->cvu y $payment->bank_transfer->alias, o mandá a quien paga a:
echo $payment->checkout_url, "\n";

// Consultar un pago (por ejemplo, cuando quien paga vuelve a return_url).
$payment = $client->payments->retrieve($payment->id);
if ($payment->status === Payment::STATUS_SUCCEEDED) {
    // entregá el pedido
}

// Reembolsar un pago (total, hasta 30 días después de pagado).
$payment = $client->payments->refund($payment->id, ['idempotency_key' => $refund->idempotency_key]);

// Enviar una transferencia a un CBU, CVU o alias. La idempotency_key es obligatoria.
$transfer = $client->transfers->create(
    ['amount' => '25000.50', 'destination' => '0000123380736153041182'],
    ['idempotency_key' => $payout->idempotency_key], // guardala ANTES de llamar
);
// 'pending' (otro banco) o 'completed' (Raya):
echo $transfer->status, ' ', $transfer->counterparty->name, "\n";

// Tus depósitos de un día, página por página.
$page = $client->transfers->list([
    'direction' => 'inbound',
    'created_gte' => '2026-10-23T00:00:00-03:00',
    'created_lt' => '2026-10-24T00:00:00-03:00',
    'limit' => 100,
]);
foreach ($page->autoPagingIter() as $deposit) {
    echo $deposit->id, ' ', $deposit->net_amount, "\n";
}
```

Cada método recibe los parámetros en un array, con los nombres de la API (`external_reference`, `created_gte`), y las opciones de la llamada, como la `idempotency_key`, en otro array: el último argumento. Un parámetro o una opción que no existe falla antes de mandar nada (con «¿quisiste decir…?» si escribiste `externalReference`).

Cada respuesta es un objeto del SDK (`Balance`, `Transfer`, `Payment`, `Event`, `ListObject`; en Raya Connect, `OAuthToken`, `User`, `ConnectOrder` y `ConnectPayout`, en Identidad, `IdentityVerification` e `IdentityVerificationFiles`, en Raya PSP, `PspCustomer`, `PspCustomerBalance`, `PspTransfer` y `PspBalance`, en el Facturador, `Invoice`, en los merchants, `Merchant`, en los links de pago, `Product` y `PaymentLink`, en las cuentas dedicadas, `DedicatedAccount` y `DedicatedAccountTransfer`, y en la conciliación, `Reconciliation`): `$payment->status` y `$payment['status']` dan lo mismo, `json_encode($payment)` da el JSON exacto de la API (con el `serialize_precision` de fábrica, `-1`) y `$payment->toArray()`, arrays comunes. Los valores vienen tal como los manda la API: montos `int` o `float` y fechas en string ISO 8601 (`'2026-10-24T14:00:00Z'`). Si la API suma un campo nuevo, lo ves igual (`$payment['campo_nuevo']`). Leer un campo que no existe tira `\OutOfBoundsException`; para uno que puede faltar, `$payment->campo ?? null` e `isset($payment->campo)` nunca fallan. Los estados y tipos tienen constantes (`Payment::STATUS_SUCCEEDED`, `Transfer::DIRECTION_INBOUND`, `Event::TYPE_PAYMENT_SUCCEEDED`…), y pueden sumarse valores: tu código tiene que ignorar los que no conoce.

Cada objeto trae `getLastResponse()`, con el `requestId` (`req_…`) que nos tenés que mandar si escribís a soporte:

```php
echo $payment->getLastResponse()?->requestId;
```

## Estilo global

También podés configurar una clave para todo el proceso y llamar a las clases:

```php
use RayaCash\Balance;
use RayaCash\Payment;
use RayaCash\RayaCash;
use RayaCash\Transfer;

RayaCash::setApiKey($secretKey); // si no la asignás, se lee de RAYA_SECRET_KEY en cada request

$balance = Balance::retrieve();
$payment = Payment::create(['amount' => 15000, 'description' => 'Pedido #1042']);
$payment = Payment::retrieve($payment->id);
$refunded = $payment->refund(); // o Payment::refundById($payment->id)
$transfer = Transfer::create(
    ['amount' => 25000, 'destination' => 'proveedor.ejemplo'],
    ['idempotency_key' => $payout->idempotency_key],
);
$page = Transfer::list(['direction' => 'inbound']);
```

También están `OAuth::token()`, `User::retrieve()`, `ConnectOrder::create()`, `ConnectOrder::retrieve()` y `ConnectOrder::refundById()` (ver [Raya Connect](#raya-connect)): con la clave global puesta en el `access_token` de la cuenta conectada. Los payouts (`ConnectPayout::create()`, `ConnectPayout::retrieve()` y `ConnectPayout::list()`) van con tu clave secreta, como las transferencias, y las verificaciones de identidad también: `IdentityVerification::create()`, `retrieve()`, `list()`, `cancelById()` y `files()`, y `$verification->cancel()` (ver [Identidad](#identidad)), y Raya PSP: `PspCustomer::create()`, `retrieve()`, `list()`, `retrieveBalance()`, `blockById()`, `unblockById()`, `closeById()` y `recreateById()`, `$pspCustomer->block()`, `unblock()`, `close()` y `recreate()`, `PspTransfer::create()`, `retrieve()` y `list()`, y `PspBalance::retrieve()` (ver [Raya PSP](#raya-psp)), y el Facturador: `Invoice::create()`, `retrieve()` y `list()` (ver [Facturador](#facturador)), y los merchants: `Merchant::create()`, `retrieve()`, `list()`, `updateById()`, `deactivateById()` y `reactivateById()`, y `$merchant->update()`, `deactivate()` y `reactivate()` (ver [Merchants](#merchants)), y los links de pago: `Product::create()`, `retrieve()`, `list()` y `updateById()`, `PaymentLink::create()`, `retrieve()`, `list()`, `updateById()`, `deleteById()` y `listPaymentsById()`, y `$product->update()`, `$paymentLink->update()`, `delete()` y `listPayments()` (ver [Links de pago](#links-de-pago)), y las cuentas dedicadas: `DedicatedAccount::create()`, `retrieve()` y `closeByCvu()`, y `$dedicatedAccount->close()` (ver [Cuentas dedicadas](#cuentas-dedicadas)), y la conciliación: `Reconciliation::create()` (ver [Conciliación](#conciliación)). En un [sandbox](#sandbox), con su clave secreta de prueba como clave global, también `Payment::simulateTransfer()`. Como la configuración global dura todo el proceso, para operar con varias cuentas conectadas usá un `RayaClient` por cuenta.

Los dos estilos usan el mismo núcleo y se comportan igual. La configuración global se lee en cada request, así que cambiarla entre llamadas surte efecto enseguida. Cada valor se valida al asignarlo, salvo la clave, que se valida en cada request: así un `.env` vacío no rompe el arranque de tu framework. Preferí `RayaClient` si tu proceso usa más de una clave o si querés configurar cada cliente por separado. `$payment->refund()` usa el cliente del que vino el pago: si lo trajiste con un `RayaClient`, usa ese cliente; si no, la configuración global. PHP no deja tener un `refund()` estático y otro de instancia, por eso el reembolso por id del estilo global es `Payment::refundById()`.

## Laravel, Symfony y WordPress

El SDK no depende de ningún framework. Lo que conviene saber en cada uno:

**Laravel.** Con `php artisan config:cache` (lo normal en producción), Laravel deja de leer el `.env`: fuera de `config/`, `env()` y el SDK solo ven las variables de entorno reales del servidor, así que la `RAYA_SECRET_KEY` de tu `.env` no llega. Por eso la clave va en `config/services.php` y el cliente se arma desde `config()`, uno solo para toda la app:

```php
// config/services.php
return [
    // …
    'raya' => [
        'secret' => env('RAYA_SECRET_KEY'),
        'webhook_secret' => env('RAYA_WEBHOOK_SECRET'),
    ],
];
```

```php
// app/Providers/AppServiceProvider.php
namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use RayaCash\RayaClient;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Uno solo, que reusa la conexión. Se arma recién la primera vez que alguien lo pide.
        $this->app->singleton(
            RayaClient::class,
            static fn(): RayaClient => new RayaClient(config('services.raya.secret')),
        );
    }
}
```

Después, pedilo donde lo uses: `public function store(Request $request, RayaClient $client)` en un controller, o `app(RayaClient::class)`. Laravel suma a su log el `context()` de cada excepción del SDK (el código, el request id y el status HTTP).

- **Colas:** nunca guardes el cliente en una propiedad de un job. Los jobs se serializan, y un `RayaClient` no se deja serializar: así la clave nunca termina en tu cola. Pedilo en `handle()`:

```php
// app/Jobs/SendPayout.php
namespace App\Jobs;

use App\Models\Payout;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RayaCash\RayaClient;

class SendPayout implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $payoutId) {}

    public function handle(RayaClient $client): void
    {
        $payout = Payout::findOrFail($this->payoutId);
        $client->transfers->create(
            ['amount' => $payout->amount, 'destination' => $payout->destination],
            ['idempotency_key' => $payout->idempotency_key], // la misma en cada reintento del job
        );
    }
}
```

- **Octane, RoadRunner y FrankenPHP (modo worker):** el mismo proceso atiende muchas requests. Compartir un `RayaClient` entre requests está bien (no guarda nada de cada request y reusa la conexión), pero lo estático también dura: no cambies `RayaCash::setApiKey()` por request ni por cuenta. Si operás con varias cuentas, armá un `RayaClient` por cuenta.

**Symfony.** Registrá el cliente como servicio (es compartido: uno solo) y pedilo por autowiring en tus controllers y en los handlers de Messenger. Como en Laravel, no lo pongas dentro de un mensaje: los mensajes se serializan.

```yaml
# config/services.yaml
services:
    RayaCash\RayaClient:
        arguments:
            $apiKey: '%env(RAYA_SECRET_KEY)%'
```

**WordPress.** Recibí los webhooks con la API REST de WordPress: `get_body()` da el body crudo. La URL del destino queda `https://tu-sitio.com/wp-json/raya/v1/webhook`.

```php
use RayaCash\Event;
use RayaCash\Exception\SignatureVerificationException;
use RayaCash\Payment;
use RayaCash\Webhook;

add_action('rest_api_init', static function (): void {
    register_rest_route('raya/v1', '/webhook', [
        'methods' => 'POST',
        'permission_callback' => '__return_true', // la firma reemplaza al login
        'callback' => static function (WP_REST_Request $request): WP_REST_Response {
            try {
                $event = Webhook::constructEvent(
                    $request->get_body(), // el body crudo, sin parsear
                    $request->get_header('Raya-Signature'),
                    RAYA_WEBHOOK_SECRET, // definila en wp-config.php
                );
            } catch (SignatureVerificationException) {
                return new WP_REST_Response('Firma inválida', 400);
            }
            $object = $event->data->object ?? null;
            if ($event->type === Event::TYPE_PAYMENT_SUCCEEDED && $object instanceof Payment) {
                // marcá como pagado el pedido $object->external_reference
            }
            return new WP_REST_Response(null, 200);
        },
    ]);
});
```

La clave secreta también puede ir en `wp-config.php` (fuera del repositorio): `new RayaClient(RAYA_SECRET_KEY)`. Si distribuís tu plugin, prefijá el SDK con [PHP-Scoper](https://github.com/humbug/php-scoper) o [Strauss](https://github.com/BrianHenryIE/strauss), así no choca con la versión que traiga otro plugin (dejá `Psr\Log` sin prefijo si le pasás un logger PSR-3 a `RayaCash::setLogger()`).

## Montos

- La API trabaja en **pesos** (no en centavos), con hasta 2 decimales. `currency` es siempre `'ARS'`.
- **Para mandar** un monto podés pasar un `int`, un `float`, un `string` decimal o un decimal exacto, como `BcMath\Number` (PHP 8.4) o el `BigDecimal` de brick/math: `15000`, `15000.5`, `'15000.50'` o `new BcMath\Number('15000.50')`. Viaja como número JSON (nunca como string).
- **El SDK nunca redondea.** Si mandás más de 2 decimales (por ejemplo, un `float` con ruido como `0.1 + 0.2`), la API responde `PARAMETER_INVALID` y no se hace nada. Si tus montos salen de tu base de datos, pasalos como string (los `DECIMAL` de MySQL y PostgreSQL ya llegan así); si salen de cuentas, redondeá vos antes, por ejemplo con `number_format($amount, 2, '.', '')`.
- **Los montos que recibís** (`amount`, `fee`, `net_amount`, `available`…) llegan como los manda la API: `int` si son redondos y `float` si tienen centavos (salvo el `amount` de un pago de [monto abierto](#monto-abierto), que es `null` hasta que llega la transferencia). Para sumar o comparar con exactitud, pasalos a centavos enteros:

```php
$cents = 0;
foreach ($page as $transfer) {
    $cents += (int) round($transfer->net_amount * 100);
}
echo number_format($cents / 100, 2, '.', ''); // exacto: "48169.59"
```

## Monto abierto

Si no sabés de antemano cuánto te van a pagar (una donación, una seña, una cuota que elige quien paga), creá el pago **sin `amount`**: quien paga transfiere el monto que quiera desde su banco o billetera, y ese es el monto del pago. Mandar `'amount' => null` es lo mismo. Los pagos sin `amount` existen desde la 1.6.0.

```php
use RayaCash\RayaClient;

$client = new RayaClient();

$payment = $client->payments->create(
    ['description' => 'Donación', 'external_reference' => 'donacion-731'],
    ['idempotency_key' => $order->payment_idempotency_key], // un UUID v4 guardado con el pedido
);
var_dump($payment->amount); // NULL: el monto lo decide quien paga
echo $payment->checkout_url, "\n"; // https://raya.cash/pago/…: el CVU y el alias, sin un monto
```

La primera transferencia que llega deja el pago `succeeded`, **sea del monto que sea**, y lo que llegó es el monto del pago. Por eso, antes de entregar, decidí con `amount_received` y no solo con el `status`:

```php
use RayaCash\Event;
use RayaCash\Payment;

$object = $event->data->object ?? null;
if ($event->type === Event::TYPE_PAYMENT_SUCCEEDED && $object instanceof Payment) {
    // Lo que transfirieron: en un pago de monto abierto, $object->amount es lo mismo.
    registerDonation($object->external_reference, $object->amount_received);
}
```

- **`$payment->amount` es `null`** mientras no llega la transferencia (`pending` o `expired`); cuando llega, es lo recibido, igual a `amount_received`. Está documentado como `int|float|null`, así que PHPStan te pide contemplar el `null`: en un pago con monto, siempre es un número.
- **Cuenta solo la primera transferencia.** Un pago de monto abierto nunca falla por el monto (`failure_code` nunca es `amount_mismatch`), y si quien paga transfiere otra vez al mismo CVU, esa transferencia se la devolvemos sola.
- **Si esperás un mínimo** (por ejemplo, una seña), comparalo con `amount_received` antes de entregar: una transferencia de $ 1 también deja el pago `succeeded`.
- **Nunca mandes `'amount' => 0`** para pedir un monto abierto: da `InvalidRequestException` con `getErrorCode() === 'PARAMETER_INVALID'`. Sin `amount` y con `'amount' => null` es el mismo request, también para la idempotencia: reusar la `idempotency_key` de un pago con monto para uno sin monto (o al revés) da `IdempotencyException` con `getErrorCode() === 'IDEMPOTENCY_KEY_REUSED'`.
- **Los links de pago de monto abierto** (los que creás en el dashboard o con `'open_amount' => true`: ver [Links de pago](#links-de-pago)) también crean pagos así: aunque tu integración nunca cree uno sin `amount`, te pueden llegar `payment.*` con `amount` en `null`.
- En el [sandbox](#sandbox), `$client->testHelpers->payments->simulateTransfer()` necesita el `amount` de un pago de monto abierto: sin él da `InvalidRequestException` con `getErrorCode() === 'PARAMETER_MISSING'` (y `amount` en `getParam()`).
- Con el estilo global, `Payment::create([])` también crea un pago de monto abierto.

## Idempotencia

Con una `Idempotency-Key` podés reintentar un POST sin miedo a que se haga dos veces: si ya lo procesamos, te devolvemos el mismo resultado.

- **`transfers->create`, `connect->payouts->create`, `psp->transfers->create` e `invoices->create` exigen la `idempotency_key`.** Generá un UUID v4 (`RayaCash\Util\Uuid::v4()`) para cada transferencia, payout o factura, **guardalo con la operación en tu base antes de llamar** y reusalo en cada reintento. Así, si tu proceso se corta después de mandar la request, el reintento no envía la plata dos veces ni emite dos facturas por una venta.
- En `payments->create` y `payments->refund` es opcional pero recomendada, como en `identity->verifications->create` y `cancel`, en los productos y los [links de pago](#links-de-pago) (`products->create` y `update`, `paymentLinks->create` y `update`) y en las escrituras de los merchants (`payments->merchants->create`, `update`, `deactivate` y `reactivate`). Si no la pasás, el SDK genera una que protege solo los reintentos de esa llamada.
- En las [cuentas dedicadas](#cuentas-dedicadas) (`dedicatedAccounts->create` y `close`) también es opcional pero recomendada: crear una puede tardar hasta 45 s, así que generá la clave, guardala con tu cliente antes de llamar y reusala si reintentás. Usar la misma clave para crear y para cerrar da `IDEMPOTENCY_KEY_REUSED`.
- `oauth->token`, el test helper del [sandbox](#sandbox) (`testHelpers->payments->simulateTransfer()`) y la [conciliación](#conciliación) (`reconciliations->create`) son los únicos POST sin `Idempotency-Key`, y sus opciones no aceptan `idempotency_key`: el `code` se canjea una sola vez, un pago se simula una sola vez y una conciliación es solo una consulta.
- `paymentLinks->delete` ([Links de pago](#links-de-pago)) tampoco la lleva: es un DELETE, y eliminar dos veces es lo mismo que una.
- El SDK reintenta siempre con la misma clave. La que usó queda en `$obj->getLastResponse()->idempotencyKey` y en `$e->getIdempotencyKey()`, para que puedas reintentar más tarde.
- Guardamos cada clave 24 horas, para toda tu cuenta. Usar la misma clave con otros parámetros da `IdempotencyException` con `getErrorCode() === 'IDEMPOTENCY_KEY_REUSED'`.
- Si una transferencia o un payout terminó `failed`, o una factura `rejected` o `failed`, para intentarlo de nuevo usá una clave **nueva**: con la misma te devolvemos la respuesta original.

```php
use RayaCash\Exception\ApiConnectionException;
use RayaCash\Util\Uuid;

$key = Uuid::v4();
$payout->saveIdempotencyKey($key); // primero guardala

try {
    $transfer = $client->transfers->create(
        ['amount' => 25000, 'destination' => 'proveedor.ejemplo'],
        ['idempotency_key' => $key],
    );
} catch (ApiConnectionException $e) {
    // no sabemos si salió: reintentá más tarde con la MISMA key (nunca se hace dos veces)
}
```

## Reintentos y timeouts

El SDK reintenta solo lo que es seguro reintentar: los GET y los DELETE, que podés repetir sin riesgo, y los POST, siempre con la misma `Idempotency-Key`:

| Respuesta | ¿Reintenta? | Espera |
|---|---|---|
| Sin respuesta (corte de conexión, timeout) | Sí | Exponencial con jitter (0,5 s, 1 s, 2 s… hasta 8 s) |
| `409 IDEMPOTENCY_KEY_IN_USE` | Sí | Lo que pide `Retry-After` |
| `429 RATE_LIMITED` | Sí | `Retry-After` |
| `408` y los `5xx` (`500`, `502`, `503`, `504`…) | Sí | `Retry-After` o exponencial |
| `503 API_UNAVAILABLE` (mantenimiento) | No | — |
| Cualquier otro `4xx` | No: no se hizo nada | — |

- Por defecto, **2 reintentos** (3 intentos en total). Cambialo con `new RayaClient(config: ['max_network_retries' => …])` o por llamada con `['max_network_retries' => 0]` en las opciones.
- Si el servidor pide esperar más de 60 s (`Retry-After`), el SDK no se queda esperando: tira la excepción con `$e->getRetryAfter()` (en segundos) para que lo reprogrames.
- **Timeout:** 65 s por intento (10 s para conectar). Crear un pago puede tardar hasta 40 s si damos de alta un CVU nuevo y el servidor corta a los 60 s, así que no lo bajes de 60. Cambialo con `new RayaClient(config: ['timeout' => …])` o por llamada con `['timeout' => 90]`.
- **Tu servidor web también corta.** nginx corta a los 60 s (`fastcgi_read_timeout`), igual que el idle timeout de un ALB de AWS; también pueden cortar el `request_terminate_timeout` de PHP-FPM y Cloudflare (a los 100 s). Con 65 s por intento más los reintentos, una request web puede morir antes que el SDK: subí esos límites a 70 s o más o, mejor, creá pagos y transferencias desde una cola (un job de Laravel, Symfony Messenger) con la `idempotency_key` guardada. `ignore_user_abort(true)` deja terminar el script aunque quien navega cierre la pestaña. En Windows, `max_execution_time` también cuenta la espera de la red.

```php
use RayaCash\RayaClient;

$client = new RayaClient(config: ['max_network_retries' => 4, 'timeout' => 90]);
$balance = $client->balance->retrieve(['timeout' => 10, 'max_network_retries' => 0]);
```

## Paginación

`transfers->list()` devuelve una página (`ListObject`), de la más nueva a la más vieja. `foreach ($page as …)` recorre esa página; `autoPagingIter()` recorre todas, pidiendo las siguientes con los mismos filtros y opciones:

```php
$argentina = new DateTimeZone('America/Argentina/Buenos_Aires');
$page = $client->transfers->list([
    'direction' => 'inbound', // o 'outbound'
    'status' => 'completed', // pending, completed, failed o reversed
    // Un DateTimeInterface o un string ISO 8601 con zona. Semiabierto: los meses no se pisan.
    'created_gte' => new DateTimeImmutable('2026-10-01', $argentina),
    'created_lt' => new DateTimeImmutable('2026-11-01', $argentina),
    'limit' => 100, // de 1 a 100 (por defecto, 20)
]);
foreach ($page->autoPagingIter() as $transfer) {
    echo $transfer->id, ' ', $transfer->amount, "\n";
}

// A mano: $page->data, $page->has_more, $page->next_cursor y $page->nextPage().
```

`autoPagingIter()` es un generador: pide cada página recién cuando la necesita (cortar el `foreach` no pide más) y sus claves siguen 0, 1, 2… entre páginas, así `iterator_to_array()` no pisa nada.

Los cobros de tus pagos no aparecen en Transferencias: se siguen en cada `Payment` y con los webhooks `payment.*` (y los de un [link de pago](#links-de-pago), también con `paymentLinks->listPayments()`).

## Errores

Todas las excepciones del SDK extienden `RayaCash\Exception\RayaException` (que extiende `\Exception`). **Decidí con `$e->getErrorCode()`** (estable), nunca con `$e->getMessage()` (texto en castellano para personas, puede cambiar). Si llega un código que el SDK no conoce, la clase sale del código HTTP.

| Clase | HTTP | Códigos | Qué hacer |
|---|---|---|---|
| `InvalidRequestException` | 400, 405, 413 y los demás `4xx` | `PARAMETER_MISSING`, `PARAMETER_INVALID`, `PARAMETER_UNKNOWN`, `INVALID_JSON`, `OAUTH_GRANT_INVALID`, `OAUTH_GRANT_TYPE_UNSUPPORTED`… | Corregí la request: `$e->getParam()` dice qué parámetro falló. Con `OAUTH_GRANT_INVALID`, el code ya se usó o venció: la cuenta tiene que volver a autorizar. |
| `NotFoundException` (subclase de la anterior) | 404 | `PAYMENT_NOT_FOUND`, `TRANSFER_NOT_FOUND`, `USER_NOT_FOUND`, `ORDER_NOT_FOUND`, `PAYOUT_NOT_FOUND`, `VERIFICATION_NOT_FOUND`, `CUSTOMER_NOT_FOUND`, `INVOICE_NOT_FOUND`, `MERCHANT_NOT_FOUND`, `DEDICATED_ACCOUNT_NOT_FOUND`, `PRODUCT_NOT_FOUND`, `PAYMENT_LINK_NOT_FOUND`, `NOT_FOUND` | No existe o no es de tu cuenta (o de la cuenta conectada). En un pago con `merchant`, `MERCHANT_NOT_FOUND` trae `merchant` en `$e->getParam()`. `DEDICATED_ACCOUNT_NOT_FOUND`: ese CVU no es de una de tus [cuentas dedicadas](#cuentas-dedicadas). Al crear un [link de pago](#links-de-pago), `PRODUCT_NOT_FOUND` trae en `$e->getParam()` el ítem del producto que no encontramos (`items[0].product`). |
| `AuthenticationException` | 401 | `API_KEY_MISSING`, `API_KEY_INVALID`, `API_KEY_EXPIRED`, `ACCESS_TOKEN_MISSING`, `ACCESS_TOKEN_INVALID`, `ACCESS_TOKEN_REVOKED`, `OAUTH_CLIENT_INVALID`… | Revisá la clave secreta (o el access_token: con `ACCESS_TOKEN_REVOKED`, la cuenta desconectó tu app). |
| `PermissionDeniedException` | 403 | `API_KEY_ACCOUNT_LOCKED`, `API_NOT_ENABLED`, `MERCHANT_NOT_CONFIGURED`, `TRANSFERS_BLOCKED`, `CONNECTED_ACCOUNT_LOCKED`, `CONNECTED_ACCOUNT_NOT_CONFIGURED`, `APP_DISABLED`, `PAYOUT_ORIGIN_UNAVAILABLE`, `SANDBOX_NOT_SUPPORTED`, `SANDBOX_ONLY`, `IDENTITY_NOT_ACTIVATED`, `PSP_NOT_ACTIVATED`, `FACTURADOR_NOT_READY`, `API_KEY_IP_NOT_ALLOWED`, `API_KEY_DESTINATION_NOT_ALLOWED`, `ACCOUNT_DESTINATION_NOT_ALLOWED`, `PAYOUTS_NOT_ACTIVATED`, `TRANSFERS_NOT_ENABLED`, `BUSINESS_NAME_REQUIRED`, `CONNECTED_ACCOUNT_NAME_REQUIRED` | La cuenta (o la cuenta conectada, o tu app) no puede hacer esto todavía. `SANDBOX_NOT_SUPPORTED`: ese endpoint todavía no está disponible en el sandbox (usaste una credencial de prueba), como los de Identidad. `SANDBOX_ONLY`: `testHelpers` solo funciona en un [sandbox](#sandbox), con su clave secreta de prueba. `IDENTITY_NOT_ACTIVATED`: activá Identidad desde el dashboard antes de crear verificaciones. `PSP_NOT_ACTIVATED`: tu cuenta todavía no tiene [Raya PSP](#raya-psp) activado. Si no los aprobamos, escribinos a soporte@raya.cash. `API_NOT_ENABLED` en los [merchants](#merchants) (también en un pago con `merchant`): tu cuenta todavía no los tiene habilitados (escribinos a soporte@raya.cash). `FACTURADOR_NOT_READY`: tu [Facturador](#facturador) todavía no puede emitir (el motivo, en `$e->getData()['reason']`): revisalo en Negocios › Facturador. `API_KEY_IP_NOT_ALLOWED`: tu clave es [restringida](#seguridad) por IP y la request salió de una IP que no está permitida (la que vimos, en `$e->getData()['ip']`; `$e->getData()` es `null` si no pudimos determinarla): sumala rotando la clave en Developers › API Keys. `API_KEY_DESTINATION_NOT_ALLOWED`: tu clave solo puede transferir a cuentas del mismo titular (no se descontó nada). `ACCOUNT_DESTINATION_NOT_ALLOWED`: tu cuenta solo puede transferir a cuentas del mismo titular, con cualquier clave (rotarla no lo cambia; no se descontó nada). Si necesitás cambiarlo, escribinos a soporte@raya.cash. `PAYOUTS_NOT_ACTIVATED`: activá los payouts desde Negocios › Connect › Transferencias antes de crearlos (no se descontó nada); si no aprobamos tu solicitud, escribinos a soporte@raya.cash. `TRANSFERS_NOT_ENABLED`: escribinos a soporte@raya.cash para habilitar las transferencias por API en tu cuenta, que vienen deshabilitadas (no se descontó nada). `BUSINESS_NAME_REQUIRED`: tu negocio todavía no tiene un nombre comercial aprobado, que es lo que ve quien te paga: pedilo en Configuración › Negocio y, cuando lo aprobemos, reintentá con la misma `idempotency_key` (no se creó nada). `CONNECTED_ACCOUNT_NAME_REQUIRED`: lo mismo, pero de la cuenta conectada a la que le querés cobrar: lo pide ella, desde su cuenta de Raya. |
| `IdempotencyException` (subclase de la siguiente: atrapala antes) | 409 | `IDEMPOTENCY_KEY_REUSED`, `IDEMPOTENCY_KEY_IN_USE` | Una clave por operación; si está en uso, reintentá más tarde con la misma. |
| `ConflictException` | 409 | `PAYMENT_NOT_REFUNDABLE`, `PAYMENT_NOT_PENDING`, `VERIFICATION_NOT_CANCELABLE`, `CUSTOMER_ALREADY_EXISTS`, `CUSTOMER_STATUS_CONFLICT`, `MERCHANT_STATUS_CONFLICT`, `PRODUCT_ARCHIVED` | Mirá `$e->getData()['status']` (el estado del pago, de la verificación, del cliente o del merchant) y, en un reembolso, `$e->getData()['reason'] ?? null`. `PAYMENT_NOT_PENDING`: en un sandbox, ese pago ya no se puede simular. `CUSTOMER_ALREADY_EXISTS`: ya tenés ese cliente de Raya PSP, con ese CUIL o CUIT o con esa verificación de Identidad (su `id`, en `$e->getData()['customer']`). `CUSTOMER_STATUS_CONFLICT`: el estado del cliente no permite la operación (quién lo bloqueó, en `$e->getData()['blocked_by']`). `MERCHANT_STATUS_CONFLICT`: el estado del [merchant](#merchants) no permite la operación (quién lo desactivó, en `$e->getData()['deactivated_by']`). `PRODUCT_ARCHIVED`: pusiste un producto archivado en un [link de pago](#links-de-pago) nuevo (en qué ítem, en `$e->getData()['field']`): volvé a activarlo o usá otro. |
| `UnprocessableEntityException` | 422 | `INSUFFICIENT_BALANCE`, `LIMIT_EXCEEDED`, `DESTINATION_NOT_FOUND`, `DESTINATION_INACTIVE`, `DESTINATION_NOT_SUPPORTED`, `REFUND_FAILED`, `CUSTOMER_INSUFFICIENT_BALANCE`, `CUSTOMER_DATA_MISMATCH`, `TAX_ID_NOT_REGISTERED`, `DESCRIPTOR_REJECTED`, `ALIAS_UNAVAILABLE` | No se arregla reintentando: mostráselo a la persona. `LIMIT_EXCEEDED`: en una transferencia, supera tu límite mensual (en Raya PSP, el del cliente); en los productos y los [links de pago](#links-de-pago), llegaste a un máximo (cuál, en `$e->getData()['limit']`: `payment_links`, `products` o `product_images`; cuánto es, en `$e->getData()['max']`). En Raya PSP, `CUSTOMER_DATA_MISMATCH` es la razón social de una persona jurídica que no coincide con la del Registro Nacional de Sociedades (`name`, en `$e->getData()['field']`). `DESCRIPTOR_REJECTED`: no aceptamos el descriptor de un [merchant](#merchants) (`descriptor`, en `$e->getData()['field']`): no se creó ni se cambió nada; probá con otro. `ALIAS_UNAVAILABLE`: el alias que pediste para una [cuenta dedicada](#cuentas-dedicadas) no está disponible (`alias`, en `$e->getData()['field']`): no se creó nada; probá con otro. |
| `RateLimitException` | 429 | `RATE_LIMITED` | Esperá `$e->getRetryAfter()` segundos. En Identidad, si llegaste a un tope de tu cuenta, `$e->getData()['limit']` es `open` o `daily`; en el alta de merchants y de [cuentas dedicadas](#cuentas-dedicadas), `daily`. |
| `ApiException` | 5xx y 408 | `INTERNAL_ERROR`, `BANK_UNAVAILABLE`, `CVU_UNAVAILABLE`, `API_UNAVAILABLE`, `TEMPORARILY_UNAVAILABLE` | Reintentá más tarde, en los POST con la misma `idempotency_key`. Al crear un [merchant](#merchants) o cambiar su descriptor, o al crear una [cuenta dedicada](#cuentas-dedicadas), `BANK_UNAVAILABLE` llega con `Retry-After: 120` y el SDK no lo reintenta: no se hizo nada, y reintentar es un intento nuevo. |
| `ApiConnectionException` | — | `NETWORK_ERROR`, `TIMEOUT` | No llegó respuesta: reintentá con la misma `idempotency_key`. |

Cada excepción trae `getErrorCode()`, `getMessage()`, `getData()`, `getHttpStatus()`, `getRequestId()`, `getIdempotencyKey()`, `getRetryAfter()`, `getHttpHeaders()` y el body crudo (`getHttpBody()`, `getJsonBody()`); `getCode()` es el status HTTP (0 si no hubo respuesta). Los errores de programación (un parámetro con el tipo equivocado, una opción que no existe, argumentos de más) son `\TypeError`, `\ValueError` o `\ArgumentCountError` y saltan antes de mandar nada: como no extienden `\Exception`, un `catch (\Exception $e)` alrededor de un pago no los esconde.

```php
use RayaCash\Exception\ApiException;
use RayaCash\Exception\RayaException;
use RayaCash\Exception\UnprocessableEntityException;

try {
    $transfer = $client->transfers->create(
        ['amount' => 25000, 'destination' => 'proveedor.ejemplo'],
        ['idempotency_key' => $key],
    );
} catch (UnprocessableEntityException $e) {
    if ($e->getErrorCode() === 'INSUFFICIENT_BALANCE') {
        echo 'No te alcanza el saldo.';
    } else {
        echo $e->getMessage();
    }
} catch (ApiException $e) {
    if ($e->getErrorCode() === 'BANK_UNAVAILABLE') {
        // no se descontó nada: reintentá más tarde con la misma key
    }
} catch (RayaException $e) {
    echo "Falló ({$e->getErrorCode()}). Request: {$e->getRequestId()}";
}
```

Un reembolso que la red todavía no confirmó sale como `ApiException` con `getErrorCode() === 'BANK_UNAVAILABLE'`: el pago sigue `succeeded` y la devolución nunca se manda dos veces. Esperá el webhook `payment.refunded` o reintentá más tarde con la misma clave.

## Webhooks

Te avisamos en tu servidor apenas pasa algo: `payment.succeeded` cuando llega la transferencia de un pago, `transfer.received` cuando te depositan, etc. **Antes de procesar un evento, verificá la firma**:

```php
use RayaCash\Event;
use RayaCash\Exception\SignatureVerificationException;
use RayaCash\Payment;
use RayaCash\Transfer;
use RayaCash\Webhook;

try {
    $event = Webhook::constructEvent(
        file_get_contents('php://input'), // el body crudo, sin parsear
        $_SERVER['HTTP_RAYA_SIGNATURE'] ?? null, // el header Raya-Signature
        getenv('RAYA_WEBHOOK_SECRET') ?: null, // whsec_…
    );
} catch (SignatureVerificationException) {
    http_response_code(400);
    exit('Firma inválida');
}

if (alreadyProcessed($event->id)) { // el mismo evento puede llegar más de una vez
    exit;
}

$object = $event->data->object ?? null; // el Payment o el Transfer, tal como estaba
if ($event->type === Event::TYPE_PAYMENT_SUCCEEDED && $object instanceof Payment) {
    fulfillOrder($object->external_reference);
} elseif ($event->type === Event::TYPE_TRANSFER_RECEIVED && $object instanceof Transfer) {
    recordDeposit($object);
}
http_response_code(200);
```

- **Usá el body crudo, tal como llegó.** Si tu framework ya parseó el JSON, volver a serializarlo cambia el body y la firma no coincide. En PHP plano, `file_get_contents('php://input')`; en Laravel y Symfony, `$request->getContent()`; con PSR-7 (Slim, Mezzio…), `$request->getBody()` tal cual, con el header de `$request->getHeaderLine('Raya-Signature')`; en WordPress, `$request->get_body()`. Hay ejemplos completos en [`examples/`](examples).
- **En Laravel, la ruta va sin CSRF** (la llama Raya, no un navegador: la firma reemplaza al token). En Laravel 11 o más nuevo, con `$middleware->validateCsrfTokens(except: ['webhooks/raya'])` en `bootstrap/app.php`; en Laravel 10, en el `$except` de `VerifyCsrfToken`.
- Respondé `2xx` en menos de 15 segundos. Si tenés que hacer algo lento, guardá el evento, respondé y procesalo después.
- El mismo evento puede llegar más de una vez y desordenado: guardá los `$event->id` que procesaste y, si necesitás el estado actual, consultá el objeto con la API.
- `$event->data->object` es el `Transfer`, el `Payment`, el `ConnectOrder`, la `IdentityVerification`, la `Invoice`, el `PspCustomer`, la `PspTransfer` o el `PspDocumentRequest` tal como estaba cuando ocurrió el evento: distinguilos con `instanceof`. Leelo con `?? null`: un tipo de evento nuevo puede no traer `data`.
- El `Payment` de un pago de [monto abierto](#monto-abierto) trae `amount` en `null` hasta que llega la transferencia (por ejemplo, en `payment.created`): en `payment.succeeded`, decidí con `amount_received`.
- El `Payment` de un [link de pago](#links-de-pago) dice en `metadata` qué se pagó: `payment_link` (el `id` del link), `item` (el del ítem; no viene en uno de monto abierto) y `quantity` (cuántas unidades: un `int`, no un string). Leelo con `$object->metadata['payment_link'] ?? null`: un pago que no es de un link no lo trae. Los links no tienen eventos propios.
- Si tu aplicación cobra a nombre de otras cuentas, recibís `connect.order.created`, `connect.order.succeeded`, `connect.order.failed` y `connect.order.refunded` (`Event::TYPE_CONNECT_ORDER_*`), con el `ConnectOrder`; la cuenta conectada recibe sus `payment.*`. Ver [Raya Connect](#raya-connect).
- Si verificás la identidad de tus clientes, recibís `identity.verification.verified`, `identity.verification.declined`, `identity.verification.expired` e `identity.verification.canceled` (`Event::TYPE_IDENTITY_VERIFICATION_*`), con la `IdentityVerification`, siempre con `person` en `null`. Ver [Identidad](#identidad).
- Si emitís facturas con el Facturador, recibís `invoice.issued`, `invoice.rejected` e `invoice.failed` (`Event::TYPE_INVOICE_*`), con la `Invoice`. Ver [Facturador](#facturador).
- Si tu empresa tiene Raya PSP, recibís los eventos de tus clientes (`Event::TYPE_PSP_*`): `psp.customer.activated`, `psp.customer.updated`, `psp.customer.failed`, `psp.customer.rejected`, `psp.customer.blocked`, `psp.customer.unblocked` y `psp.customer.closed`, con el `PspCustomer`; `psp.transfer.received`, `psp.transfer.sent` y `psp.transfer.failed`, con la `PspTransfer`, y `psp.document_request.created` y `psp.document_request.closed`, con el `PspDocumentRequest`. Ver [Raya PSP](#raya-psp).
- Si tenés [cuentas dedicadas](#cuentas-dedicadas), recibís sus eventos (`Event::TYPE_DEDICATED_ACCOUNT_*`, en el grupo «Cuentas dedicadas»): `dedicated_account.created` y `dedicated_account.closed`, con la `DedicatedAccount`, y `dedicated_account.transfer_received` y `dedicated_account.transfer_returned`, con la `DedicatedAccountTransfer` (una transferencia que aceptamos o que le devolvimos a quien la hizo). Son el registro de lo que aceptamos y de lo que devolvemos: deduplicá cada transferencia por el `id` de la `DedicatedAccountTransfer` (`dat_…`) y los demás eventos por `$event->id`. Ver [Cuentas dedicadas](#cuentas-dedicadas).
- «Enviar evento de prueba» (en Developers › Webhooks) manda un `webhook.test`: respondé `2xx` e ignoralo.
- `$event->livemode` es `true` en tu cuenta real y `false` en un [sandbox](#sandbox). Un evento creado antes de que la API sumara el campo no lo trae si se reenvía: leelo con `$event->livemode ?? true`.
- La firma tolera 5 minutos de diferencia con tu reloj (`$tolerance = 300`, en segundos; `null` o `0` la desactivan). Mientras rotás el secreto llegan dos firmas: alcanza con que coincida una.
- Con `$client->constructEvent(…)` el evento queda ligado a ese cliente: `$event->data->object->refund()` usa su clave.

## Merchants

Con los [merchants](https://raya.cash/api/payments/merchants) cobrás en nombre de las empresas (o las personas) que son tus clientes: das de alta cada una con su nombre, su descriptor y su CUIT o CUIL, y cada pago que creás con su `id` sale con un CVU a nombre de su descriptor, que es lo que ve quien paga en su banco o billetera y en la página de pago. El CUIT de ese CVU no es el del merchant ni el tuyo. La plata se acredita en tu cuenta, como en cualquier pago: tu saldo, tus liquidaciones y los reembolsos no cambian. Todo va con tu clave secreta, desde tu servidor, y también funciona en el [sandbox](#sandbox). Si tu cuenta todavía no tiene los merchants habilitados, cada llamada (y un pago con `merchant`) da `PermissionDeniedException` con `getErrorCode() === 'API_NOT_ENABLED'`: escribinos a soporte@raya.cash. El flujo:

1. **Das de alta el merchant** con `$client->payments->merchants->create()`: verificamos su descriptor, así que puede tardar hasta 45 s, y responde `201` con el merchant `active`.
2. **Cobrás en su nombre** con `$client->payments->create()` y su `id` en `merchant`: el CVU del pago sale a nombre de su descriptor, y el pago (también el de los webhooks `payment.*`) lo trae en `$payment->merchant`.
3. **Lo administrás:** `$client->payments->merchants->update()` (le cambiás el nombre o el descriptor), `deactivate()` (deja de aceptar pagos nuevos) y `reactivate()`, y recorrés tus merchants con `$client->payments->merchants->list()`.

```php
use RayaCash\Exception\UnprocessableEntityException;
use RayaCash\Merchant;
use RayaCash\RayaClient;

$client = new RayaClient(); // lee RAYA_SECRET_KEY

// 1. El alta: su nombre (es para vos), su descriptor (lo que ve quien paga) y su CUIT o CUIL.
try {
    $merchant = $client->payments->merchants->create(
        [
            'name' => 'Panadería Ejemplo',
            'descriptor' => 'Panadería Ejemplo', // queda PANADERIA EJEMPLO
            'tax_id' => '30715986423',
        ],
        ['idempotency_key' => $customer->merchant_idempotency_key], // un UUID v4 guardado antes
    );
} catch (UnprocessableEntityException $e) {
    if ($e->getErrorCode() === 'DESCRIPTOR_REJECTED') {
        echo "No aceptamos ese descriptor. Probá con otro.\n";
    }
    throw $e;
}
echo $merchant->id, ' ', $merchant->descriptor, "\n"; // mch_… PANADERIA EJEMPLO

// 2. Un pago en su nombre: el CVU sale a nombre de PANADERIA EJEMPLO.
$payment = $client->payments->create(
    ['amount' => 8500, 'description' => 'Pedido #2077', 'merchant' => $merchant->id],
    ['idempotency_key' => $order->payment_idempotency_key],
);
echo $payment->bank_transfer->cvu, ' ', $payment->merchant, "\n";
```

```php
// 3. Cambiale el descriptor (lo verificamos, como al crear)…
$merchant = $client->payments->merchants->update(
    $merchant->id,
    ['descriptor' => 'PANADERIA EJEMPLO CENTRO'],
);
// …desactivalo (un pago nuevo con él da MERCHANT_STATUS_CONFLICT) y reactivalo.
$merchant = $client->payments->merchants->deactivate($merchant->id);
$merchant = $client->payments->merchants->reactivate($merchant->id);

// 4. Tus merchants activos, del más nuevo al más viejo.
$page = $client->payments->merchants->list(['status' => Merchant::STATUS_ACTIVE, 'limit' => 100]);
foreach ($page->autoPagingIter() as $merchant) {
    echo $merchant->id, ' ', $merchant->descriptor, "\n";
}
```

| Método | Request | Devuelve |
|---|---|---|
| `$client->payments->merchants->create([…], ['idempotency_key' => …])` | `POST /v1/payments/merchants` | `Merchant`, `active` (HTTP 201) |
| `$client->payments->merchants->retrieve($merchantId)` | `GET /v1/payments/merchants/:id` | `Merchant` |
| `$client->payments->merchants->list([…])` | `GET /v1/payments/merchants` | `ListObject` de `Merchant` |
| `$client->payments->merchants->update($merchantId, […])` | `POST /v1/payments/merchants/:id` | `Merchant` |
| `$client->payments->merchants->deactivate($merchantId)` | `POST /v1/payments/merchants/:id/deactivate` | `Merchant`, `inactive` |
| `$client->payments->merchants->reactivate($merchantId)` | `POST /v1/payments/merchants/:id/reactivate` | `Merchant`, `active` |

- **`create` recibe**, en este orden, `name` (el nombre de la empresa o de la persona, de 2 a 120 caracteres en una línea: es para vos, quien paga no lo ve), `descriptor` (el nombre que ve quien paga, de 3 a 40 caracteres: letras, números, espacios y `. & -`, con al menos una letra, sin números de 6 cifras o más y sin nombres reservados, como el de un banco; lo guardamos en mayúsculas y sin tildes: las letras con tilde o diéresis y la ñ quedan sin la marca, así que `'Peñón'` queda `'PENON'`, y cualquier otro carácter fuera de la lista, como `,`, `’` o `°`, da error) y `tax_id` (su CUIT o CUIL: 11 dígitos sin guiones, siempre como string; no puede ser el de tu cuenta). La `idempotency_key` es opcional pero recomendada. Antes de crearlo verificamos el descriptor: puede tardar hasta 45 s (el timeout por defecto, 65 s, alcanza). Si no lo aceptamos, `UnprocessableEntityException` con `getErrorCode() === 'DESCRIPTOR_REJECTED'` (con `descriptor` en `$e->getData()['field']`): no se creó nada, probá con otro. Si no pudimos verificar el descriptor, `ApiException` con `getErrorCode() === 'BANK_UNAVAILABLE'` y `$e->getRetryAfter()` en 120: el SDK no lo reintenta solo y no se creó nada; reintentar más tarde, también con la misma `idempotency_key`, es un intento nuevo. Cada alta y cada descriptor nuevo que verificamos (también los que fallan) cuentan para un tope diario de tu cuenta: al llegar, `RateLimitException` con `$e->getData()['limit'] === 'daily'` y `$e->getRetryAfter()`. Como con cualquier 429, si `getRetryAfter()` es de 60 s o menos el SDK espera y reintenta solo, con la misma `idempotency_key`; si pasa de 60 s, la lanza enseguida. Antes de mandar nada fallan, con `\TypeError`, un parámetro que no es de la API y un `name`, un `descriptor` o un `tax_id` que no son strings (también si faltan); los largos, los caracteres y el CUIT o CUIL los valida la API (`PARAMETER_MISSING` o `PARAMETER_INVALID`, con el campo en `$e->getParam()`).
- **`update` recibe** `name` y `descriptor`, con las mismas reglas que al crear (uno que no mandás, o en `null`, no cambia; `tax_id` no se cambia: para otro CUIT o CUIL, creá otro merchant). Un descriptor nuevo lo verificamos, como al crear, salvo que ese merchant ya lo haya usado: si da `DESCRIPTOR_REJECTED` o `BANK_UNAVAILABLE`, no cambia nada (tampoco `name`). Los pagos nuevos salen con el descriptor nuevo; los que ya creaste conservan su CVU. Sin cambios, lo devuelve igual.
- **Los estados** (`Merchant::STATUS_*`): `active` (acepta pagos nuevos) e `inactive` (no los acepta, y `deactivated_by` dice quién lo desactivó: `account`, vos, o `raya`, nosotros). Pueden sumarse valores. `deactivate()` lo deja `inactive`: un pago nuevo con él da `ConflictException` con `getErrorCode() === 'MERCHANT_STATUS_CONFLICT'`, y los que ya creaste se pueden pagar hasta que vencen. `reactivate()` lo vuelve a `active`, salvo que lo hayamos desactivado nosotros o que su descriptor ya no se pueda usar (también `MERCHANT_STATUS_CONFLICT`: escribinos a soporte@raya.cash). Uno `inactive` no se puede actualizar (`MERCHANT_STATUS_CONFLICT`, con su `status` y su `deactivated_by` en `$e->getData()`). Las dos acciones van sin body, con una `idempotency_key` opcional, y repetir una que ya se hizo devuelve el merchant igual. Desde un merchant que ya tenés: `$merchant->update([…])`, `deactivate()` y `reactivate()`.
- **Un pago con `merchant`:** el `id` de uno de tus merchants, `active`, en `payments->create()`. Si en ese momento no hay un CVU a nombre de su descriptor, el pago sale con uno a nombre de tu nombre comercial, y lleva igual el `merchant`. Puede tardar hasta 40 s si damos de alta un CVU a su nombre: usá un timeout de al menos 60 s (el de por defecto es de 65 s) y una `idempotency_key`. Un merchant que no existe o no es tuyo da `NotFoundException` con `getErrorCode() === 'MERCHANT_NOT_FOUND'` y `merchant` en `$e->getParam()`; uno `inactive`, `MERCHANT_STATUS_CONFLICT`. `$payment->merchant` es su `id`, o `null` en un pago sin merchant; un pago de antes de que la API sumara el campo no lo trae: leelo con `$payment->merchant ?? null`.
- **La lista** acepta `status` (`active` o `inactive`; sin él, los dos), `limit` y `cursor` (el `next_cursor` de la página anterior), y se recorre con `autoPagingIter()`, como la de transferencias ([Paginación](#paginación)). No se filtra por CUIT o CUIL: sería un dato personal en la URL. Un merchant que no existe o no es tuyo (también un id que no es `mch_…`) da `MERCHANT_NOT_FOUND` (404, `NotFoundException`).
- **Los errores nuevos**, con la clase de su status (ver [Errores](#errores)): `MERCHANT_NOT_FOUND` (404), `MERCHANT_STATUS_CONFLICT` (409) y `DESCRIPTOR_REJECTED` (422).
- **Datos personales:** el `tax_id` puede ser el CUIL de una persona, y cada respuesta (con su `name` y su `tax_id`) queda 30 días en [Developers › Logs](https://raya.cash/dashboard/developers/logs). Guardá lo mínimo y no los escribas en tus logs (`print_r($merchant)` los muestra).
- **No es Raya Connect ni Raya PSP:** con [Raya Connect](#raya-connect) cobrás a nombre de otras cuentas de Raya, que conectan tu app y reciben la plata; con [Raya PSP](#raya-psp), tus clientes tienen su propio CVU y su saldo. Un merchant no tiene cuenta ni saldo en Raya: es el nombre con el que cobrás vos.
- **Estilo global:** con `RayaCash::setApiKey($secretKey)`, `Merchant::create([…])`, `retrieve($id)`, `list([…])`, `updateById($id, […])`, `deactivateById($id)` y `reactivateById($id)` (PHP no deja tener un `update()` estático y otro de instancia). Hay un ejemplo en [`examples/cobrar-a-nombre-de-un-merchant.php`](examples/cobrar-a-nombre-de-un-merchant.php).

`$client->payments->merchants` existe desde la 1.5.0. La referencia completa de los merchants está en https://raya.cash/api/payments/merchants.

## Links de pago

Con los [links de pago](https://raya.cash/api/payment-links) cobrás sin armar una página: creás un link con lo que vendés y compartís su `checkout_url`, una página nuestra, por WhatsApp, por email o en un botón de tu sitio. Quien la abre elige qué lleva, completa los datos que le pidas y paga por transferencia, a un CVU exclusivo. El mismo link sirve para muchas personas y no vence. Cada pago es un `Payment`, como los de `$client->payments`: te avisamos con los webhooks `payment.*` de siempre y lo reembolsás igual. Son los mismos links de [Negocios › Links de pago](https://raya.cash/dashboard/checkout), en el dashboard: los que creás con la API aparecen ahí, y los de ahí los podés listar, cambiar y eliminar con la API. Todo va con tu clave secreta, desde tu servidor. El flujo:

1. **Creás un producto** con `$client->products->create()`: lo que vendés, con su precio. Se hace una sola vez: después lo ponés en los links que quieras. Si es para un solo link, no hace falta: mandá un ítem suelto.
2. **Creás el link** con `$client->paymentLinks->create()` y **compartís su `checkout_url`**. Si tu sistema arma un link para cada pedido, mandá un ítem suelto con el total, `max_quantity` en 1 (una unidad) y `max_payments` en 1 (se agota con el primer pago).
3. **Te enterás de cada pago** con el webhook `payment.succeeded`: el `id` del link viene en su `metadata`, en `payment_link`.
4. **Lo administrás:** `$client->paymentLinks->delete()` lo elimina (su página deja de aceptar pagos), `update()` lo cambia o lo vuelve a activar, y `listPayments()` te da sus pagos.

```php
use RayaCash\RayaClient;

$client = new RayaClient(); // lee RAYA_SECRET_KEY

// 1. El producto: qué vendés y el precio de cada unidad, en pesos.
$product = $client->products->create(
    [
        'name' => 'Remera negra',
        'unit_price' => 15000,
        'description' => 'Algodón peinado, talle único.', // opcional
        'image_url' => 'https://tienda.example.com/remera-negra.jpg', // opcional: un JPG o un PNG
    ],
    ['idempotency_key' => $article->product_idempotency_key], // un UUID v4 guardado antes
);
echo $product->id, "\n"; // prod_…: guardalo con lo que vendés

// 2. El link, con ese producto: compartí su checkout_url.
$paymentLink = $client->paymentLinks->create(
    ['items' => [['product' => $product->id]]],
    ['idempotency_key' => $article->link_idempotency_key],
);
echo $paymentLink->checkout_url, "\n"; // https://checkout.raya.cash/…

// Un link por pedido: un ítem suelto con el total, que se agota con el primer pago.
$orderLink = $client->paymentLinks->create(
    [
        'items' => [
            [
                'name' => 'Pedido 1042',
                'unit_price' => 48500.5,
                'description' => '3 remeras y envío', // opcional
            ],
        ],
        'max_quantity' => 1,
        'max_payments' => 1,
        'collect' => ['email' => true, 'phone' => true, 'address' => true], // qué datos le pedís
        'after_payment' => [
            'type' => 'redirect', // cuando paga, un botón para volver a tu sitio
            'url' => 'https://tienda.example.com/pedidos/1042',
        ],
    ],
    ['idempotency_key' => $order->link_idempotency_key], // un UUID v4 guardado con el pedido
);
$order->savePaymentLink($orderLink->id); // así sabés qué pedido te pagaron
echo $orderLink->checkout_url, "\n";
```

```php
use RayaCash\Event;
use RayaCash\Payment;

// 3. En tu endpoint de webhooks, después de verificar la firma (ver Webhooks).
$object = $event->data->object ?? null;
if ($event->type === Event::TYPE_PAYMENT_SUCCEEDED && $object instanceof Payment) {
    $paymentLinkId = $object->metadata['payment_link'] ?? null; // null: no es de un link
    if ($paymentLinkId !== null) {
        // Si el pedido ya tiene otro pago, no lo entregues: reembolsá este.
        fulfillPaymentLink($paymentLinkId, $object->id, $object->amount_received);
    }
}
```

```php
use RayaCash\Payment;
use RayaCash\PaymentLink;
use RayaCash\Product;

// 4. Eliminalo cuando ya no lo uses…
$paymentLink = $client->paymentLinks->delete($paymentLink->id);
echo $paymentLink->status, "\n"; // inactive
// …y volvé a activarlo cuando quieras, con la misma checkout_url.
$paymentLink = $client->paymentLinks->update(
    $paymentLink->id,
    ['status' => PaymentLink::STATUS_ACTIVE],
);
echo $paymentLink->status, ' ', $paymentLink->checkout_url, "\n";

// Sus pagos, del más nuevo al más viejo.
$page = $client->paymentLinks->listPayments(
    $paymentLink->id,
    ['status' => Payment::STATUS_SUCCEEDED, 'limit' => 100],
);
foreach ($page->autoPagingIter() as $payment) {
    echo $payment->id, ' ', $payment->amount, ' ', $payment->metadata['quantity'], "\n";
}

// Para cambiar un producto o un link, mandá solo lo que cambia: un '' borra el valor.
$product = $client->products->update($product->id, ['unit_price' => 16500, 'description' => '']);
$product = $client->products->update($product->id, ['status' => Product::STATUS_ARCHIVED]);
$paymentLink = $client->paymentLinks->update($paymentLink->id, ['max_payments' => 100]);
$paymentLink = $client->paymentLinks->update($paymentLink->id, ['max_payments' => '']); // sin tope
```

| Método | Request | Devuelve |
|---|---|---|
| `$client->products->create([…], ['idempotency_key' => …])` | `POST /v1/products` | `Product`, `active` (HTTP 201) |
| `$client->products->retrieve($productId)` | `GET /v1/products/:id` | `Product` |
| `$client->products->list([…])` | `GET /v1/products` | `ListObject` de `Product` |
| `$client->products->update($productId, […])` | `POST /v1/products/:id` | `Product` |
| `$client->paymentLinks->create([…], ['idempotency_key' => …])` | `POST /v1/payment_links` | `PaymentLink`, `active` (HTTP 201) |
| `$client->paymentLinks->retrieve($paymentLinkId)` | `GET /v1/payment_links/:id` | `PaymentLink` |
| `$client->paymentLinks->list([…])` | `GET /v1/payment_links` | `ListObject` de `PaymentLink` |
| `$client->paymentLinks->update($paymentLinkId, […])` | `POST /v1/payment_links/:id` | `PaymentLink` |
| `$client->paymentLinks->delete($paymentLinkId)` | `DELETE /v1/payment_links/:id` | `PaymentLink`, `inactive` |
| `$client->paymentLinks->listPayments($paymentLinkId, […])` | `GET /v1/payment_links/:id/payments` | `ListObject` de `Payment` |

- **`products->create` recibe** `name` (qué vendés: hasta 120 caracteres, en una línea), `unit_price` (el precio de cada unidad, en pesos: acepta lo mismo que `amount`, ver [Montos](#montos)) y, opcionales, `description` (hasta 500 caracteres) e `image_url` (la URL `https://` pública de un JPG o un PNG de hasta 5 MB, que la responda sin redirecciones). La imagen la copiamos a nuestro CDN después de responder: hasta que termina, `$product->image_url` es `null` (consultá el producto un rato después), y nunca es la URL que mandaste. Si no la pudimos usar no te avisamos: el producto queda sin imagen (o con la anterior).
- **`paymentLinks->create` recibe** `items`, de 1 a 20: cada uno es un producto tuyo (`['product' => $product->id]`) o un ítem suelto (`name`, `unit_price` y `description`), que queda solo en ese link, sin imagen. Con varios, quien paga elige uno, con su cantidad: para cobrar varias cosas juntas, mandá un ítem suelto con el total. Lo demás es opcional: `title` (cómo se llama el link en tu dashboard; sin él, el nombre del ítem. No pongas nada interno: puede verse en la vista previa al compartirlo), `max_quantity` (cuántas unidades se pueden llevar en un pago, de 1 a 10; por defecto, 10), `max_payments` (cuántas veces se puede pagar el link; sin él, no tiene tope), `promotion` (`['buy' => 3, 'pay' => 2]` es un 3x2), `recurring`, `open_amount`, `collect` y `after_payment`.
- **Con `collect` le pedís datos a quien paga,** cada uno en `true`: `email`, `phone`, `address`, `dni` y, junto con `dni`, `dni_each` (el de cada persona, si lleva varias unidades). Los ves en Negocios › Links de pago, en el dashboard: no llegan por la API ni por los webhooks.
- **`after_payment`** es lo que ve quien paga cuando se acredita el pago: un mensaje tuyo (`['type' => 'message', 'message' => '¡Gracias!']`) o un botón para volver a tu sitio (`['type' => 'redirect', 'url' => 'https://…']`). Que alguien vuelva a tu sitio no confirma que pagó: entregá con `payment.succeeded`.
- **Con `max_payments`,** `$paymentLink->sold_out` es `true` cuando el link llega a ese número, y nadie más puede empezar a pagarlo: cuentan los pagos acreditados, también los que reembolsaste, y los que están en curso (si uno no se paga a tiempo, libera su lugar); las cuotas de una suscripción, no. El link sigue `active`: si creás uno por pedido, eliminalo cuando el pedido se pague o se cancele.
- **Te pueden pagar dos veces el mismo link,** también con `max_payments` en 1: por ejemplo, si alguien transfiere, cancela en la página y vuelve a pagar. Entregá cada pedido una sola vez: si llega otro `payment.succeeded` del mismo link con otro `id` de pago, reembolsá ese pago. Y `sold_out` no quiere decir pagado (también está en `true` mientras alguien está pagando): esperá `payment.succeeded` o mirá `paid_count`.
- **La página del link es pública:** cualquiera que tenga la URL ve el nombre, la descripción y el precio, y los buscadores la pueden mostrar. No pongas datos personales de tu cliente.
- **Suscripciones:** con `'recurring' => true`, a quien paga le mandamos todos los meses un email para pagar la cuota (no es un débito automático), y cada cuota es otro `Payment` del mismo link. Las suscripciones se ven y se dan de baja en el dashboard: siguen aunque elimines el link.
- **Monto abierto:** con `'open_amount' => true`, un `title` (el concepto que ve quien paga) y sin `items`, quien paga elige el monto, como en una donación. Ver [Monto abierto](#monto-abierto).
- **`update` cambia solo lo que mandás.** Un `null` no viaja, así que no cambia nada. Un `''` sí, y borra el valor: la `description` o la `image_url` de un producto y el `max_payments` de un link, que queda sin tope. De `collect` cambian solo las claves que mandás, y `after_payment` se reemplaza entero. Los ítems, la promoción, `recurring` y `open_amount` de un link no se cambian: creá otro.
- **Un producto cambia en todos sus links,** también en los que ya compartiste: el nombre, el precio, la descripción y la imagen. Lo que ya te pagaron no cambia. Los productos no se eliminan: se archivan.
- **Los estados.** Un `Product` está `active` (`Product::STATUS_ACTIVE`: lo podés poner en links nuevos) o `archived` (`Product::STATUS_ARCHIVED`: ya no, pero los links que lo tienen siguen cobrando). Un `PaymentLink` está `active` (`PaymentLink::STATUS_ACTIVE`: se puede pagar, salvo que esté `sold_out` o que tu negocio se quede sin nombre comercial aprobado) o `inactive` (`PaymentLink::STATUS_INACTIVE`: lo eliminaste y su página no acepta pagos). Pueden sumarse valores.
- **Eliminar un link no borra nada:** sus pagos quedan, los que ya estaban empezados se acreditan igual y lo volvés a activar cuando quieras. Eliminar uno `inactive` lo devuelve como está.
- **Los pagos de un link** son los `Payment` de siempre: los consultás con `payments->retrieve()` y los reembolsás con `$payment->refund()`. Su `metadata` la armamos nosotros: `payment_link` (el `id` del link), `item` (el `id` del ítem que eligió quien pagó, `lit_…`; no viene en uno de monto abierto) y `quantity` (cuántas unidades: un `int`, no un string); su `external_reference` es `null`. Sin `status`, `listPayments` trae también los que esperan la transferencia (`pending`) y los que no se pagaron a tiempo o canceló quien iba a pagar (`expired`; si lo canceló y su transferencia llega igual antes de `expires_at`, pasa a `succeeded`). Los totales están en el link: `paid_count` y `paid_amount`, sin los reembolsados.
- **Para crear un link o volver a activarlo,** tu negocio necesita sus datos y su nombre comercial aprobado en [Configuración › Negocio](https://raya.cash/dashboard/settings/business). Si falta un dato, da `PermissionDeniedException` con `getErrorCode() === 'MERCHANT_NOT_CONFIGURED'` (cuál, en `$e->getData()['missing']`); si solo falta el nombre comercial, o todavía lo estamos revisando, con `getErrorCode() === 'BUSINESS_NAME_REQUIRED'`. No se creó ni cambió nada: cuando esté, reintentá con la misma `idempotency_key`. Los productos solo piden que tu cuenta tenga un negocio.
- **Los errores propios** (ver [Errores](#errores)): un `id` que no existe o no es tuyo da `NotFoundException` con `getErrorCode() === 'PRODUCT_NOT_FOUND'` o `getErrorCode() === 'PAYMENT_LINK_NOT_FOUND'`, y un producto archivado en un link nuevo, `ConflictException` con `getErrorCode() === 'PRODUCT_ARCHIVED'`. Al crear un link, los dos dicen en `$e->getData()['field']` en qué ítem está ese producto (`items[0].product`). Si llegaste a un máximo (también si volvés a activar un link o le cambiás la imagen a un producto), `UnprocessableEntityException` con `getErrorCode() === 'LIMIT_EXCEEDED'` y, en `$e->getData()['limit']`, cuál: `payment_links` (los links activos: eliminá los que ya no uses), `products` (los archivados también cuentan) o `product_images` (las imágenes de un día).
- **Antes de mandar nada fallan,** con `\TypeError`, un parámetro que no es de la API (también adentro de un ítem, de `promotion`, de `collect` y de `after_payment`), unos `items` que no son una lista, un `product` que no es un string (va el `id`, no el `Product` entero) y un `unit_price` de un tipo que no es un monto; y con `\ValueError`, un `unit_price` en texto que no es un número. Los largos, los rangos y qué va con qué los valida la API (`PARAMETER_MISSING` o `PARAMETER_INVALID`, con el campo en `$e->getParam()`, como `items[0].unit_price`).
- **La `idempotency_key`** es opcional pero recomendada al crear y al actualizar (ver [Idempotencia](#idempotencia)). `delete()` no la lleva: repetirlo deja todo igual, así que el SDK lo reintenta como un GET.
- **Todavía no está disponible en el [sandbox](#sandbox):** con una clave de prueba (`raya_sk_test_…`), cada llamada da `PermissionDeniedException` con `getErrorCode() === 'SANDBOX_NOT_SUPPORTED'`.
- **Estilo global:** con `RayaCash::setApiKey($secretKey)`, `Product::create([…])`, `retrieve($productId)`, `list([…])` y `updateById($productId, […])`, y `PaymentLink::create([…])`, `retrieve($paymentLinkId)`, `list([…])`, `updateById($paymentLinkId, […])`, `deleteById($paymentLinkId)` y `listPaymentsById($paymentLinkId, […])` (PHP no deja tener un `update()` estático y otro de instancia). Desde un objeto que ya tenés: `$product->update([…])`, `$paymentLink->update([…])`, `$paymentLink->delete()` y `$paymentLink->listPayments([…])`. Hay un ejemplo en [`examples/links-de-pago.php`](examples/links-de-pago.php).

`$client->products` y `$client->paymentLinks` existen desde la 1.8.0. La referencia completa de los links de pago está en https://raya.cash/api/payment-links.

## Cuentas dedicadas

Con las [cuentas dedicadas](https://raya.cash/api/dedicated-accounts), cada cliente que te paga tiene su propio CVU, fijo, solo para él: lo creás una vez y quien te paga le transfiere a ese CVU (o a su alias) desde su banco o billetera, cuantas veces haga falta. Toda transferencia que aceptamos se suma a tu saldo como un cobro, con el plazo de liquidación de tu cuenta, y te avisamos por webhook. Si la creás con `amount`, la cuenta acepta solo transferencias por exactamente ese monto: una por otro monto se la devolvemos a quien la hizo. Y con `'single_use' => true` es de un solo uso: la cerramos con la primera transferencia que aceptamos. Todo va con tu clave secreta, desde tu servidor. El flujo:

1. **Creás la cuenta** con `$client->dedicatedAccounts->create()`: responde `201` con la cuenta `active`, su `cvu` y su `alias`. Puede tardar hasta 45 s.
2. **Le das a tu cliente el CVU o el alias**, y te transfiere cuando le toca. Cada transferencia que aceptamos te llega con el webhook `dedicated_account.transfer_received`, y cada una que le devolvemos a quien la hizo, con `dedicated_account.transfer_returned`.
3. **La consultás** con `$client->dedicatedAccounts->retrieve()` y, cuando ya no la necesitás, **la cerrás** con `$client->dedicatedAccounts->close()`: lo que llegue después se devuelve.

```php
use RayaCash\Exception\UnprocessableEntityException;
use RayaCash\RayaClient;

$client = new RayaClient(); // lee RAYA_SECRET_KEY

// 1. La cuenta de un cliente: acepta solo transferencias de 45000 pesos. Sin alias, generamos uno.
$dedicatedAccount = $client->dedicatedAccounts->create(
    [
        'amount' => 45000,
        'description' => 'Cuenta del cliente 8812',
        'external_reference' => 'cliente-8812',
        'metadata' => ['cliente_id' => '8812'],
    ],
    ['idempotency_key' => $customer->dedicated_account_idempotency_key], // un UUID v4 guardado antes
);
echo $dedicatedAccount->cvu, ' ', $dedicatedAccount->alias, "\n"; // dáselos a tu cliente

// La de otro cliente, con el alias que elijas (de 6 a 20 caracteres): si no está disponible,
// probá con otro.
try {
    $otherAccount = $client->dedicatedAccounts->create(
        ['alias' => $alias, 'external_reference' => 'cliente-9031'],
        // Otra cuenta, otra clave: un UUID v4 guardado con ese cliente antes de llamar.
        ['idempotency_key' => $newAccountKey],
    );
} catch (UnprocessableEntityException $e) {
    if ($e->getErrorCode() !== 'ALIAS_UNAVAILABLE') {
        throw $e;
    }
    echo "Ese alias no está disponible. Probá con otro.\n";
}
```

```php
use RayaCash\DedicatedAccountTransfer;
use RayaCash\Event;

// 2. En tu endpoint de webhooks, después de verificar la firma (ver Webhooks).
$object = $event->data->object ?? null;
if ($object instanceof DedicatedAccountTransfer) {
    if ($event->type === Event::TYPE_DEDICATED_ACCOUNT_TRANSFER_RECEIVED) {
        // La aceptamos: ya se sumó a tu saldo. Deduplicá por $object->id, el dat_… de la transferencia.
        recordPayment($object->id, $object->external_reference, $object->amount);
    } elseif ($event->type === Event::TYPE_DEDICATED_ACCOUNT_TRANSFER_RETURNED) {
        // No la aceptamos y se la devolvimos a quien la hizo (amount_mismatch, account_closed…).
        recordReturn($object->id, $object->external_reference, $object->return_reason);
    }
}

// 3. Consultala por su CVU y, cuando ya no la necesites, cerrala.
$dedicatedAccount = $client->dedicatedAccounts->retrieve($dedicatedAccount->cvu);
$dedicatedAccount = $client->dedicatedAccounts->close($dedicatedAccount->cvu);
echo $dedicatedAccount->status, ' ', $dedicatedAccount->closed_by, "\n"; // closed account
```

| Método | Request | Devuelve |
|---|---|---|
| `$client->dedicatedAccounts->create([…], ['idempotency_key' => …])` | `POST /v1/dedicated_accounts` | `DedicatedAccount`, `active` (HTTP 201) |
| `$client->dedicatedAccounts->retrieve($cvu)` | `GET /v1/dedicated_accounts/:cvu` | `DedicatedAccount` |
| `$client->dedicatedAccounts->close($cvu)` | `POST /v1/dedicated_accounts/:cvu/close` | `DedicatedAccount`, `closed` |

- **`create` recibe**, en este orden y todos opcionales: `alias` (el del CVU: de 6 a 20 caracteres, letras sin tildes ni ñ, números, punto o guion, y empieza y termina con una letra o un número; lo guardamos en minúsculas. Sin él, generamos uno), `amount` (el monto que acepta, en pesos, como en [Montos](#montos); sin él, o en `null`, acepta cualquier monto, hasta 99999999.99 por transferencia), `single_use` (`true` para que acepte una sola transferencia; sin él, o en `false` o `null`, no se cierra sola y sigue aceptando las que cumplen sus reglas), `description`, `external_reference` (tu identificador del cliente) y `metadata` (hasta 20 pares de texto). Sin ninguno, el body es `{}`. Puede tardar hasta 45 s (el timeout por defecto, 65 s, alcanza): la `idempotency_key` es opcional pero recomendada, así que guardala con tu cliente antes de llamar y reusala si reintentás. Cada cuenta nueva lleva su propia clave: la misma es solo para reintentar ese mismo pedido (con otros parámetros, da `IdempotencyException` con `getErrorCode() === 'IDEMPOTENCY_KEY_REUSED'`). Necesita tu negocio configurado y con su nombre comercial aprobado, en Configuración › Negocio: si no, da `PermissionDeniedException` con `getErrorCode() === 'MERCHANT_NOT_CONFIGURED'` o, si solo falta el nombre comercial, `getErrorCode() === 'BUSINESS_NAME_REQUIRED'`.
- **Lo que puede fallar al crear:** si pediste un alias que no está disponible, `UnprocessableEntityException` con `getErrorCode() === 'ALIAS_UNAVAILABLE'` (con `alias` en `$e->getData()['field']`): no se creó nada, probá con otro. Si no pudimos crearla, `ApiException` con `getErrorCode() === 'BANK_UNAVAILABLE'` y `$e->getRetryAfter()` en 120: el SDK no lo reintenta solo y no se creó nada; reintentar más tarde, también con la misma `idempotency_key`, es un intento nuevo (si pediste un alias y ahí da `ALIAS_UNAVAILABLE`, probá con otro). En cambio, si no te llegó la respuesta (`ApiConnectionException`) o da `ApiException` con `getErrorCode() === 'INTERNAL_ERROR'`, la cuenta pudo haberse creado: reintentá con la misma `idempotency_key`, nunca con otra, y si se creó te la devolvemos (mientras tanto puede dar `IdempotencyException` con `getErrorCode() === 'IDEMPOTENCY_KEY_IN_USE'`: esperá unos segundos y seguí con la misma). Cada alta que intentás, también las que no se crearon, suma a un tope por día de tu cuenta: al llegar, `RateLimitException` con `$e->getData()['limit'] === 'daily'` y `$e->getRetryAfter()`. Creá de a una: varias a la vez pueden dar `ApiException` con `getErrorCode() === 'TEMPORARILY_UNAVAILABLE'` y su `Retry-After` (si pide 60 s o menos, el SDK la reintenta solo, con la misma `idempotency_key`). Antes de mandar nada fallan, con `\TypeError`, un parámetro que no es de la API, una `metadata` que no es un array asociativo (o un `stdClass`) y un `amount` de un tipo que no es un monto (un `bool`, un array); y con `\ValueError`, un `amount` en texto que no es un número (como `'45.000,50'`: va con punto decimal) o un `float` no finito (`INF`, `NAN`). Si el monto lo escribe una persona, validalo antes de llamar o atrapá `\TypeError | \ValueError`. El formato del alias, que `single_use` sea `true` o `false`, los largos, los valores de la `metadata` y los montos los valida la API (`PARAMETER_INVALID`, con el campo en `$e->getParam()`).
- **Lo que aceptamos:** toda transferencia que llega al CVU o al alias de una cuenta `active` (y, si tiene `amount`, por exactamente ese monto) se suma a tu saldo como un cobro, con el plazo de liquidación de tu cuenta, y te avisamos con `dedicated_account.transfer_received`. No se puede reembolsar por la API. Con `amount`, una transferencia por otro monto (más o menos) se la devolvemos a quien la hizo, normalmente en unos minutos (a veces la revisamos antes y puede demorar), y te avisamos con `dedicated_account.transfer_returned`, con `return_reason` en `amount_mismatch`; sin `amount`, una de más de 99999999.99 también se devuelve (`amount_not_supported`). Lo que llega a una cuenta dedicada no aparece en `transfers->list()` ni es un pago (`payments->retrieve()` no lo encuentra), y no emite `transfer.*` ni `payment.*`: los eventos `dedicated_account.*` son el registro de lo que aceptamos y de lo que devolvemos.
- **Desde una cuenta de Raya** (con su saldo, desde la app o la web de Raya) también se le puede transferir a una cuenta dedicada; si tiene `amount`, una transferencia por otro monto no se puede hacer. Por la API no: `transfers->create`, los payouts de Raya Connect y las transferencias de Raya PSP a un CVU o un alias de una cuenta dedicada dan `UnprocessableEntityException` con `getErrorCode() === 'DESTINATION_NOT_SUPPORTED'`.
- **De un solo uso** (`'single_use' => true`, como en `$client->dedicatedAccounts->create(['amount' => 45000, 'single_use' => true], ['idempotency_key' => …])`): la cuenta acepta una sola transferencia. Con la primera que aceptamos (si tiene `amount`, solo una por exactamente ese monto) la cerramos sola, en ese mismo momento: queda `closed`, con `closed_by` en `single_use` (`DedicatedAccount::CLOSED_BY_SINGLE_USE`) y `closed_at` en cuándo la aceptamos, y te llegan `dedicated_account.transfer_received` y `dedicated_account.closed` (pueden llegar en cualquier orden). Las que no aceptamos (por ejemplo, por otro monto o de más de 99999999.99) no la usan: se devuelven y la cuenta sigue `active`. Las que llegan después de usada se devuelven (con `return_reason` en `account_closed`), y desde la app o la web de Raya ya no se le puede transferir: se rechaza antes de salir. Si llegan dos a la vez, aceptamos una sola y la otra se devuelve. La podés cerrar antes de que se use (queda con `closed_by` en `account`), y cerrar una ya usada la devuelve como está.
- **Los estados** (`DedicatedAccount::STATUS_*`): `active` (acepta transferencias) y `closed` (lo que llega se lo devolvemos a quien lo hizo, con `return_reason` en `account_closed`). Pueden sumarse valores. Cerrar es definitivo: no se puede reabrir. El CVU y su alias no se reusan, tampoco después de cerrarla, salvo que tu negocio tenga vencimiento: después de `expires_at` pueden pasar a otra cuenta tuya. Con vencimiento, una cuenta la identifican su `cvu` y su `created_at`; si ya venció, no la cierres por su CVU: cerrarías la que hoy lo tiene. `close()` va sin body, con una `idempotency_key` opcional, y cerrar una cerrada la devuelve igual. También la podemos cerrar nosotros, y una de un solo uso o con vencimiento se cierra sola: `closed_by` (`DedicatedAccount::CLOSED_BY_*`) dice cómo se cerró (`account`, la cerraste vos; `raya`, la cerramos nosotros; `single_use`, era de un solo uso y ya la usaron; `expired`, venció: seguía `active` a su `expires_at` y la cerramos; pueden sumarse valores), y en todos los casos te llega `dedicated_account.closed`. Desde una cuenta que ya tenés: `$dedicatedAccount->close()`.
- **La cuenta** (`DedicatedAccount`): `cvu` (su identificador: 22 dígitos, siempre como string; no tiene `id`), `alias` (`null` si no pediste uno y no lo pudimos registrar), `holder_name` (el titular que ve quien transfiere: tu nombre comercial cuando creaste la cuenta; no cambia después), `status`, `amount` (`null`: cualquier monto), `single_use` (`true` si es de un solo uso), `currency`, `description`, `external_reference`, `metadata`, `created_at`, `expires_at` (hasta cuándo el CVU es de esa cuenta, si tu negocio tiene vencimiento; `null` si no), `closed_at` y `closed_by`. Un CVU que no es de una de tus cuentas dedicadas da `NotFoundException` con `getErrorCode() === 'DEDICATED_ACCOUNT_NOT_FOUND'`. No hay un listado de cuentas.
- **Las transferencias** (`DedicatedAccountTransfer`, solo en los webhooks): `id` (`dat_…`), `dedicated_account` (el CVU), `status` (`received` o `returned`), `amount` (`null` solo si no pudimos leer el importe), `currency`, `payer` (`name`, `tax_id` y `account` de quien transfirió; cualquiera puede llegar en `null`), `reference` (`null` si vino desde una cuenta de Raya), `external_reference` y `metadata` (los de la cuenta), `return_reason` (`amount_mismatch`, `account_closed`, `account_unavailable`, si tu cuenta de Raya no podía recibir en ese momento, o `amount_not_supported`), `created_at` y `returned_at`. `status` y `return_reason` pueden sumar valores. Los webhooks son el registro de lo que aceptamos y de lo que devolvemos: el mismo evento puede llegar más de una vez, así que deduplicá cada transferencia por su `id` (`dat_…`, en `$event->data->object->id`) y los demás eventos por `$event->id`; si tu endpoint estuvo caído, reenviá los eventos desde [Developers › Webhooks](https://raya.cash/dashboard/developers/webhooks) (hasta 30 días). Si quien te pagó dice que transfirió a una cuenta dedicada y no te llegó ningún evento, escribinos a soporte@raya.cash con el CVU, la fecha y el monto.
- **Los eventos** (`Event::TYPE_DEDICATED_ACCOUNT_*`), en el grupo «Cuentas dedicadas» de Developers › Webhooks: `dedicated_account.created` y `dedicated_account.closed`, con la `DedicatedAccount`, y `dedicated_account.transfer_received` y `dedicated_account.transfer_returned`, con la `DedicatedAccountTransfer`.
- **Los errores nuevos**, con la clase de su status (ver [Errores](#errores)): `DEDICATED_ACCOUNT_NOT_FOUND` (404) y `ALIAS_UNAVAILABLE` (422). Si tu cuenta todavía no tiene las cuentas dedicadas habilitadas, cada llamada da `PermissionDeniedException` con `getErrorCode() === 'API_NOT_ENABLED'`: escribinos a soporte@raya.cash.
- **Todavía no está disponible en el [sandbox](#sandbox):** con una clave de prueba (`raya_sk_test_…`), cada llamada da `PermissionDeniedException` con `getErrorCode() === 'SANDBOX_NOT_SUPPORTED'`.
- **Estilo global:** con `RayaCash::setApiKey($secretKey)`, `DedicatedAccount::create([…])`, `retrieve($cvu)` y `closeByCvu($cvu)` (PHP no deja tener un `close()` estático y otro de instancia). Hay un ejemplo en [`examples/cuentas-dedicadas.php`](examples/cuentas-dedicadas.php).

`$client->dedicatedAccounts` existe desde la 1.6.0. La referencia completa de las cuentas dedicadas está en https://raya.cash/api/dedicated-accounts.

## Conciliación

Si alguien te dice que te transfirió y no te llegó ningún webhook, consultá la transferencia por su COELSA ID con la [conciliación](https://raya.cash/api/reconciliations): te decimos si ya la registramos (y dónde), si la recibimos y el aviso está por llegar, si llegó pero no se acreditó (y en qué está su devolución), si no figura como acreditada, si la tenemos que revisar o si no la encontramos. Sirve para las transferencias a tu CVU, a tus [cuentas dedicadas](#cuentas-dedicadas) y al CVU de un pago tuyo: de la API, de un link de pago, de Raya.js o de Raya Connect a tu nombre. No sirve para las transferencias a los CVUs de tus clientes de Raya PSP ni para los pagos que tu app de Raya Connect cobra para tus cuentas conectadas: esas responden `not_found`. La excepción es una transferencia a un cliente de Raya PSP que ya registramos: responde `listed`, con `destination` en `account` y `listed` en `null`. Es solo una consulta: no acredita ni devuelve nada. Va con tu clave secreta, desde tu servidor.

El COELSA ID está en el comprobante de la transferencia; en algunos bancos figura como «Código de identificación». Tiene 22 letras y números, y es el mismo identificador que `reference` en un `Transfer` y en una `DedicatedAccountTransfer`.

```php
use RayaCash\DedicatedAccountTransfer;
use RayaCash\Payment;
use RayaCash\RayaClient;
use RayaCash\Reconciliation;
use RayaCash\Transfer;

$client = new RayaClient(); // lee RAYA_SECRET_KEY

// El COELSA ID tal como lo copiaron del comprobante: con espacios o en minúsculas también.
$reconciliation = $client->reconciliations->create(['coelsa_id' => $coelsaId]);
if ($reconciliation->status === Reconciliation::STATUS_LISTED) {
    // Ya la registramos: el Payment, el Transfer o la DedicatedAccountTransfer donde la ves (o
    // null). Entregá solo si su status suma a tu saldo.
    $listed = $reconciliation->listed;
    $collected = ($listed instanceof Payment && $listed->status === Payment::STATUS_SUCCEEDED)
        || ($listed instanceof Transfer && $listed->status === Transfer::STATUS_COMPLETED)
        || ($listed instanceof DedicatedAccountTransfer
            && $listed->status === DedicatedAccountTransfer::STATUS_RECEIVED);
    echo $collected ? "Suma a tu saldo.\n" : "No la des por cobrada: mirala en Transacciones.\n";
} elseif ($reconciliation->status === Reconciliation::STATUS_RECEIVED) {
    // La recibimos y el aviso está por llegar: no entregues nada hasta que llegue el webhook.
    echo 'Por llegar: ', $reconciliation->transfer?->amount, "\n";
} else {
    // returned, not_credited, support o not_found (y los que se sumen): ver abajo.
    echo $reconciliation->status, "\n";
}
```

| Método | Request | Devuelve |
|---|---|---|
| `$client->reconciliations->create(['coelsa_id' => …])` | `POST /v1/reconciliations` | `Reconciliation` (HTTP 200, también en `not_found`) |
| `Reconciliation::create(['coelsa_id' => …])` (estilo global) | `POST /v1/reconciliations` | Lo mismo |

- **`create` recibe** solo `coelsa_id`, un string, tal como lo copiaron (con espacios o en minúsculas también: los sacamos y lo pasamos a mayúsculas, y así vuelve en `$reconciliation->coelsa_id`). Viaja solo en el body. Antes de mandar nada fallan, con `\TypeError`, un `coelsa_id` que falta o no es un string y un parámetro que no es de la API. Su formato lo valida la API: uno que no tiene 22 letras y números (o que tiene solo dígitos, como un CBU, un CVU o un número de operación, o que es el `SBX-…` de una transferencia simulada en un sandbox) da `InvalidRequestException` con `getErrorCode() === 'PARAMETER_INVALID'` y `coelsa_id` en `$e->getParam()`, y el mensaje dice qué está mal.
- **Los estados** (`Reconciliation::STATUS_*`) y qué hacer con cada uno:
  - `listed`: ya la registramos: está en tus movimientos, en el objeto de `listed`. Es un `Transfer` (un depósito a tu CVU: `destination` en `account`), un `Payment` (`payment`) o una `DedicatedAccountTransfer` (`dedicated_account`), como los devuelve la API; distinguilos con `instanceof`. Mirá el `status` de ese objeto: entregá solo con un pago `succeeded`, una transferencia `completed` o una transferencia de cuenta dedicada `received` (un pago `failed` o `refunded`, o una transferencia `returned`, no suman a tu saldo). `listed` llega en `null` en lo que no tiene un objeto en esta API (por ejemplo, un pago de la integración anterior, o una transferencia a una cuenta dedicada que no aceptamos y todavía estamos devolviendo). Si `listed` es `null`, no la des por cobrada: mirala en Transacciones, en el dashboard.
  - `received`: la recibimos y el aviso de la red de transferencias todavía no llegó; debería llegar en breve, con el webhook de siempre: `transfer.received` en tu CVU; `payment.succeeded` en un pago (o `payment.failed`, si transfirieron de menos); `dedicated_account.transfer_received` en una cuenta dedicada (o `dedicated_account.transfer_returned`, si no la aceptamos). Si el pago ya no la toma (por ejemplo, porque venció), la conciliación pasa a decir `returned`. **No entregues nada con `received`:** esperá el webhook o consultá de nuevo en unos minutos (con `listed`, mirá el `status` del objeto). Si pasaron más de 24 horas, no llega como `received` sino como `support`.
  - `returned`: llegó, pero ningún pago la tomó y no suma a tu saldo. Normalmente se la devolvemos automáticamente a quien la hizo: `returned` dice en qué está. No entregues nada. Con `returning` o `returned`, si quien te pagó todavía te debe, pedile que vuelva a pagar; con `review` o `closed`, escribinos a soporte@raya.cash con el comprobante. `returned` (`Reconciliation\Returned`) trae `status` (`Reconciliation\Returned::STATUS_*`): `returning`, se la estamos devolviendo; `returned`, se la devolvimos (`returned_at` dice cuándo); `review`, la estamos revisando antes de devolverla; `closed`, no la devolvemos automáticamente: si tenés dudas, escribinos a soporte@raya.cash. Si fue al CVU de un pago, también trae `reason` (`no_payment`, `expired_unpaid`, `canceled`, `paid`, `failed` o `refunded`, `Reconciliation\Returned::REASON_*`; `null` si no lo sabemos).
  - `not_credited`: es para tu cuenta, pero no figura como acreditada: no llegó. Si a quien la hizo le figura como hecha, que lo consulte con su banco o billetera.
  - `support`: es para tu cuenta, pero no la podemos asignar automáticamente: escribinos a soporte@raya.cash con el comprobante.
  - `not_found`: no hay una transferencia a tu cuenta con ese COELSA ID (todo lo demás llega en `null`). Revisá que esté bien escrito; si la hicieron hace unos minutos, probá de nuevo en un rato. No distinguimos un COELSA ID que no existe de uno de una transferencia a otra cuenta, o de una que hiciste vos: siempre es `not_found`.

  Pueden sumarse estados: tu código tiene que ignorar los que no conoce.
- **La conciliación** (`Reconciliation`; no tiene `id`: no se guarda nada): `coelsa_id`, `status`, `destination` (`Reconciliation::DESTINATION_*`: `account`, tu CVU: un depósito en tu cuenta (o, ya registrada, una transferencia al CVU de un cliente tuyo de Raya PSP); `payment`, el CVU de un pago tuyo: de la API, de un link de pago, de Raya.js o de Raya Connect a tu nombre; `dedicated_account`, el de una de tus cuentas dedicadas; `null` solo en `not_found`), `dedicated_account` (el CVU de la cuenta dedicada, con `destination` en `dedicated_account`), `transfer` (`Reconciliation\Transfer`: lo que dice la red de transferencias, en `received`, `returned`, `not_credited` y `support`: `amount`, `created_at` y `payer_name`, y cualquiera puede llegar en `null`), `listed` y `returned`. Las 8 claves llegan siempre.
- **Lo que puede fallar:** si no pudimos consultar la red de transferencias, `ApiException` con `getErrorCode() === 'BANK_UNAVAILABLE'` (o `TEMPORARILY_UNAVAILABLE`): probá de nuevo en unos segundos. Muchas consultas seguidas dan `RateLimitException` con `getErrorCode() === 'RATE_LIMITED'` y `$e->getRetryAfter()`.
- **No lleva `Idempotency-Key`**, y ni los parámetros ni las opciones aceptan `idempotency_key`: es solo una consulta, así que repetirla no cambia nada.
- **Todavía no está disponible en el [sandbox](#sandbox):** con una clave de prueba (`raya_sk_test_…`) da `PermissionDeniedException` con `getErrorCode() === 'SANDBOX_NOT_SUPPORTED'`. Como solo consulta, probala con la clave secreta de tu cuenta (`raya_sk_live_…`).
- **Estilo global:** con `RayaCash::setApiKey($secretKey)`, `Reconciliation::create(['coelsa_id' => …])`. Hay un ejemplo en [`examples/conciliar-una-transferencia.php`](examples/conciliar-una-transferencia.php).

`$client->reconciliations` existe desde la 1.7.0. La referencia completa de la conciliación está en https://raya.cash/api/reconciliations.

## Raya Connect

Con [Raya Connect](https://raya.cash/api/connect), una **aplicación** de Raya (de [Developers › Integraciones › Apps](https://raya.cash/dashboard/developers/apps)) cobra a nombre de otras cuentas de Raya que la conectan, con una comisión fija por cobro que se liquida a tu cuenta. Es el equivalente de las aplicaciones y el OAuth de Mercado Pago, con `fee` en lugar de `marketplace_fee`. Además, con [payouts](#payouts) les enviás pesos a tus vendedores desde tu saldo, con tu clave secreta. El flujo para cobrar a nombre de una cuenta:

1. **El link de autorización**, en tu web (por ejemplo, en un botón «Conectar con Raya»): `https://raya.cash/authorization?client_id=<client_id>&response_type=code&redirect_uri=<tu callback>`. La `redirect_uri` tiene que estar registrada en tu app, idéntica. Lo recomendado es sumarle un `state` nuevo en cada conexión (ver abajo).
2. **La cuenta autoriza** (ve el nombre y la imagen de tu app y los permisos: cobrar a su nombre y ver sus datos) y Raya la manda a tu `redirect_uri` con `?code=…` (y el `state`, si lo mandaste). El `code` dura 10 minutos y se canjea una sola vez.
3. **El canje:** `$client->oauth->token(…)` devuelve el `access_token` de la cuenta (`raya_at_live_…`) y su `user_id`. Guardalos juntos en tu servidor, con la cuenta de tu plataforma (la de tu login, nunca la del `state`): el token no vence.
4. **Por la cuenta conectada:** un `RayaClient` con su `access_token` como clave lee sus datos (`users`) y crea pagos a su nombre (`connect->orders`). Al acreditarse, lo recibido menos `fee` se liquida al comercio conectado y `fee` a tu cuenta (los dos a los días de liquidación de cada uno, adelantables); un reembolso revierte las dos partes.

El `state` es opcional, pero recomendado: evita que alguien le haga conectar a tu usuario una cuenta que no es la suya (CSRF). No es un valor fijo ni se escribe a mano, y no sirve para pasar datos: viaja en la URL y cualquiera lo puede cambiar. Tu botón apunta a una ruta de tu servidor que, en cada clic, genera uno aleatorio nuevo, lo guarda en la sesión y redirige al link con `&state=<ese valor>`:

```php
// /raya/conectar: tu botón «Conectar con Raya» apunta acá.
session_start();
$state = bin2hex(random_bytes(32)); // aleatorio y nuevo en cada clic
$_SESSION['raya_state'] = $state;
header('Location: https://raya.cash/authorization?' . http_build_query([
    'client_id' => '7650337728110670',
    'response_type' => 'code',
    'redirect_uri' => 'https://tienda.example.com/raya/callback',
    'state' => $state,
]));
exit;
```

En el callback, antes de canjear el `code`, comparás el `state` que volvió con el guardado:

```php
use RayaCash\RayaClient;

// Tu callback (la redirect_uri): llegan ?code=…&state=…
session_start();
$client = new RayaClient(); // para este paso no hace falta ninguna clave

// El state se usa una sola vez: sacalo de la sesión y comparalo con el que volvió.
$expected = $_SESSION['raya_state'] ?? null;
unset($_SESSION['raya_state']);
if ($expected === null || !hash_equals($expected, (string) ($_GET['state'] ?? ''))) {
    http_response_code(400);
    exit('state inválido'); // no salió de tu botón: no canjees el code
}
if (($_GET['error'] ?? null) === 'access_denied') {
    header('Location: /conectar?cancelado=1'); // la cuenta no autorizó
    exit;
}
$token = $client->oauth->token([
    'client_id' => '7650337728110670',
    'client_secret' => getenv('RAYA_CLIENT_SECRET') ?: '', // raya_cs_live_…, solo en tu servidor
    'code' => $_GET['code'],
    'redirect_uri' => 'https://tienda.example.com/raya/callback', // idéntica a la del link
]);
// grant_type lo pone el SDK. Guardá access_token y user_id juntos: el token no vence.
$account->saveRayaConnection($token->access_token, $token->user_id);
```

```php
use RayaCash\ConnectOrder;
use RayaCash\RayaClient;

// Un cliente por cuenta conectada, con su access_token como clave.
$connected = new RayaClient($account->raya_access_token);

// Los datos de la cuenta: solo con su propio token (cualquier otro id da USER_NOT_FOUND). Nunca
// viene la foto del documento ni el número de trámite.
$user = $connected->users->retrieve($account->raya_user_id); // o 'me'
echo $user->full_name, ' ', $user->identification?->number, "\n";

// Un pago a su nombre, con tu comisión fija (fee, en pesos: un monto, no un porcentaje).
$connectOrder = $connected->connect->orders->create(
    [
        'items' => [['title' => 'Pedido 1042', 'quantity' => 1, 'unit_price' => 45000]],
        'fee' => 500,
        'external_reference' => 'pedido-1042',
        'back_urls' => [
            'success' => 'https://tienda.example.com/pedidos/1042',
            'failure' => 'https://tienda.example.com/pedidos/1042/error',
        ],
        'auto_return' => 'approved', // al acreditarse, quien paga vuelve solo a success
        'notification_url' => 'we_3fN8kQ2vX7mB1pR5tZ9cW4yD', // tu destino de Developers › Webhooks
        'metadata' => ['pedido_id' => '1042'],
    ],
    ['idempotency_key' => $order->connect_idempotency_key], // un UUID v4 guardado con el pedido
);
// Mandá a quien paga a la página del pago, con el nombre y la imagen del comercio conectado:
echo $connectOrder->checkout_url, "\n";
echo $connectOrder->net_amount, "\n"; // lo que se liquida a la cuenta conectada: 44500

// Después: consultarlo, o reembolsarlo (total: la cuenta devuelve lo recibido y tu comisión se
// revierte). Entregá solo cuando status es succeeded.
$connectOrder = $connected->connect->orders->retrieve($connectOrder->id);
if ($connectOrder->status === ConnectOrder::STATUS_SUCCEEDED) {
    $connectOrder = $connectOrder->refund(['idempotency_key' => $refund->idempotency_key]);
}
```

- **`oauth->token` es la única request sin `Authorization`:** la app se identifica con `client_id` y `client_secret`, así que anda con un cliente sin clave, y sus opciones no aceptan `api_key` ni `idempotency_key` (no lleva `Idempotency-Key`: el code se canjea una vez). `OAUTH_CLIENT_INVALID` es un `client_id` o un `client_secret` equivocado (o la cuenta dueña de la app no puede operar: bloqueada, inactiva o sin la identidad verificada); `OAUTH_GRANT_INVALID`, un code usado, vencido o una `redirect_uri` distinta.
- **El `access_token` es una clave más:** va en `Authorization: Bearer`, se valida igual y el SDK lo enmascara igual (`raya_at_live_…9hJk`), también en `(string) $token`, `var_dump` y `print_r` del `OAuthToken` (`$token->access_token`, `toArray()` y `json_encode()` lo dan entero, para guardarlo). `expires_in` y `refresh_token` vienen en `null`: no vence y no hay refresh. Deja de valer cuando la cuenta desconecta tu app desde Configuración › Apps externas (`ACCESS_TOKEN_REVOKED`: pedile que vuelva a conectarla) o cuando la vuelve a autorizar (recibís uno nuevo). Con él solo podés usar `users` y `connect->orders`; el resto de la API, incluidos los payouts, va con tu clave secreta.
- **`create` recibe** `items` (de 1 a 20, cada uno con `title`, `quantity` y `unit_price`; el total es lo que transfiere quien paga), `fee` (de 0 a menos que el total; por defecto 0), `description`, `external_reference`, `metadata`, `back_urls` (`success` y `failure`), `auto_return` (`'approved'`), `notification_url` (el id `we_…` o la URL de un destino tuyo de Developers › Webhooks; sin él, los destinos suscriptos a `connect.order.*`) y `expires_in` (de 300 a 864000 segundos; por defecto, el plazo del comercio conectado). `fee` y `unit_price` aceptan lo mismo que `amount` ([Montos](#montos)). La cuenta no necesita haber configurado su negocio en Raya: si no lo hizo (`$user->merchant` viene en `null`), el primer pago le crea el comercio con sus datos legales. Lo que sí necesita es su nombre comercial aprobado, el titular del CVU que ve quien paga: sin él, crear un pago a su nombre da `PermissionDeniedException` con `getErrorCode() === 'CONNECTED_ACCOUNT_NAME_REQUIRED'` (pedile que lo configure en su cuenta de Raya, en Configuración › Negocio). `CONNECTED_ACCOUNT_NOT_CONFIGURED` queda para el caso raro de una cuenta sin CUIT/CUIL válido (lo resuelve soporte).
- **El `ConnectOrder`** trae `status` (`pending`, `succeeded`, `failed`, `expired` o `refunded`), `amount`, `fee`, `net_amount`, `amount_received`, `items`, `account` (el `user_id` de la cuenta conectada), `bank_transfer` (el CVU y el alias exclusivos, del comercio conectado), `checkout_url`, `back_urls`, `auto_return`, `notification_url`, `payer`, `failure_code`, `metadata`, `expires_at`, `paid_at`, `refunded_at` y `created_at`. Su `id` es el de su pago (`Payment`): la cuenta conectada lo ve con su propia clave en `payments->retrieve()`.
- **Los webhooks** `connect.order.created`, `connect.order.succeeded`, `connect.order.failed` y `connect.order.refunded` te llegan a vos (al destino de `notification_url`, o a los suscriptos), con el `ConnectOrder` en `$event->data->object`; la cuenta conectada recibe sus `payment.*`. Los límites de requests se cuentan sobre tu cuenta, y estas requests no aparecen en Developers › Logs.
- **Estilo global:** `OAuth::token([…])`, y con `RayaCash::setApiKey($accessToken)`, `User::retrieve($userId)`, `ConnectOrder::create([…])`, `ConnectOrder::retrieve($id)`, `ConnectOrder::refundById($id)` y `$connectOrder->refund()`. Hay un ejemplo completo en [`examples/cobrar-a-nombre-de-una-cuenta.php`](examples/cobrar-a-nombre-de-una-cuenta.php).

### Payouts

Un payout le envía pesos desde tu saldo a un vendedor de tu plataforma, por CBU, CVU o alias: cobrás a tus compradores con `$client->payments->create()` y después le transferís a cada vendedor lo que le toca. Descontamos la comisión del monto y te devolvemos el desglose. Se autentica con **tu clave secreta**, no con el `access_token` de una cuenta conectada: el dinero sale de tu saldo.

```php
use RayaCash\ConnectPayout;
use RayaCash\RayaClient;

$client = new RayaClient(); // lee tu clave secreta de RAYA_SECRET_KEY

// La idempotency_key es obligatoria: un UUID v4 que guardás con la operación ANTES de llamar y
// reusás en cada reintento. Así nunca se envía dos veces.
$connectPayout = $client->connect->payouts->create(
    ['amount' => 60000, 'destination' => 'ana.ejemplo'], // un CBU, un CVU o un alias
    ['idempotency_key' => $payout->idempotency_key],
);
echo $connectPayout->status, "\n"; // pending, o completed si el destino es una cuenta de Raya
echo $connectPayout->processing_fee, ' ', $connectPayout->net_amount, "\n"; // 870.25 59129.75
echo $connectPayout->counterparty->name, "\n"; // el titular de la cuenta de destino
echo $connectPayout->origin->name, ' ', $connectPayout->origin->account, "\n"; // desde dónde sale

// Consultarlo después.
$connectPayout = $client->connect->payouts->retrieve($connectPayout->id);
if ($connectPayout->status === ConnectPayout::STATUS_COMPLETED) {
    echo $connectPayout->reference, "\n"; // el identificador en la red de transferencias
}

// Tus payouts, del más nuevo al más viejo.
$page = $client->connect->payouts->list(['status' => 'completed', 'limit' => 100]);
foreach ($page->autoPagingIter() as $connectPayout) {
    echo $connectPayout->id, ' ', $connectPayout->net_amount, "\n";
}
```

- **`create` recibe** `amount` (lo que sale de tu saldo; la comisión se descuenta de acá y la cuenta de destino recibe `net_amount`, o sea `amount` menos `processing_fee`) y `destination` (un CBU o CVU de 22 dígitos o un alias, siempre como string). Buscamos al titular y te lo devolvemos en `counterparty`: no hay paso de confirmación, así que revisá el destino antes de llamar. Si reintentás con la misma `idempotency_key`, no se envía dos veces; si un payout terminó `failed`, para volver a intentarlo usá una clave nueva.
- **El `ConnectPayout`** trae `status` (`pending`, `completed`, `failed` o `reversed`), `amount`, `processing_fee`, `net_amount`, `currency`, `origin` (la cuenta de tu negocio desde la que sale: `account`, `alias` y `name`), `counterparty` (el titular de la cuenta de destino: `name`, `tax_id`, `account` y `alias`), `reference` (el identificador en la red de transferencias: `null` mientras está `pending`, si falló o cuando el destino es una cuenta de Raya) y `created_at`. Si falla o se revierte, te devolvemos `amount` entero, incluida la comisión, y `processing_fee` se mantiene.
- **Te avisamos por webhook, con `transfer.sent` o `transfer.failed`:** no hay eventos propios de payouts. El `id` del payout es también el de la transferencia que lo representa en `$client->transfers->retrieve()` y en los webhooks `transfer.*`, con su monto en `amount`, su comisión en `fee` y lo que recibe el vendedor en `net_amount`: si conciliás transferencias y payouts, no los cuentes dos veces. Un payout a una cuenta de Raya se completa al instante.
- **Tu saldo:** `amount` sale de tu saldo disponible (`$client->balance->retrieve()`), y los cobros se suman a tu saldo cuando se liquidan: un pago `succeeded` no significa que ya puedas enviar ese dinero (`INSUFFICIENT_BALANCE`).
- **`PAYOUTS_NOT_ACTIVATED`** (403) significa que tu cuenta todavía no tiene los payouts activados (no los pediste, estamos revisando tu solicitud o no la aprobamos): `create` da `PermissionDeniedException` con `getErrorCode() === 'PAYOUTS_NOT_ACTIVATED'` y no se descuenta nada. Pedilos desde [Transferencias](https://raya.cash/dashboard/connect/payouts), en el dashboard; `retrieve` y `list` funcionan igual. Si no la aprobamos, escribinos a soporte@raya.cash.
- **`PAYOUT_ORIGIN_UNAVAILABLE`** (403) significa que tu negocio todavía no tiene una cuenta propia desde la que enviar payouts: configurá el descriptor del comercio en [Configuración › Negocio](https://raya.cash/dashboard/settings/business). Un payout que no existe o no es de tu cuenta da `PAYOUT_NOT_FOUND` (404).
- **Estilo global:** con `RayaCash::setApiKey($secretKey)` (tu clave secreta, nunca un `access_token`), `ConnectPayout::create([…], ['idempotency_key' => …])`, `ConnectPayout::retrieve($id)` y `ConnectPayout::list([…])`.
- Los payouts todavía no están disponibles en el sandbox: con una clave de prueba (`raya_sk_test_…`) responden 403 `SANDBOX_NOT_SUPPORTED`.

**Probar en un sandbox.** Si tu cuenta tiene [sandbox](#sandbox), ahí recorrés el flujo entero sin una segunda cuenta de Raya y sin plata real: creás la app y usuarios de prueba, los conectás con tu link de autorización, `$client->oauth->token(…)` te da un `access_token` de prueba (`raya_at_test_…`) y con él cobrás a su nombre; después simulás la transferencia y te llegan los webhooks (ver [Raya Connect con usuarios de prueba](#raya-connect-con-usuarios-de-prueba)).

`$client->oauth` y `$client->users` existen desde la 1.1.0, y `$client->connect`, `ConnectOrder` y `ConnectPayout`, desde la 1.2.0. Si venís de la 1.1.0: `$client->checkout->orders`, `Checkout` y `Event::TYPE_CHECKOUT_*` siguen andando como alias deprecados hasta la 2.0.0; en código nuevo usá los nombres de arriba.

## Identidad

Con [Identidad](https://raya.cash/api/identity) verificás la identidad de tus clientes: la persona le saca una foto a su DNI y hace una prueba de vida, y validamos sus datos y su cara contra el Registro Nacional de las Personas (RENAPER). La completa en nuestra página, desde su teléfono o su computadora: vos no manejás fotos ni datos biométricos. Todo va con tu clave secreta, desde tu servidor. El flujo:

1. **Creás la verificación** con `$client->identity->verifications->create()` y obtenés su `url`.
2. **La persona la completa:** le mandás la `url` (por mail, por WhatsApp, en un botón) o la abrís adentro de tu web con [Identity.js](#embeber-en-tu-web-con-identityjs).
3. **Te avisamos el resultado** con los webhooks `identity.verification.*`.
4. **Leés el resultado** con `retrieve()`: si está `verified`, trae los datos de la persona en `person`. Dala por buena solo cuando `status` es `verified`.

```php
use RayaCash\IdentityVerification;
use RayaCash\RayaClient;

$client = new RayaClient(); // lee RAYA_SECRET_KEY

// 1. Creá la verificación y mandale el link a la persona.
$verification = $client->identity->verifications->create(
    [
        'type' => 'document',
        'external_reference' => 'cliente-8812', // tu id del cliente, sin datos personales
        'return_url' => 'https://tienda.example.com/cuenta',
        'expires_in' => 86400, // un día, en segundos (por defecto, 7 días)
        'metadata' => ['plan' => 'pro'],
    ],
    ['idempotency_key' => $customer->verification_idempotency_key], // un UUID v4 guardado antes
);
echo $verification->url, "\n";

// 2. Cuando termina (mejor, cuando llega el webhook), leé el resultado.
$verification = $client->identity->verifications->retrieve($verification->id);
if ($verification->status === IdentityVerification::STATUS_VERIFIED) {
    $customer->saveIdentity($verification->person); // solo acá vienen sus datos
} elseif ($verification->status === IdentityVerification::STATUS_DECLINED) {
    echo $verification->decline_reason?->code, "\n"; // decidí con code, no con message
}
```

```php
// 3. Las imágenes, si te hacen falta: URLs firmadas que vencen a los 5 minutos.
$files = $client->identity->verifications->files($verification->id);
if ($files->selfie !== null) {
    $customer->saveSelfie(file_get_contents($files->selfie->url)); // bajala enseguida
}

// 4. Si ya no hace falta, cancelala (solo pending o in_progress).
$verification = $client->identity->verifications->cancel($verification->id);

// 5. Y todas las tuyas, de la más nueva a la más vieja.
$page = $client->identity->verifications->list(['status' => 'verified', 'limit' => 100]);
foreach ($page->autoPagingIter() as $verification) {
    echo $verification->id, ' ', $verification->external_reference, "\n";
}
```

| Método | Request | Devuelve |
|---|---|---|
| `$client->identity->verifications->create([…], ['idempotency_key' => …])` | `POST /v1/identity/verifications` | `IdentityVerification`, `pending` |
| `$client->identity->verifications->retrieve($verificationId)` | `GET /v1/identity/verifications/:id` | `IdentityVerification`, con `person` si está `verified` |
| `$client->identity->verifications->list([…])` | `GET /v1/identity/verifications` | `ListObject` de `IdentityVerification` |
| `$client->identity->verifications->cancel($verificationId, ['idempotency_key' => …])` | `POST /v1/identity/verifications/:id/cancel` | `IdentityVerification`, `canceled` |
| `$client->identity->verifications->files($verificationId)` | `GET /v1/identity/verifications/:id/files` | `IdentityVerificationFiles` |

- **Dos tipos:** `document` es la completa: DNI (frente y dorso), prueba de vida y validación contra el registro. `biometric` es solo una prueba de vida, comparada con la de una `document` anterior de la misma persona: sirve para volver a confirmar a alguien que ya verificaste (por ejemplo, antes de una operación sensible). Lleva `reference`, el `id` de una verificación `document` de tu cuenta ya `verified`, con `checks->registry->face_match` en `hit`:

```php
$verification = $client->identity->verifications->create([
    'type' => IdentityVerification::TYPE_BIOMETRIC,
    'reference' => 'idv_3kT9vQ2mXw7Lp0aBcD4eF6gH',
]);
```

- **`create` recibe** `type` (obligatorio), `external_reference` (tu identificador, hasta 128 caracteres en una línea: no pongas datos personales, que al filtrar la lista viaja en la URL), `metadata` (hasta 20 pares de texto), `return_url` (la URL `https://` a la que vuelve la persona desde la pantalla final), `expires_in` (de 3600 a 2592000 segundos; por defecto, 7 días) y `reference` (solo con `biometric`). La `idempotency_key` es opcional pero recomendada: guardala con tu registro antes de llamar y reusala si reintentás. Un parámetro que no es de la API falla antes de mandar nada; los rangos los valida la API (`PARAMETER_INVALID`, con `$e->getParam()`).
- **Los estados** (`IdentityVerification::STATUS_*`): `pending` (la persona todavía no empezó), `in_progress` (tocó «Empezar»), `processing` (terminó la captura y estamos validando contra el registro), `verified`, `declined` (mirá `decline_reason->code`), `expired` (no la terminó antes de `expires_at`) y `canceled`. Los cuatro últimos no cambian más: para volver a intentar, creá otra.
- **El resultado:** `checks` trae cada control (`document`, `liveness`, `face_match` y `registry`) con su `status` (`passed`, `failed`, `pending`, `unavailable` o `not_applicable`); `decline_reason`, el motivo de un rechazo (`code`: `face_mismatch`, `registry_not_found`, `registry_data_mismatch`, `registry_unavailable` o `attempts_exhausted`, en `IdentityVerification::DECLINE_CODE_*`); `person`, los datos de la persona según el registro (nombre, documento, CUIL, domicilio y el ejemplar del DNI), solo cuando está `verified` y **nunca en los eventos**; y `amount`, lo que se cobra por esa verificación, fijo desde que pasa a `verified` (`null` en cualquier otro estado). Se cobra solo cada verificación que termina `verified`.
- **Cancelar** solo se puede con una `pending` o `in_progress`: si no, `ConflictException` con `getErrorCode() === 'VERIFICATION_NOT_CANCELABLE'` y el estado en `$e->getData()['status']`. Repetirlo sobre una ya cancelada la devuelve igual. Desde una verificación que ya tenés: `$verification->cancel()`.
- **Las imágenes** (`files()`): `front` y `back` (el DNI) y `selfie`, cada una con una `url` firmada que vence a los 5 minutos (`expires_at`). Bajalas enseguida con tu propio cliente HTTP y no guardes las URLs; las que esa verificación no tiene vienen en `null`.
- **La lista** acepta `status`, `type`, `external_reference` (coincidencia exacta), `created_gte` y `created_lt` (un `DateTimeInterface` o un string ISO 8601 con zona) y `limit` (de 1 a 100), y se recorre con `autoPagingIter()`, como la de transferencias ([Paginación](#paginación)).
- **Topes:** cada cuenta tiene un tope de verificaciones abiertas y otro de creaciones por día. Al llegar, `RateLimitException` con `$e->getData()['limit']` (`open` o `daily`) y `getRetryAfter()` en `3600.0` (una hora): el SDK no se queda esperando.
- **Estilo global:** con `RayaCash::setApiKey($secretKey)`, `IdentityVerification::create([…])`, `retrieve($id)`, `list([…])`, `cancelById($id)` (PHP no deja tener un `cancel()` estático y otro de instancia) y `files($id)`. Hay un ejemplo en [`examples/verificar-una-identidad.php`](examples/verificar-una-identidad.php).

**Los webhooks** te avisan cuando una verificación termina. Verificá la firma como en [Webhooks](#webhooks): `$event->data->object` es la `IdentityVerification`, siempre con `person` en `null`.

| Evento | Cuándo |
|---|---|
| `identity.verification.verified` (`Event::TYPE_IDENTITY_VERIFICATION_VERIFIED`) | Pasó todos los controles: pedí `person` con `retrieve()`. |
| `identity.verification.declined` (`Event::TYPE_IDENTITY_VERIFICATION_DECLINED`) | No pudimos verificarla: mirá `decline_reason->code`. |
| `identity.verification.expired` (`Event::TYPE_IDENTITY_VERIFICATION_EXPIRED`) | Pasó `expires_at` sin que la persona la terminara. |
| `identity.verification.canceled` (`Event::TYPE_IDENTITY_VERIFICATION_CANCELED`) | La cancelaste. |

```php
use RayaCash\Event;
use RayaCash\IdentityVerification;

// $event, de Webhook::constructEvent(…), ya con la firma verificada.
$verification = $event->data->object ?? null; // siempre con person en null
if ($verification instanceof IdentityVerification) {
    if ($event->type === Event::TYPE_IDENTITY_VERIFICATION_VERIFIED) {
        // Los eventos nunca traen los datos de la persona: pedilos con la API.
        $verification = $client->identity->verifications->retrieve($verification->id);
        $customer->saveIdentity($verification->person);
    } elseif ($event->type === Event::TYPE_IDENTITY_VERIFICATION_DECLINED) {
        echo $verification->decline_reason?->code, "\n";
    }
}
```

### Embeber en tu web con Identity.js

La persona puede hacer la verificación sin salir de tu sitio. Tu servidor la crea con este SDK y tu clave secreta; tu página la abre con **Identity.js**, que no usa ninguna clave: al navegador solo llega el `id`. Identity.js se carga de dos formas, con el mismo código: **`npm install rayacash-identity`**, si tu frontend usa un bundler, o un `<script>` desde el CDN de Raya.

**1.** En tu servidor, creá la verificación y devolvele el `id` a tu página:

```php
// Tu ruta POST /verificaciones: la llama tu página cuando la persona toca «Verificarme».
$verification = $client->identity->verifications->create([
    'type' => 'document',
    'external_reference' => (string) $customer->id, // el cliente de tu sesión
]);
header('Content-Type: application/json');
echo json_encode(['id' => $verification->id]);
```

**2.** En tu página, abrila con Identity.js cuando la persona toca tu botón (`<button id="verificar" type="button">Verificarme</button>`). Con npm:

```js
import { RayaIdentity } from "rayacash-identity";

const identity = RayaIdentity();
document.querySelector("#verificar").addEventListener("click", async () => {
  const response = await fetch("/verificaciones", { method: "POST" });
  const { id } = await response.json();
  const result = await identity.open(id);
  if (result.status === "completed") {
    // la persona terminó: mostrale que estás revisando y esperá el webhook
  }
});
```

**3.** Confirmá en tu servidor. Lo que ves en el navegador es solo para la pantalla: esperá el webhook `identity.verification.verified` o consultá `retrieve($id)` antes de dar por verificada a la persona. `closed` no quiere decir que no se verificó: pudo haber seguido en otra pestaña.

- **Sin bundler,** con un `<script>` desde el CDN de Raya: `<script src="https://cdn.raya.cash/identity/v1/identity.js"></script>` deja `RayaIdentity` en `window`. Después va el mismo código, sin el `import`, en un `<script>` tuyo y después del botón. `v1` es siempre la última 1.x; para fijar una versión, `https://cdn.raya.cash/identity/v1.0.0/identity.js` con el `integrity` que publica el CHANGELOG de `rayacash-identity` y `crossorigin="anonymous"`. Nunca lo cargues desde un CDN de terceros.
- **Si tu sitio manda una Content-Security-Policy,** sumá `frame-src https://raya.cash` (y, si manda `Permissions-Policy`, `camera=(self "https://raya.cash")`). Con el `<script>`, sumá también `https://cdn.raya.cash` a `script-src`, y el código de tu página va en un archivo tuyo (lo cubre `'self'`) o con tu nonce: un `<script>` inline sin nonce no corre. Con npm, `script-src` no cambia.
- Tu página tiene que ser `https://` (`http://localhost` sirve para desarrollar). Si el navegador no deja usar la cámara dentro de tu página, Identity.js le ofrece a la persona seguir en una pestaña nueva. Sin Identity.js también funciona: mandá a la persona a `$verification->url` y usá `return_url` para que vuelva.

La referencia completa de Identidad, con Identity.js, está en https://raya.cash/api/identity.

## Raya PSP

Con [Raya PSP](https://raya.cash/api/psp) les das a los clientes de tu empresa una cuenta con un CVU a su nombre: reciben transferencias en su CVU y vos transferís en su nombre. Es solo para cuentas de empresa con Raya PSP activado: lo pedís desde [Raya PSP](https://raya.cash/dashboard/psp/customers), en el dashboard, y hasta que lo aprobemos, crear un cliente, transferir en su nombre y las demás acciones (salvo bloquear) dan `PermissionDeniedException` con `getErrorCode() === 'PSP_NOT_ACTIVATED'`. Todo va con tu clave secreta, desde tu servidor. Raya PSP todavía no está disponible en el [sandbox](#sandbox): con una clave de prueba (`raya_sk_test_…`) responde 403 `SANDBOX_NOT_SUPPORTED`. El flujo:

1. **Creás el cliente** con `$client->psp->customers->create()`: si se verificó con Raya Identity, con el `id` de su verificación; si no, con su CUIL o CUIT, su nombre y, si es una persona humana, las fotos de su DNI y de una selfie.
2. **Te avisamos cuando tiene su CVU** con el webhook `psp.customer.activated` (si no quedó `active` en el momento), y lo leés con `$client->psp->customers->retrieve()`.
3. **Transferís en su nombre** con `$client->psp->transfers->create()`, y lo que recibe en su CVU te llega como `psp.transfer.received`.
4. **Lo administrás:** `$client->psp->customers->block()` (sigue recibiendo, pero no puede enviar), `close()` (le das de baja el CVU) y `recreate()` (le das uno nuevo), y recorrés tus clientes con `$client->psp->customers->list()`.

**Tu saldo manda.** Lo que reciben tus clientes se acredita en tu cuenta y suma a tu saldo; cada cliente tiene además su saldo (`balance`), que sube con lo que recibe y baja con lo que transferís en su nombre. Para transferir en nombre de un cliente tienen que alcanzar los dos: primero tu saldo disponible (si no, `INSUFFICIENT_BALANCE`, aunque el cliente tenga saldo) y después el del cliente (si no, `CUSTOMER_INSUFFICIENT_BALANCE`). El saldo de un cliente nunca queda negativo, y el de un cliente no sirve para transferir en nombre de otro. Cada acreditación a un CVU de un cliente y cada transferencia en su nombre tienen una comisión que se descuenta de tu saldo (el `fee` de la `PspTransfer`): el saldo del cliente se mueve por el monto entero (`amount`), y entre dos clientes de tu cuenta no hay comisión. Los movimientos de tus clientes no aparecen en `$client->transfers` ni emiten `transfer.*`.

```php
use RayaCash\PspCustomer;
use RayaCash\RayaClient;

$client = new RayaClient(); // lee RAYA_SECRET_KEY

// 1. Creá el cliente con su verificación de Identidad (verified): su CUIL, su nombre y su
// sexo salen de ahí, así que no los mandás.
$pspCustomer = $client->psp->customers->create(
    [
        'identity_verification' => 'idv_3kT9vQ2mXw7Lp0aBcD4eF6gH',
        'external_reference' => 'cliente-8812', // tu id del cliente, sin datos personales
        'metadata' => ['plan' => 'pro'],
    ],
    ['idempotency_key' => $customer->psp_idempotency_key], // un UUID v4 guardado antes
);
if ($pspCustomer->status === PspCustomer::STATUS_ACTIVE) {
    echo $pspCustomer->cvu?->account, ' ', $pspCustomer->cvu?->alias, "\n"; // su CVU y su alias
} // si no, verifying o pending: te avisamos con psp.customer.activated

// 2. Su saldo, y lo que podés transferir ahora en su nombre (hasta tu saldo disponible).
$customerBalance = $client->psp->customers->retrieveBalance($pspCustomer->id);
echo $customerBalance->available, ' ', $customerBalance->transferable, "\n";

// 3. Transferí en su nombre, a un CBU, CVU o alias. La idempotency_key es obligatoria.
$pspTransfer = $client->psp->transfers->create(
    [
        'customer' => $pspCustomer->id,
        'amount' => '18350.50',
        'destination' => '0000123380736153041182',
    ],
    ['idempotency_key' => $withdrawal->idempotency_key], // guardala ANTES de llamar
);
echo $pspTransfer->status, ' ', $pspTransfer->counterparty->name, "\n"; // pending o completed
```

```php
// 4. Bloquealo (sigue recibiendo, pero no puede enviar) y levantá tu bloqueo.
$pspCustomer = $client->psp->customers->block($pspCustomer->id);
$pspCustomer = $client->psp->customers->unblock($pspCustomer->id);

// 5. Dale de baja el CVU (conserva su saldo y su historial) y, si hace falta, uno nuevo.
$pspCustomer = $client->psp->customers->close($pspCustomer->id);
$pspCustomer = $client->psp->customers->recreate($pspCustomer->id); // active, failed o pending

// 6. Tus clientes y lo que recibió uno, de lo más nuevo a lo más viejo.
$page = $client->psp->customers->list(['status' => 'active', 'limit' => 100]);
foreach ($page->autoPagingIter() as $pspCustomer) {
    echo $pspCustomer->id, ' ', $pspCustomer->balance, "\n";
}
$page = $client->psp->transfers->list(['customer' => $pspCustomer->id, 'direction' => 'inbound']);
foreach ($page->autoPagingIter() as $pspTransfer) {
    echo $pspTransfer->id, ' ', $pspTransfer->amount, ' ', $pspTransfer->counterparty->name, "\n";
}

// 7. Tu saldo y la suma de los saldos de tus clientes.
$pspBalance = $client->psp->balance->retrieve();
echo $pspBalance->available, ' ', $pspBalance->customers_balance, "\n";
```

| Método | Request | Devuelve |
|---|---|---|
| `$client->psp->customers->create([…], ['idempotency_key' => …])` | `POST /v1/psp/customers` | `PspCustomer`: `active` o `failed` (HTTP 201), `verifying` o `pending` (HTTP 202) |
| `$client->psp->customers->retrieve($customerId)` | `GET /v1/psp/customers/:id` | `PspCustomer` |
| `$client->psp->customers->list([…])` | `GET /v1/psp/customers` | `ListObject` de `PspCustomer` |
| `$client->psp->customers->retrieveBalance($customerId)` | `GET /v1/psp/customers/:id/balance` | `PspCustomerBalance` |
| `$client->psp->customers->block($customerId)` | `POST /v1/psp/customers/:id/block` | `PspCustomer`, `blocked` |
| `$client->psp->customers->unblock($customerId)` | `POST /v1/psp/customers/:id/unblock` | `PspCustomer` |
| `$client->psp->customers->close($customerId)` | `POST /v1/psp/customers/:id/close` | `PspCustomer`, `closed` |
| `$client->psp->customers->recreate($customerId)` | `POST /v1/psp/customers/:id/recreate` | `PspCustomer`: `active` o `failed` (HTTP 200), `pending` (HTTP 202) |
| `$client->psp->transfers->create([…], ['idempotency_key' => …])` | `POST /v1/psp/transfers` | `PspTransfer`, `pending` o `completed` |
| `$client->psp->transfers->retrieve($transferId)` | `GET /v1/psp/transfers/:id` | `PspTransfer` |
| `$client->psp->transfers->list([…])` | `GET /v1/psp/transfers` | `ListObject` de `PspTransfer` |
| `$client->psp->balance->retrieve()` | `GET /v1/psp/balance` | `PspBalance` |

**Crear un cliente** tiene tres formas, según cómo verificaste su identidad, y no se mezclan: si junto con `identity_verification` mandás `tax_id`, `name`, `person_type` o las fotos, `PARAMETER_INVALID`. En las tres podés sumar `external_reference` y `metadata`.

| Tu cliente | `create` recibe |
|---|---|
| Se verificó con Raya Identity | Solo `identity_verification` |
| Es una persona humana y lo verificaste vos (tu propio KYC o el de otro proveedor) | `tax_id`, `name`, `person_type` `F`, `document_front_url`, `document_back_url` y `selfie_url` |
| Es una persona jurídica | `tax_id`, `name` y `person_type` `J` |

- **Con Raya Identity**, verificalo antes con `$client->identity->verifications->create()` (ver [Identidad](#identidad)) y mandá solo su `id`, en `identity_verification`: una verificación `document` de tu cuenta, `verified`, que no usaste para otro cliente (si ya la usaste, `CUSTOMER_ALREADY_EXISTS`). Su CUIL (`tax_id`), su nombre y apellido (`name`, como figuran en el RENAPER), su sexo y su nacionalidad salen de la verificación, y es una persona humana (`F`). En general, `create` responde `201` con el cliente `active`, con su CVU y su alias. Si la verificación no tiene un CUIL válido, `PARAMETER_INVALID` con `identity_verification` en `$e->getParam()`: a ese cliente lo creás con sus datos y las fotos. Y la persona titular de tu cuenta no puede ser tu cliente (también `PARAMETER_INVALID`).
- **Con las fotos**, una persona humana que verificaste vos: `tax_id`, `name`, `person_type` `F` y las URLs `https://` del frente y del dorso de su DNI y de una selfie (`document_front_url`, `document_back_url` y `selfie_url`: JPEG o PNG, derechas y de hasta 5 MB), que bajamos y validamos contra el Registro Nacional de las Personas (RENAPER). Su sexo lo leemos del frente del DNI. `create` responde `202` con el cliente `verifying` y te avisamos el resultado con `psp.customer.activated` o `psp.customer.rejected` (el motivo, en `decline_reason->code`: por ejemplo, `document_mismatch` si el DNI no es el de `tax_id`, o `name_mismatch` si el nombre no es el del RENAPER).
- **Una persona jurídica** no lleva fotos: validamos su CUIT y su razón social contra el Registro Nacional de Sociedades (si no figura, `TAX_ID_NOT_REGISTERED`; si la razón social no coincide, `CUSTOMER_DATA_MISMATCH`, con `name` en `$e->getData()['field']`) y la revisamos antes de crear su CVU, así que responde `202`, `verifying`.
- **`create` recibe**, en este orden, `identity_verification`, `tax_id` (el CUIL o CUIT: 11 dígitos sin guiones, siempre como string), `name` (su nombre y apellido o la razón social), `person_type` (`F` o `J`), las fotos, `external_reference` (tu identificador, hasta 128 caracteres en una línea: no pongas datos personales, que al filtrar la lista viaja en la URL) y `metadata` (hasta 20 pares de texto). Responde `201` con el cliente `active` (con su CVU y su alias) o `failed`, o `202` con `verifying` o `pending`, y ahí te avisamos con `psp.customer.activated`, `psp.customer.failed` o `psp.customer.rejected`. La `idempotency_key` es opcional pero recomendada. Si ya tenés un cliente con ese CUIL o CUIT, o con esa verificación, `CUSTOMER_ALREADY_EXISTS`, con su `id` en `$e->getData()['customer']`. Antes de mandar nada fallan un parámetro que no es de la API, una `identity_verification` que no es un string y, sin ella, un `tax_id` o un `name` que no son strings; las formas y los formatos los valida la API (`PARAMETER_MISSING` o `PARAMETER_INVALID`, con el campo en `$e->getParam()`). Con PHPStan, el tipo de `$params` ya es una de las tres formas (ver [Versionado y compatibilidad](#versionado-y-compatibilidad)).
- **Los estados** (`PspCustomer::STATUS_*`): `verifying` (validamos su identidad o lo estamos revisando), `pending` (estamos creando su CVU o asignándole el alias), `active`, `blocked` (sigue recibiendo, pero no puede enviar ni recrear su CVU; `blocked_by` dice quién lo bloqueó: `account`, vos, o `raya`), `closed` (su CVU está dado de baja; conserva su saldo y su historial), `failed` (no pudimos crear su CVU) y `rejected` (no pudimos validarlo o aprobarlo: no cambia más y libera el CUIL o CUIT). Pueden sumarse valores.
- **Las acciones** van sin body, con una `idempotency_key` opcional, y devuelven el cliente actualizado: `block()` se puede desde `pending`, `active`, `closed` o `failed`, y es la única que no exige Raya PSP activado; `unblock()` levanta tu bloqueo (uno de Raya solo lo levantamos nosotros); `close()`, solo desde `active` (también con saldo, y levanta tu bloqueo), y `recreate()`, desde `closed` o `failed` y sin bloqueos: conserva su `id`, su saldo y su historial, y responde `200` con `active` o `failed`, o `202` con `pending`. Repetir una acción que ya se hizo devuelve el cliente igual. Si su estado no la permite, `ConflictException` con `getErrorCode() === 'CUSTOMER_STATUS_CONFLICT'` y su `status` y su `blocked_by` en `$e->getData()`. Desde un cliente que ya tenés: `$pspCustomer->block()`, `unblock()`, `close()` y `recreate()`.
- **`transfers->create` recibe** `customer` (el `id` del cliente), `amount` (lo que baja su saldo, en pesos, como en [Montos](#montos)) y `destination` (un CBU o CVU de 22 dígitos o un alias, siempre como string), y la `idempotency_key` es obligatoria, como en las transferencias. El cliente tiene que estar `active` (si no, `CUSTOMER_STATUS_CONFLICT`). Buscamos al titular del destino y te lo devolvemos en `counterparty`: si es una cuenta de Raya, vuelve `completed`; si no, `pending` hasta que te avisamos con `psp.transfer.sent` o `psp.transfer.failed`. Si falla o la entidad de destino la revierte, te devolvemos `amount` al saldo del cliente y al tuyo.
- **Las listas:** `customers->list()` acepta `status`, `external_reference` (coincidencia exacta), `created_gte`, `created_lt` y `limit` (no se filtra por CUIL o CUIT: sería un dato personal en la URL); `transfers->list()`, `customer`, `direction` (`inbound` u `outbound`), `status`, `created_gte`, `created_lt` y `limit`. Se recorren con `autoPagingIter()`, como la de transferencias ([Paginación](#paginación)).
- **Los errores nuevos**, con la clase de su status (ver [Errores](#errores)): `PSP_NOT_ACTIVATED` (403), `CUSTOMER_NOT_FOUND` (404: no existe o no es tuyo, también con un id que no es `pspc_…`; en `transfers->create`, con `customer` en `$e->getData()['field']`), `CUSTOMER_ALREADY_EXISTS` y `CUSTOMER_STATUS_CONFLICT` (409), y `CUSTOMER_INSUFFICIENT_BALANCE`, `CUSTOMER_DATA_MISMATCH` y `TAX_ID_NOT_REGISTERED` (422). `transferable` no tiene en cuenta el límite mensual del cliente: una transferencia a una cuenta fuera de Raya que lo supera responde `LIMIT_EXCEEDED` (422), sin descontar nada (si subís su límite desde el panel, podés reintentar con la misma `idempotency_key`).
- **Estilo global:** con `RayaCash::setApiKey($secretKey)`, `PspCustomer::create([…])`, `retrieve($id)`, `list([…])`, `retrieveBalance($id)`, `blockById($id)`, `unblockById($id)`, `closeById($id)` y `recreateById($id)` (PHP no deja tener un `block()` estático y otro de instancia), `PspTransfer::create([…], ['idempotency_key' => …])`, `retrieve($id)` y `list([…])`, y `PspBalance::retrieve()`. Hay un ejemplo en [`examples/operar-clientes-psp.php`](examples/operar-clientes-psp.php).

**Los webhooks** te avisan lo que pasa con tus clientes. Verificá la firma como en [Webhooks](#webhooks): `$event->data->object` es el `PspCustomer`, la `PspTransfer` o el `PspDocumentRequest` tal como estaba. Los elegís en [Developers › Webhooks](https://raya.cash/dashboard/developers/webhooks), en el grupo «Raya PSP», que aparece cuando tu cuenta tiene Raya PSP aprobado.

| Evento | Cuándo |
|---|---|
| `psp.customer.activated` (`Event::TYPE_PSP_CUSTOMER_ACTIVATED`) | Su CVU quedó activo: ya puede recibir transferencias. Puede llegar con `status` en `blocked`. |
| `psp.customer.updated` (`Event::TYPE_PSP_CUSTOMER_UPDATED`) | Le asignamos el alias a su CVU después de activarlo. |
| `psp.customer.failed` (`Event::TYPE_PSP_CUSTOMER_FAILED`) | No pudimos crear su CVU: podés volver a intentarlo con `recreate()`. |
| `psp.customer.rejected` (`Event::TYPE_PSP_CUSTOMER_REJECTED`) | No pudimos validarlo o aprobarlo: mirá `decline_reason->code`. |
| `psp.customer.blocked` (`Event::TYPE_PSP_CUSTOMER_BLOCKED`) | Quedó bloqueado o cambió quién lo bloqueó: sigue recibiendo, pero no puede enviar. |
| `psp.customer.unblocked` (`Event::TYPE_PSP_CUSTOMER_UNBLOCKED`) | Se levantaron sus bloqueos. |
| `psp.customer.closed` (`Event::TYPE_PSP_CUSTOMER_CLOSED`) | Se dio de baja su CVU (por vos o por Raya): su saldo y su historial se conservan. |
| `psp.transfer.received` (`Event::TYPE_PSP_TRANSFER_RECEIVED`) | Entró una transferencia a su CVU. |
| `psp.transfer.sent` (`Event::TYPE_PSP_TRANSFER_SENT`) | Se completó una transferencia que enviaste en su nombre. |
| `psp.transfer.failed` (`Event::TYPE_PSP_TRANSFER_FAILED`) | Una transferencia que enviaste en su nombre no se pudo completar o el banco la revirtió. |
| `psp.document_request.created` (`Event::TYPE_PSP_DOCUMENT_REQUEST_CREATED`) | Te pedimos documentación sobre un cliente: subila desde Negocios › Raya PSP. |
| `psp.document_request.closed` (`Event::TYPE_PSP_DOCUMENT_REQUEST_CLOSED`) | Cerramos un pedido de documentación. |

Un cliente bloqueado sigue recibiendo: te llega como `psp.transfer.received`, que puede llegar antes que `psp.customer.activated`.

```php
use RayaCash\Event;
use RayaCash\PspCustomer;
use RayaCash\PspTransfer;

// $event, de Webhook::constructEvent(…), ya con la firma verificada.
$object = $event->data->object ?? null;
if ($event->type === Event::TYPE_PSP_CUSTOMER_ACTIVATED && $object instanceof PspCustomer) {
    echo $object->id, ' ', $object->cvu?->account, "\n"; // ya puede recibir transferencias
} elseif ($event->type === Event::TYPE_PSP_TRANSFER_RECEIVED && $object instanceof PspTransfer) {
    echo $object->customer, ' recibió ', $object->amount, "\n"; // también si está bloqueado
}
```

`$client->psp` existe desde la 1.3.0. La referencia completa de Raya PSP está en https://raya.cash/api/psp.

## Facturador

Con el [Facturador](https://raya.cash/api/invoices) emitís facturas electrónicas de ARCA desde tu sistema: nos mandás el DNI de quien te compró y el total, y la emitimos con tu certificado y tu punto de venta. Es una Factura B si sos Responsable Inscripto (el total incluye el IVA del 21 %, que la factura discrimina) o una Factura C si sos monotributista (sin IVA), según la condición frente al IVA que elegiste al configurarlo. Va con tu clave secreta, desde tu servidor, y solo en tu cuenta real: cada factura es real, ante ARCA, así que el Facturador no está disponible en el [sandbox](#sandbox) (con una clave de prueba, `raya_sk_test_…`, responde 403 `SANDBOX_NOT_SUPPORTED`). El flujo:

1. **Configurás el Facturador** en [Negocios › Facturador](https://raya.cash/dashboard/invoicing), en el dashboard: tu punto de venta de ARCA (uno de tipo web services que uses solo para Raya: si otro sistema emite con el mismo, la numeración choca), tu certificado de ARCA y su clave privada, tu condición frente al IVA y el concepto (productos, servicios o productos y servicios). Verificamos la conexión con ARCA en unos segundos y, hasta que esté listo, crear una factura da `PermissionDeniedException` con `getErrorCode() === 'FACTURADOR_NOT_READY'`.
2. **Creás la factura** de cada venta con `$client->invoices->create()`: responde `202` con la factura `pending`. La `idempotency_key` es obligatoria.
3. **Te avisamos el resultado** con el webhook `invoice.issued` (ARCA la autorizó: ya tiene su número y su CAE), `invoice.rejected` (ARCA la rechazó) o `invoice.failed` (no pudimos emitirla).
4. **La leés** con `$client->invoices->retrieve()`, y recorrés tus facturas con `$client->invoices->list()`.

```php
use RayaCash\Exception\PermissionDeniedException;
use RayaCash\Invoice;
use RayaCash\RayaClient;

$client = new RayaClient(); // lee RAYA_SECRET_KEY

// 2. La factura de una venta: el DNI de quien te compró (como texto) y el total, en pesos.
// La idempotency_key es obligatoria: guardala con la venta ANTES de llamar.
try {
    $invoice = $client->invoices->create(
        ['dni' => '12345678', 'amount' => 15000, 'metadata' => ['pedido' => '1042']],
        ['idempotency_key' => $order->invoice_idempotency_key], // un UUID v4 guardado antes
    );
} catch (PermissionDeniedException $e) {
    if ($e->getErrorCode() === 'FACTURADOR_NOT_READY') {
        echo 'Tu Facturador no está listo: ', $e->getData()['reason'] ?? '', "\n";
    }
    throw $e;
}
echo $invoice->id, ' ', $invoice->status, "\n"; // pending: te avisamos con invoice.*

// 4. Al recibir invoice.issued (o más tarde): su número y su CAE.
$invoice = $client->invoices->retrieve($invoice->id);
if ($invoice->status === Invoice::STATUS_ISSUED) {
    // 00005-00000128 CAE 76543210987654
    printf("%05d-%08d CAE %s\n", $invoice->point_of_sale, $invoice->number, $invoice->cae);
}

// Tus facturas emitidas de un mes, de la más nueva a la más vieja.
$page = $client->invoices->list([
    'status' => 'issued',
    'created_gte' => '2026-11-01T00:00:00-03:00',
    'created_lt' => '2026-12-01T00:00:00-03:00',
]);
foreach ($page->autoPagingIter() as $invoice) {
    echo $invoice->number, ' ', $invoice->amount, ' ', $invoice->cae, "\n";
}
```

| Método | Request | Devuelve |
|---|---|---|
| `$client->invoices->create([…], ['idempotency_key' => …])` | `POST /v1/invoices` | `Invoice`, `pending` (HTTP 202) |
| `$client->invoices->retrieve($invoiceId)` | `GET /v1/invoices/:id` | `Invoice` |
| `$client->invoices->list([…])` | `GET /v1/invoices` | `ListObject` de `Invoice` |

- **`create` recibe** `dni` (el DNI de quien te compró, de 6 a 8 dígitos, siempre como string: `'12345678'`; si viene con puntos o con ceros adelante, se los sacamos), `amount` (el total, en pesos, como en [Montos](#montos)) y `metadata` (hasta 20 pares de texto), nada más: el tipo de factura, el punto de venta y el concepto salen de tu Facturador. La `idempotency_key` es obligatoria, como en las transferencias: guardala con la venta antes de llamar y reusala en cada reintento, así nunca se emiten dos facturas por una venta. Antes de mandar nada fallan, con `\TypeError`, un parámetro que no es de la API, un `dni` que no es un string (como un número, que es lo que suele devolver una columna `INT` de tu base), una `metadata` que no es un array asociativo y un `amount` que no es un número; los dígitos del `dni` los valida la API (`PARAMETER_INVALID`, con `dni` en `$e->getParam()`).
- **El total:** en una Factura B, `amount` incluye el IVA del 21 %, que la factura discrimina en `net_amount` (el neto) y `vat_amount` (el IVA): los dos suman `amount`, al centavo. En una Factura C, `net_amount` es `amount` y `vat_amount` viene en `null`. En una Factura B, `amount` es de al menos `0.03` (con `0.01` o `0.02` el IVA da cero; una C acepta desde `0.01`): con menos, `create` tira `InvalidRequestException` con `PARAMETER_INVALID`, `amount` en `$e->getParam()` y el mensaje «amount tiene que ser de al menos 0.03 en una Factura B: con menos, el IVA del 21 % da cero y ARCA la rechaza.»
- **Los estados** (`Invoice::STATUS_*`): `pending` (la estamos emitiendo; si ARCA no responde, seguimos hasta confirmar el resultado), `issued` (ARCA la autorizó: tiene `number`, `cae`, `cae_expires_on` e `issued_on`), `rejected` (ARCA la rechazó: no se emitió) y `failed` (no pudimos emitirla y no quedó registrada en ARCA). Dala por emitida solo con `issued`. Pueden sumarse valores.
- **Por qué no se emitió**, en `failure_reason->code` (`Invoice::FAILURE_CODE_*`): `arca_rejected` (la rechazó ARCA), `facturador_not_ready` (tu Facturador no estaba listo para emitirla: revisalo en Negocios › Facturador), `not_issued` (no pudimos emitirla), `numbering_conflict` (otro sistema emitió comprobantes con el mismo punto de venta: usá uno solo para Raya) y `account_unavailable` (tu cuenta no puede emitir facturas en este momento: escribinos a soporte@raya.cash). Salvo con `account_unavailable`, después creá la factura de nuevo, con una `idempotency_key` nueva. `arca_messages` trae los errores y las observaciones de ARCA tal cual (`type`, `error` u `observation`; `code` y `message`): una emitida también puede traer observaciones.
- **`FACTURADOR_NOT_READY`** (403, en `create`): tu Facturador todavía no puede emitir. El motivo, en `$e->getData()['reason']`: `not_configured` (todavía no lo configuraste), `checking` (estamos verificando la conexión con ARCA: probá de nuevo en unos segundos), `action_required` (hay algo para resolver: mirá su estado en el dashboard), `certificate_expired` (venció tu certificado: cargá uno nuevo) o `disabled` (lo desactivaste).
- **La lista** acepta `status`, `created_gte`, `created_lt`, `limit` y `cursor` (el `next_cursor` de la página anterior; no se filtra por DNI: sería un dato personal en la URL), y se recorre con `autoPagingIter()`, como la de transferencias ([Paginación](#paginación)). Una factura que no existe o no es tuya da `INVOICE_NOT_FOUND` (404, `NotFoundException`).
- **Estilo global:** con `RayaCash::setApiKey($secretKey)`, `Invoice::create([…], ['idempotency_key' => …])`, `Invoice::retrieve($id)` e `Invoice::list([…])`. Hay un ejemplo en [`examples/emitir-una-factura.php`](examples/emitir-una-factura.php).

**Los webhooks** te avisan el resultado de cada factura. Verificá la firma como en [Webhooks](#webhooks): `$event->data->object` es la `Invoice` tal como quedó. Los elegís en [Developers › Webhooks](https://raya.cash/dashboard/developers/webhooks), en el grupo «Facturador», que aparece cuando tu cuenta puede usar el Facturador.

| Evento | Cuándo |
|---|---|
| `invoice.issued` (`Event::TYPE_INVOICE_ISSUED`) | ARCA autorizó una factura que creaste y le asignó su CAE. |
| `invoice.rejected` (`Event::TYPE_INVOICE_REJECTED`) | ARCA rechazó una factura que creaste: no se emitió. |
| `invoice.failed` (`Event::TYPE_INVOICE_FAILED`) | No pudimos emitir una factura que creaste: no quedó registrada en ARCA. |

```php
use RayaCash\Event;
use RayaCash\Invoice;

// $event, de Webhook::constructEvent(…), ya con la firma verificada.
$object = $event->data->object ?? null;
if ($event->type === Event::TYPE_INVOICE_ISSUED && $object instanceof Invoice) {
    echo $object->metadata['pedido'] ?? '', ' ', $object->number, ' ', $object->cae, "\n";
} elseif ($object instanceof Invoice && $object->failure_reason !== null) {
    echo 'No se emitió: ', $object->failure_reason->code, "\n"; // invoice.rejected o .failed
}
```

`$client->invoices` existe desde la 1.4.0. La referencia completa del Facturador está en https://raya.cash/api/invoices.

## Sandbox

Un sandbox es una cuenta aparte de tu cuenta real, solo para probar: cobrás con la misma API y el mismo SDK, simulás la transferencia de quien paga y te llegan los webhooks, sin mover plata. Si en el menú de tu perfil del dashboard aparece «Crear sandbox» o «Sandboxes», tu cuenta lo tiene: creá uno desde ahí (hasta 5 por cuenta). Si no aparece, tu cuenta todavía no lo tiene.

- **Las claves de prueba:** cada sandbox nace con su clave secreta de prueba (`raya_sk_test_…`) y su clave pública de prueba (`raya_pk_test_…`), en Developers › API Keys del sandbox. El cliente acepta tu clave secreta (`raya_sk_live_…`) o el `access_token` de una cuenta conectada (`raya_at_live_…`), y sus pares de prueba (`raya_sk_test_…` y `raya_at_test_…`), con la misma `api_base`: la clave decide el entorno. Tu código es el mismo; cambia la clave.
- **Los pagos de prueba:** `payments->create()` devuelve un pago con un CVU de prueba (empieza con `00000002` y no es de ninguna cuenta), el alias `sandbox.no.transferir` y una `checkout_url` en `https://raya.cash/sandbox/pay/<id>`, la página de pago con el botón «Simular transferencia» (por el monto exacto, o el que elijas en un pago de monto abierto; la puede usar cualquiera que tenga el link). Nunca le transfieras plata a esos datos. Vence a los 60 minutos.

```php
use RayaCash\Payment;
use RayaCash\RayaClient;

$client = new RayaClient(); // con RAYA_SECRET_KEY en la clave secreta de prueba (raya_sk_test_…)

$payment = $client->payments->create(['amount' => 2500, 'description' => 'Pedido 1043']);
echo $payment->bank_transfer->alias, "\n"; // sandbox.no.transferir: no le transfieras nada

// Lo que en tu cuenta real hace quien paga: la transferencia, simulada por el monto exacto.
$payment = $client->testHelpers->payments->simulateTransfer($payment->id);
if ($payment->status === Payment::STATUS_SUCCEEDED) {
    // como en tu cuenta real: te llega el webhook payment.succeeded, con livemode en false
}

// Con otro monto: menos que el pago lo deja failed (amount_mismatch); igual o más, succeeded.
$payment = $client->payments->create(['amount' => 2500]);
$payment = $client->testHelpers->payments->simulateTransfer($payment->id, ['amount' => 1000]);
echo $payment->status, ' ', $payment->failure_code, "\n"; // failed amount_mismatch

$balance = $client->balance->retrieve(); // tu saldo de prueba: sube al simular
```

| Método | Request | Devuelve |
|---|---|---|
| `$client->testHelpers->payments->simulateTransfer($paymentId, ['amount' => …])` | `POST /v1/test/payments/:id/simulate_transfer` | El `Payment`, o el `ConnectOrder` si el id es el de un pago de Raya Connect |
| `Payment::simulateTransfer($paymentId, ['amount' => …])` (estilo global) | `POST /v1/test/payments/:id/simulate_transfer` | Lo mismo |

- **`simulateTransfer()`** recibe el id de un pago de prueba `pending` y, si querés, `amount`: lo que se simula recibir, en pesos, como en [Montos](#montos). Sin `amount`, el monto exacto: el pago queda `succeeded`. Con menos, `failed`, con `failure_code` en `amount_mismatch` (en un sandbox no se devuelve solo: en tu cuenta real, sí); con más, `succeeded`, con lo simulado en `amount_received`. En un pago de [monto abierto](#monto-abierto), `amount` es obligatorio (sin él, `InvalidRequestException` con `getErrorCode() === 'PARAMETER_MISSING'`) y cualquier monto lo deja `succeeded`, con `amount` y `amount_received` en lo simulado. Devuelve el objeto según su `object`: distinguí un `Payment` de un `ConnectOrder` con `instanceof`. También podés simular (y reembolsar) desde «Pagos» en el dashboard del sandbox.
- **No lleva `Idempotency-Key`** y sus opciones no aceptan `idempotency_key`: un pago se simula una sola vez. Uno que ya no está `pending` (simulado, reembolsado o vencido) da `ConflictException` con `getErrorCode() === 'PAYMENT_NOT_PENDING'` y su estado en `$e->getData()['status']`: si te pasa al reintentar después de un corte de red, el pago ya se simuló (consultalo con `payments->retrieve()`; una orden de Raya Connect, con `$connected->connect->orders->retrieve()` y el `access_token` de prueba). Un id que no es de tu sandbox da `NotFoundException` con `PAYMENT_NOT_FOUND`.
- **Solo en un sandbox:** con tu clave real, `testHelpers` da `PermissionDeniedException` con `getErrorCode() === 'SANDBOX_ONLY'`. No lo dejes en el código de producción.
- **El saldo y los reembolsos:** `$client->balance->retrieve()` da tu saldo de prueba, que sube al simular, en el acto, por lo recibido. `payments->refund()` devuelve todo al instante, sin pasar por el banco ni mirar el saldo, hasta 30 días después de `paid_at`, y te llega `payment.refunded`.
- **Los webhooks:** cada sandbox tiene sus propios destinos (hasta 3, en Developers › Webhooks del sandbox), con 3 intentos por entrega, y solo emite `payment.*`, `connect.order.*` y el `webhook.test` de «Enviar evento de prueba». Sus eventos traen `$event->livemode` en `false`; los de tu cuenta real, en `true`. La firma se verifica igual, con el secreto (`whsec_…`) de ese destino. Creá el destino antes de simular: cada destino recibe solo los eventos que ocurren después de crearlo, así que los de un pago que simulaste antes no le llegan ni se pueden reenviar. Para probar en tu máquina sin publicar una URL, usá rayacash-cli (necesita Node.js 22 o más nuevo): copiá a `RAYA_WEBHOOK_SECRET` el secreto de tu máquina que muestra `npx rayacash-cli listen --print-secret` y abrí la escucha con `npx rayacash-cli listen --forward-to localhost:8000/webhooks/raya` (toma la clave secreta de prueba de la variable `RAYA_SECRET_KEY` de esa terminal, no de tu `.env`, o de `npx rayacash-cli login`): le reenvía a tu servidor los eventos del sandbox que ocurren con la escucha abierta, firmados con ese secreto.
- **Los merchants:** `payments->merchants` funciona igual que en tu cuenta real, pero al instante y sin verificar el descriptor: el merchant queda `active` en el momento, y crearlo o cambiarle el descriptor nunca da `DESCRIPTOR_REJECTED` ni `BANK_UNAVAILABLE`. Un pago con `merchant` sale con el mismo CVU de prueba que los demás y lleva igual su `merchant`. Nosotros nunca desactivamos un merchant de un sandbox. Las altas tienen su propio tope diario.
- **Los límites:** el sandbox tiene sus propios límites de requests y un tope diario de pagos de prueba. Pasados, la API responde 429 `RATE_LIMITED` con `Retry-After`, como en tu cuenta real.
- **Lo que todavía no está disponible en el sandbox:** las transferencias (`transfers`), los payouts (`connect->payouts`), los [links de pago](#links-de-pago) (`products` y `paymentLinks`), Identidad, Raya PSP (`psp`) y el Facturador (`invoices`, que emite facturas reales ante ARCA): con una clave de prueba responden 403 `SANDBOX_NOT_SUPPORTED`. Las [cuentas dedicadas](#cuentas-dedicadas) (`dedicatedAccounts`) todavía no están disponibles en el sandbox: responden lo mismo, como la [conciliación](#conciliación) (`reconciliations`), que solo consulta: probala con la clave secreta de tu cuenta (`raya_sk_live_…`). Raya.js todavía no acepta la clave pública de prueba.
- **Al pasar a tu cuenta real:** cambiá la clave por la real (`raya_sk_live_…`, que creás con verificación facial o desde tu teléfono), sacá `testHelpers`, configurá tu negocio en Configuración › Negocio y volvé a crear tus destinos de webhooks (en `RAYA_WEBHOOK_SECRET`, el secreto del destino de tu cuenta real), tus apps y tus merchants (los `mch_…` del sandbox no existen en tu cuenta real: darían `MERCHANT_NOT_FOUND`): lo del sandbox no pasa a tu cuenta real. Ahí cada pago `pending` tiene su propio CVU y su alias, un pago de menos se devuelve solo (queda `refunded`), lo cobrado se suma a tu saldo cuando se liquida y un reembolso puede fallar por saldo (`INSUFFICIENT_BALANCE`).

### Raya Connect con usuarios de prueba

En el sandbox recorrés el flujo de [Raya Connect](#raya-connect) entero, sin una segunda cuenta de Raya:

1. **La app:** creala en Developers › Apps del sandbox. Su `client_secret` es de prueba (`raya_cs_test_…`) y lo ves una sola vez, como el real.
2. **Los usuarios de prueba:** crealos en «Usuarios de prueba», en el dashboard del sandbox (hasta 20). Cada uno tiene un email `…@sandbox.raya.cash`, una contraseña (la ves y la copiás desde ahí) y los datos de una persona ficticia.
3. **La conexión:** abrí tu link de autorización e ingresá con el email y la contraseña del usuario de prueba. Al canjear el `code` con el `client_secret` de prueba, `$client->oauth->token(…)` te da su `access_token` de prueba (`raya_at_test_…`) y su `user_id`.
4. **Los pagos a su nombre:** con ese token, `users->retrieve('me')` y `connect->orders` andan como con uno real. Para simular la transferencia de una orden, usá la clave secreta de prueba del sandbox (la de la cuenta dueña de la app; con el `access_token` no se puede) y el `id` de la orden: devuelve el `ConnectOrder`. Para consultarla o reembolsarla, volvé al cliente con el `access_token` (`$connected->connect->orders`). Lo recibido menos `fee` va al saldo de prueba del usuario de prueba y `fee`, al de tu sandbox.

```php
use RayaCash\ConnectOrder;
use RayaCash\RayaClient;

// El access_token de prueba del usuario de prueba (raya_at_test_…), de oauth->token.
$connected = new RayaClient($token->access_token);
$connectOrder = $connected->connect->orders->create([
    'items' => [['title' => 'Pedido 7', 'quantity' => 1, 'unit_price' => 1500]],
    'fee' => 10,
]);

// La transferencia, con la clave secreta de prueba del sandbox (la cuenta dueña de la app).
$client = new RayaClient(); // RAYA_SECRET_KEY: raya_sk_test_…
$connectOrder = $client->testHelpers->payments->simulateTransfer($connectOrder->id);
if ($connectOrder instanceof ConnectOrder) {
    echo $connectOrder->status, ' ', $connectOrder->net_amount, "\n"; // succeeded 1490
}
```

Las apps de un sandbox solo se conectan con los usuarios de prueba de ese sandbox: una cuenta real no se puede conectar a una app de un sandbox, y un usuario de prueba no se conecta a una app real. Rotar la contraseña de un usuario de prueba o desconectarlo desde el dashboard todavía no se puede.

## Tests de tu integración

Para probar tu código sin llamar a la API, usá un `http_client` falso: no sale nada a la red.

```php
use RayaCash\HttpClient\HttpClientInterface;
use RayaCash\HttpClient\Request;
use RayaCash\HttpClient\Response;
use RayaCash\RayaClient;

$fakeHttpClient = new class implements HttpClientInterface {
    public function send(Request $request): Response
    {
        assert(parse_url($request->url, PHP_URL_PATH) === '/v1/balance');

        return new Response(
            200,
            ['Content-Type' => 'application/json'],
            '{"object":"balance","available":1500,"currency":"ARS"}',
        );
    }
};

$client = new RayaClient('raya_sk_live_test', ['http_client' => $fakeHttpClient]);
assert($client->balance->retrieve()->available === 1500);
```

`assert()` corre con `zend.assertions = 1`, como en desarrollo; con PHPUnit, usá `self::assertSame()`. Con el estilo global, pasalo con `RayaCash::setHttpClient($fakeHttpClient)` y llamá a `RayaCash::reset()` entre tests. Para simular un corte, tirá `TransportException::network('…')` o `TransportException::timeout()` desde `send()`: el SDK la convierte en `ApiConnectionException` y reintenta, así que en tus tests usá `'max_network_retries' => 0` para no esperar.

Para probar tu endpoint de webhooks, firmá el body con `WebhookSignature::generateHeader($body, $secret)` y mandalo en el header `Raya-Signature`. Para armar objetos sin hacer requests: `Payment::constructFrom(['object' => 'payment', 'id' => '…', 'status' => 'succeeded'])`.

El `http_client` falso prueba tu código sin red; el flujo real (cobrar, simular la transferencia y recibir los webhooks y, con una app, autorizar y canjear el `code`) se prueba en un [sandbox](#sandbox), si tu cuenta lo tiene.

## Configuración avanzada

```php
use RayaCash\HttpClient\CurlClient;
use RayaCash\RayaClient;

$client = new RayaClient([
    'api_key' => 'raya_sk_live_…',
    'api_base' => 'https://api.raya.cash', // https:// (o http://localhost para desarrollo)
    'timeout' => 65, // segundos por intento
    'max_network_retries' => 2,
    // El tuyo, por ejemplo con un proxy o un certificado propio: no lo cerramos.
    'http_client' => new CurlClient([
        CURLOPT_PROXY => 'http://proxy.interno:3128',
        CURLOPT_CAINFO => '/etc/ssl/certs/mi-ca.pem',
    ]),
    'app_info' => ['name' => 'mi-plugin', 'version' => '1.2.0', 'url' => 'https://plugin.example'],
]);
```

- **Proxies y certificados:** pasá un `CurlClient` con opciones de curl (`CURLOPT_PROXY`, `CURLOPT_CAINFO`…). Las que maneja el SDK (URL, método, headers, body, timeouts y redirects) no se aceptan, y apagar la verificación TLS o `CURLOPT_VERBOSE` (escribe el header `Authorization`, con la clave entera) tampoco: para ver las requests, usá `RAYA_LOG=debug`, y para un problema de conexión, `curl -v https://api.raya.cash` en la terminal. Tus opciones pueden llevar la contraseña del proxy: no aparecen en `var_dump()` ni (desde PHP 8.2) en las trazas, y un `CurlClient` no se serializa. libcurl también respeta `https_proxy`. En Windows, si ves `curl 60` o `curl 77`, falta el certificado de CA: configurá `curl.cainfo` en tu `php.ini` o pasá `CURLOPT_CAINFO`. Para usar otra librería HTTP, implementá `HttpClientInterface`: el método de cada request (`GET`, `POST` o `DELETE`) viene en `$request->method`.
- **`app_info`:** identifica tu plugin en el `User-Agent` (`rayacash-php/1.8.0 … mi-plugin/1.2.0`), que ves en [Developers › Logs](https://raya.cash/dashboard/developers/logs). En el estilo global: `RayaCash::setAppInfo('mi-plugin', version: '1.2.0')`.
- **Logging:** con `RAYA_LOG=info` (o `RayaCash::setLog('info')`) ves cada request, su status, su `request_id` y los reintentos en STDERR (en la consola) o en el `error_log()` de PHP (en FPM o Apache); con `debug`, también la query y la idempotency key. Con `RayaCash::setLogger($logger)`, un logger PSR-3 (Monolog, el de Laravel, el de Symfony) recibe cada línea, aunque no haya `RAYA_LOG`. Nunca logueamos la clave ni los bodies.
- **Cerrar:** `$client->close()` suelta la conexión, para workers largos (Octane, un consumidor de colas). Se puede llamar más de una vez y el cliente sigue usable: la próxima request abre otra. El `http_client` que pasaste no se toca.
- **Endpoints nuevos:** si la API suma un endpoint antes que el SDK, usá `$client->rawRequest('get', '/v1/…', params: […])`, `$client->rawRequest('post', '/v1/…', body: […])` o `$client->rawRequest('delete', '/v1/…')`: tiene la misma autenticación, reintentos y errores. El `body` y la `idempotency_key` van solo en un POST.
- **Estilo global:** `RayaCash::setApiBase()`, `setTimeout()`, `setMaxNetworkRetries()`, `setHttpClient()`, `setAppInfo()`, `setLog()` y `setLogger()` (cada uno con su `get…()`, salvo la clave), y `RayaCash::reset()`, que vuelve todo a los valores de fábrica.

## Seguridad

- **La clave secreta va solo en tu servidor**, leída de una variable de entorno o de la configuración de tu framework. Nunca en el navegador, en una app mobile ni en el repositorio. Para cobrar desde el navegador está [Raya.js](https://raya.cash/raya-js), con la clave pública.
- El SDK rechaza la clave pública (`raya_pk_…`) sin mandar nada, nunca la muestra completa (`var_dump($client)` y `print_r($client)` la enmascaran, y no aparece en `var_export()` ni en `json_encode()`) y nunca sigue redirects. Un `RayaClient` no se deja serializar.
- Cada parámetro del SDK que puede llevar la clave está marcado con `#[\SensitiveParameter]`: desde PHP 8.2, no aparece en las trazas de los errores. En PHP 8.1, dejá `zend.exception_ignore_args = On` (el valor de `php.ini-production`), así las trazas no muestran argumentos.
- Si la clave se filtró, rotala en Developers › API Keys con vencimiento «Ahora»: la anterior deja de funcionar al instante.
- Podés **restringir** la clave secreta, al crearla o al rotarla en Developers › API Keys: que solo funcione desde las IPs de tus servidores (IPv4 e IPv6, sueltas o en rangos; si tu servidor tiene IPv6, cargá también esa) y que solo transfiera a cuentas del mismo titular. Desde otra IP, cualquier llamada da `PermissionDeniedException` con `getErrorCode() === 'API_KEY_IP_NOT_ALLOWED'` (la IP que vimos, en `$e->getData()['ip']`; `$e->getData()` es `null` si no pudimos determinarla); una transferencia o un payout a otro titular, `PermissionDeniedException` con `getErrorCode() === 'API_KEY_DESTINATION_NOT_ALLOWED'`. Aparte de la clave, Raya puede configurar tu cuenta para que solo transfiera a cuentas del mismo titular: ahí una transferencia o un payout a otro titular da `PermissionDeniedException` con `getErrorCode() === 'ACCOUNT_DESTINATION_NOT_ALLOWED'`, con cualquier clave (rotarla no lo cambia). Las claves de prueba nunca son restringidas. No cargues la IP de una VPN ni de un servicio que la comparte con otros usuarios (por ejemplo, WARP o Zero Trust de Cloudflare sin una IP de salida dedicada): si la clave se filtra, cualquiera que salga por esa IP podría usarla. Ver [Claves restringidas](https://raya.cash/api/authentication/restricted-keys).
- **En una app:** el `client_secret` y los `access_token` de las cuentas conectadas son secretos como la clave: guardalos solo en tu servidor. Si el `client_secret` se filtró, regeneralo en Developers › Apps (el anterior deja de valer); si se filtró un `access_token`, la cuenta puede desconectar tu app desde Configuración › Apps externas o volver a autorizarla (el token anterior muere). El SDK enmascara los `access_token` como a la clave, pero el `client_secret` viaja en el body de `oauth->token`: con las trazas con argumentos (`zend.exception_ignore_args = Off`, el valor de desarrollo), la traza de un error de la API en esa llamada incluye la request con su body; con el valor de producción (`On`), no.
- **En Identidad,** `person` y las imágenes son datos personales de quien se verifica: usalos solo para lo que esa persona aceptó, guardá lo mínimo y no los escribas en logs (`print_r($verification)` los muestra). Los eventos nunca traen `person`. En el navegador va Identity.js, que no usa ninguna clave: solo el `id` de la verificación, que conviene darle solo a la persona que se tiene que verificar.
- **En Raya PSP,** el CUIL o CUIT, el nombre y las fotos del DNI y la selfie de tus clientes son datos personales: no los pongas en `external_reference` ni en `metadata` (`external_reference` viaja en la URL al filtrar la lista) y no los escribas en logs (`print_r($pspCustomer)` los muestra).
- **En el Facturador,** el certificado y la clave privada de ARCA se cargan solo en el dashboard (Negocios › Facturador): nunca pasan por la API ni por el SDK. El DNI de quien te compró es un dato personal: no lo pongas en `metadata` y no lo escribas en logs (`print_r($invoice)` lo muestra).
- **En las cuentas dedicadas,** `payer` (el nombre, el CUIL o CUIT y la cuenta de quien transfirió, en los eventos de sus transferencias) son datos personales: guardá lo mínimo y no los escribas en logs (`print_r($event)` los muestra).
- **En la conciliación,** `transfer->payer_name` (el nombre de quien te transfirió) y, en `listed`, los datos de quien te pagó (`payer` o `counterparty`) son datos personales: guardá lo mínimo y no los escribas en logs (`print_r($reconciliation)` los muestra).
- Las requests que hacés con la clave secreta quedan 30 días en [Developers › Logs](https://raya.cash/dashboard/developers/logs).

## Versionado y compatibilidad

- [Semver](https://semver.org/lang/es/): los cambios incompatibles solo llegan en una versión mayor (`2.0.0`). Las menores (`1.1.0`) suman cosas sin romper nada y las de parche (`1.0.1`) corrigen errores. Todo queda anotado en el [CHANGELOG](CHANGELOG.md).
- La API puede sumar campos, valores de enums, eventos, códigos de error y endpoints. El SDK los deja pasar: tu código tiene que ignorar lo que no conoce.
- PHP 8.1 a 8.5. Cada objeto declara sus campos (`@property-read`) y cada método, la forma de sus arrays: tu IDE y PHPStan conocen los campos (los estados son uniones de literales, como `'pending'|'succeeded'|…`, y pueden sumarse valores) y PHPStan avisa si `transfers->create`, `psp->transfers->create` o `invoices->create` van sin `idempotency_key`, o si los parámetros de `psp->customers->create` no son una de sus tres formas: para tipar los tuyos, importá `PspCustomerCreateParams` de `RayaCash\Service\PspCustomerService` con `@phpstan-import-type` (y, para un link de pago, `PaymentLinkCreateParams` de `RayaCash\Service\PaymentLinkService`).

## Desarrollo

```bash
scripts/dev.sh test        # tests en PHP 8.4, con Docker y sin red (nunca llaman a la API)
scripts/dev.sh matrix      # los tests en PHP 8.1, 8.2, 8.3, 8.4 y 8.5
scripts/dev.sh lint        # formato PER-CS (php-cs-fixer) y 100 columnas
scripts/dev.sh analyse     # PHPStan al nivel máximo y los tipos de la API pública
scripts/dev.sh coverage    # cobertura mínima del 95 % (líneas, ramas y funciones)
scripts/dev.sh package     # composer validate, la versión y el paquete instalado en limpio
scripts/dev.sh all         # todo lo anterior
```

Solo necesitás Docker: cada versión de PHP tiene su imagen y su `vendor/` (en un volumen), y los tests corren con `--network none`. `scripts/dev.sh help` lista el resto de los comandos. Con PHP y Composer instalados, también andan `composer test`, `composer lint` y `composer analyse`. Los ejemplos de [`examples/`](examples) cargan `vendor/autoload.php`: desde este repo, corré `composer install` antes.

Para publicar una versión: actualizá `RayaCash::VERSION` (en `src/RayaCash.php`), el CHANGELOG y la línea de la versión de este README (`composer check:version` comprueba que digan lo mismo), y creá un release `vX.Y.Z` en GitHub sobre el commit con el CI en verde. Packagist toma el tag solo, sin tokens, y el workflow `release.yml` corre los tests y verifica que el tag sea la versión.

---

Referencia de la API: https://raya.cash/api · Soporte: soporte@raya.cash

Raya Cash S.A
