<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * `zygma/ui` y `zygma/tables` no traen paleta: pintan con los tokens `--ui-*`
 * de esta aplicación. Uno que falte no da error, la pieza sale sin color
 * (ZBLP-21).
 */
class TemaDePaquetesTest extends TestCase
{
    public function test_the_theme_defines_every_token_the_packages_use_without_a_fallback(): void
    {
        $this->assertSame([], $this->undefinedTokens('/var\((--ui-[a-z0-9-]+)\)/', $this->theme()));
    }

    /**
     * Un respaldo que es un color fijo es el color del tema claro: sin el token
     * en `.dark`, un diálogo sale blanco con el texto casi blanco.
     */
    public function test_the_dark_theme_defines_every_token_whose_fallback_is_a_fixed_color(): void
    {
        $this->assertSame([], $this->undefinedTokens(
            '/var\(\s*(--ui-[a-z0-9-]+)\s*,\s*(?:#|rgb|hsl|oklch)/',
            Str::between($this->theme(), "\n.dark {", "\n}"),
        ));
    }

    public function test_the_ui_components_resolve(): void
    {
        $this->assertStringContainsString('Vigente', Blade::render('<x-zygma-badge>Vigente</x-zygma-badge>'));
    }

    private function theme(): string
    {
        return File::get(resource_path('css/theme/_tokens.css'));
    }

    /** @return list<string> */
    private function undefinedTokens(string $usage, string $theme): array
    {
        preg_match_all('/(--ui-[a-z0-9-]+)\s*:/', $theme, $defined);

        $missing = [];

        foreach (['zygma/ui', 'zygma/tables'] as $package) {
            foreach (File::allFiles(base_path("vendor/{$package}/resources")) as $file) {
                if (! in_array($file->getExtension(), ['php', 'css', 'js'], true)) {
                    continue;
                }

                preg_match_all($usage, $file->getContents(), $used);

                foreach (array_diff($used[1], $defined[1]) as $token) {
                    $missing[$token] = "{$token} ({$package}/{$file->getRelativePathname()})";
                }
            }
        }

        return array_values($missing);
    }
}
