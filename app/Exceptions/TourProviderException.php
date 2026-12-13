<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A tour provider search failed or timed out, so the result list is unknown (not empty).
 */
class TourProviderException extends RuntimeException {}
