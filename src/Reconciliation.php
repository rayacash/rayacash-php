<?php

declare(strict_types=1);

namespace RayaCash;

use RayaCash\Internal\GlobalState;
use RayaCash\Internal\Params;
use RayaCash\Service\ReconciliationService;

/**
 * Una conciliación: dónde está una transferencia que alguien te hizo (a tu CVU, al de un pago
 * tuyo o al de una cuenta dedicada), buscada por su COELSA ID con reconciliations->create(). Es
 * solo una consulta: no acredita ni devuelve nada, y no se guarda (no tiene id).
 *
 * status dice qué pasó con ella: listed (ya la registramos: está en tus movimientos, en el objeto
 * de listed), received (la recibimos y el aviso de la red de transferencias todavía no llegó:
 * cuando llegue, te llega el webhook de siempre), returned (llegó, pero ningún pago la tomó y no
 * suma a tu saldo; normalmente se la devolvemos automáticamente a quien la hizo: returned dice en
 * qué está), not_credited (es para tu cuenta, pero no figura como acreditada: no llegó), support
 * (es para tu cuenta, pero no la podemos asignar automáticamente: escribinos a soporte@raya.cash
 * con el comprobante) o not_found (no hay una transferencia a tu cuenta con ese COELSA ID). Una
 * received de más de 24 horas llega como support. status y destination pueden sumar valores: tu
 * código tiene que ignorarlos.
 *
 * Nunca entregues con received. En listed, mirá el status del objeto: entregá solo con un Payment
 * succeeded, un Transfer completed o una DedicatedAccountTransfer received.
 *
 * @property-read 'reconciliation' $object
 * @property-read string $coelsa_id El COELSA ID consultado, sin espacios y en mayúsculas: 22
 *     letras y números. Es el mismo identificador que reference en un Transfer y en una
 *     DedicatedAccountTransfer.
 * @property-read string $status listed, received, returned, not_credited, support o not_found
 *     (Reconciliation::STATUS_*). Pueden sumarse valores.
 * @property-read string|null $destination A qué CVU tuyo fue (Reconciliation::DESTINATION_*):
 *     account, tu CVU: un depósito en tu cuenta (o, ya registrada, una transferencia al CVU de un
 *     cliente tuyo de Raya PSP); payment, el CVU de un pago tuyo: de la API, de un link de pago,
 *     de Raya.js o de Raya Connect a tu nombre; o dedicated_account, el de una cuenta dedicada.
 *     null solo en not_found. Pueden sumarse valores.
 * @property-read string|null $dedicated_account El CVU de la cuenta dedicada a la que fue: solo
 *     con destination en dedicated_account.
 * @property-read Reconciliation\Transfer|null $transfer Lo que dice la red de transferencias:
 *     solo en received, returned, not_credited y support.
 * @property-read Payment|Transfer|DedicatedAccountTransfer|null $listed Solo en listed: el objeto
 *     donde la registramos, como lo devuelve la API (un Transfer, un Payment o una
 *     DedicatedAccountTransfer: distinguilos con instanceof). Mirá su status: un Payment failed o
 *     refunded, o una DedicatedAccountTransfer returned, no suman a tu saldo. null en lo que no
 *     tiene un objeto en esta API (por ejemplo, un pago de la integración anterior, o una
 *     transferencia a una cuenta dedicada que no aceptamos y todavía estamos devolviendo): no la
 *     des por cobrada, mirala en Transacciones, en el dashboard.
 * @property-read Reconciliation\Returned|null $returned Solo en returned: en qué está su
 *     devolución.
 */
final class Reconciliation extends RayaObject
{
    public const OBJECT_NAME = 'reconciliation';

    public const STATUS_LISTED = 'listed';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_NOT_CREDITED = 'not_credited';
    public const STATUS_SUPPORT = 'support';
    public const STATUS_NOT_FOUND = 'not_found';

    public const DESTINATION_ACCOUNT = 'account';
    public const DESTINATION_PAYMENT = 'payment';
    public const DESTINATION_DEDICATED_ACCOUNT = 'dedicated_account';

    // listed no va acá: trae su propio "object" (payment, transfer o dedicated_account.transfer).
    protected const INNER_CLASSES = [
        'transfer' => Reconciliation\Transfer::class,
        'returned' => Reconciliation\Returned::class,
    ];

    // --- Estilo global (Reconciliation::create); ver ReconciliationService. ---

    /**
     * Concilia una transferencia por su COELSA ID, con tu clave secreta (RayaCash::setApiKey() o
     * api_key). Ver `$client->reconciliations->create()`.
     *
     * @param array{coelsa_id: string} $params
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function create(
        array $params,
        #[\SensitiveParameter]
        array $options = [],
    ): Reconciliation {
        Params::arguments('Reconciliation::create', func_num_args(), ['params', 'options']);
        return (new ReconciliationService(GlobalState::requestor()))->create($params, $options);
    }
}
