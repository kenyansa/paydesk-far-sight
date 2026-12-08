<?php

namespace App\Modules\Payments\Mpesa;

/** Safaricom refused the request (bad phone, bad amount, config error). Retrying won't help. */
class MpesaRejectedException extends MpesaException {}
