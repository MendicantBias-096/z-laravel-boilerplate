<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Todo permiso que el código pregunta lo declara algún módulo.
 *
 * Uno que no existe no da error: contesta que no, y esconde la pantalla a todos,
 * también al admin.
 */
class PermissionsAreDeclaredTest extends TestCase
{
    public function test_every_permission_the_code_asks_for_is_declared(): void
    {
        $declared = array_merge([], ...array_values(config('roles.permissions')));
        $asked = [];

        foreach (Finder::create()->files()->in([app_path(), resource_path()])->name('*.php')->notPath('Tests') as $file) {
            // Con un segundo argumento es una pregunta a una Policy, no un permiso.
            preg_match_all(
                '/can(?:not)?\(\'([^\']+)\'\)|authorize\(\'([^\']+)\'\)|\'permission:([\w.|-]+)\'|\s(?:\w+-)*permission="([\w. -]+)"|\s:(?:\w+-)*permission="\'([^\']+)\'"/',
                $file->getContents(),
                $found,
                PREG_SET_ORDER,
            );

            foreach ($found as $match) {
                foreach (explode('|', (string) end($match)) as $permission) {
                    $asked[$permission][] = $file->getRelativePathname();
                }
            }
        }

        $this->assertArrayHasKey('access.users.view', $asked);
        $this->assertSame([], array_diff_key($asked, array_flip($declared)));
    }
}
