<?php

declare(strict_types=1);

namespace RayaCash\PaymentLink;

use RayaCash\RayaObject;

/**
 * Un ítem de un link de pago: lo que elige quien paga. Uno con product sigue a su producto: si lo
 * cambiás, cambia acá.
 *
 * @property-read string $id lit_ y 24 letras o números: es el item de la metadata de sus pagos.
 * @property-read string|null $product El id del producto (prod_…). null si es un ítem suelto.
 * @property-read string $name
 * @property-read string|null $description
 * @property-read int|float $unit_price El precio de cada unidad, en pesos.
 * @property-read string|null $image_url La imagen del producto, en nuestro CDN. null si no tiene
 *     (un ítem suelto nunca tiene).
 */
final class Item extends RayaObject {}
