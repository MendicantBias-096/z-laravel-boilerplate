<?php

declare(strict_types=1);

namespace App\Modules\Access\Exceptions;

use RuntimeException;

/** Alguien guardó el mismo registro después de que se leyó para comparar. */
final class RecordChangedException extends RuntimeException {}
