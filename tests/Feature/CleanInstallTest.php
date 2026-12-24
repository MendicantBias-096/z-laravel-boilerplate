<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Lo que ve alguien que clona el repositorio y corre `make setup`.
 *
 * Existe por una cicatriz concreta: al mover los seeders dentro de su módulo,
 * `DatabaseSeeder` siguió nombrándolos por namespace implícito y `db:seed`
 * quedó roto. Ningún test lo detectó porque `RefreshDatabase` llama a los
 * seeders directamente y nunca pasa por ese archivo — el camino que sí usa
 * una instalación real era justo el que no se probaba.
 */
class CleanInstallTest extends TestCase
{
    /**
     * Este test corre `migrate:fresh` a propósito, lo que deja la base fuera
     * del estado que `RefreshDatabase` da por hecho en los tests siguientes.
     * El trait la devuelve a su sitio al terminar: sin él, la suite pasa por
     * separado y falla junta, según el orden.
     */
    use RefreshDatabase;

    public function test_a_clean_install_seeds_roles_and_users(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->artisan('db:seed')->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'admin@example.com']);
        $this->assertTrue(User::role('admin')->exists(), 'El admin sembrado debe tener su rol.');
    }

    /**
     * `setup.sh` deja `public/storage` enlazado.
     *
     * Se comprueba sobre el guion y no sobre el enlace porque lo que se rompe
     * es la instalación, no este entorno: sin esa línea la foto de perfil se
     * guarda bien y se sirve con 403, que es un fallo que nadie atribuye a la
     * instalación.
     */
    public function test_setup_links_public_storage(): void
    {
        $this->assertStringContainsString(
            'artisan storage:link',
            (string) file_get_contents(base_path('setup.sh')),
            'setup.sh debe enlazar public/storage o la primera foto subida dará 403.'
        );
    }

    /**
     * `setup.sh` sale de la plantilla `.env.example` y deja la app compilada.
     *
     * Corre el guion de verdad en una carpeta aparte, con un `ddev` que solo
     * apunta cómo lo llaman. Copiaba otra plantilla, sin las claves que piden las
     * vistas, y no compilaba los estilos: las dos dejan un error en la primera
     * pantalla de quien acaba de clonar.
     */
    public function test_setup_leaves_an_app_that_opens(): void
    {
        $dir = storage_path('framework/testing/setup');
        File::deleteDirectory($dir);
        File::makeDirectory($dir.'/bin', recursive: true);
        File::makeDirectory($dir.'/.ddev');
        File::makeDirectory($dir.'/scripts');

        foreach (['setup.sh', '.env.example', '.ddev/config.yaml', '.ddev/config.local.yaml.example', 'scripts/install-hooks.sh'] as $file) {
            File::copy(base_path($file), $dir.'/'.$file);
        }

        File::put($dir.'/bin/ddev', "#!/bin/sh\necho \"\$*\" >> ddev.log\n");
        File::chmod($dir.'/bin/ddev', 0755);

        $setup = Process::path($dir)
            ->env(['PATH' => $dir.'/bin:'.getenv('PATH')])
            ->input("tienda\nY\n")
            ->run('bash setup.sh');

        $this->assertTrue($setup->successful(), $setup->output().$setup->errorOutput());
        $this->assertStringContainsString("APP_URL=https://tienda.ddev.site\n", File::get($dir.'/.env'));

        // Las de `web_environment` ganan sobre el .env: una vieja estropea los enlaces.
        $this->assertStringContainsString('APP_URL=https://tienda.ddev.site', File::get($dir.'/.ddev/config.yaml'));
        $this->assertStringNotContainsString('laravel-boilerplate', File::get($dir.'/.ddev/config.yaml'));
        $this->assertStringContainsString('laravel_testing', File::get($dir.'/ddev.log'));

        $steps = [
            'composer install --no-interaction',
            'bun install',
            'artisan boost:update --no-discover --no-interaction',
            'bun run build',
        ];
        $this->assertSame(
            $steps,
            array_values(array_intersect(explode("\n", File::get($dir.'/ddev.log')), $steps)),
            'Los estilos importan hojas de vendor/zygma: se compila después de Composer.'
        );

        File::deleteDirectory($dir);
    }

    /**
     * AGENTS.md manda usar unas skills que no se versionan: las escribe Boost.
     *
     * Si además reescribiera las instrucciones, un clon recién hecho nacería con
     * cambios sin commit.
     */
    public function test_boost_writes_the_skills_and_leaves_agents_md_alone(): void
    {
        $boost = File::json(base_path('boost.json'));

        $this->assertNotEmpty($boost['skills']);
        $this->assertFalse($boost['guidelines']);
    }

    /**
     * El morph map guarda un alias, no el nombre de la clase.
     *
     * Sin él, mover un modelo de namespace deja las filas polimórficas
     * apuntando a una clase que ya no existe y el usuario pierde sus roles en
     * silencio: es lo que convirtió `/users` en un 403 sin explicación.
     */
    public function test_polymorphic_rows_store_an_alias_not_a_class_name(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->artisan('db:seed')->assertSuccessful();

        $types = DB::table('model_has_roles')->distinct()->pluck('model_type');

        $this->assertNotEmpty($types, 'Los seeders deben asignar algún rol.');

        foreach ($types as $type) {
            $this->assertStringNotContainsString('\\', (string) $type,
                "model_has_roles.model_type guarda «{$type}»: un namespace, no un alias del morph map.");
        }
    }
}
