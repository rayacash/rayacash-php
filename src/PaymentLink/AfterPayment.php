<?php

declare(strict_types=1);

namespace RayaCash\PaymentLink;

use RayaCash\RayaObject;

/**
 * Qué ve quien paga cuando se acredita su pago: un mensaje o un botón a tu sitio.
 *
 * @property-read 'message'|'redirect' $type message: ve message. redirect: ve un botón que lo
 *     lleva a url. Pueden sumarse valores.
 * @property-read string|null $message Tu mensaje. null si no mandaste uno: ve «¡Gracias por tu
 *     pago!».
 * @property-read string|null $url A dónde lo lleva el botón, con type redirect; si no, null.
 */
final class AfterPayment extends RayaObject {}
