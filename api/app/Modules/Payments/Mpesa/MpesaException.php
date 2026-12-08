<?php

namespace App\Modules\Payments\Mpesa;

use RuntimeException;

/** Base class for M-Pesa client errors. */
abstract class MpesaException extends RuntimeException {}
