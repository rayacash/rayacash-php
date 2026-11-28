<?php

declare(strict_types=1);

// Merchants: da de alta una empresa que es tu cliente (su nombre, su descriptor y su CUIT o CUIL)
// y crea un pago en su nombre, con el CVU a nombre de su descriptor; o lista tus merchants.
//
// ATENCIÓN: «alta» verifica el descriptor y crea el merchant en tu cuenta; «cobrar» crea un pago
// que reserva un CVU hasta que vence. Probalo primero en un sandbox, con su clave secreta de
// prueba (raya_sk_test_…): ahí el alta es al instante y nunca da DESCRIPTOR_REJECTED ni
// BANK_UNAVAILABLE.
//
//   export RAYA_SECRET_KEY=raya_sk_test_…
//   php examples/cobrar-a-nombre-de-un-merchant.php alta <nombre> <descriptor> <cuit>
//   php examples/cobrar-a-nombre-de-un-merchant.php cobrar <mch_…> <monto>
//   php examples/cobrar-a-nombre-de-un-merchant.php listar

use RayaCash\Exception\ApiException;
use RayaCash\Exception\ConflictException;
use RayaCash\Exception\InvalidRequestException;
use RayaCash\Exception\UnprocessableEntityException;
use RayaCash\Merchant;
use RayaCash\RayaClient;
use RayaCash\Util\Uuid;

require dirname(__DIR__) . '/vendor/autoload.php';

$client = new RayaClient(); // lee RAYA_SECRET_KEY
$command = $argv[1] ?? null;
$first = $argv[2] ?? null;
$second = $argv[3] ?? null;
$third = $argv[4] ?? null;

if ($command === 'alta' && $first !== null && $second !== null && $third !== null) {
    // En tu sistema: generá la clave y guardala con tu cliente ANTES de llamar, y reusala si
    // reintentás.
    try {
        $merchant = $client->payments->merchants->create(
            ['name' => $first, 'descriptor' => $second, 'tax_id' => $third],
            ['idempotency_key' => Uuid::v4()],
        );
    } catch (UnprocessableEntityException $e) {
        // DESCRIPTOR_REJECTED: no aceptamos ese descriptor. No se creó nada.
        echo "No se creó: {$e->getMessage()} ({$e->getErrorCode()})\n";
        exit(1);
    } catch (InvalidRequestException $e) {
        // PARAMETER_INVALID: un nombre, un descriptor o un CUIT o CUIL que no valen.
        echo "No se creó: {$e->getMessage()} ({$e->getParam()})\n";
        exit(1);
    } catch (ApiException $e) {
        // BANK_UNAVAILABLE, con getRetryAfter() en 120: no pudimos verificar el descriptor y
        // no se creó nada.
        echo "No se creó: {$e->getMessage()} ({$e->getErrorCode()})\n";
        exit(1);
    }
    echo "Merchant {$merchant->id}: {$merchant->descriptor} ({$merchant->status})\n";
    exit(0);
}

if ($command === 'cobrar' && $first !== null && $second !== null) {
    try {
        $payment = $client->payments->create(
            ['amount' => $second, 'description' => 'Ejemplo', 'merchant' => $first],
            ['idempotency_key' => Uuid::v4()],
        );
    } catch (ConflictException $e) {
        // MERCHANT_STATUS_CONFLICT: el merchant está inactive (quién lo desactivó, en getData()).
        $by = $e->getData()['deactivated_by'] ?? null;
        $by = is_string($by) ? $by : '-';
        echo "No se cobró: {$e->getMessage()} ({$e->getErrorCode()}, {$by})\n";
        exit(1);
    }
    // El CVU sale a nombre del descriptor del merchant: es lo que ve quien paga.
    $merchantId = $payment->merchant ?? '-';
    echo "Pago {$payment->id} de {$merchantId}: transferí a {$payment->bank_transfer->cvu}\n";
    echo "O pagá en {$payment->checkout_url}\n";
    exit(0);
}

if ($command === 'listar') {
    $page = $client->payments->merchants->list(['status' => Merchant::STATUS_ACTIVE]);
    foreach ($page->autoPagingIter() as $merchant) {
        echo "{$merchant->id} {$merchant->descriptor} ({$merchant->name})\n";
    }
    exit(0);
}

fwrite(
    STDERR,
    'Uso: php examples/cobrar-a-nombre-de-un-merchant.php alta <nombre> <descriptor> <cuit> | '
        . "cobrar <mch_…> <monto> | listar\n",
);
exit(1);
