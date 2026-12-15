<?php

declare(strict_types=1);

// Conciliar una transferencia: busca por su COELSA ID una transferencia que alguien te hizo (a
// tu CVU, al de un pago tuyo o al de una cuenta dedicada) y dice dónde está: si ya la
// registramos, si la recibimos y el aviso está por llegar, si llegó pero no se acreditó, si no
// figura como acreditada, si la tenemos que revisar o si no la encontramos.
//
// Solo consulta (POST /v1/reconciliations): no acredita ni devuelve nada. Todavía no está
// disponible en un sandbox: con una clave de prueba, responde SANDBOX_NOT_SUPPORTED. El COELSA
// ID está en el comprobante de la transferencia (en algunos bancos figura como «Código de
// identificación»): 22 letras y números.
//
//   RAYA_SECRET_KEY=raya_sk_live_… php examples/conciliar-una-transferencia.php <coelsa-id>

use RayaCash\DedicatedAccountTransfer;
use RayaCash\Exception\ApiException;
use RayaCash\Exception\InvalidRequestException;
use RayaCash\Payment;
use RayaCash\RayaClient;
use RayaCash\Reconciliation;
use RayaCash\Reconciliation\Returned;
use RayaCash\Transfer;

require dirname(__DIR__) . '/vendor/autoload.php';

$coelsaId = $argv[1] ?? null;
if ($coelsaId === null) {
    fwrite(STDERR, "Uso: php examples/conciliar-una-transferencia.php <coelsa-id>\n");
    exit(1);
}

$client = new RayaClient(); // lee RAYA_SECRET_KEY
try {
    // Tal como lo copiaron del comprobante: con espacios o en minúsculas también.
    $reconciliation = $client->reconciliations->create(['coelsa_id' => $coelsaId]);
} catch (InvalidRequestException $e) {
    // PARAMETER_INVALID: no tiene 22 letras y números (o son solo dígitos, como un CBU, o es el
    // de una transferencia simulada en un sandbox). El mensaje dice qué está mal.
    echo "{$e->getMessage()}\n";
    exit(1);
} catch (ApiException $e) {
    // BANK_UNAVAILABLE o TEMPORARILY_UNAVAILABLE: no pudimos consultarla ahora. Es solo una
    // consulta: probá de nuevo en unos segundos.
    echo "No pudimos consultarla: {$e->getMessage()} ({$e->getErrorCode()})\n";
    exit(1);
}

echo "COELSA ID {$reconciliation->coelsa_id}: {$reconciliation->status}\n";
$listed = $reconciliation->listed;
switch ($reconciliation->status) {
    case Reconciliation::STATUS_LISTED:
        // Ya la registramos: está en tus movimientos, en el objeto de listed. Entregá solo si
        // suma a tu saldo: un pago succeeded, una transferencia completed o una transferencia de
        // cuenta dedicada received (un pago failed o refunded, o una transferencia returned, no).
        if ($listed instanceof Payment) {
            $where = "como un pago {$listed->status} ({$listed->id})";
            $collected = $listed->status === Payment::STATUS_SUCCEEDED;
        } elseif ($listed instanceof Transfer) {
            $where = "como una transferencia {$listed->status} ({$listed->id})";
            $collected = $listed->status === Transfer::STATUS_COMPLETED;
        } elseif ($listed instanceof DedicatedAccountTransfer) {
            $where = "como una transferencia {$listed->status} a la cuenta dedicada "
                . "{$listed->dedicated_account} ({$listed->id})";
            $collected = $listed->status === DedicatedAccountTransfer::STATUS_RECEIVED;
        } else {
            // null: no tiene un objeto en esta API (por ejemplo, un pago de la integración
            // anterior, o una transferencia a una cuenta dedicada que no aceptamos y todavía
            // estamos devolviendo).
            echo 'Está registrada, pero no la des por cobrada: mirala en Transacciones, en el ';
            echo "dashboard.\n";
            break;
        }
        echo "Está registrada {$where}: ";
        echo $collected ? "suma a tu saldo.\n" : "no suma a tu saldo, no entregues nada.\n";
        break;
    case Reconciliation::STATUS_RECEIVED:
        // Todavía no la registramos: no entregues nada hasta que llegue el webhook de siempre.
        $webhook = match ($reconciliation->destination) {
            Reconciliation::DESTINATION_ACCOUNT => 'transfer.received',
            Reconciliation::DESTINATION_PAYMENT => 'payment.succeeded (o payment.failed, si '
                . 'transfirieron de menos)',
            Reconciliation::DESTINATION_DEDICATED_ACCOUNT => 'dedicated_account.transfer_received'
                . ' (o dedicated_account.transfer_returned, si no la aceptamos)',
            default => 'su webhook',
        };
        echo "La recibimos y el aviso está por llegar: esperá {$webhook}.\n";
        break;
    case Reconciliation::STATUS_RETURNED:
        // Llegó, pero ningún pago la tomó y no suma a tu saldo. Normalmente se la devolvemos
        // automáticamente a quien la hizo: returned dice en qué está.
        $returnedAt = $reconciliation->returned?->returned_at;
        echo "No suma a tu saldo: no entregues nada.\n";
        echo match ($reconciliation->returned?->status) {
            Returned::STATUS_RETURNING => 'Se la estamos devolviendo a quien la hizo: si todavía '
                . 'te debe, pedile que vuelva a pagar.',
            Returned::STATUS_RETURNED => "Se la devolvimos a quien la hizo ({$returnedAt}): si "
                . 'todavía te debe, pedile que vuelva a pagar.',
            Returned::STATUS_REVIEW => 'La estamos revisando antes de devolverla: escribinos a '
                . 'soporte@raya.cash con el comprobante.',
            Returned::STATUS_CLOSED => 'No la devolvemos automáticamente: escribinos a '
                . 'soporte@raya.cash con el comprobante.',
            default => 'Si tenés dudas, escribinos a soporte@raya.cash con el comprobante.',
        }, "\n";
        break;
    case Reconciliation::STATUS_NOT_CREDITED:
        echo "No figura como acreditada: que quien la hizo lo consulte con su banco o billetera.\n";
        break;
    case Reconciliation::STATUS_SUPPORT:
        echo "Escribinos a soporte@raya.cash con el comprobante.\n";
        break;
    case Reconciliation::STATUS_NOT_FOUND:
        echo 'No hay una transferencia a tu cuenta con ese COELSA ID: revisá que esté bien ';
        echo "escrito o, si la hicieron hace unos minutos, probá de nuevo en un rato.\n";
        break;
}
if ($reconciliation->transfer !== null) {
    // Lo que dice la red de transferencias. El nombre de quien la hizo es un dato personal: no lo
    // escribas en tus logs.
    echo 'Monto: ', $reconciliation->transfer->amount ?? '-', "\n";
    echo 'Fecha: ', $reconciliation->transfer->created_at ?? '-', "\n";
}
