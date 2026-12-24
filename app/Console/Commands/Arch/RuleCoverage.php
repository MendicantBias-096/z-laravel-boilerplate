<?php

declare(strict_types=1);

namespace App\Console\Commands\Arch;

/**
 * Que cada regla tenga el verificador que anuncia, o se declare pendiente.
 *
 * Doce anunciaban uno que nadie había escrito, y quien lee «todo se comprueba»
 * no revisa lo que nadie comprueba. Prueba que el verificador existe y que algo
 * lo llama, no que mire bien: eso es de su prueba.
 */
final class RuleCoverage
{
    private const RULE = '/^## (R\d+) — .+\n\n(?:> Enforcement: (.+?) · (.+) · Severidad: (\w+)\n)?/m';

    public function __construct(private readonly string $root) {}

    /**
     * @param  list<string>  $pending
     * @return array<string, string> Regla => qué le pasa.
     */
    public function problems(array $pending): array
    {
        preg_match_all(self::RULE, $this->read('docs/ARCHITECTURE_RULES.md'), $rules, PREG_SET_ORDER);

        if ($rules === []) {
            return ['—' => 'no encontré ninguna regla; ¿cambió el formato del documento?'];
        }

        $problems = [];

        foreach ($rules as $rule) {
            $problem = $this->problemOf($rule[1], $rule[2] ?? '', $rule[3] ?? '', $rule[4] ?? '', in_array($rule[1], $pending, true));
            $problems += $problem === null ? [] : [$rule[1] => $problem];
        }

        foreach (array_diff($pending, array_column($rules, 1)) as $unknown) {
            $problems[$unknown] = 'está pendiente y no existe en el documento';
        }

        return $problems;
    }

    private function problemOf(string $rule, string $tools, string $command, string $severity, bool $isPending): ?string
    {
        if ($tools === '') {
            return 'no tiene línea `Enforcement`';
        }

        if ($severity === 'guideline') {
            return $tools === '—' && ! $isPending ? null : 'es una guía: no lleva verificador ni está pendiente';
        }

        $missing = array_filter(explode(' + ', $tools), fn (string $tool): bool => ! $this->exists($rule, $tool, $command));

        return match (true) {
            $missing === [] && $isPending => 'está pendiente y ya tiene verificador',
            $missing !== [] && ! $isPending => 'anuncia un verificador que no existe: '.implode(', ', $missing),
            default => null,
        };
    }

    private function exists(string $rule, string $tool, string $command): bool
    {
        return match ($tool) {
            'PHPat' => stripos($this->read('tests/Arch/ArchitectureRules.php'), "function test_{$rule}_") !== false
                && preg_match('/^\s*class: Tests\\\\Arch\\\\ArchitectureRules\s+tags:\s+- phpat\.test$/m', $this->read('phpstan.neon')) === 1,
            'phpstan-disallowed-calls' => preg_match("/^\s*message: .*\b{$rule}\b/m", $this->read('phpstan-disallowed.neon')) === 1
                && preg_match('/^\s*- phpstan-disallowed\.neon$/m', $this->read('phpstan.neon')) === 1,
            // Sin filtro es la suite entera: lo que `Tests\TestCase` mira en cada prueba.
            'PHPUnit' => preg_match('/--filter=(\w+)/', $command, $filter) === 1
                ? glob("{$this->root}/tests/Feature/{$filter[1]}Test.php") !== []
                : str_contains($this->read('tests/TestCase.php'), "({$rule})"),
            'script propio' => $this->isInScript($rule, $command),
            default => false,
        };
    }

    private function isInScript(string $rule, string $command): bool
    {
        if (str_contains($command, 'arch-lint.sh')) {
            $script = $this->read('scripts/arch-lint.sh');

            // La función y la lista que la llama: sin la segunda no corre.
            return str_contains($script, "check_{$rule}()")
                && preg_match("/^\s*for rule in .*\b{$rule}\b/m", $script) === 1;
        }

        // Todo check de `arch:check` imprime su línea en verde.
        $sources = [$this->read('app/Console/Commands/ArchCheck.php')];

        foreach (glob("{$this->root}/app/Console/Commands/Arch/*.php") ?: [] as $file) {
            $sources[] = (string) file_get_contents($file);
        }

        return str_contains(implode($sources), "✓ {$rule}</>");
    }

    private function read(string $file): string
    {
        return is_file("{$this->root}/{$file}") ? (string) file_get_contents("{$this->root}/{$file}") : '';
    }
}
