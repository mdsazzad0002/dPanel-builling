<?php

namespace App\Services\Payments;

use RuntimeException;

/** The gateway did not answer, or refused. For the log, not for customers. */
class GatewayException extends RuntimeException {}
