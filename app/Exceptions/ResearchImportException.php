<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The research import could not be applied; the message is shown to the editor and nothing was saved.
 */
class ResearchImportException extends RuntimeException {}
