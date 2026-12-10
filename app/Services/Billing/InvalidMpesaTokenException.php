<?php

namespace App\Services\Billing;

use RuntimeException;

/** Safaricom refused the access token for this API (usually a product missing on the Daraja app). */
class InvalidMpesaTokenException extends RuntimeException {}
