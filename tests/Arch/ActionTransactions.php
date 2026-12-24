<?php

declare(strict_types=1);

namespace Tests\Arch;

use Illuminate\Database\DatabaseTransactionRecord;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use WeakMap;

/**
 * R22 · Un Action que escribe dos o más veces lo hace dentro de una transacción.
 *
 * Mira lo que se ejecuta y no lo que está escrito: `syncRoles()` o `addMedia()`
 * esconden sus escrituras detrás de una llamada. `Tests\TestCase` lo enciende en
 * cada prueba, así que un Action nuevo queda vigilado por la suya (R45).
 */
final class ActionTransactions
{
    /** @var WeakMap<object, array<string, array{writes: int, loose: list<string>}>> */
    private WeakMap $calls;

    /** @var array<string, true> */
    private array $violations = [];

    /** @param  string  $actions  Qué clases son un caso de uso, como expresión regular. */
    public function __construct(private readonly string $actions = '/^App\\\\Modules\\\\\w+\\\\Actions\\\\/')
    {
        $this->calls = new WeakMap;

        // La prueba ya puede ir dentro de la transacción de `RefreshDatabase`.
        $outside = DB::transactionLevel();

        DB::listen(function (QueryExecuted $query) use ($outside): void {
            if (preg_match('/^\s*(insert|update|delete)\b/i', $query->sql) === 1) {
                $this->record($query->sql, DB::transactionLevel() > $outside);
            }
        });
    }

    /** @return list<string> */
    public function violations(): array
    {
        return array_keys($this->violations);
    }

    private function record(string $sql, bool $protected): void
    {
        $action = null;
        $caller = '';
        $trace = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT | DEBUG_BACKTRACE_IGNORE_ARGS);

        // Un aviso o una miniatura en `afterCommit` van fuera a propósito.
        if (in_array(DatabaseTransactionRecord::class, array_column($trace, 'class'), true)) {
            return;
        }

        // De fuera hacia dentro: si un Action llama a otro, responde el primero.
        // ponytail: el mismo objeto llamado en un bucle, desde la misma línea, cuenta
        // como una sola llamada. Si estorba, un objeto por vuelta.
        foreach (array_reverse($trace) as $frame) {
            $caller .= ($frame['file'] ?? '').':'.($frame['line'] ?? '').';';

            if (isset($frame['object']) && preg_match($this->actions, $frame['class'] ?? '') === 1) {
                $action = $frame['object'];
                break;
            }
        }

        if ($action === null) {
            return;
        }

        $calls = $this->calls[$action] ?? [];
        $call = $calls[$caller] ?? ['writes' => 0, 'loose' => []];
        $call['writes']++;
        $call['loose'] = $protected ? $call['loose'] : [...$call['loose'], $sql];
        $calls[$caller] = $call;
        $this->calls[$action] = $calls;

        if ($call['writes'] > 1) {
            foreach ($call['loose'] as $loose) {
                $this->violations[$action::class.': '.$loose] = true;
            }
        }
    }
}
