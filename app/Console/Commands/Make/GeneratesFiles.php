<?php

declare(strict_types=1);

namespace App\Console\Commands\Make;

use App\Console\Commands\Arch\ModuleReadme;
use Closure;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;

use function Laravel\Prompts\text;

/** Lo que comparten `make:module` y `make:crud`: escribir, avisar y preguntar. */
trait GeneratesFiles
{
    /** @param  callable(Draft): void  $write */
    private function generate(callable $write): bool
    {
        // Del contenedor: la prueba lo cambia por uno que escribe en otra carpeta.
        $draft = resolve(Draft::class);

        try {
            $write($draft);
        } catch (InvalidArgumentException $refused) {
            $this->components->error($refused->getMessage());

            return false;
        }

        $files = $draft->save();
        $this->format(array_map($draft->path(...), $files));

        foreach (array_unique(preg_filter('~^(app/Modules/\w+)/.*~s', '$1', $files)) as $module) {
            new ModuleReadme($draft->path($module))->write();
        }

        foreach ($files as $file) {
            $this->components->twoColumnDetail($file, '<fg=green>listo</>');
        }

        return true;
    }

    /**
     * Orden de los `use`, sangrías y listas vacías: lo que pide el CI.
     *
     * @param  list<string>  $files
     */
    private function format(array $files): void
    {
        $php = array_filter($files, fn (string $file): bool => str_ends_with($file, '.php') && ! str_ends_with($file, '.blade.php'));
        $pint = Process::path(base_path())->run([PHP_BINARY, 'vendor/bin/pint', '--quiet', ...$php]);

        if ($pint->failed()) {
            $this->components->warn('Pint no pudo dar formato: corre vendor/bin/pint antes de subirlo.');
        }
    }

    /**
     * El valor de la opción o, en una terminal, lo que se conteste.
     *
     * @param  (Closure(string): mixed)|null  $check  Lanza si no sirve: ahí mismo se vuelve a preguntar.
     */
    private function askFor(string $option, string $question, string $example = '', string $default = '', ?Closure $check = null): string
    {
        $given = $this->option($option);
        $given = is_string($given) ? trim($given) : '';

        if ($given !== '' || ! $this->input->isInteractive()) {
            return $given ?: $default;
        }

        return trim(text(
            label: $question,
            placeholder: $example,
            default: $default,
            required: true,
            validate: function (string $answer) use ($check): ?string {
                try {
                    $check === null ?: $check(trim($answer));
                } catch (InvalidArgumentException $refused) {
                    return $refused->getMessage();
                }

                return null;
            },
        ));
    }
}
