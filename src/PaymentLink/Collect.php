<?php

declare(strict_types=1);

namespace RayaCash\PaymentLink;

use RayaCash\RayaObject;

/**
 * Qué datos le pide un link de pago a quien paga. Lo que completa cada persona lo ves en
 * Negocios › Links de pago, en el dashboard: no llega por la API ni por los webhooks.
 *
 * @property-read bool $email
 * @property-read bool $dni
 * @property-read bool $dni_each El DNI de cada persona, si quien paga lleva varias unidades.
 * @property-read bool $phone
 * @property-read bool $address
 */
final class Collect extends RayaObject {}
