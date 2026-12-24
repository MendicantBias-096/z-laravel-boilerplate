<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use Illuminate\Support\Facades\File;
use Laravel\Boost\Rules\RuleFrontmatter;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Lo que leen los agentes en cada sesión: corto, y sin nada que ya no exista.
 *
 * AGENTS.md llegó a 783 líneas con una plantilla de componente de la estructura
 * anterior. Quien la copiaba creaba una vista que no abre.
 */
class AgentInstructionsTest extends TestCase
{
    /** La documentación de Claude Code recomienda menos de 200 por archivo. */
    private const int MAX_LINES = 200;

    /** Si falta una de estas, la cita está mal; de otra que falte no se sabe. */
    private const array FOLDERS = ['app', 'config', 'database', 'docs', 'resources', 'scripts', 'stubs', 'tests'];

    public function test_the_file_loaded_in_every_session_is_short(): void
    {
        $this->assertLessThan(self::MAX_LINES, count((array) file(base_path('AGENTS.md'))));
    }

    #[DataProvider('documents')]
    public function test_what_a_document_cites_exists(string $document): void
    {
        $content = File::get(base_path($document));
        $text = (string) preg_replace('/^```.*?^```/ms', '', $content);

        preg_match_all('/`([^`]+)`/', $text, $code);
        preg_match_all('/\]\((?!https?:|#)([^)#\s]+)/', $text, $links);
        preg_match_all('/^```.*?^```/ms', $content, $blocks);

        $cited = [
            ...(array) preg_split('/\s+/', implode(' ', $code[1])),
            ...$this->pathsIn(implode("\n", $blocks[0])),
        ];

        $missing = [
            ...array_filter($cited, fn (string $cited): bool => ! $this->exists($cited)),
            ...array_filter($links[1], fn (string $link): bool => ! file_exists(base_path(dirname($document).'/'.$link))),
        ];

        $this->assertSame([], array_values($missing), "{$document} cita algo que no existe.");
    }

    /** @return iterable<string, array{string}> */
    public static function documents(): iterable
    {
        yield 'AGENTS.md' => ['AGENTS.md'];
        yield 'README.md' => ['README.md'];
        yield 'docs/EMPEZAR_AQUI.md' => ['docs/EMPEZAR_AQUI.md'];
        yield 'docs/INSTALACION.md' => ['docs/INSTALACION.md'];

        yield 'docs/patterns/README.md' => ['docs/patterns/README.md'];

        foreach (glob(dirname(__DIR__, 3).'/.ai/rules/*.md') ?: [] as $rule) {
            yield basename($rule) => ['.ai/rules/'.basename($rule)];
        }
    }

    /** Una regla fuera del índice, o con un patrón que no casa, no la lee nadie. */
    public function test_the_index_leads_to_every_rule(): void
    {
        $index = File::get(base_path('.ai/rules/index.md'));

        foreach (File::glob(base_path('.ai/rules/*.md')) as $file) {
            if (basename($file) === 'index.md') {
                continue;
            }

            $paths = RuleFrontmatter::parse(File::get($file))['paths'];

            $this->assertStringContainsString('| '.implode(', ', $paths).' | .ai/rules/'.basename($file).' |', $index);

            foreach ($paths as $path) {
                $this->assertNotEmpty(File::glob(base_path(str_replace('/**', '', $path))), "{$path} no casa con nada.");
            }
        }
    }

    /**
     * Las rutas de un bloque de código, con las de un árbol dibujado completas.
     *
     * @return list<string>
     */
    private function pathsIn(string $block): array
    {
        $paths = [];
        $folder = '';

        foreach (explode("\n", $block) as $line) {
            if (preg_match('/^[├└]─. (\S+)/u', $line, $child) === 1) {
                $paths[] = $folder.$child[1];

                continue;
            }

            preg_match_all('~(?<![\w./:@{}$-])\.?[\w-][\w.-]*/[\w./{}*-]*~', $line, $found);
            $folder = $found[0][0] ?? $folder;
            $paths = [...$paths, ...$found[0]];
        }

        return $paths;
    }

    /** Solo se juzga lo que tiene forma de ruta, clase o prueba de este repo. */
    private function exists(string $cited): bool
    {
        $cited = rtrim($cited, '.,;:');

        // Un marcador, la carpeta local de Claude Code, que no se versiona, o la base
        // de Postgres, que un proyecto en MySQL borra.
        if (preg_match('/[{}<>*$…]|^\.claude\/|^\.ddev\/docker-compose\.db\.yaml$/u', $cited) === 1) {
            return true;
        }

        if (preg_match('/^App\\\\[\w\\\\]+$/', $cited) === 1) {
            return class_exists($cited) || interface_exists($cited) || trait_exists($cited)
                || File::isDirectory(base_path('app/'.str_replace('\\', '/', substr($cited, 4))));
        }

        if (preg_match('/^\w+Test$/', $cited) === 1) {
            return Finder::create()->in([base_path('tests'), base_path('app')])->name($cited.'.php')->hasResults();
        }

        if (preg_match('/^\.?[\w-][\w.-]*\/([\w.-]+\/?)*$/', $cited) !== 1) {
            return true;
        }

        $roots = [base_path(), ...File::directories(base_path('app/Modules'))];
        $first = explode('/', $cited)[0];
        $isOurs = in_array($first, self::FOLDERS, true)
            || array_filter($roots, fn (string $root): bool => file_exists("{$root}/{$first}")) !== [];

        return ! $isOurs || array_filter($roots, fn (string $root): bool => file_exists("{$root}/{$cited}") || file_exists("{$root}/{$cited}.example")) !== [];
    }
}
