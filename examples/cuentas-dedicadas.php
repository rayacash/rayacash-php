<?php

declare(strict_types=1);

// Cuentas dedicadas: crea una cuenta dedicada (un CVU fijo para un cliente que te paga, por un
// monto fijo o por cualquier monto), la muestra o la cierra.
//
// ATENCIÓN: crea un CVU real. «crear» da de alta, en tu cuenta real, una cuenta dedicada con un
// alias y un CVU solo para esa cuenta, y lo que alguien le transfiera se suma a tu saldo. «cerrar»
// es definitivo: lo que llegue después se devuelve a quien lo transfirió. El CVU y su alias no se
// reusan, tampoco después de cerrarla, salvo que tu negocio tenga vencimiento: después de
// expires_at pueden pasar a otra cuenta tuya (si ya venció, no la cierres por su CVU: cerrarías la
// que hoy lo tiene). Todavía no están disponibles en un sandbox: con una clave de prueba,
// responden SANDBOX_NOT_SUPPORTED. Lo que aceptamos y lo que devolvemos te lo avisamos por
// webhook (dedicated_account.transfer_received y dedicated_account.transfer_returned): ver
// examples/webhook-php.php.
//
//   export RAYA_SECRET_KEY=raya_sk_live_…
//   php examples/cuentas-dedicadas.php crear <referencia> [monto]
//   php examples/cuentas-dedicadas.php ver <cvu>
//   php examples/cuentas-dedicadas.php cerrar <cvu>

use RayaCash\DedicatedAccount;
use RayaCash\Exception\ApiConnectionException;
use RayaCash\Exception\ApiException;
use RayaCash\Exception\InvalidRequestException;
use RayaCash\Exception\NotFoundException;
use RayaCash\Exception\PermissionDeniedException;
use RayaCash\Exception\RateLimitException;
use RayaCash\RayaClient;
use RayaCash\Util\Uuid;

require dirname(__DIR__) . '/vendor/autoload.php';

$client = new RayaClient(); // lee RAYA_SECRET_KEY
$command = $argv[1] ?? null;
$first = $argv[2] ?? null;
$second = $argv[3] ?? null;

if ($command === 'crear' && $first !== null) {
    // Sin monto, la cuenta acepta cualquiera; con monto, solo ese (otro se devuelve). Sin alias,
    // generamos uno. En tu sistema: generá la clave y guardala con tu cliente ANTES de llamar, y
    // reusala si reintentás (crear una cuenta puede tardar hasta 45 s).
    try {
        $dedicatedAccount = $client->dedicatedAccounts->create(
            ['amount' => $second, 'external_reference' => $first],
            ['idempotency_key' => Uuid::v4()],
        );
    } catch (PermissionDeniedException $e) {
        // API_NOT_ENABLED: tu cuenta todavía no tiene las cuentas dedicadas habilitadas
        // (escribinos a soporte@raya.cash). MERCHANT_NOT_CONFIGURED o BUSINESS_NAME_REQUIRED:
        // completá tu negocio, con su nombre comercial, en Configuración › Negocio.
        echo "No se creó: {$e->getMessage()} ({$e->getErrorCode()})\n";
        exit(1);
    } catch (InvalidRequestException $e) {
        // PARAMETER_INVALID: un monto o una referencia que no valen.
        echo "No se creó: {$e->getMessage()} ({$e->getParam()})\n";
        exit(1);
    } catch (RateLimitException $e) {
        // RATE_LIMITED, con data.limit en daily: llegaste al tope diario de altas (cada alta que
        // intentás, también las que no se crearon, suma).
        echo "No se creó: {$e->getMessage()} ({$e->getErrorCode()})\n";
        exit(1);
    } catch (ApiConnectionException|ApiException $e) {
        // BANK_UNAVAILABLE (getRetryAfter() en 120) o TEMPORARILY_UNAVAILABLE: no se creó nada.
        // Sin respuesta o INTERNAL_ERROR: pudo haberse creado; reintentá con la MISMA clave (si se
        // creó, te la devolvemos), nunca con otra.
        echo "Falló: {$e->getMessage()} ({$e->getErrorCode()})\n";
        echo "Clave: {$e->getIdempotencyKey()}\n";
        exit(1);
    }
    // Dale a tu cliente el CVU o el alias: es lo que ve quien transfiere, a nombre de holder_name.
    $alias = $dedicatedAccount->alias ?? '(sin alias)';
    echo "Cuenta {$dedicatedAccount->cvu} ({$alias}), a nombre de ";
    echo $dedicatedAccount->holder_name, "\n";
    exit(0);
}

if (($command === 'ver' || $command === 'cerrar') && $first !== null) {
    try {
        $dedicatedAccount = $command === 'ver'
            ? $client->dedicatedAccounts->retrieve($first)
            : $client->dedicatedAccounts->close($first); // cerrar una cerrada la devuelve igual
    } catch (NotFoundException $e) {
        // DEDICATED_ACCOUNT_NOT_FOUND: ese CVU no es de una de tus cuentas dedicadas.
        echo "No la encontramos: {$e->getMessage()}\n";
        exit(1);
    }
    echo "Cuenta {$dedicatedAccount->cvu}: {$dedicatedAccount->status}\n";
    echo 'Monto: ', $dedicatedAccount->amount ?? 'cualquiera', "\n";
    if ($dedicatedAccount->status === DedicatedAccount::STATUS_CLOSED) {
        $by = $dedicatedAccount->closed_by ?? '-';
        echo "Cerrada el {$dedicatedAccount->closed_at} por {$by}\n";
    }
    exit(0);
}

fwrite(
    STDERR,
    'Uso: php examples/cuentas-dedicadas.php crear <referencia> [monto] | ver <cvu> | '
        . "cerrar <cvu>\n",
);
exit(1);
