<?php

declare(strict_types=1);

namespace RayaCash\Reconciliation;

use RayaCash\RayaObject;

/**
 * Lo que dice la red de transferencias de la transferencia que conciliaste: solo en received,
 * returned, not_credited y support. El nombre de quien la hizo es un dato personal: guardá lo
 * mínimo y no lo escribas en tus logs.
 *
 * @property-read int|float|null $amount Lo que transfirieron, en pesos. null si no pudimos leer el
 *     importe.
 * @property-read string|null $created_at Cuándo la hicieron (ISO 8601 en UTC, como
 *     '2026-10-24T14:10:52Z'). null si no la pudimos leer.
 * @property-read string|null $payer_name El titular de la cuenta de origen (hasta 120
 *     caracteres). null si no vino.
 */
final class Transfer extends RayaObject {}
