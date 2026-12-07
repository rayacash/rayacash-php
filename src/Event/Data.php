<?php

declare(strict_types=1);

namespace RayaCash\Event;

use RayaCash\ConnectOrder;
use RayaCash\DedicatedAccount;
use RayaCash\DedicatedAccountTransfer;
use RayaCash\IdentityVerification;
use RayaCash\Invoice;
use RayaCash\Payment;
use RayaCash\PspCustomer;
use RayaCash\PspDocumentRequest;
use RayaCash\PspTransfer;
use RayaCash\RayaObject;
use RayaCash\Transfer;

/**
 * Lo que trae un evento: el Transfer, el Payment, el ConnectOrder, la IdentityVerification
 * (siempre con person en null), la Invoice, el PspCustomer, la PspTransfer, el
 * PspDocumentRequest, la DedicatedAccount o la DedicatedAccountTransfer tal como estaba cuando
 * ocurrió.
 *
 * @property-read (
 *     Transfer|Payment|ConnectOrder|IdentityVerification|Invoice|PspCustomer|PspTransfer
 *     |PspDocumentRequest|DedicatedAccount|DedicatedAccountTransfer|RayaObject
 * ) $object
 */
final class Data extends RayaObject {}
