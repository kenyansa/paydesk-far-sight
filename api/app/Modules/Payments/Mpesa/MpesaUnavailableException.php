<?php

namespace App\Modules\Payments\Mpesa;

/** Safaricom could not be reached or answered 5xx/401. Worth retrying. */
class MpesaUnavailableException extends MpesaException {}
