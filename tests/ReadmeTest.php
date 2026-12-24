<?php

declare(strict_types=1);

namespace RayaCash\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use RayaCash\Balance;
use RayaCash\ConnectOrder;
use RayaCash\ConnectPayout;
use RayaCash\DedicatedAccount;
use RayaCash\DedicatedAccountTransfer;
use RayaCash\Event;
use RayaCash\Exception\ApiConnectionException;
use RayaCash\Exception\AuthenticationException;
use RayaCash\Exception\InvalidRequestException;
use RayaCash\Exception\RayaException;
use RayaCash\Exception\SignatureVerificationException;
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
use RayaCash\RayaClient;
use RayaCash\RayaObject;
use RayaCash\Reconciliation;
use RayaCash\Service\PaymentLinkService;
use RayaCash\Service\ProductService;
use RayaCash\Tests\Support\Fixtures;
use RayaCash\Tests\Support\TestCase;
use RayaCash\Transfer;
use RayaCash\User;
use RayaCash\WebhookSignature;

/**
 * Los ejemplos del README, de examples/ y de scripts/, como test_readme.py en Python y
 * readme.test.ts en Node: cada bloque ```php compila, el de «Tests de tu integración» corre de
 * verdad (sin red: usa un cliente HTTP falso) y lo que nombran del SDK existe.
 */
final class ReadmeTest extends TestCase
{
    /** El cliente falso del único bloque que corre (como `fetch: fakeFetch` en Node). */
    private const OFFLINE_MARKER = '$fakeHttpClient';

    /** Identity.js con un <script>, desde el CDN de Raya: v1 es siempre la última 1.x. */
    private const IDENTITY_JS_SCRIPT = '<script src="https://cdn.raya.cash/identity/v1/'
        . 'identity.js"></script>';

    /**
     * Qué es cada variable en los bloques del README y en examples/: así se comprueba que los
     * métodos y los campos que usan existen ($e es cualquier excepción del SDK y $object, el
     * data->object de un evento).
     */
    private const VARIABLES = [
        'client' => [RayaClient::class],
        'connected' => [RayaClient::class],
        'balance' => [Balance::class],
        'payment' => [Payment::class],
        'transfer' => [Transfer::class],
        'deposit' => [Transfer::class],
        'token' => [OAuthToken::class],
        'user' => [User::class],
        'connectOrder' => [ConnectOrder::class],
        'connectPayout' => [ConnectPayout::class],
        'verification' => [IdentityVerification::class],
        'files' => [IdentityVerificationFiles::class],
        'pspCustomer' => [PspCustomer::class],
        'customerBalance' => [PspCustomerBalance::class],
        'pspTransfer' => [PspTransfer::class],
        'pspBalance' => [PspBalance::class],
        'invoice' => [Invoice::class],
        'message' => [Invoice\ArcaMessage::class],
        'merchant' => [Merchant::class],
        'product' => [Product::class],
        'paymentLink' => [PaymentLink::class],
        'orderLink' => [PaymentLink::class],
        'dedicatedAccount' => [DedicatedAccount::class],
        'reconciliation' => [Reconciliation::class],
        // El objeto donde ya está una transferencia conciliada ($reconciliation->listed).
        'listed' => [Payment::class, Transfer::class, DedicatedAccountTransfer::class],
        'object' => [
            Payment::class,
            Transfer::class,
            ConnectOrder::class,
            PspCustomer::class,
            PspTransfer::class,
            PspDocumentRequest::class,
            Invoice::class,
            DedicatedAccount::class,
            DedicatedAccountTransfer::class,
        ],
        'page' => [ListObject::class],
        'event' => [Event::class],
        'e' => [
            RayaException::class,
            ApiConnectionException::class,
            AuthenticationException::class,
            InvalidRequestException::class,
            SignatureVerificationException::class,
        ],
    ];

    /**
     * Las variables de los ejemplos que no son del SDK (tu pedido, el request de tu framework…):
     * no se miran. Una que no está acá ni en VARIABLES falla: así ninguna queda sin mirar.
     */
    private const FOREIGN = [
        'this',
        'request',
        'middleware',
        'article',
        'order',
        'payout',
        'refund',
        'start',
        'today',
        'account',
        'customer',
        'withdrawal',
    ];

    /** Los 7 códigos de error de Raya PSP: van en la tabla de «Errores». */
    private const PSP_CODES = [
        'PSP_NOT_ACTIVATED',
        'CUSTOMER_NOT_FOUND',
        'CUSTOMER_ALREADY_EXISTS',
        'CUSTOMER_STATUS_CONFLICT',
        'CUSTOMER_INSUFFICIENT_BALANCE',
        'CUSTOMER_DATA_MISMATCH',
        'TAX_ID_NOT_REGISTERED',
    ];

    /** Los 12 eventos de Raya PSP: van en «Webhooks». */
    private const PSP_EVENTS = [
        'psp.customer.activated',
        'psp.customer.updated',
        'psp.customer.failed',
        'psp.customer.rejected',
        'psp.customer.blocked',
        'psp.customer.unblocked',
        'psp.customer.closed',
        'psp.transfer.received',
        'psp.transfer.sent',
        'psp.transfer.failed',
        'psp.document_request.created',
        'psp.document_request.closed',
    ];

    /** Los 2 códigos de error del Facturador: van en la tabla de «Errores». */
    private const FACTURADOR_CODES = ['FACTURADOR_NOT_READY', 'INVOICE_NOT_FOUND'];

    /** Los 2 códigos de las claves restringidas: van en «Errores» y en «Seguridad». */
    private const RESTRICTED_KEY_CODES = [
        'API_KEY_IP_NOT_ALLOWED',
        'API_KEY_DESTINATION_NOT_ALLOWED',
    ];

    /** Los 3 códigos de error de los merchants: van en «Errores» y en «Merchants». */
    private const MERCHANT_CODES = [
        'MERCHANT_NOT_FOUND',
        'MERCHANT_STATUS_CONFLICT',
        'DESCRIPTOR_REJECTED',
    ];

    /** Los 3 códigos de los links de pago: van en «Errores» y en «Links de pago». */
    private const PAYMENT_LINK_CODES = [
        'PRODUCT_NOT_FOUND',
        'PAYMENT_LINK_NOT_FOUND',
        'PRODUCT_ARCHIVED',
    ];

    /** Los topes de los links de pago, en data.limit de LIMIT_EXCEEDED. */
    private const PAYMENT_LINK_LIMITS = ['payment_links', 'products', 'product_images'];

    /** La tabla de «Links de pago»: cada método, su endpoint y lo que devuelve. */
    private const PAYMENT_LINK_METHODS = [
        ['products->create', 'POST /v1/products', '`Product`, `active` (HTTP 201)'],
        ['products->retrieve', 'GET /v1/products/:id', '`Product`'],
        ['products->list', 'GET /v1/products', '`ListObject` de `Product`'],
        ['products->update', 'POST /v1/products/:id', '`Product`'],
        ['paymentLinks->create', 'POST /v1/payment_links', '`PaymentLink`, `active` (HTTP 201)'],
        ['paymentLinks->retrieve', 'GET /v1/payment_links/:id', '`PaymentLink`'],
        ['paymentLinks->list', 'GET /v1/payment_links', '`ListObject` de `PaymentLink`'],
        ['paymentLinks->update', 'POST /v1/payment_links/:id', '`PaymentLink`'],
        ['paymentLinks->delete', 'DELETE /v1/payment_links/:id', '`PaymentLink`, `inactive`'],
        [
            'paymentLinks->listPayments',
            'GET /v1/payment_links/:id/payments',
            '`ListObject` de `Payment`',
        ],
    ];

    /** Dónde se ven los datos que pide collect: va una sola vez en «Links de pago». */
    private const COLLECT_NOTE = 'Los ves en Negocios › Links de pago, en el dashboard: no llegan '
        . 'por la API ni por los webhooks.';

    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-'
        . '[0-9a-f]{12}\z/';

    /** Los 2 códigos de las cuentas dedicadas: van en «Errores» y en «Cuentas dedicadas». */
    private const DEDICATED_ACCOUNT_CODES = ['DEDICATED_ACCOUNT_NOT_FOUND', 'ALIAS_UNAVAILABLE'];

    /** Los 4 eventos de las cuentas dedicadas: van en «Webhooks» y en «Cuentas dedicadas». */
    private const DEDICATED_ACCOUNT_EVENTS = [
        'dedicated_account.created',
        'dedicated_account.transfer_received',
        'dedicated_account.transfer_returned',
        'dedicated_account.closed',
    ];

    /**
     * Las palabras que los textos de las cuentas dedicadas nunca usan, porque nombran el caso de
     * uso de alguien (los textos dicen «cliente», «quien te paga»). Van armadas, así el grep del
     * repo sigue limpio, como el competidor de testTheSourcesDoNotNameOtherProviders().
     */
    private const DEDICATED_ACCOUNT_BANNED = [
        'cole' . 'gio',
        'escu' . 'ela',
        'fami' . 'lia',
        'alum' . 'no',
        'cuo' . 'ta',
        'matr[ií]' . 'cula',
    ];

    /**
     * Lo que los textos de las cuentas dedicadas nunca dicen: cómo se habilitan (ni un «piloto»).
     * Si tu cuenta todavía no las tiene, API_NOT_ENABLED va solo entre los errores de su sección.
     */
    private const DEDICATED_ACCOUNT_ENABLEMENT = [
        'se habilitan',
        'habilitan por cuenta',
        'cuenta por cuenta',
        'piloto',
    ];

    /** Los 3 eventos del Facturador: van en «Webhooks». */
    private const INVOICE_EVENTS = ['invoice.issued', 'invoice.rejected', 'invoice.failed'];

    /** Los motivos de FACTURADOR_NOT_READY (data.reason). */
    private const NOT_READY_REASONS = [
        'not_configured',
        'checking',
        'action_required',
        'certificate_expired',
        'disabled',
    ];

    /** Donde se activan los payouts: Transferencias, en Negocios › Connect del dashboard. */
    private const PAYOUTS_ACTIVATION_LINK = '[Transferencias]'
        . '(https://raya.cash/dashboard/connect/payouts)';

    public function testTheReadmeHasPhpExamples(): void
    {
        self::assertGreaterThanOrEqual(10, count(self::blocks()));
    }

    /** @return iterable<string, array{string}> */
    public static function readmeBlocks(): iterable
    {
        foreach (self::blocks() as $block) {
            yield "README.md:{$block['line']}" => [$block['code']];
        }
    }

    #[DataProvider('readmeBlocks')]
    public function testReadmeBlockCompiles(string $code): void
    {
        // Sin «<?php», php -l no ve código: a los bloques que no lo traen se lo sumamos en la
        // misma línea, así el número de línea de un error es el del bloque.
        $source = str_starts_with($code, '<?php') ? $code : '<?php ' . $code;
        [$status, $output] = self::php(['-l'], $source);
        self::assertSame(0, $status, $output);
    }

    public function testTheOfflineTestingExampleRuns(): void
    {
        $blocks = array_values(array_filter(
            self::blocks(),
            static fn(array $block): bool => str_contains($block['code'], self::OFFLINE_MARKER),
        ));
        self::assertCount(1, $blocks, 'Un solo bloque del README usa ' . self::OFFLINE_MARKER);
        $block = $blocks[0];

        // Es el de «Tests de tu integración».
        $readme = self::readme();
        $section = strpos($readme, "\n## Tests de tu integración\n");
        self::assertNotFalse($section);
        $next = strpos($readme, "\n## ", $section + 1);
        self::assertGreaterThan($section, $block['offset']);
        self::assertLessThan($next === false ? PHP_INT_MAX : $next, $block['offset']);

        // Corre en otro proceso, con el autoload del repo y sin poder salir a la red: el cliente
        // HTTP propio del SDK falla, como en estos tests (además de los proxies y del
        // --network none).
        $prepend = tempnam(sys_get_temp_dir(), 'rayacash-readme-');
        self::assertNotFalse($prepend);
        try {
            file_put_contents($prepend, implode("\n", [
                '<?php',
                'require ' . var_export(dirname(__DIR__) . '/vendor/autoload.php', true) . ';',
                'RayaCash\Internal\Transport::$factory = static function (): never {',
                '    throw new RuntimeException(' . var_export(self::NO_NETWORK, true) . ');',
                '};',
            ]));
            // assert() prendido, y sin los avisos de Xdebug (si está cargado) en la salida.
            [$status, $output] = self::php(
                [
                    '-d', 'zend.assertions=1',
                    '-d', 'xdebug.mode=off',
                    '-d', "auto_prepend_file={$prepend}",
                ],
                '<?php ' . $block['code'],
            );
        } finally {
            unlink($prepend);
        }
        self::assertSame([0, ''], [$status, $output]);
    }

    public function testTheDocblocksSayWeForWebhookDestinations(): void
    {
        // Los destinos de Developers › Webhooks son we_… (whe_ fue el prefijo de un borrador).
        $files = self::sourceFiles(dirname(__DIR__) . '/src');
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            self::assertStringNotContainsString('whe_', (string) file_get_contents($file), $file);
        }
        self::assertStringNotContainsString('whe_', self::readme());
    }

    public function testIdentityJsLoadsWithNpmOrTheRayaCdn(): void
    {
        // Identity.js con npm (primero) o con el <script> del CDN de Raya, y la CSP de cada
        // forma; nunca un CDN de terceros ni una copia en los estáticos del sitio. Del CDN, solo
        // el origen (en la CSP), v1 o una versión fija.
        $readme = self::readme();
        $start = strpos($readme, "\n## Identidad\n");
        self::assertNotFalse($start);
        $end = strpos($readme, "\n## ", $start + 1);
        $section = substr($readme, $start, $end === false ? null : $end - $start);
        $npm = strpos($section, 'npm install rayacash-identity');
        $script = strpos($section, self::IDENTITY_JS_SCRIPT);
        self::assertNotFalse($npm);
        self::assertNotFalse($script);
        self::assertLessThan($script, $npm, 'npm va antes que el <script> del CDN');
        self::assertStringContainsString('`frame-src https://raya.cash`', $section);
        self::assertStringContainsString('`https://cdn.raya.cash` a `script-src`', $section);
        preg_match_all('~https?://js\.raya\.cash[^\s"\'`)<>]*~', $readme, $urls);
        foreach ($urls[0] as $url) {
            self::assertMatchesRegularExpression(
                '~\Ahttps://js\.raya\.cash(/identity/v(1|\d+\.\d+\.\d+)/identity\.js)?\z~',
                $url,
            );
        }
        self::assertDoesNotMatchRegularExpression(
            '~unpkg|jsdelivr|esm\.sh|skypack|cdnjs~i',
            $readme,
        );
        self::assertDoesNotMatchRegularExpression(
            '~archivos estáticos|tus estáticos|node_modules/rayacash-identity/dist~u',
            $readme,
        );
    }

    public function testTheSandboxSectionIsConditionedAndSaysWhatTripsPeopleUp(): void
    {
        // El README termina en las guías para IA: «Sandbox» va condicionada a que la cuenta lo
        // tenga, y la línea de Identidad de «Antes de empezar» manda a esa sección.
        $readme = self::readme();
        $start = strpos($readme, "\n## Sandbox\n");
        $end = strpos($readme, "\n## Tests de tu integración\n");
        self::assertNotFalse($start);
        self::assertNotFalse($end);
        $sandbox = substr($readme, $start, $end - $start);
        foreach (
            [
                'Si en el menú de tu perfil del dashboard aparece «Crear sandbox» o «Sandboxes»',
                'Si no aparece, tu cuenta todavía no lo tiene.',
                // Un evento sale solo hacia los destinos que ya existían cuando ocurrió.
                'antes de simular',
                'después de crearlo',
                // Al pasar a la cuenta real cambian la clave y el secreto del destino.
                '`RAYA_WEBHOOK_SECRET`',
                // Una orden simulada se consulta con el access_token, no con la clave secreta.
                '$connected->connect->orders->retrieve()',
            ] as $text
        ) {
            self::assertStringContainsString($text, $sandbox);
        }
        self::assertMatchesRegularExpression(
            '/^7\. \*\*Para verificar la identidad.*disponible en el \[sandbox\]\(#sandbox\):/mu',
            $readme,
        );
    }

    /**
     * «Raya PSP», entre Identidad y Facturador: el índice, el link a la referencia, el flujo en
     * orden y ningún precio; los 7 códigos en «Errores» y los 12 eventos en «Webhooks».
     */
    public function testThePspSectionTellsTheFlowTheErrorsAndTheEvents(): void
    {
        $readme = self::readme();
        self::assertStringContainsString(
            "- [Identidad](#identidad)\n- [Raya PSP](#raya-psp)\n- [Facturador](#facturador)\n",
            $readme,
        );
        $psp = self::section($readme, 'Raya PSP');
        self::assertStringContainsString('https://raya.cash/api/psp', $psp);
        self::assertStringContainsString('`$client->psp` existe desde la 1.3.0.', $psp);
        $position = 0;
        foreach (
            [
                'psp->customers->create(',
                'psp.customer.activated',
                'psp->customers->retrieve(',
                'psp->transfers->create(',
                'psp.transfer.received',
                'psp->customers->block(',
                'psp->customers->list(',
            ] as $step
        ) {
            $found = strpos($psp, $step);
            self::assertNotFalse($found, $step);
            self::assertGreaterThan($position, $found, "{$step} va después del paso anterior");
            $position = $found;
        }
        // Sin precios: la comisión no se escribe, y ningún monto lleva signo de pesos.
        self::assertDoesNotMatchRegularExpression('/\$\s?\d/', $psp);
        self::assertStringContainsString('`INSUFFICIENT_BALANCE`', $psp);
        self::assertStringContainsString('`CUSTOMER_INSUFFICIENT_BALANCE`', $psp);
        $errors = self::section($readme, 'Errores');
        foreach (self::PSP_CODES as $code) {
            self::assertStringContainsString("`{$code}`", $errors, $code);
            self::assertStringContainsString("`{$code}`", $psp, $code);
        }
        $webhooks = self::section($readme, 'Webhooks');
        foreach (self::PSP_EVENTS as $type) {
            self::assertStringContainsString("`{$type}`", $webhooks, $type);
            self::assertStringContainsString("`{$type}`", $psp, $type);
        }
        // En el sandbox todavía no está.
        self::assertStringContainsString(
            'Identidad, Raya PSP (`psp`) y el Facturador (`invoices`',
            self::section($readme, 'Sandbox'),
        );
    }

    /**
     * «Facturador», entre Raya PSP y Sandbox: el índice, el link a la referencia, desde qué
     * versión existe, el flujo en orden (configurar en el dashboard, crear, el webhook, leer y
     * listar), solo en la cuenta real y ningún precio; los 2 códigos en «Errores» (con los motivos
     * de FACTURADOR_NOT_READY en la sección), los 3 eventos en «Webhooks» y la clave obligatoria
     * en «Idempotencia».
     */
    public function testTheFacturadorSectionTellsTheFlowTheErrorsAndTheEvents(): void
    {
        $readme = self::readme();
        self::assertStringContainsString(
            "- [Raya PSP](#raya-psp)\n- [Facturador](#facturador)\n- [Sandbox](#sandbox)\n",
            $readme,
        );
        $facturador = self::section($readme, 'Facturador');
        self::assertLessThan(
            strpos($readme, "\n## Sandbox\n"),
            strpos($readme, "\n## Facturador\n"),
        );
        self::assertGreaterThan(
            strpos($readme, "\n## Raya PSP\n"),
            strpos($readme, "\n## Facturador\n"),
        );
        self::assertStringContainsString('https://raya.cash/api/invoices', $facturador);
        self::assertStringContainsString(
            '`$client->invoices` existe desde la 1.4.0.',
            $facturador,
        );
        $position = 0;
        foreach (
            [
                'Negocios › Facturador',
                'invoices->create(',
                'invoice.issued',
                'invoices->retrieve(',
                'invoices->list(',
            ] as $step
        ) {
            $found = strpos($facturador, $step);
            self::assertNotFalse($found, $step);
            self::assertGreaterThan($position, $found, "{$step} va después del paso anterior");
            $position = $found;
        }
        // Lo que se configura en el dashboard, y la clave obligatoria.
        foreach (
            [
                'tu punto de venta de ARCA',
                'tu certificado de ARCA y su clave privada',
                'tu condición frente al IVA',
                'el concepto',
                'La `idempotency_key` es obligatoria',
                'responde `202` con la factura `pending`',
                "['dni' => '12345678', 'amount' => 15000",
            ] as $text
        ) {
            self::assertStringContainsString($text, $facturador, $text);
        }
        // Solo en la cuenta real: con una clave de prueba, 403.
        self::assertStringContainsString('`SANDBOX_NOT_SUPPORTED`', $facturador);
        self::assertStringContainsString(
            'el Facturador (`invoices`',
            self::section($readme, 'Sandbox'),
        );
        // Sin precios: ningún monto lleva signo de pesos.
        self::assertDoesNotMatchRegularExpression('/\$\s?\d/', $facturador);
        $errors = self::section($readme, 'Errores');
        foreach (self::FACTURADOR_CODES as $code) {
            self::assertStringContainsString("`{$code}`", $errors, $code);
            self::assertStringContainsString("`{$code}`", $facturador, $code);
        }
        foreach (self::NOT_READY_REASONS as $reason) {
            self::assertStringContainsString("`{$reason}`", $facturador, $reason);
        }
        $webhooks = self::section($readme, 'Webhooks');
        foreach (self::INVOICE_EVENTS as $type) {
            self::assertStringContainsString("`{$type}`", $webhooks, $type);
            self::assertStringContainsString("`{$type}`", $facturador, $type);
        }
        self::assertStringContainsString(
            '`psp->transfers->create` e `invoices->create` exigen la `idempotency_key`',
            self::section($readme, 'Idempotencia'),
        );
    }

    /**
     * «Merchants», entre «Webhooks» y «Links de pago» (antes de «Raya Connect»): el índice, el
     * link a la referencia, desde qué versión existe, el flujo en orden (crear, cobrar en su
     * nombre, actualizar, desactivar, reactivar y listar), lo que tarda la verificación del
     * descriptor y lo que no se reintenta,
     * merchant en el pago (que puede faltar), el piloto, los datos personales y ningún precio; los
     * 3 códigos en «Errores», las escrituras en «Idempotencia» y lo que cambia en el sandbox y al
     * salir de él. Nunca nombra cómo se emiten los CVUs por dentro, y el descriptor lo verificamos
     * nosotros (sin nombrar al banco).
     */
    public function testTheMerchantsSectionTellsTheFlowTheErrorsAndTheSandbox(): void
    {
        $readme = self::readme();
        self::assertStringContainsString(
            "- [Webhooks](#webhooks)\n- [Merchants](#merchants)\n"
                . "- [Links de pago](#links-de-pago)\n",
            $readme,
        );
        self::assertGreaterThan(
            strpos($readme, "\n## Webhooks\n"),
            strpos($readme, "\n## Merchants\n"),
        );
        self::assertLessThan(
            strpos($readme, "\n## Raya Connect\n"),
            strpos($readme, "\n## Merchants\n"),
        );
        $merchants = self::section($readme, 'Merchants');
        self::assertStringContainsString('https://raya.cash/api/payments/merchants', $merchants);
        self::assertStringContainsString(
            '`$client->payments->merchants` existe desde la 1.5.0.',
            $merchants,
        );
        $position = 0;
        foreach (
            [
                'payments->merchants->create(',
                "'merchant' => \$merchant->id",
                'payments->merchants->update(',
                'payments->merchants->deactivate(',
                'payments->merchants->reactivate(',
                'payments->merchants->list(',
            ] as $step
        ) {
            $found = strpos($merchants, $step, $position);
            self::assertNotFalse($found, $step);
            $position = $found;
        }
        foreach (
            [
                'El CUIT de ese CVU no es el del merchant ni el tuyo.',
                'puede tardar hasta 45 s',
                '`$e->getRetryAfter()` en 120: el SDK no lo reintenta solo y no se creó nada',
                'también con la misma `idempotency_key`, es un intento nuevo.',
                'echo "No aceptamos ese descriptor. Probá con otro.\n";',
                "`\$e->getData()['limit'] === 'daily'`",
                'el pago sale con uno a nombre de tu nombre comercial, y lleva igual el '
                    . '`merchant`.',
                'leelo con `$payment->merchant ?? null`',
                "`getErrorCode() === 'API_NOT_ENABLED'`",
                'queda 30 días en [Developers › Logs]',
                'No se filtra por CUIT o CUIL',
                '`Merchant::create([…])`, `retrieve($id)`, `list([…])`, `updateById($id, […])`, '
                    . '`deactivateById($id)` y `reactivateById($id)`',
                '[`examples/cobrar-a-nombre-de-un-merchant.php`]',
            ] as $text
        ) {
            self::assertStringContainsString($text, $merchants, $text);
        }
        // Sin precios, y nada de cómo se emiten los CVUs por dentro.
        self::assertDoesNotMatchRegularExpression('/\$\s?\d/', $merchants);
        foreach (['philidor', 'coinag', 'pool'] as $word) {
            self::assertStringNotContainsStringIgnoringCase($word, $readme, $word);
        }
        $errors = self::section($readme, 'Errores');
        foreach (self::MERCHANT_CODES as $code) {
            self::assertStringContainsString("`{$code}`", $errors, $code);
            self::assertStringContainsString("`{$code}`", $merchants, $code);
        }
        self::assertStringContainsString(
            'en las escrituras de los merchants (`payments->merchants->create`, `update`, '
                . '`deactivate` y `reactivate`)',
            self::section($readme, 'Idempotencia'),
        );
        $sandbox = self::section($readme, 'Sandbox');
        self::assertStringContainsString('- **Los merchants:** `payments->merchants`', $sandbox);
        self::assertStringContainsString(
            'tus merchants (los `mch_…` del sandbox no existen en tu cuenta real: darían '
                . '`MERCHANT_NOT_FOUND`)',
            $sandbox,
        );
        // Funcionan en el sandbox: no van en lo que todavía no está.
        $notYet = '/^- \*\*Lo que todavía no está disponible en el sandbox:\*\*.*$/mu';
        preg_match($notYet, $sandbox, $line);
        self::assertStringNotContainsString('merchant', $line[0] ?? 'merchant');
        // El descriptor lo verificamos nosotros: «Merchants» y su línea del sandbox no nombran al
        // banco (sí dónde ve quien paga el descriptor, en su banco o billetera, y que el nombre de
        // un banco está reservado), y «Errores» dice que no lo aceptamos.
        preg_match('/^- \*\*Los merchants:\*\*.*$/mu', $sandbox, $sandboxLine);
        foreach ([$merchants, $sandboxLine[0] ?? ''] as $text) {
            $text = str_replace(['su banco o billetera', 'como el de un banco'], '', $text);
            self::assertStringNotContainsStringIgnoringCase('banco', $text);
        }
        self::assertStringContainsString(
            'nunca da `DESCRIPTOR_REJECTED` ni `BANK_UNAVAILABLE`',
            $sandboxLine[0] ?? '',
        );
        self::assertStringContainsString(
            '`DESCRIPTOR_REJECTED`: no aceptamos el descriptor de un [merchant](#merchants)',
            $errors,
        );
        self::assertMatchesRegularExpression(
            '/^10\. \*\*Para cobrar en nombre de las empresas que son tus clientes:\*\*.*'
                . '\[Merchants\]\(#merchants\)\.$/mu',
            $readme,
        );
    }

    /**
     * «Links de pago», entre «Merchants» y «Cuentas dedicadas»: el índice, la presentación y el
     * ítem de cobrar de «Antes de empezar» (que pide también el nombre comercial); el link a la
     * referencia y desde qué versión existe; el flujo en orden (crear el producto, crear el link,
     * compartir su checkout_url, un link por pedido, el webhook con el payment_link de la metadata,
     * eliminarlo, volver a activarlo, listar sus pagos y cambiar un producto o un link); la tabla,
     * con todos los métodos de los dos servicios; que te pueden pagar dos veces el mismo link y que
     * su página es pública; dónde se ven los datos que pide collect, una sola vez; qué borra un ''
     * y qué no viaja; los estados, los errores, los topes, el sandbox y el estilo global. Sin
     * precios.
     */
    public function testThePaymentLinksSectionTellsTheFlowTheErrorsAndTheSandbox(): void
    {
        $readme = self::readme();
        self::assertStringContainsString(
            "- [Merchants](#merchants)\n- [Links de pago](#links-de-pago)\n"
                . "- [Cuentas dedicadas](#cuentas-dedicadas)\n",
            $readme,
        );
        $merchants = strpos($readme, "\n## Merchants\n");
        $start = strpos($readme, "\n## Links de pago\n");
        self::assertIsInt($merchants);
        self::assertIsInt($start);
        self::assertSame($start, strpos($readme, "\n## ", $merchants + 1));
        self::assertStringContainsString(
            '([Links de pago](#links-de-pago))',
            substr($readme, 0, (int) strpos($readme, "\n## Contenido\n")),
        );
        self::assertMatchesRegularExpression(
            '/^3\. \*\*Para cobrar:\*\* tu negocio configurado en .*, con su nombre comercial '
                . 'aprobado\. Sin eso, crear un pago o un \[link de pago\]\(#links-de-pago\) da '
                . '`MERCHANT_NOT_CONFIGURED` o, si solo falta el nombre comercial, '
                . '`BUSINESS_NAME_REQUIRED`\.$/mu',
            $readme,
        );
        $section = self::section($readme, 'Links de pago');
        self::assertStringContainsString('https://raya.cash/api/payment-links', $section);
        self::assertStringContainsString(
            '`$client->products` y `$client->paymentLinks` existen desde la 1.8.0.',
            $section,
        );
        $position = (int) strpos($section, '```php');
        foreach (
            [
                '$client->products->create(',
                "['items' => [['product' => \$product->id]]]",
                'echo $paymentLink->checkout_url',
                "'name' => 'Pedido 1042'",
                "'max_quantity' => 1,",
                "'max_payments' => 1,",
                '$order->savePaymentLink($orderLink->id)',
                'Event::TYPE_PAYMENT_SUCCEEDED',
                "\$object->metadata['payment_link'] ?? null",
                '$client->paymentLinks->delete($paymentLink->id)',
                "['status' => PaymentLink::STATUS_ACTIVE]",
                '$client->paymentLinks->listPayments(',
                '$page->autoPagingIter()',
                "['unit_price' => 16500, 'description' => '']",
                "['max_payments' => '']",
            ] as $step
        ) {
            $found = strpos($section, $step, $position);
            self::assertNotFalse($found, $step);
            $position = $found;
        }
        foreach (
            [
                '[Negocios › Links de pago](https://raya.cash/dashboard/checkout)',
                'El mismo link sirve para muchas personas y no vence.',
                'Todo va con tu clave secreta, desde tu servidor.',
                // La imagen es la de nuestro CDN, cuando la procesamos; si no sirve, no avisamos.
                'la URL `https://` pública de un JPG o un PNG de hasta 5 MB, que la responda sin '
                    . 'redirecciones',
                'hasta que termina, `$product->image_url` es `null`',
                'Si no la pudimos usar no te avisamos: el producto queda sin imagen (o con la '
                    . 'anterior).',
                // Producto o ítem suelto, y el título, que puede ver cualquiera.
                'queda solo en ese link, sin imagen',
                'No pongas nada interno: puede verse en la vista previa al compartirlo',
                'Con varios, quien paga elige uno, con su cantidad',
                'Que alguien vuelva a tu sitio no confirma que pagó: entregá con '
                    . '`payment.succeeded`.',
                // Un link por pedido: sold_out no lo apaga. Las cuotas no cuentan.
                '`max_payments` en 1 (se agota con el primer pago)',
                'nadie más puede empezar a pagarlo',
                'libera su lugar); las cuotas de una suscripción, no.',
                'El link sigue `active`: si creás uno por pedido, eliminalo cuando el pedido se '
                    . 'pague o se cancele.',
                // Pueden llegar dos pagos, y sold_out no quiere decir pagado.
                '- **Te pueden pagar dos veces el mismo link,** también con `max_payments` en 1: '
                    . 'por ejemplo, si alguien transfiere, cancela en la página y vuelve a pagar. '
                    . 'Entregá cada pedido una sola vez: si llega otro `payment.succeeded` del '
                    . 'mismo link con otro `id` de pago, reembolsá ese pago. Y `sold_out` no '
                    . 'quiere decir pagado (también está en `true` mientras alguien está '
                    . 'pagando): esperá `payment.succeeded` o mirá `paid_count`.',
                '- **La página del link es pública:** cualquiera que tenga la URL ve el nombre, la '
                    . 'descripción y el precio, y los buscadores la pueden mostrar. No pongas '
                    . 'datos personales de tu cliente.',
                'no es un débito automático',
                // null no viaja y '' borra.
                '**`update` cambia solo lo que mandás.** Un `null` no viaja, así que no cambia '
                    . "nada. Un `''` sí, y borra el valor: la `description` o la `image_url` de un "
                    . 'producto y el `max_payments` de un link, que queda sin tope.',
                'Los ítems, la promoción, `recurring` y `open_amount` de un link no se cambian: '
                    . 'creá otro.',
                '**Un producto cambia en todos sus links,** también en los que ya compartiste',
                // Se puede pagar, salvo que esté agotado o falte el nombre comercial.
                '(`PaymentLink::STATUS_ACTIVE`: se puede pagar, salvo que esté `sold_out` o que tu '
                    . 'negocio se quede sin nombre comercial aprobado)',
                // Eliminar apaga: no borra nada.
                '**Eliminar un link no borra nada:** sus pagos quedan, los que ya estaban '
                    . 'empezados se acreditan igual y lo volvés a activar cuando quieras.',
                // Los pagos de un link: la metadata, con quantity en número.
                '`quantity` (cuántas unidades: un `int`, no un string)',
                'no viene en uno de monto abierto',
                // Uno que canceló quien iba a pagar puede terminar cobrado.
                'los que no se pagaron a tiempo o canceló quien iba a pagar (`expired`; si lo '
                    . 'canceló y su transferencia llega igual antes de `expires_at`, pasa a '
                    . '`succeeded`)',
                '`paid_count` y `paid_amount`, sin los reembolsados',
                // El negocio y los errores.
                "`getErrorCode() === 'MERCHANT_NOT_CONFIGURED'` (cuál, en "
                    . "`\$e->getData()['missing']`)",
                "`getErrorCode() === 'BUSINESS_NAME_REQUIRED'`",
                'Si llegaste a un máximo (también si volvés a activar un link o le cambiás la '
                    . 'imagen a un producto), `UnprocessableEntityException` con '
                    . "`getErrorCode() === 'LIMIT_EXCEEDED'`",
                "los dos dicen en `\$e->getData()['field']` en qué ítem está ese producto "
                    . '(`items[0].product`)',
                'va el `id`, no el `Product` entero',
                '`delete()` no la lleva: repetirlo deja todo igual, así que el SDK lo reintenta '
                    . 'como un GET.',
                "`getErrorCode() === 'SANDBOX_NOT_SUPPORTED'`",
                '`Product::create([…])`, `retrieve($productId)`, `list([…])` y '
                    . '`updateById($productId, […])`',
                '`PaymentLink::create([…])`, `retrieve($paymentLinkId)`, `list([…])`, '
                    . '`updateById($paymentLinkId, […])`, `deleteById($paymentLinkId)` y '
                    . '`listPaymentsById($paymentLinkId, […])`',
                '[`examples/links-de-pago.php`](examples/links-de-pago.php)',
            ] as $text
        ) {
            self::assertStringContainsString($text, $section, $text);
        }
        // Dónde se ven los datos que pide collect: en su línea, una sola vez.
        preg_match('/^- \*\*Con `collect` .*$/mu', $section, $match);
        $collect = $match[0] ?? '';
        self::assertStringEndsWith(self::COLLECT_NOTE, $collect);
        self::assertSame(1, substr_count($section, 'no llegan por la API ni por los webhooks'));
        foreach (['email', 'phone', 'address', 'dni', 'dni_each'] as $field) {
            self::assertStringContainsString("`{$field}`", $collect, $field);
        }
        foreach (['ACTIVE', 'ARCHIVED'] as $status) {
            self::assertStringContainsString("`Product::STATUS_{$status}`", $section, $status);
        }
        foreach (['ACTIVE', 'INACTIVE'] as $status) {
            self::assertStringContainsString("`PaymentLink::STATUS_{$status}`", $section, $status);
        }
        foreach (self::PAYMENT_LINK_CODES as $code) {
            self::assertStringContainsString("`getErrorCode() === '{$code}'`", $section, $code);
        }
        foreach (self::PAYMENT_LINK_LIMITS as $limit) {
            self::assertStringContainsString("`{$limit}` (", $section, $limit);
        }
        // La tabla, con todos los métodos públicos de los dos servicios y ninguno más.
        preg_match_all(
            '/^\| `\$client->(\w+->\w+)\(.*\)` \| `([^`]+)` \| (.+) \|$/m',
            $section,
            $rows,
            PREG_SET_ORDER,
        );
        self::assertSame(
            self::PAYMENT_LINK_METHODS,
            array_map(static fn(array $row): array => [$row[1], $row[2], $row[3]], $rows),
        );
        $methods = [];
        $services = [
            'products' => ProductService::class,
            'paymentLinks' => PaymentLinkService::class,
        ];
        foreach ($services as $name => $class) {
            foreach (array_diff(get_class_methods($class), ['__construct']) as $method) {
                $methods[] = "{$name}->{$method}";
            }
        }
        self::assertSame($methods, array_column(self::PAYMENT_LINK_METHODS, 0));
        // Sin precios.
        self::assertDoesNotMatchRegularExpression('/\$\s?\d|\bARS\s?\d|\bUSD\s?\d/', $section);
    }

    /**
     * Lo demás del README sabe de los links de pago: «Inicio rápido» (las clases), «Estilo global»,
     * «Monto abierto», «Idempotencia» (las escrituras, y que un DELETE no la lleva), «Reintentos y
     * timeouts» (los DELETE), «Webhooks» (la metadata de sus pagos), «Raya Connect» (el nombre
     * comercial de la cuenta conectada), «Sandbox» (todavía no están) y «Configuración avanzada»
     * (rawRequest y tu cliente HTTP, con DELETE).
     */
    public function testTheRestOfTheReadmeKnowsThePaymentLinks(): void
    {
        $readme = self::readme();
        foreach (
            [
                'Inicio rápido' => ['en los links de pago, `Product` y `PaymentLink`,'],
                'Estilo global' => [
                    'los links de pago: `Product::create()`, `retrieve()`, `list()` y '
                        . '`updateById()`, `PaymentLink::create()`, `retrieve()`, `list()`, '
                        . '`updateById()`, `deleteById()` y `listPaymentsById()`, y '
                        . '`$product->update()`, `$paymentLink->update()`, `delete()` y '
                        . '`listPayments()` (ver [Links de pago](#links-de-pago))',
                ],
                'Monto abierto' => [
                    "(los que creás en el dashboard o con `'open_amount' => true`: ver "
                        . '[Links de pago](#links-de-pago))',
                ],
                'Idempotencia' => [
                    'en los productos y los [links de pago](#links-de-pago) (`products->create` y '
                        . '`update`, `paymentLinks->create` y `update`)',
                    '- `paymentLinks->delete` ([Links de pago](#links-de-pago)) tampoco la lleva: '
                        . 'es un DELETE, y eliminar dos veces es lo mismo que una.',
                ],
                'Reintentos y timeouts' => [
                    'El SDK reintenta solo lo que es seguro reintentar: los GET y los DELETE, que '
                        . 'podés repetir sin riesgo, y los POST, siempre con la misma '
                        . '`Idempotency-Key`:',
                ],
                'Paginación' => ['`paymentLinks->listPayments()`'],
                'Webhooks' => [
                    '- El `Payment` de un [link de pago](#links-de-pago) dice en `metadata` qué se '
                        . 'pagó: `payment_link` (el `id` del link), `item` (el del ítem; no viene '
                        . 'en uno de monto abierto) y `quantity` (cuántas unidades: un `int`, no '
                        . "un string). Leelo con `\$object->metadata['payment_link'] ?? null`",
                    'Los links no tienen eventos propios.',
                ],
                'Raya Connect' => [
                    'Lo que sí necesita es su nombre comercial aprobado, el titular del CVU que ve '
                        . 'quien paga: sin él, crear un pago a su nombre da '
                        . '`PermissionDeniedException` con `getErrorCode() === '
                        . "'CONNECTED_ACCOUNT_NAME_REQUIRED'`",
                ],
                'Configuración avanzada' => [
                    "`\$client->rawRequest('delete', '/v1/…')`",
                    'El `body` y la `idempotency_key` van solo en un POST.',
                    'el método de cada request (`GET`, `POST` o `DELETE`) viene en '
                        . '`$request->method`',
                ],
            ] as $title => $texts
        ) {
            $section = self::section($readme, $title);
            foreach ($texts as $text) {
                self::assertStringContainsString($text, $section, "{$title}: {$text}");
            }
        }
        // En el sandbox, solo entre lo que todavía no está.
        $sandbox = self::section($readme, 'Sandbox');
        $notYet = '/^- \*\*Lo que todavía no está disponible en el sandbox:\*\*.*$/mu';
        preg_match($notYet, $sandbox, $line);
        self::assertStringContainsString(
            'los [links de pago](#links-de-pago) (`products` y `paymentLinks`)',
            $line[0] ?? '',
        );
        self::assertSame(1, substr_count($sandbox, 'links de pago'));
    }

    /**
     * Los 5 códigos de la 1.8.0 en la tabla de «Errores»: cada uno en la fila de su excepción, al
     * final y en el orden del catálogo (en el 404, antes del NOT_FOUND genérico), y qué hacer con
     * cada uno. LIMIT_EXCEEDED dice también los topes de los links de pago.
     */
    public function testTheErrorsTableHasTheCodesOfThePaymentLinks(): void
    {
        [$codes, $advice] = self::errorRow('NotFoundException');
        self::assertSame(
            ['PRODUCT_NOT_FOUND', 'PAYMENT_LINK_NOT_FOUND', 'NOT_FOUND'],
            array_slice($codes, -3),
        );
        self::assertStringContainsString(
            '`PRODUCT_NOT_FOUND` trae en `$e->getParam()` el ítem del producto que no encontramos '
                . '(`items[0].product`)',
            $advice,
        );
        [$codes, $advice] = self::errorRow('PermissionDeniedException');
        self::assertSame(
            ['BUSINESS_NAME_REQUIRED', 'CONNECTED_ACCOUNT_NAME_REQUIRED'],
            array_slice($codes, -2),
        );
        self::assertStringContainsString(
            '`BUSINESS_NAME_REQUIRED`: tu negocio todavía no tiene un nombre comercial aprobado',
            $advice,
        );
        self::assertStringContainsString(
            '`CONNECTED_ACCOUNT_NAME_REQUIRED`: lo mismo, pero de la cuenta conectada',
            $advice,
        );
        [$codes, $advice] = self::errorRow('ConflictException');
        self::assertSame('PRODUCT_ARCHIVED', $codes[array_key_last($codes)] ?? null);
        self::assertStringContainsString(
            "(en qué ítem, en `\$e->getData()['field']`): volvé a activarlo o usá otro",
            $advice,
        );
        [$codes, $advice] = self::errorRow('UnprocessableEntityException');
        self::assertContains('LIMIT_EXCEEDED', $codes);
        self::assertStringContainsString(
            "(cuál, en `\$e->getData()['limit']`: `payment_links`, `products` o "
                . "`product_images`; cuánto es, en `\$e->getData()['max']`)",
            $advice,
        );
    }

    /**
     * Los tres bloques de «Links de pago» corren, en orden y como un solo programa, contra el
     * servidor falso: mandan lo que dicen y escriben lo que prometen sus comentarios.
     */
    public function testThePaymentLinksExamplesOfTheReadmeRun(): void
    {
        $section = self::section(self::readme(), 'Links de pago');
        preg_match_all('/^```php\n(.*?)^```$/ms', $section, $blocks);
        self::assertCount(3, $blocks[1]);
        $code = implode("\n", $blocks[1]);
        // Los use, juntos y una sola vez: PHP no deja importar dos veces la misma clase.
        preg_match_all('/^use .+;$/m', $code, $uses);
        $productKey = '0e6f3a52-9b1c-4d27-8f05-3c7a1e94b6d8';
        $linkKey = 'a1f0c4d8-2b7e-4c35-9d61-58e2f7b0c913';
        $orderKey = '91fb4214-f098-4f78-83db-b3e819ae000e';
        $program = strtr(<<<'PHP'
            <?php

            declare(strict_types=1);

            USES

            // Lo que el README deja de tu lado.
            $article = (object) [
                'product_idempotency_key' => PRODUCT_KEY,
                'link_idempotency_key' => LINK_KEY,
            ];
            $order = new class {
                public string $link_idempotency_key = ORDER_KEY;

                public function savePaymentLink(string $id): void
                {
                    echo "guardar {$id}\n";
                }
            };
            $event = Event::constructFrom(json_decode(EVENT, true));
            function fulfillPaymentLink(
                string $paymentLinkId,
                string $paymentId,
                int|float|null $amount,
            ): void {
                echo "entregar {$paymentLinkId} {$paymentId} {$amount}\n";
            }

            BLOCKS
            PHP, [
            'USES' => implode("\n", array_unique($uses[0])),
            'PRODUCT_KEY' => var_export($productKey, true),
            'LINK_KEY' => var_export($linkKey, true),
            'ORDER_KEY' => var_export($orderKey, true),
            'EVENT' => var_export(
                json_encode(Fixtures::EVENT_LINK_PAYMENT_SUCCEEDED, JSON_THROW_ON_ERROR),
                true,
            ),
            'BLOCKS' => (string) preg_replace('/^use .+;\n/m', '', $code),
        ]);
        [$status, $output, $requests] = self::runOffline([], [
            [201, Fixtures::PRODUCT],
            [201, Fixtures::PAYMENT_LINK],
            [201, Fixtures::PAYMENT_LINK_ORDER],
            [200, Fixtures::PAYMENT_LINK_INACTIVE],
            [200, Fixtures::PAYMENT_LINK],
            [200, Fixtures::linkPaymentPage(['11111111-1111-4111-8111-111111111111'], null)],
            [200, [...Fixtures::PRODUCT, 'unit_price' => 16500, 'description' => null]],
            [200, Fixtures::PRODUCT_ARCHIVED],
            [200, [...Fixtures::PAYMENT_LINK, 'max_payments' => 100]],
            [200, Fixtures::PAYMENT_LINK],
        ], $program);
        self::assertSame(0, $status, $output);
        self::assertSame(
            [
                Fixtures::PRODUCT_ID,
                Fixtures::PAYMENT_LINK_CHECKOUT_URL,
                'guardar ' . Fixtures::PAYMENT_LINK_ORDER['id'],
                Fixtures::PAYMENT_LINK_ORDER['checkout_url'],
                'entregar ' . Fixtures::PAYMENT_LINK_ID . ' '
                    . Fixtures::LINK_PAYMENT_SUCCEEDED['id'] . ' 15000',
                'inactive',
                'active ' . Fixtures::PAYMENT_LINK_CHECKOUT_URL,
                '11111111-1111-4111-8111-111111111111 15000 1',
            ],
            explode("\n", rtrim($output)),
        );
        $product = '/v1/products/' . Fixtures::PRODUCT_ID;
        $link = '/v1/payment_links/' . Fixtures::PAYMENT_LINK_ID;
        self::assertSame(
            [
                ['POST', '/v1/products', [
                    'name' => 'Remera negra',
                    'unit_price' => 15000,
                    'description' => 'Algodón peinado, talle único.',
                    'image_url' => 'https://tienda.example.com/remera-negra.jpg',
                ]],
                ['POST', '/v1/payment_links', ['items' => [['product' => Fixtures::PRODUCT_ID]]]],
                ['POST', '/v1/payment_links', [
                    'items' => [[
                        'name' => 'Pedido 1042',
                        'unit_price' => 48500.5,
                        'description' => '3 remeras y envío',
                    ]],
                    'max_quantity' => 1,
                    'max_payments' => 1,
                    'collect' => ['email' => true, 'phone' => true, 'address' => true],
                    'after_payment' => [
                        'type' => 'redirect',
                        'url' => 'https://tienda.example.com/pedidos/1042',
                    ],
                ]],
                ['DELETE', $link, null],
                ['POST', $link, ['status' => 'active']],
                ['GET', "{$link}/payments?status=succeeded&limit=100", null],
                ['POST', $product, ['unit_price' => 16500, 'description' => '']],
                ['POST', $product, ['status' => 'archived']],
                ['POST', $link, ['max_payments' => 100]],
                ['POST', $link, ['max_payments' => '']],
            ],
            array_map(static fn(array $request): array => array_slice($request, 0, 3), $requests),
        );
        // Tus claves, en los tres que crean; en los otros POST, la que genera el SDK.
        $keys = array_column($requests, 3);
        self::assertSame([$productKey, $linkKey, $orderKey], array_slice($keys, 0, 3));
        self::assertKeysOnlyInPosts($requests);
    }

    /**
     * @return iterable<string, array{
     *     list<string>,
     *     list<array{int, mixed}>,
     *     list<string>,
     *     list<array{string, string, mixed}>,
     * }>
     */
    public static function paymentLinksExampleCommands(): iterable
    {
        $link = '/v1/payment_links/' . Fixtures::PAYMENT_LINK_ID;
        $order = Fixtures::PAYMENT_LINK_ORDER;
        yield 'producto' => [
            ['producto', 'Remera negra', '15000.50'],
            [[201, Fixtures::PRODUCT]],
            [
                'Producto ' . Fixtures::PRODUCT_ID . ': Remera negra, 15000 pesos',
                'Creá su link: php examples/links-de-pago.php link ' . Fixtures::PRODUCT_ID,
            ],
            [['POST', '/v1/products', ['name' => 'Remera negra', 'unit_price' => 15000.5]]],
        ];
        yield 'link' => [
            ['link', Fixtures::PRODUCT_ID],
            [[201, Fixtures::PAYMENT_LINK]],
            [
                'Link ' . Fixtures::PAYMENT_LINK_ID . ': Remera negra',
                'Compartilo: ' . Fixtures::PAYMENT_LINK_CHECKOUT_URL,
            ],
            [['POST', '/v1/payment_links', ['items' => [['product' => Fixtures::PRODUCT_ID]]]]],
        ];
        yield 'pedido' => [
            ['pedido', '1042', '48500.50'],
            [[201, $order]],
            [
                "Link {$order['id']}: Pedido 1042",
                "Compartilo (se agota con el primer pago): {$order['checkout_url']}",
            ],
            [
                ['POST', '/v1/payment_links', [
                    'items' => [['name' => 'Pedido 1042', 'unit_price' => 48500.5]],
                    'max_quantity' => 1,
                    'max_payments' => 1,
                    'collect' => ['email' => true, 'phone' => true],
                ]],
            ],
        ];
        // Listar los links y los pagos de uno recorre todas las páginas.
        $next = Fixtures::NEXT_CURSOR;
        yield 'listar' => [
            ['listar'],
            [
                [200, [
                    'object' => 'list',
                    'data' => [$order],
                    'has_more' => true,
                    'next_cursor' => $next,
                ]],
                [200, [
                    'object' => 'list',
                    'data' => [Fixtures::PAYMENT_LINK_SUBSCRIPTION],
                    'has_more' => false,
                    'next_cursor' => null,
                ]],
            ],
            [
                "{$order['id']} Pedido 1042: 0 pagos, 0 pesos",
                Fixtures::PAYMENT_LINK_SUBSCRIPTION['id'] . ' Club de vinos y 1 más: 12 pagos, '
                    . '372000 pesos',
            ],
            [
                ['GET', '/v1/payment_links?status=active&limit=100', null],
                ['GET', "/v1/payment_links?status=active&limit=100&cursor={$next}", null],
            ],
        ];
        yield 'pagos' => [
            ['pagos', Fixtures::PAYMENT_LINK_ID],
            [
                [200, [
                    'object' => 'list',
                    'data' => [Fixtures::LINK_PAYMENT_SUCCEEDED],
                    'has_more' => true,
                    'next_cursor' => $next,
                ]],
                [200, [
                    'object' => 'list',
                    'data' => [Fixtures::LINK_PAYMENT_OPEN_AMOUNT],
                    'has_more' => false,
                    'next_cursor' => null,
                ]],
            ],
            [
                Fixtures::LINK_PAYMENT_SUCCEEDED['id'] . ': 15000 pesos (1 × '
                    . Fixtures::PAYMENT_LINK_ITEM_ID . ')',
                Fixtures::LINK_PAYMENT_OPEN_AMOUNT['id'] . ': '
                    . Fixtures::LINK_PAYMENT_OPEN_AMOUNT['amount_received']
                    . ' pesos (1 × monto abierto)',
            ],
            [
                ['GET', "{$link}/payments?status=succeeded&limit=100", null],
                ['GET', "{$link}/payments?status=succeeded&limit=100&cursor={$next}", null],
            ],
        ];
        yield 'eliminar' => [
            ['eliminar', Fixtures::PAYMENT_LINK_ID],
            [[200, Fixtures::PAYMENT_LINK_INACTIVE]],
            ['Link ' . Fixtures::PAYMENT_LINK_ID . ': inactive'],
            [['DELETE', $link, null]],
        ];
        yield 'activar' => [
            ['activar', Fixtures::PAYMENT_LINK_ID],
            [[200, Fixtures::PAYMENT_LINK]],
            [
                'Link ' . Fixtures::PAYMENT_LINK_ID . ': active, en '
                    . Fixtures::PAYMENT_LINK_CHECKOUT_URL,
            ],
            [['POST', $link, ['status' => 'active']]],
        ];
    }

    /**
     * examples/links-de-pago.php corre de verdad, contra el servidor falso: cada comando manda lo
     * suyo y muestra el resultado.
     *
     * @param list<string> $arguments
     * @param list<array{int, mixed}> $replies
     * @param list<string> $lines
     * @param list<array{string, string, mixed}> $sent
     */
    #[DataProvider('paymentLinksExampleCommands')]
    public function testThePaymentLinksExampleRuns(
        array $arguments,
        array $replies,
        array $lines,
        array $sent,
    ): void {
        $script = dirname(__DIR__) . '/examples/links-de-pago.php';
        [$status, $output, $requests] = self::runOffline([$script, ...$arguments], $replies);
        self::assertSame([0, implode("\n", $lines) . "\n"], [$status, $output]);
        self::assertSame(
            $sent,
            array_map(static fn(array $request): array => array_slice($request, 0, 3), $requests),
        );
        self::assertKeysOnlyInPosts($requests);
    }

    /**
     * @return iterable<string, array{
     *     list<string>,
     *     int,
     *     string,
     *     string,
     *     array<string, mixed>|null,
     *     string,
     * }>
     */
    public static function paymentLinksExampleErrors(): iterable
    {
        $archived = 'Ese producto está archivado. Volvé a activarlo o usá otro.';
        $products = 'Llegaste al máximo de productos (los archivados también cuentan). Podés crear '
            . 'el link con un ítem suelto: name y unit_price.';
        $links = 'Llegaste al máximo de links de pago activos. Eliminá los que ya no uses.';
        $name = "Debes configurar tu nombre comercial en 'https://raya.cash/dashboard/settings/"
            . "business' para usar este endpoint";
        yield 'producto, PARAMETER_INVALID' => [
            ['producto', 'Remera negra', '15000.555'],
            400,
            'PARAMETER_INVALID',
            'El precio no vale.',
            ['field' => 'unit_price'],
            'No se pudo: El precio no vale. (unit_price)',
        ];
        yield 'producto, LIMIT_EXCEEDED' => [
            ['producto', 'Remera negra', '15000'],
            422,
            'LIMIT_EXCEEDED',
            $products,
            ['limit' => 'products', 'max' => 500],
            "No se pudo: {$products} (LIMIT_EXCEEDED)",
        ];
        yield 'link, PRODUCT_NOT_FOUND' => [
            ['link', Fixtures::PRODUCT_ID],
            404,
            'PRODUCT_NOT_FOUND',
            'No encontramos ese producto.',
            ['field' => 'items[0].product'],
            'No lo encontramos: No encontramos ese producto. (PRODUCT_NOT_FOUND)',
        ];
        yield 'link, PRODUCT_ARCHIVED' => [
            ['link', Fixtures::PRODUCT_ID],
            409,
            'PRODUCT_ARCHIVED',
            $archived,
            ['field' => 'items[0].product'],
            "No se pudo: {$archived} (PRODUCT_ARCHIVED)",
        ];
        yield 'pedido, BUSINESS_NAME_REQUIRED' => [
            ['pedido', '1042', '48500.50'],
            403,
            'BUSINESS_NAME_REQUIRED',
            $name,
            ['missing' => ['business_name']],
            "No se pudo: {$name} (BUSINESS_NAME_REQUIRED)",
        ];
        yield 'activar, LIMIT_EXCEEDED' => [
            ['activar', Fixtures::PAYMENT_LINK_ID],
            422,
            'LIMIT_EXCEEDED',
            $links,
            ['limit' => 'payment_links', 'max' => 10000],
            "No se pudo: {$links} (LIMIT_EXCEEDED)",
        ];
        foreach (['pagos', 'eliminar', 'activar'] as $command) {
            yield "{$command}, PAYMENT_LINK_NOT_FOUND" => [
                [$command, Fixtures::PAYMENT_LINK_ID],
                404,
                'PAYMENT_LINK_NOT_FOUND',
                'No encontramos ese link de pago.',
                null,
                'No lo encontramos: No encontramos ese link de pago. (PAYMENT_LINK_NOT_FOUND)',
            ];
        }
        yield 'listar, SANDBOX_NOT_SUPPORTED' => [
            ['listar'],
            403,
            'SANDBOX_NOT_SUPPORTED',
            'Este endpoint todavía no está disponible en un sandbox.',
            null,
            'No se pudo: Este endpoint todavía no está disponible en un sandbox. '
                . '(SANDBOX_NOT_SUPPORTED)',
        ];
    }

    /**
     * Un error de la API en el ejemplo es una línea que dice qué pasó, sin una traza ni reintentos,
     * y termina con 1.
     *
     * @param list<string> $arguments
     * @param array<string, mixed>|null $data
     */
    #[DataProvider('paymentLinksExampleErrors')]
    public function testThePaymentLinksExampleExplainsEachError(
        array $arguments,
        int $httpStatus,
        string $code,
        string $message,
        ?array $data,
        string $line,
    ): void {
        $script = dirname(__DIR__) . '/examples/links-de-pago.php';
        $error = ['error' => ['code' => $code, 'message' => $message, 'data' => $data]];
        [$status, $output, $requests] = self::runOffline(
            [$script, ...$arguments],
            [[$httpStatus, $error]],
        );
        self::assertSame([1, "{$line}\n"], [$status, $output]);
        self::assertCount(1, $requests);
    }

    /**
     * Sin un comando que conozca, o si le falta algo, el ejemplo dice cómo se usa y no llama a la
     * API. Su encabezado avisa que crea links reales y que no está en el sandbox.
     */
    public function testThePaymentLinksExampleTellsHowToUseIt(): void
    {
        $script = dirname(__DIR__) . '/examples/links-de-pago.php';
        $commands = [
            'producto <nombre> <precio>',
            'link <prod_…>',
            'pedido <número> <total>',
            'listar',
            'pagos <plink_…>',
            'eliminar <plink_…>',
            'activar <plink_…>',
        ];
        $usage = 'Uso: php examples/links-de-pago.php ' . implode(' | ', $commands) . "\n";
        $wrong = [[], ['borrar'], ['producto', 'Remera'], ['link'], ['pedido', '1'], ['pagos']];
        foreach ($wrong as $arguments) {
            self::assertSame([1, $usage, []], self::runOffline([$script, ...$arguments], []));
        }
        $source = (string) file_get_contents($script);
        foreach ($commands as $command) {
            $line = "//   php examples/links-de-pago.php {$command}\n";
            self::assertStringContainsString($line, $source);
        }
        self::assertStringContainsString('// ATENCIÓN: crea links reales.', $source);
        self::assertStringContainsString('SANDBOX_NOT_SUPPORTED', $source);
    }

    /**
     * Los textos de los links de pago nunca nombran lo de adentro: quién emite los CVUs, cómo los
     * guardamos, un interruptor, cuántas requests se pueden hacer ni cuántos links, productos o
     * imágenes se pueden tener (eso lo dice data.max). La pantalla del dashboard se llama como en
     * el menú: Negocios › Links de pago.
     */
    public function testThePaymentLinksTextsNeverNameWhatIsInside(): void
    {
        $inside = [
            'pool',
            'interruptor',
            'piloto',
            'philidor',
            'coinag',
            'coelsa',
            '30718257073',
            'banco',
            'enabled',
        ];
        $rates = '~\d+\s*(?:por|/)\s*(?:minuto|hora|día|min\b)~u';
        $limits = '/\b(?:10[.,]?000|1[.,]?000|500 productos)\b/u';
        foreach (self::paymentLinkTexts() as $name => $text) {
            $flat = self::flat($text);
            self::assertMatchesRegularExpression('/payment_?link|products?\b/i', $flat, $name);
            foreach ($inside as $word) {
                self::assertStringNotContainsStringIgnoringCase($word, $flat, "{$name}: {$word}");
            }
            self::assertStringNotContainsString('Checkout ›', $flat, $name);
            self::assertDoesNotMatchRegularExpression($rates, $flat, $name);
            self::assertDoesNotMatchRegularExpression($limits, $flat, $name);
        }
        // Los patrones encuentran lo que buscan.
        self::assertMatchesRegularExpression($rates, 'hasta 60 por minuto');
        self::assertMatchesRegularExpression($limits, 'hasta 10.000 links activos');
    }

    /**
     * Ningún texto de los links de pago promete que uno se paga una sola vez: una transferencia que
     * ya estaba en camino se acredita aunque la hayan cancelado en la página. Y los docblocks
     * avisan lo mismo que el README: que la página es pública, cuándo no se puede pagar un link
     * active y que el máximo también llega al actualizar.
     */
    public function testThePaymentLinksDocblocksWarnLikeTheReadme(): void
    {
        $texts = array_map(self::flat(...), self::paymentLinkTexts());
        $promises = '/se paga una sola vez|un solo pago|nadie más lo puede pagar|'
            . 'los que se pueden pagar/iu';
        foreach ($texts as $name => $text) {
            self::assertDoesNotMatchRegularExpression($promises, $text, $name);
        }
        foreach (
            [
                'src/PaymentLink.php' => [
                    'active: se puede pagar, salvo que esté sold_out o que tu negocio se quede sin '
                        . 'nombre comercial aprobado.',
                    'true si llegó a max_payments: nadie más puede empezar a pagarlo.',
                ],
                'src/Service/PaymentLinkService.php' => [
                    'se agota con el primer pago.',
                    'La página del link es pública: cualquiera que tenga la URL ve el nombre, la '
                        . 'descripción y el precio, y los buscadores la pueden mostrar. No pongas '
                        . 'datos personales de tu cliente en el name ni en la description de un '
                        . 'ítem.',
                    '(como al crearlo, necesita tu negocio configurado, con su nombre comercial '
                        . 'aprobado, y no haber llegado al máximo de links activos, con los mismos '
                        . 'errores)',
                ],
                'src/Service/ProductService.php' => [
                    'Si mandás un image_url y llegaste al máximo de imágenes por día, da '
                        . "UnprocessableEntityException con getErrorCode() === 'LIMIT_EXCEEDED' y "
                        . 'no cambia nada.',
                ],
            ] as $file => $warnings
        ) {
            foreach ($warnings as $warning) {
                self::assertStringContainsString($warning, $texts[$file] ?? '', $file);
            }
        }
    }

    /**
     * Los ejemplos de webhooks distinguen el pago de un link (dicen cuál, por su metadata: no trae
     * external_reference) del de un pedido tuyo. El de PHP plano corre de verdad, con los dos
     * eventos firmados; los de Laravel y Symfony dicen lo mismo.
     */
    public function testTheWebhookExamplesTellThePaymentsOfALink(): void
    {
        $root = dirname(__DIR__);
        // Como está escrito, salvo que el body entra por STDIN: sin un servidor no hay php://input.
        $plain = strtr((string) file_get_contents("{$root}/examples/webhook-php.php"), [
            '<?php' => '',
            'dirname(__DIR__)' => var_export($root, true),
            'php://input' => 'php://stdin',
        ]);
        $order = Fixtures::PAYMENT_SUCCEEDED['external_reference'];
        foreach (
            [
                'Pagaron el link ' . Fixtures::PAYMENT_LINK_ID . ': entregá su pedido.'
                    => Fixtures::EVENT_LINK_PAYMENT_SUCCEEDED,
                "Pagaron el pedido {$order}: entregalo." => Fixtures::EVENT_PAYMENT_SUCCEEDED,
            ] as $message => $event
        ) {
            $body = json_encode($event, JSON_THROW_ON_ERROR);
            $secret = Fixtures::WEBHOOK_SECRET;
            $result = self::php(['-r', $plain], $body, [
                'REQUEST_METHOD' => 'POST',
                'HTTP_RAYA_SIGNATURE' => WebhookSignature::generateHeader($body, $secret),
                'RAYA_WEBHOOK_SECRET' => $secret,
            ]);
            self::assertSame([0, "{$message}\n"], $result);
        }
        foreach (['laravel', 'symfony'] as $framework) {
            $source = (string) file_get_contents("{$root}/examples/webhook-{$framework}.php");
            foreach (
                [
                    "\$linkId = \$payment->metadata['payment_link'] ?? null;",
                    '"Pagaron el link {$linkId}: entregá su pedido."',
                    '"Pagaron el pedido {$payment->external_reference}: entregalo."',
                ] as $text
            ) {
                self::assertStringContainsString($text, $source, $framework);
            }
        }
    }

    /**
     * La sección de la 1.8.0 en el CHANGELOG, justo antes de la de la 1.7.0: los dos servicios con
     * sus parámetros en el orden de la API, uno por pedido, eliminar y volver a activar, listar los
     * pagos, dónde se ven los datos de collect, '' y null, lo que falla antes de mandar nada, las
     * clases con sus claves, el estilo global, DELETE, los 5 códigos (el catálogo pasa de 70 a 75),
     * expires_at de las cuentas dedicadas, el README y el ejemplo, y sin cambios incompatibles.
     */
    public function testTheChangelogTellsThePaymentLinks(): void
    {
        $changelog = (string) file_get_contents(dirname(__DIR__) . '/CHANGELOG.md');
        preg_match_all('/^## (\S+)$/m', $changelog, $versions);
        $at = array_search('1.8.0', $versions[1], true);
        self::assertIsInt($at);
        self::assertSame(['1.8.0', '1.7.0'], array_slice($versions[1], $at, 2));
        $section = self::changelogSection('1.8.0');
        self::assertStringStartsWith("## 1.8.0\n\nLinks de pago: ", $section);
        $params = static fn(string ...$names): string => implode(
            ', ',
            array_map(static fn(string $name): string => "'{$name}' => …", $names),
        );
        $filters = $params('status', 'limit', 'cursor');
        foreach (
            [
                'Como `rayacash` 1.8.0 para Python y Node.js.',
                'todavía no está disponible en el sandbox.',
                '- `$client->products` (`/v1/products`)',
                '`create([' . $params('name', 'unit_price', 'description', 'image_url') . '])`, '
                    . "`retrieve(\$productId)`, `list([{$filters}])` y `update(\$productId, […])`, "
                    . 'que acepta también `status`.',
                'Un producto no se elimina: se archiva, con `status` en `archived`.',
                '- `$client->paymentLinks` (`/v1/payment_links`): `create([' . $params(
                    'items',
                    'title',
                    'open_amount',
                    'promotion',
                    'recurring',
                    'max_quantity',
                    'max_payments',
                    'collect',
                    'after_payment',
                ) . "])`, `retrieve(\$paymentLinkId)`, `list([{$filters}])`, "
                    . '`update($paymentLinkId, [' . $params(
                        'title',
                        'max_quantity',
                        'max_payments',
                        'collect',
                        'after_payment',
                        'status',
                    ) . '])`, `delete($paymentLinkId)` y '
                    . "`listPayments(\$paymentLinkId, [{$filters}])`.",
                'Para un link por pedido: un ítem suelto con el total, `max_quantity` en 1 y '
                    . '`max_payments` en 1.',
                '- `delete` es `DELETE /v1/payment_links/:id` y devuelve el link `inactive`',
                "`update(\$paymentLinkId, ['status' => 'active'])` lo vuelve a activar, con la "
                    . 'misma `checkout_url`.',
                '- `listPayments` devuelve los `Payment` de siempre',
                'Los datos que pide `collect` los ves en Negocios › Links de pago: no llegan por '
                    . 'la API ni por los webhooks.',
                "un `null` no viaja (tampoco adentro de un ítem o de un objeto) y un `''` sí. Al "
                    . "actualizar, `''` borra `description` e `image_url` de un producto y deja un "
                    . 'link sin tope en `max_payments`.',
                '`Product` (`product`, ' . count(Fixtures::PRODUCT) . ' claves)',
                '`PaymentLink` (`payment_link`, ' . count(Fixtures::PAYMENT_LINK) . ' claves)',
                '`PaymentLink\Item`',
                '`PaymentLink\Promotion`',
                '`PaymentLink\Collect`',
                '`PaymentLink\AfterPayment`',
                '`Service\ProductService` y `Service\PaymentLinkService`',
                '- Estilo global: `Product::create()`, `retrieve()`, `list()` y `updateById()`; '
                    . '`PaymentLink::create()`, `retrieve()`, `list()`, `updateById()`, '
                    . '`deleteById()` y `listPaymentsById()`',
                // DELETE.
                "`\$client->rawRequest('delete', '/v1/…')`",
                '(«Un DELETE no lleva body.»)',
                '«La API solo acepta GET, POST y DELETE.»',
                '- Se reintenta igual que un GET, porque repetirlo deja todo igual.',
                '`HttpClientInterface`',
                // Los códigos.
                'Errores: 5 códigos nuevos (el catálogo pasa de 70 a 75)',
                // La cuenta dedicada.
                '`DedicatedAccount` documenta `expires_at` (`string|null`, justo después de '
                    . '`created_at`)',
                'Son ' . count(Fixtures::DEDICATED_ACCOUNT) . ' claves.',
                '`closed_by` suma `expired` (`DedicatedAccount::CLOSED_BY_EXPIRED`)',
                '`examples/links-de-pago.php`',
                '- Sin cambios incompatibles.',
            ] as $text
        ) {
            self::assertStringContainsString($text, $section, $text);
        }
        $codes = [
            ...self::PAYMENT_LINK_CODES,
            'BUSINESS_NAME_REQUIRED',
            'CONNECTED_ACCOUNT_NAME_REQUIRED',
        ];
        foreach ([...$codes, ...self::PAYMENT_LINK_LIMITS] as $code) {
            self::assertStringContainsString("`{$code}`", $section, $code);
        }
    }

    /**
     * «Cuentas dedicadas», justo después de «Links de pago» (antes de «Conciliación»): el índice,
     * el link a la referencia, desde qué versión existe, el flujo en orden (crear, el webhook de lo
     * que llega, consultar y cerrar), API_NOT_ENABLED solo entre sus errores (nunca cómo se
     * habilitan ni un «piloto»), lo que tarda y lo que no se reintenta, el monto fijo, que cerrar
     * es definitivo, que no hay listado, ninguna nota de datos personales, ningún precio y una
     * clave por alta en el ejemplo; los 2 códigos en «Errores», los 4 eventos en «Webhooks»,
     * create y close en «Idempotencia», que todavía no están en el sandbox, solo payer (quien
     * transfiere) en «Seguridad» y su ítem, el último, en «Antes de empezar», sin API_NOT_ENABLED.
     */
    public function testTheDedicatedAccountsSectionTellsTheFlowTheErrorsAndTheEvents(): void
    {
        $readme = self::readme();
        self::assertStringContainsString(
            "- [Links de pago](#links-de-pago)\n- [Cuentas dedicadas](#cuentas-dedicadas)\n"
                . "- [Conciliación](#conciliación)\n",
            $readme,
        );
        $links = strpos($readme, "\n## Links de pago\n");
        $start = strpos($readme, "\n## Cuentas dedicadas\n");
        self::assertIsInt($links);
        self::assertIsInt($start);
        self::assertSame($start, strpos($readme, "\n## ", $links + 1));
        self::assertSame(
            strpos($readme, "\n## Conciliación\n"),
            strpos($readme, "\n## ", $start + 1),
        );
        $section = self::section($readme, 'Cuentas dedicadas');
        self::assertStringContainsString('https://raya.cash/api/dedicated-accounts', $section);
        self::assertStringContainsString(
            '`$client->dedicatedAccounts` existe desde la 1.6.0.',
            $section,
        );
        $position = 0;
        foreach (
            [
                'dedicatedAccounts->create(',
                'dedicated_account.transfer_received',
                'dedicatedAccounts->retrieve(',
                'dedicatedAccounts->close(',
            ] as $step
        ) {
            $found = strpos($section, $step, $position);
            self::assertNotFalse($found, $step);
            $position = $found;
        }
        foreach (
            [
                'Puede tardar hasta 45 s',
                '`$e->getRetryAfter()` en 120: el SDK no lo reintenta solo y no se creó nada',
                "`getErrorCode() === 'ALIAS_UNAVAILABLE'`",
                "`\$e->getData()['limit'] === 'daily'`",
                "`getErrorCode() === 'TEMPORARILY_UNAVAILABLE'`",
                "`getErrorCode() === 'MERCHANT_NOT_CONFIGURED'` o, si solo falta el nombre "
                    . "comercial, `getErrorCode() === 'BUSINESS_NAME_REQUIRED'`",
                'hasta 99999999.99 por transferencia',
                'No se puede reembolsar por la API.',
                'Cerrar es definitivo',
                'No hay un listado de cuentas.',
                'reenviá los eventos desde [Developers › Webhooks]',
                "`getErrorCode() === 'DESTINATION_NOT_SUPPORTED'`",
                '`DedicatedAccount::create([…])`, `retrieve($cvu)` y `closeByCvu($cvu)`',
                '[`examples/cuentas-dedicadas.php`]',
            ] as $text
        ) {
            self::assertStringContainsString($text, $section, $text);
        }
        // API_NOT_ENABLED, solo entre los errores y con el texto de la referencia: nunca cómo se
        // habilitan (testTheDedicatedAccountsTextsNeverTellHowTheyAreEnabled) ni un «piloto».
        preg_match('/^- \*\*Los errores nuevos\*\*.*$/mu', $section, $errorsLine);
        self::assertStringContainsString(
            'Si tu cuenta todavía no tiene las cuentas dedicadas habilitadas, cada llamada da '
                . "`PermissionDeniedException` con `getErrorCode() === 'API_NOT_ENABLED'`: "
                . 'escribinos a soporte@raya.cash.',
            $errorsLine[0] ?? '',
        );
        self::assertSame(1, substr_count($section, 'API_NOT_ENABLED'));
        self::assertStringNotContainsStringIgnoringCase('piloto', $section);
        // Sin nota de datos personales (la de payer va en «Seguridad»), sin precios ni cómo se
        // emiten los CVUs.
        self::assertStringNotContainsStringIgnoringCase('datos personales', $section);
        self::assertDoesNotMatchRegularExpression('/\$\s?\d/', $section);
        // El ejemplo crea la cuenta con amount y sin alias, en $dedicatedAccount ($account es
        // de quien integra: está en FOREIGN).
        preg_match_all('/^```php\n(.*?)^```$/ms', $section, $blocks);
        self::assertCount(2, $blocks[1]);
        self::assertStringContainsString(
            "\$dedicatedAccount = \$client->dedicatedAccounts->create(\n    [\n"
                . "        'amount' => 45000,\n",
            $blocks[1][0],
        );
        self::assertDoesNotMatchRegularExpression('/\$account\b/', $section);
        // Cada alta con su propia clave: con otros parámetros, la misma da IDEMPOTENCY_KEY_REUSED.
        preg_match_all("/'idempotency_key' => ([^\],]+)\]/", $blocks[1][0], $keys);
        self::assertCount(2, $keys[1]);
        self::assertSame($keys[1], array_unique($keys[1]));
        $errors = self::section($readme, 'Errores');
        foreach (self::DEDICATED_ACCOUNT_CODES as $code) {
            self::assertStringContainsString("`{$code}`", $errors, $code);
            self::assertStringContainsString("`{$code}`", $section, $code);
        }
        $webhooks = self::section($readme, 'Webhooks');
        foreach (self::DEDICATED_ACCOUNT_EVENTS as $type) {
            self::assertStringContainsString("`{$type}`", $webhooks, $type);
            self::assertStringContainsString("`{$type}`", $section, $type);
        }
        self::assertStringContainsString(
            '(`dedicatedAccounts->create` y `close`) también es opcional pero recomendada',
            self::section($readme, 'Idempotencia'),
        );
        // Todavía no en el sandbox: en su sección y en la línea de lo que todavía no está.
        self::assertStringContainsString("`getErrorCode() === 'SANDBOX_NOT_SUPPORTED'`", $section);
        preg_match(
            '/^- \*\*Lo que todavía no está disponible en el sandbox:\*\*.*$/mu',
            self::section($readme, 'Sandbox'),
            $line,
        );
        self::assertStringContainsString(
            'Las [cuentas dedicadas](#cuentas-dedicadas) (`dedicatedAccounts`) todavía no están '
                . 'disponibles en el sandbox',
            $line[0] ?? '',
        );
        // Lo de quien transfiere son datos personales: es la única nota de privacidad de las
        // cuentas dedicadas (de description, external_reference y metadata no dice nada).
        preg_match(
            '/^- \*\*En las cuentas dedicadas,\*\* `payer` .*$/mu',
            self::section($readme, 'Seguridad'),
            $match,
        );
        $security = $match[0] ?? '';
        self::assertStringContainsString('son datos personales', $security);
        self::assertStringContainsString('no los escribas en logs', $security);
        foreach (['`description`', '`external_reference`', '`metadata`', 'sensibles'] as $text) {
            self::assertStringNotContainsString($text, $security, $text);
        }
        // Su ítem de «Antes de empezar» es el último: los anteriores tienen sus números fijos.
        preg_match_all(
            '/^(\d+)\. \*\*(.+?)\*\*(.*)$/mu',
            self::section($readme, 'Antes de empezar'),
            $items,
            PREG_SET_ORDER,
        );
        $last = $items[count($items) - 1] ?? [];
        self::assertSame(
            [(string) count($items), 'Para darle a cada cliente que te paga su propio CVU:'],
            [$last[1] ?? null, $last[2] ?? null],
        );
        foreach (
            [
                '`SANDBOX_NOT_SUPPORTED`',
                'Ver [Cuentas dedicadas](#cuentas-dedicadas).',
            ] as $text
        ) {
            self::assertStringContainsString($text, $last[3] ?? '', $text);
        }
        // Lo que hace falta empieza por tu negocio configurado: nada de cómo se habilitan, y
        // API_NOT_ENABLED va solo en la sección.
        self::assertStringStartsWith(
            ' tu negocio configurado en [Configuración › Negocio]'
                . '(https://raya.cash/dashboard/settings/business), con su nombre comercial '
                . 'aprobado, y, para enterarte',
            $last[3] ?? '',
        );
        self::assertStringNotContainsString('API_NOT_ENABLED', $last[3] ?? '');
        self::assertStringNotContainsStringIgnoringCase('habilit', $last[3] ?? '');
    }

    /**
     * De quién es un CVU: no se reusa, tampoco después de cerrar la cuenta, salvo que tu negocio
     * tenga vencimiento, y el titular es siempre tu nombre comercial. Lo dicen la sección, el
     * ejemplo y los docblocks, y ninguno dice lo de antes. En el CHANGELOG, las secciones ya
     * publicadas no cambian.
     */
    public function testTheDedicatedAccountsTextsTellWhoseTheCvuIs(): void
    {
        $section = self::section(self::readme(), 'Cuentas dedicadas');
        foreach (
            [
                'El CVU y su alias no se reusan, tampoco después de cerrarla, salvo que tu negocio '
                    . 'tenga vencimiento: después de `expires_at` pueden pasar a otra cuenta tuya. '
                    . 'Con vencimiento, una cuenta la identifican su `cvu` y su `created_at`; si '
                    . 'ya venció, no la cierres por su CVU: cerrarías la que hoy lo tiene.',
                '`holder_name` (el titular que ve quien transfiere: tu nombre comercial cuando '
                    . 'creaste la cuenta; no cambia después)',
                '`created_at`, `expires_at` (hasta cuándo el CVU es de esa cuenta, si tu negocio '
                    . 'tiene vencimiento; `null` si no), `closed_at` y `closed_by`.',
            ] as $text
        ) {
            self::assertStringContainsString($text, $section, $text);
        }
        $texts = array_filter(
            array_map(self::flat(...), self::dedicatedAccountTexts()),
            static fn(string $where): bool => !str_starts_with($where, 'CHANGELOG.md'),
            ARRAY_FILTER_USE_KEY,
        );
        foreach ($texts as $where => $text) {
            self::assertDoesNotMatchRegularExpression(
                '/nunca usó nadie|vuelven? a usar|RAYA CASH/u',
                $text,
                $where,
            );
        }
        foreach (
            [
                'examples/cuentas-dedicadas.php',
                'src/DedicatedAccount.php',
                'src/Service/DedicatedAccountService.php',
            ] as $file
        ) {
            self::assertStringContainsString(
                'salvo que tu negocio tenga vencimiento: después de expires_at pued',
                $texts[$file] ?? '',
                $file,
            );
        }
    }

    /**
     * Las cuentas dedicadas se cuentan sin el caso de uso de nadie: ni su sección del README, ni su
     * bloque de la 1.6.0 ni las secciones de la 1.6.1 y la 1.6.2 en el CHANGELOG, ni su ejemplo,
     * ni sus archivos de src/ usan las palabras de DEDICATED_ACCOUNT_BANNED. Solo esos textos: los
     * de otras funciones no se miran.
     */
    public function testTheDedicatedAccountsTextsNeverNameAUseCase(): void
    {
        $banned = '/' . implode('|', self::DEDICATED_ACCOUNT_BANNED) . '/iu';
        // La regla atrapa las palabras con mayúsculas y con o sin tilde, también en plural.
        foreach (self::DEDICATED_ACCOUNT_BANNED as $word) {
            $sample = strtoupper(str_replace('[ií]', 'i', $word)) . 's';
            self::assertMatchesRegularExpression($banned, $sample);
        }
        $texts = self::dedicatedAccountTexts();
        foreach ($texts as $where => $text) {
            self::assertStringContainsStringIgnoringCase('dedicad', $text, $where);
            self::assertDoesNotMatchRegularExpression($banned, $text, $where);
        }
        // El ejemplo avisa, antes que nada, que crea un CVU de verdad.
        self::assertStringContainsString(
            '// ATENCIÓN: crea un CVU real.',
            $texts['examples/cuentas-dedicadas.php'],
        );
    }

    /**
     * Las cuentas dedicadas nunca cuentan cómo se habilitan: ni su sección del README, ni su bloque
     * de la 1.6.0 ni las secciones de la 1.6.1 y la 1.6.2 en el CHANGELOG, ni su ejemplo, ni sus
     * archivos de src/ usan las frases de DEDICATED_ACCOUNT_ENABLEMENT (ni «piloto»), con
     * mayúsculas o sin ellas. Si tu cuenta todavía no las tiene, API_NOT_ENABLED va solo entre los
     * errores de la sección.
     */
    public function testTheDedicatedAccountsTextsNeverTellHowTheyAreEnabled(): void
    {
        foreach (self::dedicatedAccountTexts() as $where => $text) {
            foreach (self::DEDICATED_ACCOUNT_ENABLEMENT as $phrase) {
                self::assertStringNotContainsStringIgnoringCase($phrase, $text, $where);
            }
        }
    }

    /**
     * Tampoco tienen la nota de datos sensibles de description, external_reference y metadata
     * (salió el 2026-12-05): solo queda la de payer. Sin los cortes de línea de los docblocks.
     */
    public function testTheDedicatedAccountsTextsHaveNoSensitiveDataNote(): void
    {
        foreach (self::dedicatedAccountTexts() as $where => $text) {
            $flat = (string) preg_replace('/\s*\n\s*(\*\s+|\/\/\s*)?/', ' ', $text);
            foreach (['datos personales sensibles', 'no pongas datos personales'] as $phrase) {
                self::assertStringNotContainsStringIgnoringCase($phrase, $flat, $where);
            }
        }
    }

    /**
     * El bloque de las cuentas dedicadas en el CHANGELOG: en la sección de la 1.6.0, con los 3
     * endpoints, los 4 eventos, los 2 códigos y lo que PHP hace distinto
     * (DedicatedAccount::closeByCvu()).
     */
    public function testTheChangelogTellsTheDedicatedAccounts(): void
    {
        $changelog = (string) file_get_contents(dirname(__DIR__) . '/CHANGELOG.md');
        $version = strpos($changelog, "\n## 1.6.0");
        self::assertIsInt($version);
        $block = self::changelogDedicatedAccounts();
        $start = strpos($changelog, $block);
        self::assertIsInt($start);
        self::assertGreaterThan($version, $start);
        self::assertLessThan(strpos($changelog, "\n## ", $version + 1), $start);
        foreach (
            [
                'POST /v1/dedicated_accounts`',
                'GET /v1/dedicated_accounts/:cvu`',
                'POST /v1/dedicated_accounts/:cvu/close`',
                '`DedicatedAccount::closeByCvu($cvu)`',
                '`examples/cuentas-dedicadas.php`',
                ...self::DEDICATED_ACCOUNT_CODES,
                ...self::DEDICATED_ACCOUNT_EVENTS,
            ] as $text
        ) {
            self::assertStringContainsString($text, $block, $text);
        }
        self::assertStringNotContainsStringIgnoringCase('piloto', $block);
    }

    /**
     * Las cuentas de un solo uso (single_use), en «Cuentas dedicadas»: el parámetro, en su lugar
     * entre los de create; la primera transferencia que aceptamos la cierra (closed_by en
     * single_use, y llegan transfer_received y closed, en cualquier orden); las que no aceptamos
     * no la usan, las que llegan después se devuelven, de dos a la vez aceptamos una y se puede
     * cerrar antes; closed_by con su valor nuevo y el campo en la cuenta. Y lo mismo en el bloque
     * de la 1.6.0 del CHANGELOG, con el orden del body en las secciones de la 1.6.1 (sin alias) y
     * de la 1.6.2 (con alias otra vez).
     */
    public function testTheDedicatedAccountsSectionTellsTheSingleUseAccounts(): void
    {
        $section = self::section(self::readme(), 'Cuentas dedicadas');
        // Los parámetros de create, en el orden de la API: single_use entre amount y description.
        preg_match('/^- \*\*`create` recibe\*\*.*$/mu', $section, $line);
        $receives = $line[0] ?? '';
        $position = 0;
        foreach (
            [
                '`alias` (',
                '`amount` (',
                '`single_use` (',
                '`description`',
                '`external_reference` (',
                '`metadata` (',
            ] as $param
        ) {
            $found = strpos($receives, $param, $position);
            self::assertNotFalse($found, $param);
            $position = $found;
        }
        foreach (
            [
                "Y con `'single_use' => true` es de un solo uso",
                '`single_use` (`true` para que acepte una sola transferencia; sin él, o en `false` '
                    . 'o `null`, no se cierra sola y sigue aceptando las que cumplen sus reglas)',
                "- **De un solo uso** (`'single_use' => true`",
                'la cerramos sola, en ese mismo momento',
                '`closed_by` en `single_use` (`DedicatedAccount::CLOSED_BY_SINGLE_USE`)',
                '`closed_at` en cuándo la aceptamos',
                'te llegan `dedicated_account.transfer_received` y `dedicated_account.closed` '
                    . '(pueden llegar en cualquier orden)',
                'no la usan: se devuelven y la cuenta sigue `active`',
                'Las que llegan después de usada se devuelven (con `return_reason` en '
                    . '`account_closed`)',
                'desde la app o la web de Raya ya no se le puede transferir',
                'Si llegan dos a la vez, aceptamos una sola y la otra se devuelve.',
                'La podés cerrar antes de que se use (queda con `closed_by` en `account`), y '
                    . 'cerrar una ya usada la devuelve como está.',
                // closed_by con su valor nuevo, y el campo de la cuenta, después de amount.
                '`single_use`, era de un solo uso y ya la usaron; `expired`, venció: seguía '
                    . '`active` a su `expires_at` y la cerramos; pueden sumarse valores',
                '`amount` (`null`: cualquier monto), `single_use` (`true` si es de un solo uso), '
                    . '`currency`',
            ] as $text
        ) {
            self::assertStringContainsString($text, $section, $text);
        }
        $block = self::changelogDedicatedAccounts();
        foreach (
            [
                "'amount' => …, 'single_use' => …, 'description' => …",
                '(`alias`, `amount`, `single_use`, `description`, `external_reference` y '
                    . '`metadata`)',
                "- Cuentas de un solo uso: con `'single_use' => true`",
                '`DedicatedAccount::CLOSED_BY_SINGLE_USE`',
                '`amount` (`null`: cualquier monto), `single_use` (`bool`)',
                'Los `status`, `closed_by` y `return_reason` van documentados como `string`',
            ] as $text
        ) {
            self::assertStringContainsString($text, $block, $text);
        }
        // El orden del body en las secciones de después: sin alias en la 1.6.1, como salió, y con
        // alias primero otra vez en la 1.6.2, como en la 1.6.0.
        foreach (
            [
                '1.6.1' => '`amount`, `single_use`, `description`, `external_reference` y '
                    . '`metadata`.',
                '1.6.2' => '`alias`, `amount`, `single_use`, `description`, `external_reference` y '
                    . '`metadata`.',
            ] as $version => $order
        ) {
            self::assertStringContainsString(
                "El body viaja en el orden de la API: {$order}",
                self::changelogSection($version),
                $version,
            );
        }
    }

    /**
     * La sección de la 1.6.1 en el CHANGELOG, como salió: el alias de una cuenta dedicada ya no se
     * elegía (la 1.6.2 lo devolvió; el orden de las secciones lo mira
     * testTheChangelogTellsTheAliasIsBack). Lo que hacía la API (PARAMETER_UNKNOWN, sin
     * ALIAS_UNAVAILABLE), lo que hacía el SDK con 'alias' (\TypeError antes de mandar nada, también
     * en null, en los dos estilos), que $dedicatedAccount->alias no cambiaba, el catálogo en 69
     * códigos, el README y el ejemplo, y por qué no esperó a la 2.0.0. Con los nombres de PHP:
     * $dedicatedAccount, no $account (que en los ejemplos es de quien integra).
     */
    public function testTheChangelogTellsTheAliasIsNoLongerChosen(): void
    {
        $section = self::changelogSection('1.6.1');
        self::assertStringStartsWith(
            "## 1.6.1\n\nCuentas dedicadas: el alias ya no se elige. La API dejó de aceptar "
                . '`alias` al crear una cuenta dedicada: lo generamos siempre nosotros',
            $section,
        );
        foreach (
            [
                "`InvalidRequestException` con `getErrorCode() === 'PARAMETER_UNKNOWN'`",
                'También dejó de devolver `ALIAS_UNAVAILABLE`.',
                'Como `rayacash` 1.6.1 para Python y Node.js.',
                '`$client->dedicatedAccounts->create()` y `DedicatedAccount::create()` ya no '
                    . "reciben `'alias'` en `\$params`",
                'con cualquier valor (también `null`, que hasta la 1.6.0 no viajaba), falla con '
                    . '`\TypeError` sin mandar nada, como cualquier clave desconocida.',
                '- `$dedicatedAccount->alias` no cambia: es el alias que generamos, o `null` si no '
                    . 'pudimos registrarle uno (la cuenta recibe igual por su CVU).',
                '- Errores: sale `ALIAS_UNAVAILABLE`, y el catálogo queda en 69 códigos.',
                '«Cuentas dedicadas» y «Errores» sin el alias elegido, y lo mismo en '
                    . '`examples/cuentas-dedicadas.php`.',
                'por eso va en una versión de corrección y no espera a la 2.0.0.',
            ] as $text
        ) {
            self::assertStringContainsString($text, $section, $text);
        }
        self::assertDoesNotMatchRegularExpression('/\$account\b/', $section);
    }

    /**
     * La sección de la 1.6.2 en el CHANGELOG, justo antes de la de la 1.6.1: vuelve el alias
     * elegido de una cuenta dedicada y todo queda como en la 1.6.0. Que la API lo vuelve a
     * aceptar, que los dos create() vuelven a recibir 'alias' (string|null, con sus reglas; sin
     * él o en null, lo generamos nosotros), ALIAS_UNAVAILABLE de vuelta, con su clase y alias en
     * data.field, el catálogo otra vez en 70 códigos, el README y el ejemplo como en la 1.6.0, y
     * que el código que no pasa 'alias' sigue igual. Con los nombres de PHP: $client y $params,
     * no $account (que en los ejemplos es de quien integra).
     */
    public function testTheChangelogTellsTheAliasIsBack(): void
    {
        $changelog = (string) file_get_contents(dirname(__DIR__) . '/CHANGELOG.md');
        preg_match_all('/^## (\S+)$/m', $changelog, $versions);
        // Las tres seguidas y en este orden, donde estén: las versiones nuevas van arriba.
        $at = array_search('1.6.2', $versions[1], true);
        self::assertIsInt($at);
        self::assertSame(['1.6.2', '1.6.1', '1.6.0'], array_slice($versions[1], $at, 3));
        $section = self::changelogSection('1.6.2');
        self::assertStringStartsWith(
            "## 1.6.2\n\nCuentas dedicadas: vuelve el alias elegido. La 1.6.1 sacó `alias` de "
                . 'crear una cuenta dedicada, pero la API lo vuelve a aceptar',
            $section,
        );
        foreach (
            [
                'así que esta versión lo devuelve: todo queda como en la 1.6.0.',
                'Como `rayacash` 1.6.2 para Python y Node.js.',
                '`$client->dedicatedAccounts->create()` y `DedicatedAccount::create()` vuelven a '
                    . "recibir `'alias'` en `\$params` (`string|null`)",
                'de 6 a 20 caracteres (letras sin tildes ni ñ, números, punto o guion), que '
                    . 'empieza y termina con una letra o un número.',
                'Sin él (o en `null`, que no viaja), lo generamos nosotros.',
                '- Errores: vuelve `ALIAS_UNAVAILABLE` (`UnprocessableEntityException`, con '
                    . "`alias` en `getData()['field']`)",
                'El catálogo vuelve a 70 códigos.',
                '- README: «Cuentas dedicadas» y «Errores» como en la 1.6.0, y lo mismo en '
                    . '`examples/cuentas-dedicadas.php`.',
                "- El código que no pasa `'alias'` sigue igual que con la 1.6.1.",
            ] as $text
        ) {
            self::assertStringContainsString($text, $section, $text);
        }
        self::assertDoesNotMatchRegularExpression('/\$account\b/', $section);
    }

    /**
     * «Conciliación», justo después de «Cuentas dedicadas» y antes de «Raya Connect»: el índice,
     * el link a la referencia, desde qué versión existe, dónde está el COELSA ID, que es solo una
     * consulta, para qué transferencias sirve (y para cuáles no: not_found, salvo la de un cliente
     * de Raya PSP que ya registramos, que es listed con destination en account y listed en null),
     * a qué CVU fue cada destination, los 6 estados en el orden de la API con qué hacer (listed es
     * «registrada», no «cobrada»: se entrega según el status del objeto y nunca con listed en
     * null; el webhook que llega después de received; returned se devuelve «normalmente» y qué
     * hacer con cada returned.status; la regla de las 24 horas y que not_found no distingue lo
     * que no existe de lo ajeno), lo que falla antes de mandar nada y lo que valida la API, la
     * tabla de métodos, que no lleva Idempotency-Key (también en «Idempotencia»), que todavía no
     * está en el sandbox (también en la línea de lo que todavía no está) y payer_name en
     * «Seguridad». El ejemplo del README y el de examples/ miran el status del objeto de listed.
     * Sin cómo se emiten los CVUs, sin los números de los límites y sin que el banco verifica
     * nada.
     */
    public function testTheReconciliationSectionTellsTheStatusesTheErrorsAndTheSandbox(): void
    {
        $readme = self::readme();
        self::assertStringContainsString(
            "- [Cuentas dedicadas](#cuentas-dedicadas)\n- [Conciliación](#conciliación)\n"
                . "- [Raya Connect](#raya-connect)\n",
            $readme,
        );
        $dedicated = strpos($readme, "\n## Cuentas dedicadas\n");
        $start = strpos($readme, "\n## Conciliación\n");
        self::assertIsInt($dedicated);
        self::assertIsInt($start);
        self::assertSame($start, strpos($readme, "\n## ", $dedicated + 1));
        self::assertSame(
            strpos($readme, "\n## Raya Connect\n"),
            strpos($readme, "\n## ", $start + 1),
        );
        $section = self::section($readme, 'Conciliación');
        self::assertStringContainsString('https://raya.cash/api/reconciliations', $section);
        self::assertStringContainsString(
            '`$client->reconciliations` existe desde la 1.7.0.',
            $section,
        );
        foreach (
            [
                'Es solo una consulta: no acredita ni devuelve nada.',
                'en algunos bancos figura como «Código de identificación». Tiene 22 letras y '
                    . 'números',
                'es el mismo identificador que `reference` en un `Transfer` y en una '
                    . '`DedicatedAccountTransfer`',
                "| `\$client->reconciliations->create(['coelsa_id' => …])` | "
                    . '`POST /v1/reconciliations` | `Reconciliation` (HTTP 200, también en '
                    . '`not_found`) |',
                "| `Reconciliation::create(['coelsa_id' => …])` (estilo global) | "
                    . '`POST /v1/reconciliations` | Lo mismo |',
                "`getErrorCode() === 'PARAMETER_INVALID'` y `coelsa_id` en `\$e->getParam()`",
                "`getErrorCode() === 'BANK_UNAVAILABLE'`",
                "`getErrorCode() === 'SANDBOX_NOT_SUPPORTED'`",
                '**No lleva `Idempotency-Key`**',
                'al CVU de un pago tuyo: de la API, de un link de pago, de Raya.js o de Raya '
                    . 'Connect a tu nombre.',
                'No sirve para las transferencias a los CVUs de tus clientes de Raya PSP ni para '
                    . 'los pagos que tu app de Raya Connect cobra para tus cuentas conectadas: '
                    . 'esas responden `not_found`.',
                'esas responden `not_found`. La excepción es una transferencia a un cliente de '
                    . 'Raya PSP que ya registramos: responde `listed`, con `destination` en '
                    . '`account` y `listed` en `null`.',
                '`destination` (`Reconciliation::DESTINATION_*`: `account`, tu CVU: un depósito '
                    . 'en tu cuenta (o, ya registrada, una transferencia al CVU de un cliente tuyo '
                    . 'de Raya PSP); `payment`, el CVU de un pago tuyo: de la API, de un link de '
                    . 'pago, de Raya.js o de Raya Connect a tu nombre; `dedicated_account`, el de '
                    . 'una de tus cuentas dedicadas; `null` solo en `not_found`)',
                '  - `listed`: ya la registramos: está en tus movimientos, en el objeto de '
                    . '`listed`.',
                'Mirá el `status` de ese objeto: entregá solo con un pago `succeeded`, una '
                    . 'transferencia `completed` o una transferencia de cuenta dedicada `received` '
                    . '(un pago `failed` o `refunded`, o una transferencia `returned`, no suman a '
                    . 'tu saldo).',
                '`listed` llega en `null` en lo que no tiene un objeto en esta API (por ejemplo, '
                    . 'un pago de la integración anterior, o una transferencia a una cuenta '
                    . 'dedicada que no aceptamos y todavía estamos devolviendo).',
                'Si `listed` es `null`, no la des por cobrada: mirala en Transacciones, en el '
                    . 'dashboard.',
                '**No entregues nada con `received`:**',
                'Si pasaron más de 24 horas, no llega como `received` sino como `support`.',
                '`transfer.received` en tu CVU',
                '`payment.succeeded` en un pago (o `payment.failed`, si transfirieron de menos)',
                '`dedicated_account.transfer_received` en una cuenta dedicada (o '
                    . '`dedicated_account.transfer_returned`, si no la aceptamos)',
                '  - `returned`: llegó, pero ningún pago la tomó y no suma a tu saldo. '
                    . 'Normalmente se la devolvemos automáticamente a quien la hizo: `returned` '
                    . 'dice en qué está.',
                'No entregues nada. Con `returning` o `returned`, si quien te pagó todavía te '
                    . 'debe, pedile que vuelva a pagar; con `review` o `closed`, escribinos a '
                    . 'soporte@raya.cash con el comprobante.',
                '`returning`, se la estamos devolviendo; `returned`, se la devolvimos '
                    . '(`returned_at` dice cuándo); `review`, la estamos revisando antes de '
                    . 'devolverla; `closed`, no la devolvemos automáticamente: si tenés dudas, '
                    . 'escribinos a soporte@raya.cash.',
                'No distinguimos un COELSA ID que no existe de uno de una transferencia a otra '
                    . 'cuenta',
                'escribinos a soporte@raya.cash con el comprobante',
                '`Reconciliation\Transfer`',
                '`Reconciliation\Returned`',
                'Las 8 claves llegan siempre.',
                'Como solo consulta, probala con la clave secreta de tu cuenta (`raya_sk_live_…`).',
                '[`examples/conciliar-una-transferencia.php`]',
            ] as $text
        ) {
            self::assertStringContainsString($text, $section, $text);
        }
        // listed es «registrada», no «cobrada», y returned se devuelve «normalmente», no siempre.
        foreach (['ya está en tu cuenta', 'ya la tenés', 'decidí con `status`'] as $text) {
            self::assertStringNotContainsStringIgnoringCase($text, $readme, $text);
        }
        self::assertSame(
            substr_count($section, 'se la devolvemos automáticamente'),
            substr_count($section, 'Normalmente se la devolvemos automáticamente'),
        );
        // Los 6 estados, en el orden de la API, cada uno con su ítem.
        $position = 0;
        foreach (
            ['listed', 'received', 'returned', 'not_credited', 'support', 'not_found'] as $status
        ) {
            $found = strpos($section, "\n  - `{$status}`: ", $position);
            self::assertNotFalse($found, $status);
            $position = $found;
        }
        // Nada de cómo se emiten los CVUs por dentro, ni el banco que verifica, ni los topes.
        foreach (['pool', 'interruptor', 'philidor', 'coinag'] as $word) {
            self::assertStringNotContainsStringIgnoringCase($word, $section, $word);
        }
        self::assertDoesNotMatchRegularExpression('/banco (verifica|acepta|rechaza)/iu', $section);
        self::assertDoesNotMatchRegularExpression(
            '/\d+ (consultas|por minuto|por hora)/u',
            $section,
        );
        // Un solo ejemplo, con el cliente y coelsa_id.
        preg_match_all('/^```php\n(.*?)^```$/ms', $section, $blocks);
        self::assertCount(1, $blocks[1]);
        self::assertStringContainsString(
            "\$client->reconciliations->create(['coelsa_id' => \$coelsaId])",
            $blocks[1][0],
        );
        // Ese ejemplo y el de examples/ entregan solo si el objeto de listed suma a tu saldo, y el
        // de examples/ no promete la devolución con closed.
        $example = (string) file_get_contents(
            dirname(__DIR__) . '/examples/conciliar-una-transferencia.php',
        );
        foreach (
            [
                'Payment::STATUS_SUCCEEDED',
                'Transfer::STATUS_COMPLETED',
                'DedicatedAccountTransfer::STATUS_RECEIVED',
            ] as $text
        ) {
            self::assertStringContainsString($text, $blocks[1][0], $text);
            self::assertStringContainsString($text, $example, $text);
        }
        self::assertStringContainsString(
            "Returned::STATUS_CLOSED => 'No la devolvemos automáticamente",
            $example,
        );
        self::assertStringNotContainsStringIgnoringCase('ya está en tu cuenta', $example);
        // Sin Idempotency-Key, también en «Idempotencia»: el tercer POST sin ella.
        self::assertStringContainsString(
            'y la [conciliación](#conciliación) (`reconciliations->create`) son los únicos POST '
                . 'sin `Idempotency-Key`',
            self::section($readme, 'Idempotencia'),
        );
        // Todavía no en el sandbox: en la línea de lo que todavía no está.
        preg_match(
            '/^- \*\*Lo que todavía no está disponible en el sandbox:\*\*.*$/mu',
            self::section($readme, 'Sandbox'),
            $line,
        );
        self::assertStringContainsString(
            'como la [conciliación](#conciliación) (`reconciliations`), que solo consulta: '
                . 'probala con la clave secreta de tu cuenta (`raya_sk_live_…`)',
            $line[0] ?? '',
        );
        // Quién transfirió es un dato personal: va en «Seguridad».
        preg_match(
            '/^- \*\*En la conciliación,\*\* .*$/mu',
            self::section($readme, 'Seguridad'),
            $match,
        );
        $security = $match[0] ?? '';
        self::assertStringContainsString('`transfer->payer_name`', $security);
        self::assertStringContainsString('no los escribas en logs', $security);
    }

    /**
     * La sección de la 1.7.0 en el CHANGELOG, justo antes de la de la 1.6.2: la conciliación, con
     * su endpoint, su clase y las de adentro, el estilo global, que no lleva Idempotency-Key, que
     * no suma códigos de error (el catálogo sigue en 70), el README y el ejemplo, y sin cambios
     * incompatibles.
     */
    public function testTheChangelogTellsTheReconciliations(): void
    {
        $changelog = (string) file_get_contents(dirname(__DIR__) . '/CHANGELOG.md');
        preg_match_all('/^## (\S+)$/m', $changelog, $versions);
        // Las dos seguidas, donde estén: las versiones nuevas van arriba.
        $at = array_search('1.7.0', $versions[1], true);
        self::assertIsInt($at);
        self::assertSame(['1.7.0', '1.6.2'], array_slice($versions[1], $at, 2));
        $section = self::changelogSection('1.7.0');
        self::assertStringStartsWith("## 1.7.0\n\nConciliación: ", $section);
        foreach (
            [
                'Es solo una consulta: no acredita ni devuelve nada.',
                'Como `rayacash` 1.7.0 para Python y Node.js.',
                "`\$client->reconciliations->create(['coelsa_id' => …])` llama a "
                    . '`POST /v1/reconciliations`',
                'No lleva `Idempotency-Key`',
                '`Reconciliation` (`"object": "reconciliation"`, `Reconciliation::OBJECT_NAME`)',
                '`Reconciliation\Transfer`',
                '`Reconciliation\Returned`',
                '`Service\ReconciliationService`',
                '- Estilo global: `Reconciliation::create()`.',
                'Sin códigos de error nuevos: el catálogo sigue en 70.',
                '`examples/conciliar-una-transferencia.php`',
                '- Sin cambios incompatibles.',
            ] as $text
        ) {
            self::assertStringContainsString($text, $section, $text);
        }
    }

    /**
     * Las claves restringidas: sus 2 códigos en «Errores» y en «Seguridad», con la IP que vio la
     * API en getData()['ip']; las claves de prueba nunca son restringidas.
     */
    public function testTheRestrictedKeyCodesAreInErrorsAndSecurity(): void
    {
        $readme = self::readme();
        $errors = self::section($readme, 'Errores');
        $security = self::section($readme, 'Seguridad');
        foreach (self::RESTRICTED_KEY_CODES as $code) {
            self::assertStringContainsString("`{$code}`", $errors, $code);
            self::assertStringContainsString($code, $security, $code);
        }
        self::assertStringContainsString("`\$e->getData()['ip']`", $errors);
        self::assertStringContainsString("`\$e->getData()['ip']`", $security);
        // Sin una IP confiable, getData() es null: el README lo dice en los dos lugares.
        $nullData = '`$e->getData()` es `null` si no pudimos determinarla';
        self::assertStringContainsString($nullData, $errors);
        self::assertStringContainsString($nullData, $security);
        self::assertStringContainsString('Las claves de prueba nunca son restringidas.', $security);
        // Una IP compartida (VPN, WARP sin IP dedicada) no protege: cualquiera sale por ella.
        self::assertStringContainsString(
            'No cargues la IP de una VPN ni de un servicio que la comparte con otros usuarios',
            $security,
        );
    }

    /**
     * ACCOUNT_DESTINATION_NOT_ALLOWED: la marca de la cuenta (la pone Raya), con cualquier clave y
     * rotarla no la cambia. En la fila del 403 de «Errores», justo después del de la clave, y en
     * «Seguridad».
     */
    public function testTheAccountDestinationRuleIsInErrorsAndSecurity(): void
    {
        $readme = self::readme();
        preg_match(
            '/^\| `PermissionDeniedException` \| 403 \| .*$/mu',
            self::section($readme, 'Errores'),
            $rowMatch,
        );
        $cells = explode(' | ', $rowMatch[0] ?? '');
        $codes = explode(', ', $cells[2] ?? '');
        self::assertContains('`ACCOUNT_DESTINATION_NOT_ALLOWED`', $codes);
        self::assertSame(
            array_search('`API_KEY_DESTINATION_NOT_ALLOWED`', $codes, true) + 1,
            array_search('`ACCOUNT_DESTINATION_NOT_ALLOWED`', $codes, true),
        );
        self::assertStringContainsString(
            '`ACCOUNT_DESTINATION_NOT_ALLOWED`: tu cuenta solo puede transferir a cuentas del mismo'
                . ' titular, con cualquier clave',
            $cells[3] ?? '',
        );
        $security = self::section($readme, 'Seguridad');
        self::assertStringContainsString(
            "`getErrorCode() === 'ACCOUNT_DESTINATION_NOT_ALLOWED'`",
            $security,
        );
        self::assertStringContainsString('rotarla no lo cambia', $security);
    }

    /**
     * PAYOUTS_NOT_ACTIVATED en «Antes de empezar», en Payouts (antes de PAYOUT_ORIGIN_UNAVAILABLE:
     * la API mira primero la activación) y en la fila del 403 de «Errores», sin porcentajes ni el
     * banco.
     */
    public function testThePayoutsActivationIsInBeforeStartingPayoutsAndErrors(): void
    {
        $readme = self::readme();
        preg_match(
            '/^6\. \*\*Para enviar payouts a tus vendedores:\*\*.*$/mu',
            self::section($readme, 'Antes de empezar'),
            $itemMatch,
        );
        $item = $itemMatch[0] ?? '';
        self::assertStringContainsString(self::PAYOUTS_ACTIVATION_LINK, $item);
        self::assertStringContainsString(
            'hasta que la aprobemos, crear un payout da `PAYOUTS_NOT_ACTIVATED`',
            $item,
        );
        self::assertStringContainsString('`PAYOUT_ORIGIN_UNAVAILABLE`', $item);
        $connect = self::section($readme, 'Raya Connect');
        $notActivated = strpos($connect, '- **`PAYOUTS_NOT_ACTIVATED`** (403)');
        $origin = strpos($connect, '- **`PAYOUT_ORIGIN_UNAVAILABLE`** (403)');
        self::assertIsInt($notActivated);
        self::assertIsInt($origin);
        self::assertLessThan($origin, $notActivated);
        preg_match('/^- \*\*`PAYOUTS_NOT_ACTIVATED`\*\* \(403\).*$/mu', $connect, $bulletMatch);
        $bullet = $bulletMatch[0] ?? '';
        foreach (
            [
                self::PAYOUTS_ACTIVATION_LINK,
                "`getErrorCode() === 'PAYOUTS_NOT_ACTIVATED'`",
                'no se descuenta nada',
                '`retrieve` y `list` funcionan igual',
            ] as $text
        ) {
            self::assertStringContainsString($text, $bullet, $text);
        }
        // En «Errores», en la fila del 403: entre los códigos y en «Qué hacer».
        preg_match(
            '/^\| `PermissionDeniedException` \| 403 \| .*$/mu',
            self::section($readme, 'Errores'),
            $rowMatch,
        );
        $cells = explode(' | ', $rowMatch[0] ?? '');
        self::assertContains('`PAYOUTS_NOT_ACTIVATED`', explode(', ', $cells[2] ?? ''));
        self::assertStringContainsString(
            '`PAYOUTS_NOT_ACTIVATED`: activá los payouts desde Negocios › Connect › Transferencias',
            $cells[3] ?? '',
        );
        // Sin porcentajes ni el banco: la comisión y el origen no son parte de la activación.
        foreach ([$item, $bullet] as $text) {
            self::assertDoesNotMatchRegularExpression('/\d\s?%|banco/iu', $text);
        }
    }

    /**
     * TRANSFERS_NOT_ENABLED: crear transferencias viene deshabilitado en todas las cuentas y lo
     * habilita Raya, a pedido por soporte@raya.cash (consultar y listar no cambia). En «Antes de
     * empezar» y en la fila del 403 de «Errores», justo después de PAYOUTS_NOT_ACTIVATED, como en
     * el catálogo.
     */
    public function testTheTransfersAccessIsInBeforeStartingAndErrors(): void
    {
        $readme = self::readme();
        preg_match(
            '/^\d+\. \*\*Para enviar transferencias desde tu saldo:\*\*.*$/mu',
            self::section($readme, 'Antes de empezar'),
            $itemMatch,
        );
        $item = $itemMatch[0] ?? '';
        foreach (
            [
                'vienen deshabilitadas',
                'escribinos a soporte@raya.cash para habilitarlas',
                '`transfers->create` da `TRANSFERS_NOT_ENABLED`',
                'Consultar y listar tus transferencias funciona igual.',
            ] as $text
        ) {
            self::assertStringContainsString($text, $item, $text);
        }
        // En «Errores», en la fila del 403: entre los códigos y en «Qué hacer».
        preg_match(
            '/^\| `PermissionDeniedException` \| 403 \| .*$/mu',
            self::section($readme, 'Errores'),
            $rowMatch,
        );
        $cells = explode(' | ', $rowMatch[0] ?? '');
        $codes = explode(', ', $cells[2] ?? '');
        self::assertContains('`TRANSFERS_NOT_ENABLED`', $codes);
        self::assertSame(
            array_search('`PAYOUTS_NOT_ACTIVATED`', $codes, true) + 1,
            array_search('`TRANSFERS_NOT_ENABLED`', $codes, true),
        );
        self::assertStringContainsString(
            '`TRANSFERS_NOT_ENABLED`: escribinos a soporte@raya.cash para habilitar las'
                . ' transferencias por API en tu cuenta',
            $cells[3] ?? '',
        );
    }

    /**
     * Los `use` de cada ejemplo van juntos, sin líneas en blanco entre ellos, como en la doc web
     * (/api) y en los README de Python y Node.
     */
    public function testTheImportsOfEachExampleGoTogether(): void
    {
        foreach (self::blocks() as $block) {
            $header = [];
            foreach (explode("\n", $block['code']) as $line) {
                if (str_starts_with($line, 'use ')) {
                    $header[] = $line;
                } elseif ($header !== [] && trim($line) === '') {
                    $header[] = '';
                } elseif ($header !== []) {
                    break;
                }
            }
            while ($header !== [] && $header[array_key_last($header)] === '') {
                array_pop($header);
            }
            self::assertNotContains(
                '',
                $header,
                "README.md:{$block['line']} separa sus use:\n" . implode("\n", $header),
            );
        }
    }

    /**
     * Los status de recreate, como los devuelve la API: 200 con active o failed y 202 con
     * pending. El 201 es solo del alta (create).
     */
    public function testThePspSectionGivesRecreateTheStatusesOfTheApi(): void
    {
        $psp = self::section(self::readme(), 'Raya PSP');
        self::assertStringContainsString(
            '| `POST /v1/psp/customers/:id/recreate` | `PspCustomer`: `active` o `failed` '
                . '(HTTP 200), `pending` (HTTP 202) |',
            $psp,
        );
        self::assertStringContainsString(
            'y su historial, y responde `200` con `active` o `failed`, o `202` con `pending`.',
            $psp,
        );
        self::assertStringContainsString(
            '| `POST /v1/psp/customers` | `PspCustomer`: `active` o `failed` (HTTP 201), '
                . '`verifying` o `pending` (HTTP 202) |',
            $psp,
        );
    }

    /**
     * Crear un cliente tiene tres formas (A7): con Raya Identity va solo identity_verification (el
     * ejemplo no manda ni tax_id ni name ni person_type), con las fotos van los datos y las tres
     * URLs (sin gender: el sexo sale del DNI) y una persona jurídica va sin fotos. Por eso
     * CUSTOMER_DATA_MISMATCH queda solo para la razón social y CUSTOMER_ALREADY_EXISTS también
     * vale para una verificación que ya usaste.
     */
    public function testThePspSectionTellsTheThreeWaysToCreateACustomer(): void
    {
        $readme = self::readme();
        $psp = self::section($readme, 'Raya PSP');
        foreach (
            [
                '| Se verificó con Raya Identity | Solo `identity_verification` |',
                '| Es una persona humana y lo verificaste vos (tu propio KYC o el de otro '
                    . 'proveedor) | `tax_id`, `name`, `person_type` `F`, `document_front_url`, '
                    . '`document_back_url` y `selfie_url` |',
                '| Es una persona jurídica | `tax_id`, `name` y `person_type` `J` |',
                "\$pspCustomer = \$client->psp->customers->create(\n    [\n"
                    . "        'identity_verification' => 'idv_3kT9vQ2mXw7Lp0aBcD4eF6gH',\n"
                    . "        'external_reference' => 'cliente-8812', // tu id del cliente, sin "
                    . "datos personales\n"
                    . "        'metadata' => ['plan' => 'pro'],\n    ],\n",
                'si la razón social no coincide, `CUSTOMER_DATA_MISMATCH`, con `name` en '
                    . "`\$e->getData()['field']`",
                'Si ya tenés un cliente con ese CUIL o CUIT, o con esa verificación, '
                    . '`CUSTOMER_ALREADY_EXISTS`',
            ] as $text
        ) {
            self::assertStringContainsString($text, $psp, $text);
        }
        self::assertStringNotContainsString("'tax_id' =>", $psp);
        self::assertStringNotContainsStringIgnoringCase('gender', $readme);
    }

    public function testTheSourcesDoNotNameOtherProviders(): void
    {
        // Los docblocks salen con el paquete (tu IDE los muestra). El nombre va armado, así el
        // grep del repo sigue limpio.
        $competitor = 'str' . 'ipe';
        $files = self::sourceFiles(dirname(__DIR__) . '/src');
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            self::assertStringNotContainsStringIgnoringCase(
                $competitor,
                (string) file_get_contents($file),
                $file,
            );
        }
        self::assertStringNotContainsStringIgnoringCase($competitor, self::readme());
    }

    /**
     * Tampoco nombran los archivos de la API por dentro ni dicen que un CVU puede salir a nombre de
     * Raya Cash: sale con tu nombre comercial.
     */
    public function testTheSourcesDoNotNameWhatIsInsideTheApi(): void
    {
        foreach (self::sourceFiles(dirname(__DIR__) . '/src') as $file) {
            self::assertDoesNotMatchRegularExpression(
                '/\.py\b|publicapi|RAYA CASH|o de Raya Cash/',
                self::flat((string) file_get_contents($file)),
                $file,
            );
        }
    }

    /** @return iterable<string, array{string}> */
    public static function phpFiles(): iterable
    {
        foreach (['examples', 'scripts'] as $folder) {
            foreach (glob(dirname(__DIR__) . "/{$folder}/*.php") ?: [] as $file) {
                yield "{$folder}/" . basename($file) => [$file];
            }
        }
    }

    #[DataProvider('phpFiles')]
    public function testExamplesAndScriptsCompile(string $file): void
    {
        [$status, $output] = self::php(['-l', $file]);
        self::assertSame(0, $status, $output);
    }

    /** @return iterable<string, array{string}> */
    public static function snippets(): iterable
    {
        foreach (self::blocks() as $block) {
            yield "README.md:{$block['line']}" => [$block['code']];
        }
        foreach (glob(dirname(__DIR__) . '/examples/*.php') ?: [] as $file) {
            yield 'examples/' . basename($file) => [(string) file_get_contents($file)];
        }
    }

    /**
     * Lo que los ejemplos nombran del SDK existe: las clases que importan, sus métodos estáticos
     * y constantes, y los métodos y campos de $client, $payment, $transfer… (también en los
     * comentarios). Los de Laravel y Symfony no pasan por PHPStan: esto los cubre.
     */
    #[DataProvider('snippets')]
    public function testSnippetsOnlyUseWhatTheSdkHas(string $code): void
    {
        $problems = [];
        // El cliente es $client en todos lados: un $raya viejo falla, también sin ->.
        if (preg_match('/\$raya\b/', $code) === 1) {
            $problems[] = '$raya: el cliente se llama $client';
        }
        $imports = self::sdkImports($code);
        foreach ($imports as $class) {
            if (!class_exists($class) && !interface_exists($class)) {
                $problems[] = "{$class} no existe";
            }
        }

        preg_match_all('/\b([A-Z]\w*)::(\w+)(\s*\()?/', $code, $statics, PREG_SET_ORDER);
        foreach ($statics as $match) {
            $class = $imports[$match[1]] ?? null;
            $member = $match[2];
            if ($class === null || $member === 'class' || !class_exists($class)) {
                continue;
            }
            $name = "{$match[1]}::{$member}";
            if (($match[3] ?? '') === '') {
                if (!defined("{$class}::{$member}")) {
                    $problems[] = "{$name} no existe";
                }
            } elseif (!method_exists($class, $member)) {
                $problems[] = "{$name}() no existe";
            } elseif (!(new \ReflectionMethod($class, $member))->isStatic()) {
                $problems[] = "{$name}() no es estático";
            }
        }

        preg_match_all(
            '/\$(\w+)->(\w+)(\s*\()?(?:->(\w+)(\s*\()?)?/',
            $code,
            $chains,
            PREG_SET_ORDER,
        );
        foreach ($chains as $match) {
            $classes = self::VARIABLES[$match[1]] ?? null;
            if ($classes === null) {
                if (!in_array($match[1], self::FOREIGN, true)) {
                    $problems[] = "\${$match[1]}: sumala a VARIABLES (si es del SDK) o a FOREIGN";
                }
                continue;
            }
            $member = $match[2];
            $call = ($match[3] ?? '') !== '';
            $owner = self::owner($classes, $member, $call);
            if ($owner === null) {
                $problems[] = "\${$match[1]}->{$member}" . ($call ? '()' : '') . ' no existe';
                continue;
            }
            // Un nivel más: $client->payments->create(), $payment->bank_transfer->cvu.
            $next = $match[4] ?? '';
            $nested = $call || $next === '' ? null : self::memberClass($owner, $member);
            $nextCall = ($match[5] ?? '') !== '';
            if ($nested !== null && self::owner([$nested], $next, $nextCall) === null) {
                $problems[] = "\${$match[1]}->{$member}->{$next}" . ($nextCall ? '()' : '')
                    . ' no existe';
            }
        }
        self::assertSame([], $problems);
    }

    /**
     * «Monto abierto», entre «Montos» e «Idempotencia»: el índice, desde qué versión, el pago sin
     * amount, el webhook que decide con amount_received y lo que hace tropezar (0, la idempotencia,
     * los links de pago y el sandbox).
     */
    public function testTheReadmeCoversOpenAmountPayments(): void
    {
        $readme = self::readme();
        self::assertStringContainsString(
            "- [Montos](#montos)\n- [Monto abierto](#monto-abierto)\n"
                . "- [Idempotencia](#idempotencia)\n",
            $readme,
        );
        $start = strpos($readme, "\n## Monto abierto\n");
        self::assertNotFalse($start);
        self::assertLessThan($start, (int) strpos($readme, "\n## Montos\n"));
        self::assertGreaterThan($start, (int) strpos($readme, "\n## Idempotencia\n"));
        $section = self::section($readme, 'Monto abierto');
        foreach (
            [
                'existen desde la 1.6.0',
                "`'amount' => null`",
                '`amount_received`',
                '`int|float|null`',
                'https://raya.cash/pago/',
                'Cuenta solo la primera transferencia',
                "Nunca mandes `'amount' => 0`",
                "`getErrorCode() === 'PARAMETER_INVALID'`",
                "`getErrorCode() === 'IDEMPOTENCY_KEY_REUSED'`",
                'links de pago de monto abierto',
                "`getErrorCode() === 'PARAMETER_MISSING'`",
            ] as $text
        ) {
            self::assertStringContainsString($text, $section);
        }
        // El ejemplo crea el pago sin amount y el del webhook decide con amount_received.
        preg_match_all('/^```php\n(.*?)^```$/ms', $section, $blocks);
        self::assertCount(2, $blocks[1]);
        self::assertStringContainsString(
            "\$client->payments->create(\n    ['description' => 'Donación'",
            $blocks[1][0],
        );
        self::assertStringNotContainsString("'amount'", $blocks[1][0]);
        self::assertStringContainsString('$object->amount_received', $blocks[1][1]);
        // El sandbox lo repite: simulateTransfer() necesita el amount de un pago de monto abierto.
        self::assertStringContainsString(
            'En un pago de [monto abierto](#monto-abierto), `amount` es obligatorio',
            self::section($readme, 'Sandbox'),
        );
    }

    public function testTheTableOfContentsMatchesTheSections(): void
    {
        $readme = self::readme();
        preg_match_all('/^## (.+)$/m', $readme, $headings);
        $sections = array_values(array_diff($headings[1], ['Contenido']));
        preg_match('/^## Contenido\n\n((?:- .+\n)+)/m', $readme, $toc);
        preg_match_all('/^- \[(.+)\]\(#(.+)\)$/m', $toc[1] ?? '', $entries, PREG_SET_ORDER);
        self::assertSame(
            array_map(static fn(string $title): array => [$title, self::anchor($title)], $sections),
            array_map(static fn(array $entry): array => [$entry[1], $entry[2]], $entries),
        );
    }

    // --- Ayudas -------------------------------------------------------------------------------

    /**
     * Los .php bajo $dir, recursivo.
     *
     * @return list<string>
     */
    private static function sourceFiles(string $dir): array
    {
        $files = [];
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = "{$dir}/{$entry}";
            if (is_dir($path)) {
                $files = [...$files, ...self::sourceFiles($path)];
            } elseif (str_ends_with($entry, '.php')) {
                $files[] = $path;
            }
        }

        return $files;
    }

    private static function readme(): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/README.md');
    }

    /** Una sección del README: desde su «## Título» hasta la siguiente «## ». */
    private static function section(string $readme, string $title): string
    {
        $start = strpos($readme, "\n## {$title}\n");
        self::assertNotFalse($start, "El README no tiene la sección «{$title}».");
        $end = strpos($readme, "\n## ", $start + 1);
        return substr($readme, $start, $end === false ? null : $end - $start);
    }

    /** Una sección del CHANGELOG: desde su «## X.Y.Z» hasta la siguiente «## ». */
    private static function changelogSection(string $version): string
    {
        $changelog = (string) file_get_contents(dirname(__DIR__) . '/CHANGELOG.md');
        $start = strpos($changelog, "\n## {$version}\n");
        self::assertIsInt($start, "El CHANGELOG no tiene la sección «## {$version}».");
        $end = strpos($changelog, "\n## ", $start + 1);
        return substr($changelog, $start + 1, $end === false ? null : $end - $start - 1);
    }

    /**
     * El bloque de las cuentas dedicadas de la 1.6.0 en el CHANGELOG: su párrafo («Cuentas
     * dedicadas: …») y su lista, hasta la primera línea en blanco después de ella. Lo demás de la
     * sección (lo de otras funciones) no es parte. Se busca desde «## 1.6.0»: las secciones de la
     * 1.6.1 y la 1.6.2, más arriba, también empiezan con «Cuentas dedicadas: ».
     */
    private static function changelogDedicatedAccounts(): string
    {
        $changelog = (string) file_get_contents(dirname(__DIR__) . '/CHANGELOG.md');
        $version = strpos($changelog, "\n## 1.6.0\n");
        self::assertIsInt($version, 'El CHANGELOG no tiene la sección «## 1.6.0».');
        $start = strpos($changelog, "\nCuentas dedicadas: ", $version);
        self::assertIsInt($start, 'El CHANGELOG no tiene el bloque de las cuentas dedicadas.');
        $list = strpos($changelog, "\n\n- ", $start);
        self::assertIsInt($list);
        $end = strpos($changelog, "\n\n", $list + 2);
        return substr($changelog, $start, $end === false ? null : $end - $start);
    }

    /**
     * Los textos de las cuentas dedicadas, por dónde están: su sección del README, su bloque de la
     * 1.6.0 y las secciones de la 1.6.1 y la 1.6.2 en el CHANGELOG, su ejemplo y sus archivos de
     * src/.
     *
     * @return array<string, string>
     */
    private static function dedicatedAccountTexts(): array
    {
        $texts = [
            'README.md › Cuentas dedicadas' => self::section(self::readme(), 'Cuentas dedicadas'),
            'CHANGELOG.md › 1.6.0 › Cuentas dedicadas' => self::changelogDedicatedAccounts(),
            'CHANGELOG.md › 1.6.1' => self::changelogSection('1.6.1'),
            'CHANGELOG.md › 1.6.2' => self::changelogSection('1.6.2'),
        ];
        foreach (
            [
                'examples/cuentas-dedicadas.php',
                'src/DedicatedAccount.php',
                'src/DedicatedAccountTransfer.php',
                'src/DedicatedAccountTransfer/Payer.php',
                'src/Service/DedicatedAccountService.php',
            ] as $file
        ) {
            $texts[$file] = (string) file_get_contents(dirname(__DIR__) . "/{$file}");
        }
        return $texts;
    }

    /**
     * La fila de una excepción en la tabla de «Errores»: sus códigos, en orden, y qué hacer.
     *
     * @return array{list<string>, string}
     */
    private static function errorRow(string $class): array
    {
        $errors = self::section(self::readme(), 'Errores');
        $pattern = "/^\\| `{$class}`[^|]*\\| [^|]+ \\| ([^|]+) \\| (.+) \\|$/m";
        self::assertSame(1, preg_match($pattern, $errors, $row), $class);
        preg_match_all('/`([A-Z_]+)`/', $row[1] ?? '', $codes);
        return [$codes[1], $row[2] ?? ''];
    }

    /**
     * Los textos de los links de pago, por dónde están: su sección del README, la de la 1.8.0 en el
     * CHANGELOG, su ejemplo y sus archivos de src/.
     *
     * @return array<string, string>
     */
    private static function paymentLinkTexts(): array
    {
        $root = dirname(__DIR__);
        $texts = [
            'README.md › Links de pago' => self::section(self::readme(), 'Links de pago'),
            'CHANGELOG.md › 1.8.0' => self::changelogSection('1.8.0'),
        ];
        foreach (
            [
                "{$root}/examples/links-de-pago.php",
                "{$root}/src/Product.php",
                "{$root}/src/PaymentLink.php",
                "{$root}/src/Service/ProductService.php",
                "{$root}/src/Service/PaymentLinkService.php",
                ...self::sourceFiles("{$root}/src/PaymentLink"),
            ] as $file
        ) {
            $texts[substr($file, strlen($root) + 1)] = (string) file_get_contents($file);
        }
        return $texts;
    }

    /**
     * Corre un ejemplo como está escrito, en otro proceso y contra un servidor falso que responde
     * $replies ([status, JSON], en orden). Devuelve el código de salida, lo que escribió y lo que
     * mandó: el método, la ruta con su query, el body parseado (null si no llevaba) y la
     * Idempotency-Key (null si no fue). Ver Support/offline-script.php.
     *
     * @param list<string> $arguments El archivo y sus argumentos; vacío si el código va en $code.
     * @param list<array{int, mixed}> $replies
     * @return array{int, string, list<array{string, string, mixed, string|null}>}
     */
    private static function runOffline(array $arguments, array $replies, string $code = ''): array
    {
        $file = tempnam(sys_get_temp_dir(), 'rayacash-offline-');
        self::assertNotFalse($file);
        $queue = [];
        foreach ($replies as [$replyStatus, $json]) {
            $queue[] = ['status' => $replyStatus, 'json' => $json];
        }
        try {
            $flags = JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION;
            file_put_contents($file, json_encode($queue, $flags));
            [$status, $output] = self::php(
                [
                    '-d', 'xdebug.mode=off',
                    '-d', 'auto_prepend_file=' . __DIR__ . '/Support/offline-script.php',
                    '-d', "rayacash.offline={$file}",
                    ...$arguments,
                ],
                $code,
            );
            $written = (string) file_get_contents($file);
        } finally {
            unlink($file);
        }
        $result = json_decode($written, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($result);
        $problem = "No terminó, o sobran respuestas: {$output}";
        self::assertSame(0, $result['pending'] ?? null, $problem);
        /** @var list<array{method: string, target: string, body: string|null, key: string|null}> */
        $sent = $result['requests'] ?? [];
        $requests = [];
        foreach ($sent as $request) {
            $body = $request['body'] === null
                ? null
                : json_decode($request['body'], true, 512, JSON_THROW_ON_ERROR);
            $requests[] = [$request['method'], $request['target'], $body, $request['key']];
        }
        return [$status, $output, $requests];
    }

    /**
     * Cada POST lleva una Idempotency-Key distinta, un UUID v4; un GET y un DELETE, ninguna.
     *
     * @param list<array{string, string, mixed, string|null}> $requests
     */
    private static function assertKeysOnlyInPosts(array $requests): void
    {
        $keys = [];
        foreach ($requests as [$method, $target, , $key]) {
            if ($method === 'POST') {
                self::assertMatchesRegularExpression(self::UUID_V4, $key ?? '', $target);
                $keys[] = $key;
            } else {
                self::assertNull($key, "{$method} {$target}");
            }
        }
        self::assertSame($keys, array_values(array_unique($keys)));
    }

    /**
     * Los bloques ```php del README: el código, la línea donde empieza y su posición.
     *
     * @return list<array{code: string, line: int, offset: int}>
     */
    private static function blocks(): array
    {
        $readme = self::readme();
        preg_match_all('/^```php\n(.*?)^```$/ms', $readme, $matches, PREG_OFFSET_CAPTURE);
        $blocks = [];
        foreach ($matches[1] as [$code, $offset]) {
            $blocks[] = [
                'code' => $code,
                'line' => substr_count(substr($readme, 0, $offset), "\n") + 1,
                'offset' => $offset,
            ];
        }
        return $blocks;
    }

    /** Un texto sin sus cortes de línea, tampoco los de un docblock o de un comentario. */
    private static function flat(string $text): string
    {
        return (string) preg_replace('~\s+(?:(?:\*|//)\s+)?~u', ' ', $text);
    }

    /**
     * Las clases del SDK que importa un ejemplo, por el nombre con que las usa.
     *
     * @return array<string, string>
     */
    private static function sdkImports(string $code): array
    {
        preg_match_all(
            '/^use (RayaCash\\\\[\w\\\\]+)(?: as (\w+))?;$/m',
            $code,
            $matches,
            PREG_SET_ORDER,
        );
        $imports = [];
        foreach ($matches as $match) {
            $class = $match[1];
            $alias = ($match[2] ?? '') !== ''
                ? $match[2]
                : substr($class, (int) strrpos($class, '\\') + 1);
            $imports[$alias] = $class;
        }
        return $imports;
    }

    /**
     * La primera de $classes que tiene ese método (con $call) o ese campo: una propiedad de
     * verdad o, en los objetos de la API, un @property-read. null si ninguna.
     *
     * @param list<class-string> $classes
     * @return class-string|null
     */
    private static function owner(array $classes, string $member, bool $call): ?string
    {
        foreach ($classes as $class) {
            $found = $call
                ? method_exists($class, $member)
                : (property_exists($class, $member)
                    || isset(self::documentedFields($class)[$member]));
            if ($found) {
                return $class;
            }
        }
        return null;
    }

    /**
     * La clase de un campo: el tipo de una propiedad (los servicios de RayaClient) o el que
     * documenta el objeto (Payment\BankTransfer…). null si no es una sola clase.
     *
     * @param class-string $class
     * @return class-string|null
     */
    private static function memberClass(string $class, string $member): ?string
    {
        if (property_exists($class, $member)) {
            $type = (new \ReflectionProperty($class, $member))->getType();
            $name = $type instanceof \ReflectionNamedType ? $type->getName() : '';
            return class_exists($name) ? $name : null;
        }
        $type = str_replace(['|null', 'null|'], '', self::documentedFields($class)[$member] ?? '');
        $namespace = substr($class, 0, (int) strrpos($class, '\\'));
        $nested = "{$namespace}\\{$type}";
        return preg_match('/\A[A-Z][\w\\\\]*\z/', $type) === 1 && class_exists($nested)
            ? $nested
            : null;
    }

    /**
     * Los campos que documenta un objeto de la API (@property-read), con su tipo.
     *
     * @param class-string $class
     * @return array<string, string>
     */
    private static function documentedFields(string $class): array
    {
        if (!is_a($class, RayaObject::class, true)) {
            return [];
        }
        $doc = (string) (new \ReflectionClass($class))->getDocComment();
        preg_match_all('/@property-read\s+([^$]*?)\s*\$(\w+)/', $doc, $matches, PREG_SET_ORDER);
        $fields = [];
        foreach ($matches as $match) {
            $fields[$match[2]] = $match[1];
        }
        return $fields;
    }

    /** El ancla que arma GitHub para un título: minúsculas, sin puntuación y con guiones. */
    private static function anchor(string $title): string
    {
        $slug = (string) preg_replace('/[^\p{L}\p{N}\- ]/u', '', strtolower($title));
        return str_replace(' ', '-', $slug);
    }
}
