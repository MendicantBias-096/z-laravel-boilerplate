<?php

declare(strict_types=1);

namespace App\Modules\Platform\Traits\Livewire;

/**
 * Para las tablas que se bajan como CSV con texto que alguien escribió.
 *
 * ponytail: se quita cuando lo haga `zygma/tables` para todas (LDT-153).
 */
trait ExportsPlainText
{
    /** Excel ejecuta como fórmula lo que empieza así. */
    protected function plainText(string $value): string
    {
        return preg_match('/^\s*[=+\-@]/', $value) === 1 ? "'{$value}" : $value;
    }
}
