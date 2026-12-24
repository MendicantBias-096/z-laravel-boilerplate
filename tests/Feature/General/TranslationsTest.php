<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use Illuminate\Support\Facades\Lang;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Lo que se lee en pantalla sale de los archivos de idioma, y está en los dos.
 *
 * Una clave que no existe no da error: se pinta tal cual.
 */
class TranslationsTest extends TestCase
{
    public function test_every_key_written_in_the_code_exists_in_both_languages(): void
    {
        $missing = [];

        foreach ($this->sources() as $file => $source) {
            // Solo las escritas enteras: `"…verbs.{$verb}"` depende de un dato.
            preg_match_all('/(?:__|trans|trans_choice|@lang)\(\s*[\'"](\w+::[\w.-]+[\w-])[\'"]\s*[,)]|\'label\' => \'(\w+::[\w.-]+)\'/', $source, $keys, PREG_SET_ORDER);

            foreach ($keys as $key) {
                $key = $key[1] !== '' ? $key[1] : $key[2];

                foreach (['es', 'en'] as $locale) {
                    if (! Lang::hasForLocale($key, $locale)) {
                        $missing[] = "{$locale}  {$key}  ({$file})";
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)));
    }

    public function test_messages_titles_and_labels_are_not_written_in_the_code(): void
    {
        $fixed = [];

        foreach ($this->sources() as $file => $source) {
            preg_match_all('/->(?:success|error|warning|info|question)\(\s*[\'"][^\'"]+[\'"]\s*[,)]|\s(?:title|label|placeholder|hint|aria-label|alt)="(?!Logo"|Favicon")[A-ZÁÉÍÓÚ¿¡][^"{]*"/u', $source, $found);

            foreach ([...$found[0], ...$this->textIn($file, $source)] as $text) {
                $fixed[] = "{$file}: {$text}";
            }
        }

        $this->assertSame([], $fixed);
    }

    /**
     * El renglón de una vista que es solo texto, y el correo de ejemplo de un campo.
     *
     * @return list<string>
     */
    private function textIn(string $file, string $source): array
    {
        // Sin etiquetas no es una pantalla: `llms.blade.php` es un documento de texto.
        if (! str_ends_with($file, '.blade.php') || ! str_contains($source, '</')) {
            return [];
        }

        $view = (string) preg_replace('/\{\{--.*?--\}\}|\/\*.*?\*\//s', '', $source);
        preg_match_all('/^\s*[¿¡]?\p{Lu}\p{Ll}* \p{Ll}+[^={\n]*$|\splaceholder="[^"{]*@[^"]*"/mu', $view, $found);

        return array_map(trim(...), $found[0]);
    }

    /** @return iterable<string, string> */
    private function sources(): iterable
    {
        $files = Finder::create()->files()->name('*.php')
            ->in([app_path(), resource_path('views'), config_path()])
            // La consola le habla a quien programa.
            ->exclude(['Tests', 'Console', 'lang', 'vendor']);

        foreach ($files as $file) {
            yield str_replace(base_path().'/', '', $file->getPathname()) => $file->getContents();
        }
    }
}
