<?php

declare(strict_types=1);

namespace RayaCash\PaymentLink;

use RayaCash\RayaObject;

/**
 * La promoción de un link de pago: quien lleva buy unidades paga pay.
 *
 * @property-read string $name Cómo la ve quien paga: el que mandaste o, sin uno, «3x2».
 * @property-read int $buy Cuántas unidades lleva.
 * @property-read int $pay Cuántas paga.
 */
final class Promotion extends RayaObject {}
