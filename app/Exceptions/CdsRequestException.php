<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A request to the Copernicus Climate Data Store failed or returned unusable data.
 */
class CdsRequestException extends RuntimeException {}
