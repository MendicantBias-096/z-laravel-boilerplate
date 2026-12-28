<?php

declare(strict_types=1);

namespace App\Modules\Platform\Exceptions;

use RuntimeException;

/** Se quiso eliminar o archivar algo que otro registro usa (R59). */
final class RecordInUseException extends RuntimeException {}
