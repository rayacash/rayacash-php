<?php

declare(strict_types=1);

namespace RayaCash\Service;

use RayaCash\Internal\Params;
use RayaCash\Internal\RequestOptions;
use RayaCash\Internal\Requestor;
use RayaCash\Reconciliation;

/**
 * `$client->reconciliations`: la conciliación. Si alguien te dice que te transfirió y no te llegó
 * ningún webhook, consultá la transferencia por su COELSA ID: te decimos si ya la registramos (y
 * dónde), si la recibimos y el aviso está por llegar, si llegó pero no se acreditó (y en qué está
 * su devolución), si no figura como acreditada, si la tenemos que revisar o si no la encontramos.
 * Sirve para las transferencias a tu CVU, a tus cuentas dedicadas y al CVU de un pago tuyo: de la
 * API, de un link de pago, de Raya.js o de Raya Connect a tu nombre. No sirve para las
 * transferencias a los CVUs de tus clientes de Raya PSP ni para los pagos que tu app de Raya
 * Connect cobra para tus cuentas conectadas: esas responden not_found. La excepción es una
 * transferencia a un cliente de Raya PSP que ya registramos: responde listed, con destination en
 * account y listed en null. Es solo una consulta: no acredita ni devuelve nada.
 *
 * Con tu clave secreta (raya_sk_live_…), desde tu servidor. Todavía no está disponible en un
 * sandbox: con una clave de prueba (raya_sk_test_…) da PermissionDeniedException con
 * getErrorCode() === 'SANDBOX_NOT_SUPPORTED'. Como solo consulta, probala con la clave secreta de
 * tu cuenta (raya_sk_live_…).
 *
 * @final
 */
class ReconciliationService
{
    private const PATH = '/v1/reconciliations';
    private const METHOD = 'reconciliations->create';

    // El espejo de la API (publicapi/reconciliation_params.py): en este orden viaja el body.
    private const CREATE_PARAMS = ['coelsa_id'];

    // La API no usa Idempotency-Key acá: no se acepta ni entre los parámetros ni en las opciones.
    private const NO_IDEMPOTENCY_KEY
        = ': no lleva Idempotency-Key, es solo una consulta (no acredita ni devuelve nada).';

    /** @internal Lo arma RayaClient (o el estilo global). */
    public function __construct(private readonly Requestor $requestor) {}

    /**
     * Concilia una transferencia que alguien te hizo, por su COELSA ID (POST /v1/reconciliations,
     * con el COELSA ID solo en el body). Responde 200 con la Reconciliation en todos los casos,
     * también si no la encontramos (status en not_found, con todo lo demás en null): no
     * distinguimos un COELSA ID que no existe de uno de una transferencia a otra cuenta.
     *
     * status dice qué hacer: listed (ya la registramos: está en tus movimientos, en el Payment, el
     * Transfer o la DedicatedAccountTransfer de listed), received (la recibimos y el aviso está
     * por llegar), returned (llegó, pero ningún pago la tomó y no suma a tu saldo: normalmente se
     * la devolvemos automáticamente a quien la hizo), not_credited (no figura como acreditada:
     * quien la hizo tiene que consultar a su banco o billetera), support (escribinos a
     * soporte@raya.cash con el comprobante) o not_found. Una received de más de 24 horas llega
     * como support. Ver Reconciliation.
     *
     * Después de received llega el webhook de siempre: transfer.received en tu CVU;
     * payment.succeeded en un pago (o payment.failed, si transfirieron de menos);
     * dedicated_account.transfer_received en una cuenta dedicada (o
     * dedicated_account.transfer_returned, si no la aceptamos). Nunca entregues con received. En
     * listed, mirá el status del objeto: entregá solo con un Payment succeeded, un Transfer
     * completed o una DedicatedAccountTransfer received. Si listed es null, no la des por
     * cobrada: mirala en Transacciones, en el dashboard.
     *
     * coelsa_id viaja tal como lo pasás: con espacios o en minúsculas también (la API los saca y
     * lo pasa a mayúsculas, y vuelve así en $reconciliation->coelsa_id). Antes de mandar nada
     * fallan, con \TypeError, un coelsa_id que falta o no es un string y un parámetro que no es
     * de la API. Su formato lo valida la API: uno que no tiene 22 letras y números (o que es solo
     * dígitos, como un CBU, o el SBX-… de una transferencia simulada en un sandbox) da
     * InvalidRequestException con getErrorCode() === 'PARAMETER_INVALID' y coelsa_id en
     * getParam().
     *
     * Si no pudimos consultar la red de transferencias, da ApiException con getErrorCode() ===
     * 'BANK_UNAVAILABLE' (o 'TEMPORARILY_UNAVAILABLE'): probá de nuevo en unos segundos. No lleva
     * Idempotency-Key (y ni los parámetros ni las opciones aceptan idempotency_key): es solo una
     * consulta, así que repetirla no cambia nada.
     *
     * @param array{coelsa_id: string} $params coelsa_id, el COELSA ID de la transferencia: está en
     *     su comprobante (en algunos bancos figura como «Código de identificación») y tiene 22
     *     letras y números.
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function create(
        array $params,
        #[\SensitiveParameter]
        array $options = [],
    ): Reconciliation {
        Params::arguments(self::METHOD, func_num_args(), ['params', 'options']);
        // Antes de Params::check(), que diría que va en las opciones.
        foreach (['idempotency_key', 'idempotencyKey'] as $name) {
            if (array_key_exists($name, $params)) {
                throw Params::withoutArguments(new \TypeError(
                    self::METHOD . " no acepta {$name} entre los parámetros"
                    . self::NO_IDEMPOTENCY_KEY,
                ));
            }
        }
        $values = Params::check(
            self::METHOD,
            $params,
            self::CREATE_PARAMS,
            "['coelsa_id' => 'M8R2T5W1Z4C7F0H3K6N9PQ']",
        );
        // Solo el tipo: el formato lo valida la API, que dice qué está mal. Viaja tal cual vino.
        $coelsaId = $values['coelsa_id'] ?? null;
        if (!is_string($coelsaId)) {
            throw new \TypeError(sprintf(
                'coelsa_id tiene que ser un string con el COELSA ID de la transferencia (22 letras '
                . "y números, como 'M8R2T5W1Z4C7F0H3K6N9PQ'), no %s.",
                get_debug_type($coelsaId),
            ));
        }
        $opts = RequestOptions::check($options);
        if ($opts->has('idempotency_key')) {
            throw new \TypeError(
                self::METHOD . ' no acepta idempotency_key' . self::NO_IDEMPOTENCY_KEY,
            );
        }
        return $this->requestor->requestAs(
            Reconciliation::class,
            'POST',
            self::PATH,
            $opts,
            body: ['coelsa_id' => $coelsaId],
            idempotent: false,
        );
    }
}
