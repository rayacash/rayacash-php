<?php

declare(strict_types=1);

namespace RayaCash\DedicatedAccountTransfer;

use RayaCash\RayaObject;

/**
 * Quién transfirió a la cuenta dedicada, con los datos que informa su entidad. Son datos
 * personales: guardá lo mínimo y no los escribas en tus logs.
 *
 * @property-read string|null $name
 * @property-read string|null $tax_id Su CUIL o CUIT.
 * @property-read string|null $account El CBU o CVU de origen: si se la devolvimos, la plata volvió
 *     acá.
 */
final class Payer extends RayaObject {}
