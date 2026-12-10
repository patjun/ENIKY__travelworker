<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Climate data could not be read or is outside physical limits.
 */
class ClimateDataException extends RuntimeException {}
