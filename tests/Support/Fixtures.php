<?php

declare(strict_types=1);

namespace RayaCash\Tests\Support;

/**
 * Los objetos de ejemplo de la referencia de la API (raya.cash/llm/api.md), copiados tal cual de
 * tests/fixtures.py de rayacash-python (y de fixtures.ts de rayacash-node). Las claves de prueba
 * vienen de su helpers.py.
 *
 * Son arrays de PHP con los mismos valores y el mismo orden: MockApi::add() los manda como JSON.
 * Un objeto JSON vacío ({}) no se puede escribir como array: donde importe, va new \stdClass().
 */
final class Fixtures
{
    // Partidas en dos para que ningún escáner de secretos las tome por claves reales.
    public const TEST_KEY = 'raya_sk_live_' . '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKL';
    public const OTHER_KEY = 'raya_sk_live_' . 'ZYXWVUTSRQPONMLKJIHGFEDCBAzyxwvutsrqponmlkjihgfe';

    public const BALANCE = ['object' => 'balance', 'available' => 152340.5, 'currency' => 'ARS'];

    public const TRANSFER_OUTBOUND_PENDING = [
        'id' => '8f4d2c1e-6b7a-4e39-9c05-2a1b3d4e5f60',
        'object' => 'transfer',
        'direction' => 'outbound',
        'status' => 'pending',
        'amount' => 25000,
        'fee' => 0,
        'net_amount' => 25000,
        'currency' => 'ARS',
        'counterparty' => [
            'name' => 'Proveedora Ejemplo S. A.',
            'tax_id' => '30123456782',
            'account' => '0000123380736153041182',
            'alias' => 'proveedor.ejemplo',
        ],
        'description' => 'Transferencia',
        'reference' => null,
        'created_at' => '2026-10-24T13:58:12Z',
    ];

    public const TRANSFER_INBOUND = [
        'id' => '3b9e7a14-2c5d-4f86-a1b0-9d8c7e6f5a43',
        'object' => 'transfer',
        'direction' => 'inbound',
        'status' => 'completed',
        'amount' => 48300,
        'fee' => 130.41,
        'net_amount' => 48169.59,
        'currency' => 'ARS',
        'counterparty' => [
            'name' => 'Juan Ejemplo',
            'tax_id' => '20123456785',
            'account' => '0000123319112992888845',
            'alias' => null,
        ],
        'description' => 'Alquiler octubre',
        'reference' => 'K4P9W2X7M1Q8V3B6N5D0RT',
        'created_at' => '2026-10-24T14:05:41Z',
    ];

    // Como {**TRANSFER_OUTBOUND_PENDING, …} en Python: las claves repetidas quedan en su lugar.
    public const TRANSFER_OUTBOUND_COMPLETED = [
        ...self::TRANSFER_OUTBOUND_PENDING,
        'status' => 'completed',
        'reference' => 'R8T2N6V1X9K4M7Q3B5W0PZ',
    ];

    public const NEXT_CURSOR
        = 'MjAyNi0xMC0yNFQxMzo1ODoxMlp8OGY0ZDJjMWUtNmI3YS00ZTM5LTljMDUtMmExYjNkNGU1ZjYw';

    public const TRANSFER_LIST = [
        'object' => 'list',
        'data' => [self::TRANSFER_INBOUND, self::TRANSFER_OUTBOUND_COMPLETED],
        'has_more' => true,
        'next_cursor' => self::NEXT_CURSOR,
    ];

    public const PAYMENT_ID = 'c2a7e5d1-9b34-4f0a-8e62-71d5b3c9a0f8';

    public const PAYMENT_PENDING = [
        'id' => self::PAYMENT_ID,
        'object' => 'payment',
        'status' => 'pending',
        'amount' => 15000,
        'amount_received' => null,
        'currency' => 'ARS',
        'description' => 'Pedido #1042',
        'external_reference' => 'pedido-1042',
        'bank_transfer' => ['cvu' => '0000123322813466534007', 'alias' => 'raya.cash.ejemplo'],
        'checkout_url' => 'https://raya.cash/payments/' . self::PAYMENT_ID,
        'return_url' => 'https://tienda.example.com/pedidos/1042',
        'payer' => null,
        'failure_code' => null,
        'metadata' => ['cliente_id' => '8812'],
        'expires_at' => '2026-10-25T14:00:00Z',
        'paid_at' => null,
        'refunded_at' => null,
        'created_at' => '2026-10-24T14:00:00Z',
    ];

    public const PAYMENT_SUCCEEDED = [
        ...self::PAYMENT_PENDING,
        'status' => 'succeeded',
        'amount_received' => 15000,
        'payer' => [
            'name' => 'María Ejemplo',
            'tax_id' => '27123456781',
            'account' => '0000123300602983525937',
        ],
        'paid_at' => '2026-10-24T14:12:09Z',
    ];

    public const PAYMENT_REFUNDED = [
        ...self::PAYMENT_SUCCEEDED,
        'status' => 'refunded',
        'refunded_at' => '2026-10-24T15:30:00Z',
    ];

    // Un pago de monto abierto (creado sin amount): las mismas claves, en el mismo orden, con
    // amount en null mientras no llega la transferencia y checkout_url en /pago/<id>, la página
    // sin monto.
    public const OPEN_PAYMENT_ID = '8f3b2c71-5d4e-4a96-b0c8-2e7f1a9d6c53';

    public const PAYMENT_OPEN_PENDING = [
        ...self::PAYMENT_PENDING,
        'id' => self::OPEN_PAYMENT_ID,
        'amount' => null,
        'description' => 'Donación',
        'external_reference' => 'donacion-731',
        'checkout_url' => 'https://raya.cash/pago/' . self::OPEN_PAYMENT_ID,
        'return_url' => null,
        'metadata' => [],
    ];

    // Pagado: la primera transferencia es su monto, así que amount es igual a amount_received.
    public const PAYMENT_OPEN_SUCCEEDED = [
        ...self::PAYMENT_OPEN_PENDING,
        'status' => 'succeeded',
        'amount' => 2750.5,
        'amount_received' => 2750.5,
        'payer' => [
            'name' => 'María Ejemplo',
            'tax_id' => '27123456781',
            'account' => '0000123300602983525937',
        ],
        'paid_at' => '2026-10-24T14:12:09Z',
    ];

    public const EVENT_PAYMENT_SUCCEEDED = [
        'id' => 'evt_4mQ8sT2vX7bN1kR5wZ9cH3jL',
        'object' => 'event',
        'type' => 'payment.succeeded',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T14:12:09Z',
        'data' => ['object' => self::PAYMENT_SUCCEEDED],
    ];

    // Vectores fijos de la firma (raya-api webhooks/tests_crypto.py y api.md).
    public const WEBHOOK_TEST_BODY = '{"id":"evt_test","object":"event","type":"webhook.test"}';
    public const WEBHOOK_TEST_TIMESTAMP = 1700000000;
    public const WEBHOOK_SECRET = 'whsec_test_5f2b8c1e';
    public const WEBHOOK_SIGNATURE
        = '2d8099cd1fe615acd8a181903c2478d2526fc47c784558a9c4e512619c4e60d8';
    public const WEBHOOK_OLD_SECRET = 'whsec_old_0a9d';
    public const WEBHOOK_OLD_SIGNATURE
        = '8e449e40286c1e331a636dd9e38ab4a548c3c9a09733fa05205d7a10623ecc45';

    // --- Raya Connect (api.md › Connect y Usuarios) ------------------------------------------

    // La app de ejemplo (Tienda Ejemplo), la de utils/apiReferenceRequests.ts de raya-web. El
    // client_secret es sintético, partido en dos como las claves.
    public const CLIENT_ID = '7650337728110670';
    public const CLIENT_SECRET
        = 'raya_cs_live_' . 'TestSecret0123456789abcdefghijklmnopqrstuvwxyzAB';
    public const CODE = 'c0d3ejemploQx9Km2Pr4Tv6Wy8Za1Bc3De5Fg7Hj0Kn';
    public const REDIRECT_URI = 'https://tienda.example.com/raya/callback';
    public const NOTIFICATION_URL = 'we_3fN8kQ2vX7mB1pR5tZ9cW4yD';

    // La cuenta conectada de los ejemplos y su access_token (sintético: 48 caracteres base62).
    public const USER_ID = '9d4f2b7e-3c61-4e0a-9b8f-2a5c7d1e6f40';
    public const ACCESS_TOKEN
        = 'raya_at_live_' . '4mQ8sT2vX7bN1kR5wZ9cH3jLpD6fG0aEyU8iO2pA5sD7fG9hJk';

    public const OAUTH_TOKEN = [
        'object' => 'oauth_token',
        'access_token' => self::ACCESS_TOKEN,
        'token_type' => 'Bearer',
        'scope' => 'orders profile',
        'user_id' => self::USER_ID,
        'expires_in' => null,
        'refresh_token' => null,
    ];

    // Una cuenta personal verificada, con su negocio configurado.
    public const USER = [
        'id' => self::USER_ID,
        'object' => 'user',
        'type' => 'personal',
        'email' => 'lucia@almacen.example.com',
        'first_name' => 'Lucía',
        'last_name' => 'Ejemplo',
        'full_name' => 'Lucía Ejemplo',
        'identification' => ['type' => 'DNI', 'number' => '34567890'],
        'tax_id' => '27345678901',
        'phone' => '+5493415550123',
        'date_of_birth' => '1990-05-17',
        'sex' => 'F',
        'nationality' => 'Argentina',
        'address' => [
            'street' => 'Calle Ejemplo',
            'number' => '1234',
            'floor' => '2',
            'apartment' => 'B',
            'city' => 'Rosario',
            'province' => 'Santa Fe',
            'postal_code' => '2000',
            'country' => 'Argentina',
        ],
        'identity_verified' => true,
        'verified_at' => '2026-10-24T15:35:08Z',
        'business' => null,
        'merchant' => ['name' => 'Almacén Ejemplo', 'image' => null],
        'created_at' => '2026-10-24T15:30:12Z',
    ];

    // La misma cuenta como empresa (el CUIT, con el verificador cambiado a propósito).
    public const USER_BUSINESS = [
        ...self::USER,
        'type' => 'business',
        'identification' => ['type' => 'CUIT', 'number' => '30345678907'],
        'tax_id' => '30345678907',
        'business' => [
            'legal_name' => 'Almacén Ejemplo S.R.L.',
            'tax_id' => '30345678907',
            'company_type' => 'S.R.L.',
            'representative' => [
                'first_name' => 'Lucía',
                'last_name' => 'Ejemplo',
                'tax_id' => '27345678901',
            ],
        ],
    ];

    // El pago de Connect de ejemplo: un ítem de 45000 con una comisión de 500 para la app; a la
    // cuenta conectada le quedan 44500. Su id es el de su pago (Payment). checkout_url sigue siendo
    // la página de pago, raya.cash/checkout/<id>.
    public const CONNECT_ORDER_ID = 'e7b3a9c2-4d1f-4a8e-b6c0-5f2d9e8a7b61';

    public const CONNECT_ORDER_PENDING = [
        'id' => self::CONNECT_ORDER_ID,
        'object' => 'connect.order',
        'status' => 'pending',
        'amount' => 45000,
        'fee' => 500,
        'net_amount' => 44500,
        'amount_received' => null,
        'currency' => 'ARS',
        'items' => [['title' => 'Pedido 1042', 'quantity' => 1, 'unit_price' => 45000]],
        'description' => 'Pedido 1042',
        'external_reference' => 'pedido-1042',
        'account' => self::USER_ID,
        'bank_transfer' => ['cvu' => '0000123390456538582824', 'alias' => 'raya.cash.ejemplo'],
        'checkout_url' => 'https://raya.cash/checkout/' . self::CONNECT_ORDER_ID,
        'back_urls' => [
            'success' => 'https://tienda.example.com/pedidos/1042',
            'failure' => 'https://tienda.example.com/pedidos/1042/error',
        ],
        'auto_return' => 'approved',
        'notification_url' => self::NOTIFICATION_URL,
        'payer' => null,
        'failure_code' => null,
        'metadata' => ['pedido_id' => '1042'],
        'expires_at' => '2026-10-25T16:00:00Z',
        'paid_at' => null,
        'refunded_at' => null,
        'created_at' => '2026-10-24T16:00:00Z',
    ];

    public const CONNECT_ORDER_SUCCEEDED = [
        ...self::CONNECT_ORDER_PENDING,
        'status' => 'succeeded',
        'amount_received' => 45000,
        'payer' => [
            'name' => 'María Ejemplo',
            'tax_id' => '27123456781',
            'account' => '0000123300602983525937',
        ],
        'paid_at' => '2026-10-24T16:07:41Z',
    ];

    public const CONNECT_ORDER_REFUNDED = [
        ...self::CONNECT_ORDER_SUCCEEDED,
        'status' => 'refunded',
        'refunded_at' => '2026-10-24T17:20:00Z',
    ];

    // El payout de ejemplo: 60000 salen de tu saldo, 870.25 de comisión y el vendedor recibe
    // 59129.75. Su id es también el de la transferencia que lo representa; las cuentas son las
    // de los ejemplos de /api (demoCvu de raya-web, con los dígitos verificadores inválidos).
    public const CONNECT_PAYOUT_ID = '4f6a1d8b-2e37-4c95-8a10-7b3e9d2c5f14';

    public const CONNECT_PAYOUT_PENDING = [
        'id' => self::CONNECT_PAYOUT_ID,
        'object' => 'connect.payout',
        'status' => 'pending',
        'amount' => 60000,
        'processing_fee' => 870.25,
        'net_amount' => 59129.75,
        'currency' => 'ARS',
        'origin' => [
            'account' => '0000123368198805021689',
            'alias' => 'raya.cash.ejemplo',
            'name' => 'Tienda Ejemplo',
        ],
        'counterparty' => [
            'name' => 'Ana Ejemplo',
            'tax_id' => '20345678902',
            'account' => '0000123305838495183140',
            'alias' => 'ana.ejemplo',
        ],
        'reference' => null,
        'created_at' => '2026-10-24T17:40:06Z',
    ];

    public const CONNECT_PAYOUT_COMPLETED = [
        ...self::CONNECT_PAYOUT_PENDING,
        'status' => 'completed',
        'reference' => 'M7Q2X9T4K1V6N3B8R5W0ZD',
    ];

    public const CONNECT_PAYOUT_LIST = [
        'object' => 'list',
        'data' => [self::CONNECT_PAYOUT_COMPLETED, self::CONNECT_PAYOUT_PENDING],
        'has_more' => false,
        'next_cursor' => null,
    ];

    public const EVENT_CONNECT_ORDER_SUCCEEDED = [
        'id' => 'evt_7kP2mW9xB4nQ1rT6vZ3cH8jL',
        'object' => 'event',
        'type' => 'connect.order.succeeded',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T16:07:41Z',
        'data' => ['object' => self::CONNECT_ORDER_SUCCEEDED],
    ];

    // --- Identidad (api.md › Identidad) -----------------------------------------------------

    // Las verificaciones de ejemplo de raya.cash/api/identity, con datos sintéticos (las de
    // fixtures.ts del SDK de servidor de Identidad). Los montos son ilustrativos: nunca una
    // tarifa real.
    public const VERIFICATION_ID = 'idv_3kT9vQ2mXw7Lp0aBcD4eF6gH';
    public const BIOMETRIC_VERIFICATION_ID = 'idv_8Zr2Nf6Kq1Yc5Wd9Ht3Jm7Pa';

    public const VERIFICATION_PENDING = [
        'id' => self::VERIFICATION_ID,
        'object' => 'identity.verification',
        'type' => 'document',
        'status' => 'pending',
        'url' => 'https://raya.cash/identity/' . self::VERIFICATION_ID,
        'external_reference' => 'cliente-8812',
        'metadata' => ['plan' => 'pro'],
        'return_url' => 'https://tienda.example.com/cuenta',
        'reference' => null,
        'decline_reason' => null,
        'checks' => [
            'document' => ['status' => 'pending'],
            'liveness' => ['status' => 'pending', 'confidence' => null],
            'face_match' => ['status' => 'pending', 'similarity' => null],
            'registry' => ['status' => 'pending', 'data_match' => null, 'face_match' => null],
        ],
        'person' => null,
        'amount' => null,
        'currency' => 'ARS',
        'created_at' => '2026-10-24T18:00:00Z',
        'started_at' => null,
        'submitted_at' => null,
        'completed_at' => null,
        'expires_at' => '2026-10-25T18:00:00Z',
    ];

    public const VERIFICATION_PERSON = [
        'first_name' => 'María Laura',
        'last_name' => 'Ejemplo',
        'document_type' => 'DNI',
        'document_number' => '12345678',
        'sex' => 'F',
        'birth_date' => '1990-01-31',
        'nationality' => 'Argentina',
        'cuil' => '27123456781',
        'address' => [
            'street' => 'Calle Ejemplo',
            'number' => '1234',
            'floor' => null,
            'apartment' => null,
            'city' => 'Rosario',
            'municipality' => 'Rosario',
            'province' => 'Santa Fe',
            'postal_code' => '2000',
            'country' => 'Argentina',
        ],
        'document' => ['copy' => 'A', 'issue_date' => '2020-01-31', 'expiry_date' => '2035-01-31'],
    ];

    public const VERIFICATION_VERIFIED = [
        ...self::VERIFICATION_PENDING,
        'status' => 'verified',
        'checks' => [
            'document' => ['status' => 'passed'],
            'liveness' => ['status' => 'passed', 'confidence' => 99.1],
            'face_match' => ['status' => 'passed', 'similarity' => 97.4],
            'registry' => ['status' => 'passed', 'data_match' => true, 'face_match' => 'hit'],
        ],
        'person' => self::VERIFICATION_PERSON,
        'amount' => 1000,
        'started_at' => '2026-10-24T18:07:12Z',
        'submitted_at' => '2026-10-24T18:09:40Z',
        'completed_at' => '2026-10-24T18:09:58Z',
    ];

    public const VERIFICATION_DECLINED = [
        ...self::VERIFICATION_PENDING,
        'status' => 'declined',
        'decline_reason' => [
            'code' => 'registry_data_mismatch',
            'message' => 'Los datos del documento no coinciden con los del Registro Nacional de '
                . 'las Personas (RENAPER).',
        ],
        'checks' => [
            'document' => ['status' => 'passed'],
            'liveness' => ['status' => 'passed', 'confidence' => 99.1],
            'face_match' => ['status' => 'passed', 'similarity' => 97.4],
            'registry' => ['status' => 'failed', 'data_match' => false, 'face_match' => null],
        ],
        'started_at' => '2026-10-24T18:07:12Z',
        'submitted_at' => '2026-10-24T18:09:40Z',
        'completed_at' => '2026-10-24T18:09:58Z',
    ];

    public const VERIFICATION_CANCELED = [
        ...self::VERIFICATION_PENDING,
        'status' => 'canceled',
        'completed_at' => '2026-10-24T18:30:00Z',
    ];

    public const VERIFICATION_BIOMETRIC_VERIFIED = [
        ...self::VERIFICATION_VERIFIED,
        'id' => self::BIOMETRIC_VERIFICATION_ID,
        'type' => 'biometric',
        'url' => 'https://raya.cash/identity/' . self::BIOMETRIC_VERIFICATION_ID,
        'return_url' => null,
        'reference' => self::VERIFICATION_ID,
        'checks' => [
            'document' => ['status' => 'not_applicable'],
            'liveness' => ['status' => 'passed', 'confidence' => 99.1],
            'face_match' => ['status' => 'passed', 'similarity' => 98.2],
            'registry' => [
                'status' => 'not_applicable',
                'data_match' => null,
                'face_match' => null,
            ],
        ],
        'amount' => 400,
        'created_at' => '2026-10-24T20:00:00Z',
        'started_at' => '2026-10-24T20:02:10Z',
        'submitted_at' => '2026-10-24T20:03:05Z',
        'completed_at' => '2026-10-24T20:03:05Z',
        'expires_at' => '2026-10-25T20:00:00Z',
    ];

    public const VERIFICATION_NEXT_CURSOR
        = 'MjAyNi0xMC0yNFQxODowMDowMFp8aWR2XzNrVDl2UTJtWHc3THAwYUJjRDRlRjZnSA';

    public const VERIFICATION_LIST = [
        'object' => 'list',
        'data' => [self::VERIFICATION_BIOMETRIC_VERIFIED, self::VERIFICATION_VERIFIED],
        'has_more' => true,
        'next_cursor' => self::VERIFICATION_NEXT_CURSOR,
    ];

    public const VERIFICATION_FILES = [
        'object' => 'identity.verification_files',
        'front' => [
            'url' => 'https://files.example.com/' . self::VERIFICATION_ID
                . '/front.jpg?signature=ejemplo',
            'expires_at' => '2026-10-24T18:25:00Z',
        ],
        'back' => [
            'url' => 'https://files.example.com/' . self::VERIFICATION_ID
                . '/back.jpg?signature=ejemplo',
            'expires_at' => '2026-10-24T18:25:00Z',
        ],
        'selfie' => [
            'url' => 'https://files.example.com/' . self::VERIFICATION_ID
                . '/selfie.jpg?signature=ejemplo',
            'expires_at' => '2026-10-24T18:25:00Z',
        ],
    ];

    // Los eventos traen la verificación siempre con person en null, y livemode en true, como todo
    // evento de una cuenta real.
    public const EVENT_VERIFICATION_VERIFIED = [
        'id' => 'evt_7cW2pL9xT4bN6kR1mZ8vH3jQ',
        'object' => 'event',
        'type' => 'identity.verification.verified',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T18:09:58Z',
        'livemode' => true,
        'data' => ['object' => [...self::VERIFICATION_VERIFIED, 'person' => null]],
    ];

    public const EVENT_VERIFICATION_CANCELED = [
        'id' => 'evt_2nK8fR5yW3cV7qL1pX9dG4sM',
        'object' => 'event',
        'type' => 'identity.verification.canceled',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T18:30:00Z',
        'livemode' => true,
        'data' => ['object' => self::VERIFICATION_CANCELED],
    ];

    // --- Raya PSP (api.md › Raya PSP) -------------------------------------------------------

    // Los objetos de ejemplo de raya.cash/api/psp (API_REFERENCE_PSP_EXAMPLES y
    // API_REFERENCE_PSP_DEMO de raya-web), los de tests/fixtures_psp.py de rayacash-python: el
    // CUIL y el CUIT con el dígito verificador inválido, el alias con guion bajo (un alias real no
    // lo admite) y los CVU de demoCvu() de raya-web, con los verificadores alterados. Los montos
    // no dejan deducir ninguna comisión. Los estados que la referencia no muestra (pending,
    // rejected, failed, una transferencia fallida, un pedido cerrado) salen de los mismos objetos.
    public const PSP_CUSTOMER_ID = 'pspc_7Hq2Lm9Xw4Tz1Bv8Nc3Kd6Rf';
    public const PSP_COMPANY_ID = 'pspc_5Ns1Ve8Jt3Wd0Hx6Pq9Bk2Gm';
    public const PSP_OUTBOUND_ID = 'pspt_4Wm8Qd2Zr6Yk0Ps3Hj7Ln1Cx';
    public const PSP_INBOUND_ID = 'pspt_9Bf5Tn2Gv8Xc4Mr0Ka6Wq3Ez';
    public const PSP_DOCUMENT_REQUEST_ID = 'pspd_2Kx7Rb4Np9Va1Dm6Ys3Lh8Qt';
    // demoCvu('api-reference-psp-cliente'), demoCvu('api-reference-psp-empresa') y
    // demoCvu('api-reference-psp-cliente-nuevo').
    public const PSP_ACCOUNT = '0000123300537571545575';
    public const PSP_COMPANY_ACCOUNT = '0000123300557880122458';
    public const PSP_RECREATED_ACCOUNT = '0000123337002711594589';
    // Las fotos de crear un cliente sin Raya Identity (con tu propio KYC): las del body «con las
    // fotos» de raya.cash/api/psp, como PHOTO_URLS en tests/fixtures_psp.py.
    public const PSP_PHOTO_URLS = [
        'document_front_url' => 'https://archivos.example.com/kyc/frente.jpg?firma=ejemplo',
        'document_back_url' => 'https://archivos.example.com/kyc/dorso.jpg?firma=ejemplo',
        'selfie_url' => 'https://archivos.example.com/kyc/selfie.jpg?firma=ejemplo',
    ];

    private const PSP_CVU = [
        'account' => self::PSP_ACCOUNT,
        'alias' => 'maria_ejemplo',
        'holder_name' => 'MARIA LAURA EJEMPLO',
        'status' => 'active',
        'created_at' => '2026-10-24T11:02:16Z',
        'closed_at' => null,
    ];

    // La persona humana de los ejemplos después de sus dos movimientos: recibió 42000 y le
    // transferiste 18350.5 en su nombre (42000 - 18350.5 = 23649.5).
    public const PSP_CUSTOMER_ACTIVE = [
        'id' => self::PSP_CUSTOMER_ID,
        'object' => 'psp.customer',
        'status' => 'active',
        'person_type' => 'F',
        'tax_id' => '27123456781',
        'name' => 'María Laura Ejemplo',
        'balance' => 23649.5,
        'currency' => 'ARS',
        'cvu' => self::PSP_CVU,
        'blocked_by' => null,
        'identity_verification' => self::VERIFICATION_ID,
        'decline_reason' => null,
        'external_reference' => 'cliente-8812',
        'metadata' => ['plan' => 'pro'],
        'created_at' => '2026-10-24T11:02:14Z',
    ];

    // La respuesta de crear un cliente con una verificación de Identidad: 201, con su CVU y su
    // alias y sin saldo.
    public const PSP_CUSTOMER_CREATED = [...self::PSP_CUSTOMER_ACTIVE, 'balance' => 0];

    // 202: creando su CVU (todavía sin número).
    public const PSP_CUSTOMER_PENDING = [
        ...self::PSP_CUSTOMER_CREATED,
        'status' => 'pending',
        'cvu' => null,
    ];

    // 202: con las fotos, mientras validamos su identidad.
    public const PSP_CUSTOMER_VERIFYING = [
        ...self::PSP_CUSTOMER_CREATED,
        'status' => 'verifying',
        'cvu' => null,
        'identity_verification' => null,
        'metadata' => [],
    ];

    public const PSP_CUSTOMER_REJECTED = [
        ...self::PSP_CUSTOMER_VERIFYING,
        'status' => 'rejected',
        'decline_reason' => [
            'code' => 'face_mismatch',
            'message' => 'No pudimos confirmar que la selfie sea de la misma persona del DNI.',
        ],
    ];

    public const PSP_CUSTOMER_FAILED = [
        ...self::PSP_CUSTOMER_PENDING,
        'status' => 'failed',
        'decline_reason' => [
            'code' => 'bank_rejected',
            'message' => 'El banco rechazó el alta del CVU. Podés volver a intentarlo con recrear.',
        ],
    ];

    public const PSP_CUSTOMER_BLOCKED = [
        ...self::PSP_CUSTOMER_ACTIVE,
        'status' => 'blocked',
        'blocked_by' => 'account',
    ];

    // Con el CVU dado de baja: queda closing hasta que el banco confirma la baja, y el cliente
    // conserva su saldo.
    public const PSP_CUSTOMER_CLOSED = [
        ...self::PSP_CUSTOMER_ACTIVE,
        'status' => 'closed',
        'cvu' => [...self::PSP_CVU, 'status' => 'closing', 'closed_at' => '2026-10-24T16:40:03Z'],
    ];

    // Recreado: el mismo id y el mismo saldo, con un CVU y un alias nuevos.
    public const PSP_CUSTOMER_RECREATED = [
        ...self::PSP_CUSTOMER_ACTIVE,
        'cvu' => [
            ...self::PSP_CVU,
            'account' => self::PSP_RECREATED_ACCOUNT,
            'alias' => 'maria_ejemplo_nuevo',
            'created_at' => '2026-10-24T17:15:42Z',
        ],
    ];

    // La persona jurídica del listado, ya revisada (23649.5 + 489225.75 = 512875.25, el
    // customers_balance de PSP_BALANCE).
    public const PSP_COMPANY = [
        ...self::PSP_CUSTOMER_ACTIVE,
        'id' => self::PSP_COMPANY_ID,
        'person_type' => 'J',
        'tax_id' => '30712345672',
        'name' => 'Distribuidora Ejemplo S. A.',
        'balance' => 489225.75,
        'cvu' => [
            ...self::PSP_CVU,
            'account' => self::PSP_COMPANY_ACCOUNT,
            'alias' => 'distri_ejemplo',
            'holder_name' => 'DISTRIBUIDORA EJEMPLO S. A.',
            'created_at' => '2026-10-24T15:20:31Z',
        ],
        'identity_verification' => null,
        'external_reference' => 'cliente-8813',
        'metadata' => [],
        'created_at' => '2026-10-24T13:41:09Z',
    ];

    // La misma empresa recién creada: sin prueba biométrica y en revisión (202 verifying).
    public const PSP_COMPANY_VERIFYING = [
        ...self::PSP_COMPANY,
        'status' => 'verifying',
        'balance' => 0,
        'cvu' => null,
    ];

    public const PSP_CUSTOMER_LIST = [
        'object' => 'list',
        'data' => [self::PSP_COMPANY, self::PSP_CUSTOMER_ACTIVE],
        'has_more' => false,
        'next_cursor' => null,
    ];

    public const PSP_CUSTOMER_BALANCE = [
        'object' => 'psp.customer_balance',
        'customer' => self::PSP_CUSTOMER_ID,
        'available' => 23649.5,
        'transferable' => 23649.5,
        'currency' => 'ARS',
    ];

    public const PSP_BALANCE = [
        'object' => 'psp.balance',
        'available' => 640200.5,
        'customers_balance' => 512875.25,
        'currency' => 'ARS',
    ];

    // Enviada en su nombre a otra entidad: 18350.5 bajan de su saldo, 61.37 de comisión salen del
    // tuyo y el destino recibe 18289.13 (a propósito, no es un porcentaje redondo del monto).
    public const PSP_TRANSFER_OUTBOUND_PENDING = [
        'id' => self::PSP_OUTBOUND_ID,
        'object' => 'psp.transfer',
        'customer' => self::PSP_CUSTOMER_ID,
        'direction' => 'outbound',
        'status' => 'pending',
        'amount' => 18350.5,
        'fee' => 61.37,
        'net_amount' => 18289.13,
        'currency' => 'ARS',
        'account' => self::PSP_ACCOUNT,
        'counterparty' => [
            'name' => 'Proveedora Ejemplo S. A.',
            'tax_id' => '30123456782',
            'account' => '0000123380736153041182',
            'alias' => 'proveedor.ejemplo',
        ],
        'description' => 'Transferencia',
        'reference' => null,
        'created_at' => '2026-10-24T14:30:05Z',
    ];

    public const PSP_TRANSFER_OUTBOUND_COMPLETED = [
        ...self::PSP_TRANSFER_OUTBOUND_PENDING,
        'status' => 'completed',
        'reference' => 'P3W7K1N9X5Q2T8R4V6Z0MC',
    ];

    public const PSP_TRANSFER_FAILED = [
        ...self::PSP_TRANSFER_OUTBOUND_PENDING,
        'status' => 'failed',
    ];

    // Recibida desde otra entidad: description es la del aviso del banco.
    public const PSP_TRANSFER_INBOUND = [
        'id' => self::PSP_INBOUND_ID,
        'object' => 'psp.transfer',
        'customer' => self::PSP_CUSTOMER_ID,
        'direction' => 'inbound',
        'status' => 'completed',
        'amount' => 42000,
        'fee' => 133.9,
        'net_amount' => 41866.1,
        'currency' => 'ARS',
        'account' => self::PSP_ACCOUNT,
        'counterparty' => [
            'name' => 'Juan Ejemplo',
            'tax_id' => '20123456785',
            'account' => '0000123319112992888845',
            'alias' => null,
        ],
        'description' => 'Varios',
        'reference' => 'H6T2Y9P4W1K7N3X8Q5R0ZB',
        'created_at' => '2026-10-24T12:05:47Z',
    ];

    public const PSP_TRANSFER_LIST = [
        'object' => 'list',
        'data' => [self::PSP_TRANSFER_OUTBOUND_COMPLETED, self::PSP_TRANSFER_INBOUND],
        'has_more' => false,
        'next_cursor' => null,
    ];

    // Solo llega en los webhooks: no tiene endpoint.
    public const PSP_DOCUMENT_REQUEST = [
        'id' => self::PSP_DOCUMENT_REQUEST_ID,
        'object' => 'psp.document_request',
        'customer' => self::PSP_CUSTOMER_ID,
        'status' => 'open',
        'subject' => 'Origen de los fondos',
        'message' => 'Necesitamos un comprobante del origen de la transferencia que recibió este '
            . 'cliente el 24 de octubre, como una factura o un recibo.',
        'created_at' => '2026-10-24T18:20:00Z',
        'submitted_at' => null,
        'closed_at' => null,
    ];

    public const PSP_DOCUMENT_REQUEST_CLOSED = [
        ...self::PSP_DOCUMENT_REQUEST,
        'status' => 'closed',
        'submitted_at' => '2026-10-25T10:15:00Z',
        'closed_at' => '2026-10-26T09:00:00Z',
    ];

    // El de la referencia (Eventos de Raya PSP): un cliente recibió una transferencia.
    public const EVENT_PSP_TRANSFER_RECEIVED = [
        'id' => 'evt_2Hn8Wq5Tz1Kc7Vb4Xm9Rd3Lp',
        'object' => 'event',
        'type' => 'psp.transfer.received',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T12:05:47Z',
        'livemode' => true,
        'data' => ['object' => self::PSP_TRANSFER_INBOUND],
    ];

    public const EVENT_PSP_CUSTOMER_ACTIVATED = [
        'id' => 'evt_5pR8vN2kX7mQ1tW4zC9bH6jL',
        'object' => 'event',
        'type' => 'psp.customer.activated',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T11:02:16Z',
        'livemode' => true,
        'data' => ['object' => self::PSP_CUSTOMER_CREATED],
    ];

    public const EVENT_PSP_DOCUMENT_REQUEST_CREATED = [
        'id' => 'evt_3mJ9tR5vW2kP8xN1cQ6zL4bY',
        'object' => 'event',
        'type' => 'psp.document_request.created',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T18:20:00Z',
        'livemode' => true,
        'data' => ['object' => self::PSP_DOCUMENT_REQUEST],
    ];

    // --- Facturador (api.md › Facturador) ---------------------------------------------------

    // Los de los ejemplos de raya.cash/api/invoices: el DNI 12345678, 15000 pesos, el punto de
    // venta 5, una Factura B y el CAE 76543210987654. En una B el IVA va incluido: el neto es
    // 15000 / 1.21 redondeado a 2 decimales (12396.69) y el IVA, el resto (2603.31), así la suma
    // es exacta. Los códigos y los textos de ARCA llegan tal cual: el SDK no los mira.
    public const INVOICE_ID = 'inv_6Rt2Kw9Np4Xc1Lm8Vb3Qz7Hd';
    public const INVOICE_REJECTED_ID = 'inv_9Mx4Ld7Qa2Vs6Ce1Jb8Tn5Wk';
    public const INVOICE_C_ID = 'inv_2Bq8Zt5Hm1Wx7Kd4Nc9Pr3Lf';
    public const INVOICE_DNI = '12345678';
    public const INVOICE_CAE = '76543210987654';

    // La respuesta de crear una factura: 202, pending, todavía sin número ni CAE.
    public const INVOICE_PENDING = [
        'id' => self::INVOICE_ID,
        'object' => 'invoice',
        'type' => 'B',
        'status' => 'pending',
        'amount' => 15000,
        'net_amount' => 12396.69,
        'vat_amount' => 2603.31,
        'currency' => 'ARS',
        'dni' => self::INVOICE_DNI,
        'point_of_sale' => 5,
        'number' => null,
        'concept' => 'products',
        'cae' => null,
        'cae_expires_on' => null,
        'issued_on' => null,
        'failure_reason' => null,
        'arca_messages' => [],
        'metadata' => ['pedido' => '1042'],
        'issued_at' => null,
        'created_at' => '2026-11-18T15:12:38Z',
    ];

    // La misma, emitida: su número, su CAE (vence a los 10 días) y la fecha del comprobante.
    public const INVOICE_ISSUED = [
        ...self::INVOICE_PENDING,
        'status' => 'issued',
        'number' => 128,
        'cae' => self::INVOICE_CAE,
        'cae_expires_on' => '2026-11-28',
        'issued_on' => '2026-11-18',
        'issued_at' => '2026-11-18T15:12:41Z',
    ];

    // Una Factura C (Monotributo), de servicios: sin IVA, así que el neto es el total y
    // vat_amount viene en null.
    public const INVOICE_C_ISSUED = [
        ...self::INVOICE_ISSUED,
        'id' => self::INVOICE_C_ID,
        'type' => 'C',
        'net_amount' => 15000,
        'vat_amount' => null,
        'number' => 87,
        'concept' => 'services',
        'cae' => '76543210987655',
        'metadata' => ['pedido' => '1043'],
    ];

    // Rechazada por ARCA, con la observación que lo explica (un ejemplo: los códigos y los textos
    // son los de ARCA).
    public const INVOICE_REJECTED = [
        ...self::INVOICE_PENDING,
        'id' => self::INVOICE_REJECTED_ID,
        'status' => 'rejected',
        'failure_reason' => [
            'code' => 'arca_rejected',
            'message' => 'ARCA rechazó la factura: arca_messages dice por qué.',
        ],
        'arca_messages' => [
            [
                'type' => 'observation',
                'code' => 10015,
                'message' => 'El campo DocNro no corresponde a un documento valido para el '
                    . 'DocTipo informado.',
            ],
        ],
        'metadata' => ['pedido' => '1044'],
        'created_at' => '2026-11-18T15:20:02Z',
    ];

    // No la pudimos emitir y no quedó registrada en ARCA: tu Facturador dejó de estar listo.
    public const INVOICE_FAILED = [
        ...self::INVOICE_PENDING,
        'status' => 'failed',
        'failure_reason' => [
            'code' => 'facturador_not_ready',
            'message' => 'Tu Facturador no estaba listo para emitirla. Revisalo en Negocios › '
                . 'Facturador y creá la factura de nuevo.',
        ],
    ];

    // Otro sistema emitió con el mismo punto de venta: ARCA contestó que ese número no era el
    // próximo (10016).
    public const INVOICE_FAILED_NUMBERING = [
        ...self::INVOICE_FAILED,
        'failure_reason' => [
            'code' => 'numbering_conflict',
            'message' => 'Otro sistema emitió comprobantes con el mismo punto de venta. Usá un '
                . 'punto de venta solo para Raya y creá la factura de nuevo.',
        ],
        'arca_messages' => [
            [
                'type' => 'observation',
                'code' => 10016,
                'message' => 'El numero o fecha del comprobante no se corresponde con el proximo a '
                    . 'autorizar. Consultar metodo FECompUltimoAutorizado.',
            ],
        ],
    ];

    public const INVOICE_LIST = [
        'object' => 'list',
        'data' => [self::INVOICE_REJECTED, self::INVOICE_ISSUED],
        'has_more' => false,
        'next_cursor' => null,
    ];

    public const EVENT_INVOICE_ISSUED = [
        'id' => 'evt_7Gk3Xn9Pw2Rc5Tm8Vd1Lq4Zb',
        'object' => 'event',
        'type' => 'invoice.issued',
        'api_version' => '2026-10-23',
        'created_at' => '2026-11-18T15:12:41Z',
        'livemode' => true,
        'data' => ['object' => self::INVOICE_ISSUED],
    ];

    public const EVENT_INVOICE_REJECTED = [
        'id' => 'evt_4Hp8Yb2Ks6Nf9Rw3Tc7Mj1Qx',
        'object' => 'event',
        'type' => 'invoice.rejected',
        'api_version' => '2026-10-23',
        'created_at' => '2026-11-18T15:20:05Z',
        'livemode' => true,
        'data' => ['object' => self::INVOICE_REJECTED],
    ];

    public const EVENT_INVOICE_FAILED = [
        'id' => 'evt_1Dz5Vq8Lg3Xw7Bn2Kp6Hs9Rc',
        'object' => 'event',
        'type' => 'invoice.failed',
        'api_version' => '2026-10-23',
        'created_at' => '2026-11-18T15:31:12Z',
        'livemode' => true,
        'data' => ['object' => self::INVOICE_FAILED],
    ];

    // --- Merchants (api.md › Pagos › Merchants) ---------------------------------------------

    // El del ejemplo de raya.cash/api/payments/merchants: una empresa, con el CUIT de los
    // ejemplos (su dígito verificador no vale) y el descriptor como lo registró el banco, en
    // mayúsculas y sin tildes. Las claves, en el orden de la API.
    public const MERCHANT_ID = 'mch_8fK2nQ4xLz7Rb1Tv9Wc3Yd5H';
    public const MERCHANT_PERSON_ID = 'mch_3Jp7Vt1Qw9Kd5Xs2Lb8Nh4Rm';
    public const MERCHANT_TAX_ID = '30715986423';

    public const MERCHANT_ACTIVE = [
        'id' => self::MERCHANT_ID,
        'object' => 'merchant',
        'name' => 'Panadería Ejemplo',
        'descriptor' => 'PANADERIA EJEMPLO',
        'tax_id' => self::MERCHANT_TAX_ID,
        'status' => 'active',
        'deactivated_by' => null,
        'created_at' => '2026-11-27T14:00:00Z',
    ];

    // El mismo, con el descriptor nuevo (update): los pagos nuevos salen con él.
    public const MERCHANT_UPDATED = [
        ...self::MERCHANT_ACTIVE,
        'descriptor' => 'PANADERIA EJEMPLO CENTRO',
    ];

    // Desactivado por vos (deactivate): reactivate lo vuelve a active.
    public const MERCHANT_INACTIVE = [
        ...self::MERCHANT_ACTIVE,
        'status' => 'inactive',
        'deactivated_by' => 'account',
    ];

    // Desactivado por Raya: no se puede reactivar ni actualizar.
    public const MERCHANT_DEACTIVATED_BY_RAYA = [
        ...self::MERCHANT_ACTIVE,
        'status' => 'inactive',
        'deactivated_by' => 'raya',
    ];

    // Una persona, con el CUIL de los ejemplos (su dígito verificador tampoco vale).
    public const MERCHANT_PERSON = [
        'id' => self::MERCHANT_PERSON_ID,
        'object' => 'merchant',
        'name' => 'María Ejemplo',
        'descriptor' => 'MARIA EJEMPLO',
        'tax_id' => '27123456781',
        'status' => 'active',
        'deactivated_by' => null,
        'created_at' => '2026-11-26T18:30:00Z',
    ];

    public const MERCHANT_LIST = [
        'object' => 'list',
        'data' => [self::MERCHANT_ACTIVE, self::MERCHANT_PERSON],
        'has_more' => false,
        'next_cursor' => null,
    ];

    // Un pago con merchant (desde la 1.5.0): el CVU sale a nombre del descriptor del merchant y
    // el pago trae su id en merchant, justo después de payer (uno sin merchant lo trae en null).
    // Los PAYMENT_* de arriba son de antes de que la API sumara el campo: no lo traen, como el
    // replay de una Idempotency-Key o un webhook reenviado.
    public const PAYMENT_MERCHANT_ID = '7b3e9d2c-5f14-4a6e-9c81-2d47f0a8b635';

    public const PAYMENT_MERCHANT_PENDING = [
        'id' => self::PAYMENT_MERCHANT_ID,
        'object' => 'payment',
        'status' => 'pending',
        'amount' => 8500,
        'amount_received' => null,
        'currency' => 'ARS',
        'description' => 'Pedido #2077',
        'external_reference' => 'pedido-2077',
        'bank_transfer' => ['cvu' => '0000123346218970532214', 'alias' => 'trigo.nube.faro'],
        'checkout_url' => 'https://raya.cash/payments/' . self::PAYMENT_MERCHANT_ID,
        'return_url' => null,
        'payer' => null,
        'merchant' => self::MERCHANT_ID,
        'failure_code' => null,
        'metadata' => ['pedido' => '2077'],
        'expires_at' => '2026-11-28T15:00:00Z',
        'paid_at' => null,
        'refunded_at' => null,
        'created_at' => '2026-11-27T15:00:00Z',
    ];

    public const PAYMENT_MERCHANT_SUCCEEDED = [
        ...self::PAYMENT_MERCHANT_PENDING,
        'status' => 'succeeded',
        'amount_received' => 8500,
        'payer' => [
            'name' => 'María Ejemplo',
            'tax_id' => '27123456781',
            'account' => '0000123300602983525937',
        ],
        'paid_at' => '2026-11-27T15:04:31Z',
    ];

    public const EVENT_PAYMENT_MERCHANT_SUCCEEDED = [
        'id' => 'evt_2Kt8Wm5Qz1Xb7Nc4Hv9Lr3Jd',
        'object' => 'event',
        'type' => 'payment.succeeded',
        'api_version' => '2026-10-23',
        'created_at' => '2026-11-27T15:04:31Z',
        'livemode' => true,
        'data' => ['object' => self::PAYMENT_MERCHANT_SUCCEEDED],
    ];

    // --- Sandbox (api.md › Sandbox) ---------------------------------------------------------

    // Los de tests/fixtures_sandbox.py de rayacash-python: la forma de las respuestas reales de
    // la API a un pago de prueba. El CVU de prueba (00000002…, 22 dígitos que no son de ninguna
    // cuenta), el alias sandbox.no.transferir, checkout_url en /sandbox/pay/<id> y el pagador de
    // prueba, siempre el mismo. Los valores son sintéticos, como los demás.

    // Las credenciales de prueba de un sandbox: el prefijo de prueba y 48 caracteres base62. La
    // clave secreta de prueba y el access_token de un usuario de prueba (el que devuelve
    // oauth->token con el client_secret de prueba de una app del sandbox).
    public const SANDBOX_KEY = 'raya_sk_test_' . '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKL';
    public const SANDBOX_ACCESS_TOKEN
        = 'raya_at_test_' . 'z4Vw1Np6Hd8Jf5GcpR5tZ9cW4yD3fN8kQ2vX7mB1hJ6gL0sA';

    public const SANDBOX_ALIAS = 'sandbox.no.transferir';
    public const SANDBOX_PAYER = [
        'name' => 'Pagador de prueba',
        'tax_id' => '20000000001',
        'account' => '0000000200000000000001',
    ];

    public const SANDBOX_PAYMENT_ID = '5d2c8e14-7a3b-4f69-9e05-b1c4d7a2f830';

    // Recién creado con payments->create y la clave de prueba: el CVU de prueba del sandbox, vence
    // a las 24 horas.
    public const SANDBOX_PAYMENT_PENDING = [
        'id' => self::SANDBOX_PAYMENT_ID,
        'object' => 'payment',
        'status' => 'pending',
        'amount' => 2500,
        'amount_received' => null,
        'currency' => 'ARS',
        'description' => 'Pedido 1043',
        'external_reference' => 'pedido-1043',
        'bank_transfer' => ['cvu' => '0000000271940365218453', 'alias' => self::SANDBOX_ALIAS],
        'checkout_url' => 'https://raya.cash/sandbox/pay/' . self::SANDBOX_PAYMENT_ID,
        'return_url' => null,
        'payer' => null,
        'failure_code' => null,
        'metadata' => [],
        'expires_at' => '2026-11-12T14:42:33Z',
        'paid_at' => null,
        'refunded_at' => null,
        'created_at' => '2026-11-11T14:42:34Z',
    ];

    // Simulado sin amount: el monto exacto.
    public const SANDBOX_PAYMENT_SUCCEEDED = [
        ...self::SANDBOX_PAYMENT_PENDING,
        'status' => 'succeeded',
        'amount_received' => 2500,
        'payer' => self::SANDBOX_PAYER,
        'paid_at' => '2026-11-11T14:43:02Z',
    ];

    // Simulado con menos (amount 1000): failed con amount_mismatch y sin paid_at. En un sandbox no
    // se devuelve solo (en la cuenta real, sí: pasa a refunded).
    public const SANDBOX_PAYMENT_FAILED = [
        ...self::SANDBOX_PAYMENT_PENDING,
        'status' => 'failed',
        'amount_received' => 1000,
        'payer' => self::SANDBOX_PAYER,
        'failure_code' => 'amount_mismatch',
    ];

    // Simulado con más (amount 4000): succeeded, con amount_received en lo simulado.
    public const SANDBOX_PAYMENT_OVERPAID = [
        ...self::SANDBOX_PAYMENT_SUCCEEDED,
        'amount_received' => 4000,
    ];

    // Un pago de prueba de monto abierto (creado sin amount): checkout_url sigue en
    // /sandbox/pay/<id> (el sandbox gana). Se simula con un amount, que queda como amount y
    // amount_received.
    public const SANDBOX_PAYMENT_OPEN_PENDING = [
        ...self::SANDBOX_PAYMENT_PENDING,
        'amount' => null,
        'description' => 'Donación',
    ];

    public const SANDBOX_PAYMENT_OPEN_SUCCEEDED = [
        ...self::SANDBOX_PAYMENT_OPEN_PENDING,
        'status' => 'succeeded',
        'amount' => 1500.5,
        'amount_received' => 1500.5,
        'payer' => self::SANDBOX_PAYER,
        'paid_at' => '2026-11-11T14:43:02Z',
    ];

    // Un pago de Raya Connect de una app del sandbox, a nombre de un usuario de prueba, simulado
    // con la clave secreta de prueba de la cuenta dueña de la app: el connect.order de siempre,
    // con el CVU de prueba del usuario de prueba: a él le quedan 1490 y a la app, 10.
    public const SANDBOX_ORDER_ID = '8a1f3c5e-2d47-4b96-a0e8-6c9b7d3e1f52';
    public const SANDBOX_TEST_USER_ID = '3e9b6a20-5c1d-4f87-8b3a-d42e7f0c9a16';

    public const SANDBOX_ORDER_SUCCEEDED = [
        'id' => self::SANDBOX_ORDER_ID,
        'object' => 'connect.order',
        'status' => 'succeeded',
        'amount' => 1500,
        'fee' => 10,
        'net_amount' => 1490,
        'amount_received' => 1500,
        'currency' => 'ARS',
        'items' => [['title' => 'Pedido 7', 'quantity' => 1, 'unit_price' => 1500]],
        'description' => 'Pedido 7',
        'external_reference' => null,
        'account' => self::SANDBOX_TEST_USER_ID,
        'bank_transfer' => ['cvu' => '0000000238516094726185', 'alias' => self::SANDBOX_ALIAS],
        'checkout_url' => 'https://raya.cash/checkout/' . self::SANDBOX_ORDER_ID,
        'back_urls' => ['success' => null, 'failure' => null],
        'auto_return' => null,
        'notification_url' => null,
        'payer' => self::SANDBOX_PAYER,
        'failure_code' => null,
        'metadata' => [],
        'expires_at' => '2026-11-12T14:42:36Z',
        'paid_at' => '2026-11-11T14:42:36Z',
        'refunded_at' => null,
        'created_at' => '2026-11-11T14:42:36Z',
    ];

    // El evento de un sandbox: livemode en false, entre created_at y data (el orden del sobre). Los
    // de la cuenta real lo traen en true, y los creados antes de que la API lo sumara no lo traen
    // (EVENT_PAYMENT_SUCCEEDED).
    public const EVENT_SANDBOX_PAYMENT_SUCCEEDED = [
        'id' => 'evt_9sB3nQ7wK2xV5mR8tL1cZ4hJ',
        'object' => 'event',
        'type' => 'payment.succeeded',
        'api_version' => '2026-10-23',
        'created_at' => '2026-11-11T14:43:02Z',
        'livemode' => false,
        'data' => ['object' => self::SANDBOX_PAYMENT_SUCCEEDED],
    ];

    // Un merchant de un sandbox: el mismo objeto que en la cuenta real, active al instante (el
    // sandbox no verifica el descriptor con el banco).
    public const SANDBOX_MERCHANT_ID = 'mch_5Wq1Hz8Kc3Nv6Tb9Rd2Lx7Py';

    public const SANDBOX_MERCHANT = [
        ...self::MERCHANT_ACTIVE,
        'id' => self::SANDBOX_MERCHANT_ID,
        'created_at' => '2026-11-11T14:40:00Z',
    ];

    // Un pago de prueba con merchant: el mismo CVU de prueba que los demás, con su id en merchant.
    public const SANDBOX_PAYMENT_MERCHANT_PENDING = [
        'id' => self::SANDBOX_PAYMENT_ID,
        'object' => 'payment',
        'status' => 'pending',
        'amount' => 2500,
        'amount_received' => null,
        'currency' => 'ARS',
        'description' => 'Pedido 1043',
        'external_reference' => 'pedido-1043',
        'bank_transfer' => ['cvu' => '0000000271940365218453', 'alias' => self::SANDBOX_ALIAS],
        'checkout_url' => 'https://raya.cash/sandbox/pay/' . self::SANDBOX_PAYMENT_ID,
        'return_url' => null,
        'payer' => null,
        'merchant' => self::SANDBOX_MERCHANT_ID,
        'failure_code' => null,
        'metadata' => [],
        'expires_at' => '2026-11-12T14:42:33Z',
        'paid_at' => null,
        'refunded_at' => null,
        'created_at' => '2026-11-11T14:42:34Z',
    ];

    // --- Cuentas dedicadas (api.md › Cuentas dedicadas) -------------------------------------

    // Copias literales de los ejemplos de raya.cash/api/dedicated-accounts: el CVU de
    // demoCvu('api-reference-cuenta-dedicada') de raya-web (con los verificadores alterados), el
    // alias con guion bajo (un alias real no lo admite: el del ejemplo no puede existir) y quien
    // transfiere, Juan Ejemplo, con el CUIL y la cuenta de los ejemplos (tampoco valen). Las
    // claves, en el orden de la API. No hay id: la cuenta la identifica su cvu. Son de un negocio
    // sin vencimiento: expires_at en null.
    public const DEDICATED_ACCOUNT_CVU = '0000123360268641645335';

    public const DEDICATED_ACCOUNT = [
        'cvu' => self::DEDICATED_ACCOUNT_CVU,
        'object' => 'dedicated_account',
        'alias' => 'cliente_ejemplo_8812',
        'holder_name' => 'COMERCIO EJEMPLO',
        'status' => 'active',
        'amount' => 45000,
        'single_use' => false,
        'currency' => 'ARS',
        'description' => 'Cuenta del cliente 8812',
        'external_reference' => 'cliente-8812',
        'metadata' => ['cliente_id' => '8812'],
        'created_at' => '2026-10-24T13:05:12Z',
        'expires_at' => null,
        'closed_at' => null,
        'closed_by' => null,
    ];

    // La misma, cerrada por vos (close): las transferencias que lleguen se devuelven.
    public const DEDICATED_ACCOUNT_CLOSED = [
        ...self::DEDICATED_ACCOUNT,
        'status' => 'closed',
        'closed_at' => '2026-10-24T18:40:00Z',
        'closed_by' => 'account',
    ];

    // Una creada sin parámetros (el body {}): acepta cualquier monto, y sin alias (no pediste uno
    // y no lo pudimos registrar), sin textos y con la metadata vacía.
    public const DEDICATED_ACCOUNT_ANY_AMOUNT = [
        ...self::DEDICATED_ACCOUNT,
        'alias' => null,
        'amount' => null,
        'description' => null,
        'external_reference' => null,
        'metadata' => [],
    ];

    // Una de un solo uso (single_use), ya usada: el otro ejemplo de la referencia, con el CVU de
    // demoCvu('api-reference-cuenta-dedicada-2'). Con la primera transferencia que aceptamos la
    // cerramos, en ese mismo momento (closed_at), con closed_by en single_use.
    public const DEDICATED_ACCOUNT_SINGLE_USE_CVU = '0000123340523348525682';

    public const DEDICATED_ACCOUNT_SINGLE_USE = [
        'cvu' => self::DEDICATED_ACCOUNT_SINGLE_USE_CVU,
        'object' => 'dedicated_account',
        'alias' => 'cliente_ejemplo_9031',
        'holder_name' => 'COMERCIO EJEMPLO',
        'status' => 'closed',
        'amount' => 45000,
        'single_use' => true,
        'currency' => 'ARS',
        'description' => 'Pago único del cliente 9031',
        'external_reference' => 'cliente-9031',
        'metadata' => ['cliente_id' => '9031'],
        'created_at' => '2026-10-24T13:10:44Z',
        'expires_at' => null,
        'closed_at' => '2026-10-24T16:45:09Z',
        'closed_by' => 'single_use',
    ];

    // Una de un solo uso que venció sin usarse, en un negocio con vencimiento: la cerramos a esa
    // hora, con closed_by en expired.
    public const DEDICATED_ACCOUNT_EXPIRED = [
        'cvu' => '0000123319103589148136',
        'object' => 'dedicated_account',
        'alias' => 'cliente_ejemplo_7754',
        'holder_name' => 'COMERCIO EJEMPLO',
        'status' => 'closed',
        'amount' => 45000,
        'single_use' => true,
        'currency' => 'ARS',
        'description' => 'Pago único del cliente 7754',
        'external_reference' => 'cliente-7754',
        'metadata' => ['cliente_id' => '7754'],
        'created_at' => '2026-10-24T13:20:05Z',
        'expires_at' => '2026-10-31T13:20:05Z',
        'closed_at' => '2026-10-31T13:20:05Z',
        'closed_by' => 'expired',
    ];

    // Las transferencias, solo en los webhooks: una aceptada (se sumó a tu saldo) y una devuelta a
    // quien la hizo, por otro monto que el de la cuenta.
    public const DEDICATED_ACCOUNT_TRANSFER_RECEIVED = [
        'id' => 'dat_7Qm2Xv9Kp4Rt8Wz1Lc6Nb3Hd',
        'object' => 'dedicated_account.transfer',
        'dedicated_account' => self::DEDICATED_ACCOUNT_CVU,
        'status' => 'received',
        'amount' => 45000,
        'currency' => 'ARS',
        'payer' => [
            'name' => 'Juan Ejemplo',
            'tax_id' => '20123456785',
            'account' => '0000123319112992888845',
        ],
        'reference' => 'K3P8Q1T6W9Z2B5D7F4H0JM',
        'external_reference' => 'cliente-8812',
        'metadata' => ['cliente_id' => '8812'],
        'return_reason' => null,
        'created_at' => '2026-10-24T14:20:31Z',
        'returned_at' => null,
    ];

    public const DEDICATED_ACCOUNT_TRANSFER_RETURNED = [
        'id' => 'dat_2Fj8Tn5Yq1Ws7Kd4Mx9Pb6Rg',
        'object' => 'dedicated_account.transfer',
        'dedicated_account' => self::DEDICATED_ACCOUNT_CVU,
        'status' => 'returned',
        'amount' => 40000,
        'currency' => 'ARS',
        'payer' => [
            'name' => 'Juan Ejemplo',
            'tax_id' => '20123456785',
            'account' => '0000123319112992888845',
        ],
        'reference' => 'M6R1V8X3Z5C2E9G4J7L0NP',
        'external_reference' => 'cliente-8812',
        'metadata' => ['cliente_id' => '8812'],
        'return_reason' => 'amount_mismatch',
        'created_at' => '2026-10-24T15:02:47Z',
        'returned_at' => '2026-10-24T15:04:12Z',
    ];

    // Los 4 eventos de una cuenta dedicada, de una cuenta real (livemode en true): la cuenta en
    // created y closed, y la transferencia en transfer_received y transfer_returned.
    public const EVENT_DEDICATED_ACCOUNT_CREATED = [
        'id' => 'evt_6Tq1Wv8Kc3Nz5Rb9Ld2Hm7Px',
        'object' => 'event',
        'type' => 'dedicated_account.created',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T13:05:12Z',
        'livemode' => true,
        'data' => ['object' => self::DEDICATED_ACCOUNT],
    ];

    public const EVENT_DEDICATED_ACCOUNT_TRANSFER_RECEIVED = [
        'id' => 'evt_3Lw9Pz5Hd1Qk7Xr4Vn8Bt2Mc',
        'object' => 'event',
        'type' => 'dedicated_account.transfer_received',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T14:20:31Z',
        'livemode' => true,
        'data' => ['object' => self::DEDICATED_ACCOUNT_TRANSFER_RECEIVED],
    ];

    public const EVENT_DEDICATED_ACCOUNT_TRANSFER_RETURNED = [
        'id' => 'evt_8Bm4Rk2Wx6Tf9Hq1Zc5Ld3Nv',
        'object' => 'event',
        'type' => 'dedicated_account.transfer_returned',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T15:04:12Z',
        'livemode' => true,
        'data' => ['object' => self::DEDICATED_ACCOUNT_TRANSFER_RETURNED],
    ];

    public const EVENT_DEDICATED_ACCOUNT_CLOSED = [
        'id' => 'evt_1Vd7Hs3Qp9Mz5Kc2Wx8Rn4Tb',
        'object' => 'event',
        'type' => 'dedicated_account.closed',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T18:40:00Z',
        'livemode' => true,
        'data' => ['object' => self::DEDICATED_ACCOUNT_CLOSED],
    ];

    // La de un solo uso, cerrada por la transferencia que aceptamos: el mismo
    // dedicated_account.closed, con closed_by en single_use (su transfer_received puede llegar
    // antes o después).
    public const EVENT_DEDICATED_ACCOUNT_CLOSED_SINGLE_USE = [
        'id' => 'evt_5Hn2Kq8Wd4Tz1Rc7Lm9Bx3Vp',
        'object' => 'event',
        'type' => 'dedicated_account.closed',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T16:45:09Z',
        'livemode' => true,
        'data' => ['object' => self::DEDICATED_ACCOUNT_SINGLE_USE],
    ];

    // --- Conciliación (api.md › Conciliación) -----------------------------------------------

    // Copias literales de los 7 ejemplos de raya.cash/api/reconciliations, con las 8 claves
    // siempre y en el orden de la API: ya en un pago, en tu cuenta y en una cuenta dedicada
    // (listed, con el objeto donde quedó), recibida en un pago y en una cuenta dedicada
    // (received), devuelta (returned) y no encontrada (not_found). listed trae los objetos de
    // arriba como los devuelve hoy la API: el pago con merchant en null y la transferencia con
    // taxes en []. No hay id: una conciliación no se guarda.
    public const RECONCILIATION_COELSA_ID = 'M8R2T5W1Z4C7F0H3K6N9PQ';

    public const RECONCILIATION_LISTED_PAYMENT = [
        'object' => 'reconciliation',
        'coelsa_id' => 'M8R2T5W1Z4C7F0H3K6N9PQ',
        'status' => 'listed',
        'destination' => 'payment',
        'dedicated_account' => null,
        'transfer' => null,
        'listed' => [
            'id' => 'c2a7e5d1-9b34-4f0a-8e62-71d5b3c9a0f8',
            'object' => 'payment',
            'status' => 'succeeded',
            'amount' => 15000,
            'amount_received' => 15000,
            'currency' => 'ARS',
            'description' => 'Pedido #1042',
            'external_reference' => 'pedido-1042',
            'bank_transfer' => ['cvu' => '0000123322813466534007', 'alias' => 'raya.cash.ejemplo'],
            'checkout_url' => 'https://raya.cash/payments/c2a7e5d1-9b34-4f0a-8e62-71d5b3c9a0f8',
            'return_url' => 'https://tienda.example.com/pedidos/1042',
            'payer' => [
                'name' => 'María Ejemplo',
                'tax_id' => '27123456781',
                'account' => '0000123300602983525937',
            ],
            'merchant' => null,
            'failure_code' => null,
            'metadata' => ['cliente_id' => '8812'],
            'expires_at' => '2026-10-25T14:00:00Z',
            'paid_at' => '2026-10-24T14:12:09Z',
            'refunded_at' => null,
            'created_at' => '2026-10-24T14:00:00Z',
        ],
        'returned' => null,
    ];

    public const RECONCILIATION_LISTED_ACCOUNT = [
        'object' => 'reconciliation',
        'coelsa_id' => 'K4P9W2X7M1Q8V3B6N5D0RT',
        'status' => 'listed',
        'destination' => 'account',
        'dedicated_account' => null,
        'transfer' => null,
        'listed' => [
            'id' => '3b9e7a14-2c5d-4f86-a1b0-9d8c7e6f5a43',
            'object' => 'transfer',
            'direction' => 'inbound',
            'status' => 'completed',
            'amount' => 48300,
            'fee' => 130.41,
            'net_amount' => 48169.59,
            'taxes' => [],
            'currency' => 'ARS',
            'counterparty' => [
                'name' => 'Juan Ejemplo',
                'tax_id' => '20123456785',
                'account' => '0000123319112992888845',
                'alias' => null,
            ],
            'description' => 'Alquiler octubre',
            'reference' => 'K4P9W2X7M1Q8V3B6N5D0RT',
            'created_at' => '2026-10-24T14:05:41Z',
        ],
        'returned' => null,
    ];

    public const RECONCILIATION_LISTED_DEDICATED_ACCOUNT = [
        'object' => 'reconciliation',
        'coelsa_id' => 'K3P8Q1T6W9Z2B5D7F4H0JM',
        'status' => 'listed',
        'destination' => 'dedicated_account',
        'dedicated_account' => '0000123360268641645335',
        'transfer' => null,
        'listed' => [
            'id' => 'dat_7Qm2Xv9Kp4Rt8Wz1Lc6Nb3Hd',
            'object' => 'dedicated_account.transfer',
            'dedicated_account' => '0000123360268641645335',
            'status' => 'received',
            'amount' => 45000,
            'currency' => 'ARS',
            'payer' => [
                'name' => 'Juan Ejemplo',
                'tax_id' => '20123456785',
                'account' => '0000123319112992888845',
            ],
            'reference' => 'K3P8Q1T6W9Z2B5D7F4H0JM',
            'external_reference' => 'cliente-8812',
            'metadata' => ['cliente_id' => '8812'],
            'return_reason' => null,
            'created_at' => '2026-10-24T14:20:31Z',
            'returned_at' => null,
        ],
        'returned' => null,
    ];

    public const RECONCILIATION_RECEIVED_PAYMENT = [
        'object' => 'reconciliation',
        'coelsa_id' => 'M8R2T5W1Z4C7F0H3K6N9PQ',
        'status' => 'received',
        'destination' => 'payment',
        'dedicated_account' => null,
        'transfer' => [
            'amount' => 15000,
            'created_at' => '2026-10-24T14:10:52Z',
            'payer_name' => 'María Ejemplo',
        ],
        'listed' => null,
        'returned' => null,
    ];

    public const RECONCILIATION_RECEIVED_DEDICATED_ACCOUNT = [
        'object' => 'reconciliation',
        'coelsa_id' => 'H5J2K8L4M1N7P3Q9R6S0TU',
        'status' => 'received',
        'destination' => 'dedicated_account',
        'dedicated_account' => '0000123360268641645335',
        'transfer' => [
            'amount' => 45000,
            'created_at' => '2026-10-24T16:03:27Z',
            'payer_name' => 'Juan Ejemplo',
        ],
        'listed' => null,
        'returned' => null,
    ];

    public const RECONCILIATION_RETURNED_PAYMENT = [
        'object' => 'reconciliation',
        'coelsa_id' => 'Q2W8E4R6T1Y9U3I7O5P0AS',
        'status' => 'returned',
        'destination' => 'payment',
        'dedicated_account' => null,
        'transfer' => [
            'amount' => 15000,
            'created_at' => '2026-10-25T15:32:18Z',
            'payer_name' => 'María Ejemplo',
        ],
        'listed' => null,
        'returned' => [
            'status' => 'returned',
            'reason' => 'expired_unpaid',
            'returned_at' => '2026-10-25T15:40:03Z',
        ],
    ];

    public const RECONCILIATION_NOT_FOUND = [
        'object' => 'reconciliation',
        'coelsa_id' => 'Z9X8C7V6B5N4M3L2K1J0HG',
        'status' => 'not_found',
        'destination' => null,
        'dedicated_account' => null,
        'transfer' => null,
        'listed' => null,
        'returned' => null,
    ];

    // --- Links de pago (api.md › Links de pago) ---------------------------------------------

    // Los ejemplos de raya.cash/api/payment-links, los mismos en los tres SDKs: un producto (recién
    // creado, con su imagen y archivado) y un link de cada tipo (con un producto, el de un pedido
    // con un ítem suelto, una suscripción con promoción y uno de monto abierto). Las claves, en el
    // orden de la API.
    public const PRODUCT_ID = 'prod_8kJ2mNq4RsTuVwXyZaBcDeFg';
    public const PRODUCT_IMAGE_URL
        = 'https://cdn.raya.cash/rapidshared/0f1e2d3c4b5a69788796a5b4c3d2e1f0.jpg';

    public const PRODUCT = [
        'id' => self::PRODUCT_ID,
        'object' => 'product',
        'status' => 'active',
        'name' => 'Remera negra',
        'description' => 'Algodón peinado, talle único.',
        'unit_price' => 15000,
        'currency' => 'ARS',
        'image_url' => null,
        'created_at' => '2026-12-23T15:04:05Z',
        'archived_at' => null,
    ];

    // Con la imagen ya procesada: la URL de nuestro CDN, nunca la que mandaste.
    public const PRODUCT_WITH_IMAGE = [
        ...self::PRODUCT,
        'image_url' => self::PRODUCT_IMAGE_URL,
    ];

    // Archivado, sin descripción y con centavos en el precio.
    public const PRODUCT_ARCHIVED = [
        ...self::PRODUCT,
        'status' => 'archived',
        'description' => null,
        'unit_price' => 15000.5,
        'archived_at' => '2026-12-24T12:00:00Z',
    ];

    public const PRODUCT_LIST = [
        'object' => 'list',
        'data' => [self::PRODUCT_WITH_IMAGE, self::PRODUCT_ARCHIVED],
        'has_more' => false,
        'next_cursor' => null,
    ];

    public const PAYMENT_LINK_ID = 'plink_3FhJkLmNpQrStUvWxYzAbCdE';
    public const PAYMENT_LINK_ITEM_ID = 'lit_7GhJkLmNpQrStUvWxYzAbCdE';
    public const PAYMENT_LINK_CHECKOUT_URL = 'https://checkout.raya.cash/abcdefghjkmn';

    // Un link con ese producto, recién creado y con todo por defecto.
    public const PAYMENT_LINK = [
        'id' => self::PAYMENT_LINK_ID,
        'object' => 'payment_link',
        'status' => 'active',
        'title' => 'Remera negra',
        'checkout_url' => self::PAYMENT_LINK_CHECKOUT_URL,
        'open_amount' => false,
        'items' => [
            [
                'id' => self::PAYMENT_LINK_ITEM_ID,
                'product' => self::PRODUCT_ID,
                'name' => 'Remera negra',
                'description' => 'Algodón peinado, talle único.',
                'unit_price' => 15000,
                'image_url' => null,
            ],
        ],
        'currency' => 'ARS',
        'promotion' => null,
        'recurring' => false,
        'max_quantity' => 10,
        'max_payments' => null,
        'collect' => [
            'email' => false,
            'dni' => false,
            'dni_each' => false,
            'phone' => false,
            'address' => false,
        ],
        'after_payment' => ['type' => 'message', 'message' => null, 'url' => null],
        'sold_out' => false,
        'paid_count' => 0,
        'paid_amount' => 0,
        'created_at' => '2026-12-23T15:04:05Z',
        'deactivated_at' => null,
    ];

    // Eliminado (la respuesta del DELETE): la misma checkout_url, para volver a activarlo.
    public const PAYMENT_LINK_INACTIVE = [
        ...self::PAYMENT_LINK,
        'status' => 'inactive',
        'deactivated_at' => '2026-12-24T12:00:00Z',
    ];

    // El link de un pedido: un ítem suelto (product en null), que se agota con el primer pago.
    public const PAYMENT_LINK_ORDER = [
        'id' => 'plink_5KmNpQrStUvWxYzAbCdEfGhJ',
        'object' => 'payment_link',
        'status' => 'active',
        'title' => 'Pedido 1042',
        'checkout_url' => 'https://checkout.raya.cash/pqrstuvwxyz2',
        'open_amount' => false,
        'items' => [
            [
                'id' => 'lit_9RsTuVwXyZaBcDeFgHjKmNpQ',
                'product' => null,
                'name' => 'Pedido 1042',
                'description' => '3 remeras y envío',
                'unit_price' => 48500.5,
                'image_url' => null,
            ],
        ],
        'currency' => 'ARS',
        'promotion' => null,
        'recurring' => false,
        'max_quantity' => 1,
        'max_payments' => 1,
        'collect' => [
            'email' => true,
            'dni' => false,
            'dni_each' => false,
            'phone' => true,
            'address' => true,
        ],
        'after_payment' => [
            'type' => 'redirect',
            'message' => null,
            'url' => 'https://tienda.example.com/pedidos/1042',
        ],
        'sold_out' => false,
        'paid_count' => 0,
        'paid_amount' => 0,
        'created_at' => '2026-12-23T15:10:00Z',
        'deactivated_at' => null,
    ];

    // Una suscripción con dos productos y promoción, ya con pagos.
    public const PAYMENT_LINK_SUBSCRIPTION = [
        'id' => 'plink_6NpQrStUvWxYzAbCdEfGhJkL',
        'object' => 'payment_link',
        'status' => 'active',
        'title' => 'Club de vinos y 1 más',
        'checkout_url' => 'https://checkout.raya.cash/3456789abcde',
        'open_amount' => false,
        'items' => [
            [
                'id' => 'lit_2BcDeFgHjKmNpQrStUvWxYzA',
                'product' => 'prod_4CdEfGhJkLmNpQrStUvWxYzA',
                'name' => 'Club de vinos',
                'description' => null,
                'unit_price' => 30000,
                'image_url' => self::PRODUCT_IMAGE_URL,
            ],
            [
                'id' => 'lit_3DeFgHjKmNpQrStUvWxYzAbC',
                'product' => 'prod_5EfGhJkLmNpQrStUvWxYzAbC',
                'name' => 'Club de cafés',
                'description' => null,
                'unit_price' => 18000,
                'image_url' => null,
            ],
        ],
        'currency' => 'ARS',
        'promotion' => ['name' => '3x2', 'buy' => 3, 'pay' => 2],
        'recurring' => true,
        'max_quantity' => 6,
        'max_payments' => 100,
        'collect' => [
            'email' => true,
            'dni' => true,
            'dni_each' => false,
            'phone' => false,
            'address' => false,
        ],
        'after_payment' => [
            'type' => 'message',
            'message' => '¡Bienvenido al club!',
            'url' => null,
        ],
        'sold_out' => false,
        'paid_count' => 12,
        'paid_amount' => 372000,
        'created_at' => '2026-12-01T12:00:00Z',
        'deactivated_at' => null,
    ];

    // De monto abierto: sin ítems, quien paga elige el monto.
    public const PAYMENT_LINK_OPEN_AMOUNT = [
        'id' => 'plink_7QrStUvWxYzAbCdEfGhJkLmN',
        'object' => 'payment_link',
        'status' => 'active',
        'title' => 'Donación',
        'checkout_url' => 'https://checkout.raya.cash/fghjkmnpqrst',
        'open_amount' => true,
        'items' => [],
        'currency' => 'ARS',
        'promotion' => null,
        'recurring' => false,
        'max_quantity' => 1,
        'max_payments' => null,
        'collect' => [
            'email' => false,
            'dni' => false,
            'dni_each' => false,
            'phone' => false,
            'address' => false,
        ],
        'after_payment' => ['type' => 'message', 'message' => null, 'url' => null],
        'sold_out' => false,
        'paid_count' => 0,
        'paid_amount' => 0,
        'created_at' => '2026-12-23T15:04:05Z',
        'deactivated_at' => null,
    ];

    public const PAYMENT_LINK_LIST = [
        'object' => 'list',
        'data' => [self::PAYMENT_LINK_ORDER, self::PAYMENT_LINK],
        'has_more' => false,
        'next_cursor' => null,
    ];

    // La metadata de un pago del link: quantity es un número.
    public const LINK_PAYMENT_METADATA = [
        'payment_link' => self::PAYMENT_LINK_ID,
        'item' => self::PAYMENT_LINK_ITEM_ID,
        'quantity' => 1,
    ];

    // Los pagos del link: el Payment de siempre, con esa metadata y merchant en null. La
    // description la arma la API, external_reference no tiene y return_url es la página del link.
    // En uno de monto abierto no hay item y la description es el title del link.
    public const LINK_PAYMENT_PENDING = [
        'id' => self::PAYMENT_ID,
        'object' => 'payment',
        'status' => 'pending',
        'amount' => 15000,
        'amount_received' => null,
        'currency' => 'ARS',
        'description' => 'Remera negra × 1',
        'external_reference' => null,
        'bank_transfer' => ['cvu' => '0000123322813466534007', 'alias' => 'raya.cash.ejemplo'],
        'checkout_url' => 'https://raya.cash/payments/' . self::PAYMENT_ID,
        'return_url' => self::PAYMENT_LINK_CHECKOUT_URL,
        'payer' => null,
        'merchant' => null,
        'failure_code' => null,
        'metadata' => self::LINK_PAYMENT_METADATA,
        'expires_at' => '2026-10-25T14:00:00Z',
        'paid_at' => null,
        'refunded_at' => null,
        'created_at' => '2026-10-24T14:00:00Z',
    ];

    public const LINK_PAYMENT_SUCCEEDED = [
        ...self::LINK_PAYMENT_PENDING,
        'status' => 'succeeded',
        'amount_received' => 15000,
        'payer' => self::PAYMENT_SUCCEEDED['payer'],
        'paid_at' => '2026-10-24T14:12:09Z',
    ];

    public const LINK_PAYMENT_OPEN_AMOUNT = [
        ...self::LINK_PAYMENT_SUCCEEDED,
        'id' => self::OPEN_PAYMENT_ID,
        'amount' => 2750.5,
        'amount_received' => 2750.5,
        'description' => self::PAYMENT_LINK_OPEN_AMOUNT['title'],
        'checkout_url' => 'https://raya.cash/pago/' . self::OPEN_PAYMENT_ID,
        'return_url' => self::PAYMENT_LINK_OPEN_AMOUNT['checkout_url'],
        'metadata' => ['payment_link' => self::PAYMENT_LINK_OPEN_AMOUNT['id'], 'quantity' => 1],
    ];

    public const LINK_PAYMENT_LIST = [
        'object' => 'list',
        'data' => [self::LINK_PAYMENT_PENDING, self::LINK_PAYMENT_SUCCEEDED],
        'has_more' => false,
        'next_cursor' => null,
    ];

    public const EVENT_LINK_PAYMENT_SUCCEEDED = [
        'id' => 'evt_6Tn3Wq8Lk1Xz5Bv9Rc2Hd7Mp',
        'object' => 'event',
        'type' => 'payment.succeeded',
        'api_version' => '2026-10-23',
        'created_at' => '2026-10-24T14:12:09Z',
        'livemode' => true,
        'data' => ['object' => self::LINK_PAYMENT_SUCCEEDED],
    ];

    private function __construct() {}

    /**
     * Una página de transferencias (copias de TRANSFER_INBOUND con esos ids), como transfer_page()
     * en Python: has_more es true solo si hay next_cursor.
     *
     * @param list<string> $ids
     * @return array{
     *     object: 'list',
     *     data: list<array<string, mixed>>,
     *     has_more: bool,
     *     next_cursor: string|null,
     * }
     */
    public static function transferPage(array $ids, ?string $nextCursor): array
    {
        return [
            'object' => 'list',
            'data' => array_map(
                static fn(string $id): array => [...self::TRANSFER_INBOUND, 'id' => $id],
                $ids,
            ),
            'has_more' => $nextCursor !== null,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * Una página de verificaciones (copias de VERIFICATION_VERIFIED con esos ids), como
     * verificationPage() en el SDK de servidor de Identidad.
     *
     * @param list<string> $ids
     * @return array{
     *     object: 'list',
     *     data: list<array<string, mixed>>,
     *     has_more: bool,
     *     next_cursor: string|null,
     * }
     */
    public static function verificationPage(array $ids, ?string $nextCursor): array
    {
        return [
            'object' => 'list',
            'data' => array_map(
                static fn(string $id): array => [...self::VERIFICATION_VERIFIED, 'id' => $id],
                $ids,
            ),
            'has_more' => $nextCursor !== null,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * Una página de clientes de Raya PSP (copias de PSP_CUSTOMER_ACTIVE con esos ids).
     *
     * @param list<string> $ids
     * @return array{
     *     object: 'list',
     *     data: list<array<string, mixed>>,
     *     has_more: bool,
     *     next_cursor: string|null,
     * }
     */
    public static function pspCustomerPage(array $ids, ?string $nextCursor): array
    {
        return [
            'object' => 'list',
            'data' => array_map(
                static fn(string $id): array => [...self::PSP_CUSTOMER_ACTIVE, 'id' => $id],
                $ids,
            ),
            'has_more' => $nextCursor !== null,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * Una página de transferencias de clientes de Raya PSP (copias de PSP_TRANSFER_INBOUND con
     * esos ids).
     *
     * @param list<string> $ids
     * @return array{
     *     object: 'list',
     *     data: list<array<string, mixed>>,
     *     has_more: bool,
     *     next_cursor: string|null,
     * }
     */
    public static function pspTransferPage(array $ids, ?string $nextCursor): array
    {
        return [
            'object' => 'list',
            'data' => array_map(
                static fn(string $id): array => [...self::PSP_TRANSFER_INBOUND, 'id' => $id],
                $ids,
            ),
            'has_more' => $nextCursor !== null,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * Una página de facturas (copias de INVOICE_ISSUED con esos ids).
     *
     * @param list<string> $ids
     * @return array{
     *     object: 'list',
     *     data: list<array<string, mixed>>,
     *     has_more: bool,
     *     next_cursor: string|null,
     * }
     */
    public static function invoicePage(array $ids, ?string $nextCursor): array
    {
        return [
            'object' => 'list',
            'data' => array_map(
                static fn(string $id): array => [...self::INVOICE_ISSUED, 'id' => $id],
                $ids,
            ),
            'has_more' => $nextCursor !== null,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * Una página de merchants (copias de MERCHANT_ACTIVE con esos ids).
     *
     * @param list<string> $ids
     * @return array{
     *     object: 'list',
     *     data: list<array<string, mixed>>,
     *     has_more: bool,
     *     next_cursor: string|null,
     * }
     */
    public static function merchantPage(array $ids, ?string $nextCursor): array
    {
        return [
            'object' => 'list',
            'data' => array_map(
                static fn(string $id): array => [...self::MERCHANT_ACTIVE, 'id' => $id],
                $ids,
            ),
            'has_more' => $nextCursor !== null,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * Una página de productos (copias de PRODUCT con esos ids).
     *
     * @param list<string> $ids
     * @return array{
     *     object: 'list',
     *     data: list<array<string, mixed>>,
     *     has_more: bool,
     *     next_cursor: string|null,
     * }
     */
    public static function productPage(array $ids, ?string $nextCursor): array
    {
        return [
            'object' => 'list',
            'data' => array_map(
                static fn(string $id): array => [...self::PRODUCT, 'id' => $id],
                $ids,
            ),
            'has_more' => $nextCursor !== null,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * Una página de links de pago (copias de PAYMENT_LINK con esos ids).
     *
     * @param list<string> $ids
     * @return array{
     *     object: 'list',
     *     data: list<array<string, mixed>>,
     *     has_more: bool,
     *     next_cursor: string|null,
     * }
     */
    public static function paymentLinkPage(array $ids, ?string $nextCursor): array
    {
        return [
            'object' => 'list',
            'data' => array_map(
                static fn(string $id): array => [...self::PAYMENT_LINK, 'id' => $id],
                $ids,
            ),
            'has_more' => $nextCursor !== null,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * Una página de los pagos de un link (copias de LINK_PAYMENT_SUCCEEDED con esos ids).
     *
     * @param list<string> $ids
     * @return array{
     *     object: 'list',
     *     data: list<array<string, mixed>>,
     *     has_more: bool,
     *     next_cursor: string|null,
     * }
     */
    public static function linkPaymentPage(array $ids, ?string $nextCursor): array
    {
        return [
            'object' => 'list',
            'data' => array_map(
                static fn(string $id): array => [...self::LINK_PAYMENT_SUCCEEDED, 'id' => $id],
                $ids,
            ),
            'has_more' => $nextCursor !== null,
            'next_cursor' => $nextCursor,
        ];
    }
}
