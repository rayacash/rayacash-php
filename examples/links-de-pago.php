<?php

declare(strict_types=1);

// Links de pago: crea un producto y un link para venderlo, o un link para un solo pedido; lista tus
// links activos y los pagos de uno, y lo elimina o lo vuelve a activar.
//
// ATENCIÓN: crea links reales. Quien abra la checkout_url de uno lo puede pagar, y ese pago se
// acredita en tu cuenta: si es una prueba, después eliminalo. Todavía no están disponibles en un
// sandbox: con una clave de prueba, responden SANDBOX_NOT_SUPPORTED. De cada pago te avisamos con
// el webhook payment.succeeded, con el id del link en metadata (payment_link): ver
// examples/webhook-php.php.
//
//   export RAYA_SECRET_KEY=raya_sk_live_…
//   php examples/links-de-pago.php producto <nombre> <precio>
//   php examples/links-de-pago.php link <prod_…>
//   php examples/links-de-pago.php pedido <número> <total>
//   php examples/links-de-pago.php listar
//   php examples/links-de-pago.php pagos <plink_…>
//   php examples/links-de-pago.php eliminar <plink_…>
//   php examples/links-de-pago.php activar <plink_…>

use RayaCash\Exception\ConflictException;
use RayaCash\Exception\InvalidRequestException;
use RayaCash\Exception\NotFoundException;
use RayaCash\Exception\PermissionDeniedException;
use RayaCash\Exception\UnprocessableEntityException;
use RayaCash\Payment;
use RayaCash\PaymentLink;
use RayaCash\RayaClient;
use RayaCash\Util\Uuid;

require dirname(__DIR__) . '/vendor/autoload.php';

$client = new RayaClient(); // lee RAYA_SECRET_KEY
$command = $argv[1] ?? null;
$first = $argv[2] ?? null;
$second = $argv[3] ?? null;

try {
    if ($command === 'producto' && $first !== null && $second !== null) {
        // Se hace una sola vez: guardá su id y ponelo en los links que quieras. En tu sistema:
        // generá la clave y guardala con lo que vendés ANTES de llamar, y reusala si reintentás.
        $product = $client->products->create(
            ['name' => $first, 'unit_price' => $second],
            ['idempotency_key' => Uuid::v4()],
        );
        echo "Producto {$product->id}: {$product->name}, {$product->unit_price} pesos\n";
        echo "Creá su link: php examples/links-de-pago.php link {$product->id}\n";
    } elseif ($command === 'link' && $first !== null) {
        // El mismo link sirve para todos los que quieran comprarlo.
        $paymentLink = $client->paymentLinks->create(
            ['items' => [['product' => $first]]],
            ['idempotency_key' => Uuid::v4()],
        );
        echo "Link {$paymentLink->id}: {$paymentLink->title}\n";
        echo "Compartilo: {$paymentLink->checkout_url}\n";
    } elseif ($command === 'pedido' && $first !== null && $second !== null) {
        // Un ítem suelto con el total, de una unidad, que se agota con el primer pago. Lo que
        // complete quien paga lo ves en Negocios › Links de pago: no llega por la API ni por los
        // webhooks.
        $paymentLink = $client->paymentLinks->create(
            [
                'items' => [['name' => "Pedido {$first}", 'unit_price' => $second]],
                'max_quantity' => 1,
                'max_payments' => 1,
                'collect' => ['email' => true, 'phone' => true],
            ],
            ['idempotency_key' => Uuid::v4()],
        );
        // En tu sistema: guardá el id del link con el pedido. Es el payment_link de la metadata de
        // su pago.
        echo "Link {$paymentLink->id}: {$paymentLink->title}\n";
        echo "Compartilo (se agota con el primer pago): {$paymentLink->checkout_url}\n";
    } elseif ($command === 'listar') {
        // Los activos, del más nuevo al más viejo (también los que están sold_out y los que creaste
        // en el dashboard).
        $page = $client->paymentLinks->list([
            'status' => PaymentLink::STATUS_ACTIVE,
            'limit' => 100,
        ]);
        foreach ($page->autoPagingIter() as $paymentLink) {
            echo "{$paymentLink->id} {$paymentLink->title}: {$paymentLink->paid_count} pagos, ";
            echo "{$paymentLink->paid_amount} pesos\n";
        }
    } elseif ($command === 'pagos' && $first !== null) {
        $page = $client->paymentLinks->listPayments(
            $first,
            ['status' => Payment::STATUS_SUCCEEDED, 'limit' => 100],
        );
        foreach ($page->autoPagingIter() as $payment) {
            // Qué se pagó: item, el id del ítem (no viene en un link de monto abierto), y quantity.
            $item = $payment->metadata['item'] ?? 'monto abierto';
            echo "{$payment->id}: {$payment->amount_received} pesos ";
            echo "({$payment->metadata['quantity']} × {$item})\n";
        }
    } elseif ($command === 'eliminar' && $first !== null) {
        // No borra nada: el link queda inactive, con sus pagos, y su página deja de aceptar más.
        $paymentLink = $client->paymentLinks->delete($first);
        echo "Link {$paymentLink->id}: {$paymentLink->status}\n";
    } elseif ($command === 'activar' && $first !== null) {
        $paymentLink = $client->paymentLinks->update(
            $first,
            ['status' => PaymentLink::STATUS_ACTIVE],
            ['idempotency_key' => Uuid::v4()],
        );
        // La misma página de antes.
        echo "Link {$paymentLink->id}: {$paymentLink->status}, en {$paymentLink->checkout_url}\n";
    } else {
        fwrite(
            STDERR,
            'Uso: php examples/links-de-pago.php producto <nombre> <precio> | link <prod_…> | '
                . 'pedido <número> <total> | listar | pagos <plink_…> | eliminar <plink_…> | '
                . "activar <plink_…>\n",
        );
        exit(1);
    }
} catch (NotFoundException $e) {
    // PRODUCT_NOT_FOUND o PAYMENT_LINK_NOT_FOUND: no existe o no es de tu cuenta.
    echo "No lo encontramos: {$e->getMessage()} ({$e->getErrorCode()})\n";
    exit(1);
} catch (InvalidRequestException $e) {
    // PARAMETER_INVALID: por ejemplo, un precio con más de 2 decimales. getParam() dice dónde, como
    // items[0].unit_price.
    echo "No se pudo: {$e->getMessage()} ({$e->getParam()})\n";
    exit(1);
} catch (PermissionDeniedException $e) {
    // MERCHANT_NOT_CONFIGURED o BUSINESS_NAME_REQUIRED: completá tu negocio, con su nombre
    // comercial, en Configuración › Negocio. No se creó ni cambió nada.
    echo "No se pudo: {$e->getMessage()} ({$e->getErrorCode()})\n";
    exit(1);
} catch (ConflictException|UnprocessableEntityException $e) {
    // PRODUCT_ARCHIVED: volvé a activar el producto o usá otro. LIMIT_EXCEEDED: llegaste a un
    // máximo, de links activos, de productos o de imágenes (cuál, en getData()).
    echo "No se pudo: {$e->getMessage()} ({$e->getErrorCode()})\n";
    exit(1);
}
