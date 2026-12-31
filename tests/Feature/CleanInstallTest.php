<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Access\Models\User;
use Illuminate\Contracts\Process\ProcessResult;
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
     * Copiaba otra plantilla, sin las claves que piden las vistas, y no compilaba
     * los estilos: las dos dejan un error en la primera pantalla de quien acaba de
     * clonar.
     */
    public function test_setup_leaves_an_app_that_opens(): void
    {
        // Nombre, motor, complemento y confirmar.
        $this->assertSetupSucceeds($this->runSetup(input: "tienda-uno\n\n\n\n"));

        $this->assertStringContainsString("APP_URL=https://tienda-uno.ddev.site\n", $this->setupFile('.env'));

        // Las de `web_environment` ganan sobre el .env: una vieja estropea los enlaces.
        $config = $this->setupFile('.ddev/config.yaml');
        $this->assertStringContainsString('APP_URL=https://tienda-uno.ddev.site', $config);
        $this->assertStringContainsString('DB_DATABASE=tienda_uno_db', $config);
        $this->assertDoesNotMatchRegularExpression('/laravel[-_]boilerplate/', $config);
        $this->assertStringContainsString('POSTGRES_DB=tienda_uno_db', $this->setupFile('.ddev/docker-compose.db.yaml'));

        $log = $this->setupFile('ddev.log');
        $this->assertStringContainsString('createdb', $log);
        $this->assertStringNotContainsString('composer require', $log);

        $steps = [
            'composer install --no-interaction',
            'bun install',
            'artisan boost:update --no-discover --no-interaction',
            'bun run build',
        ];
        $this->assertSame(
            $steps,
            array_values(array_intersect(explode("\n", $log), $steps)),
            'Los estilos importan hojas de vendor/zygma: se compila después de Composer.'
        );
    }

    public function test_setup_takes_every_answer_as_an_option(): void
    {
        $this->assertSetupSucceeds($this->runSetup('--nombre=tienda --motor=mysql --con=trace --no-interaction'));

        $this->assertStringContainsString('type: mysql', $this->setupFile('.ddev/config.mysql.yaml'));
        $this->assertFileDoesNotExist($this->setupPath('.ddev/docker-compose.db.yaml'));

        $log = $this->setupFile('ddev.log');
        $this->assertStringContainsString('CREATE DATABASE IF NOT EXISTS laravel_testing', $log);
        $this->assertStringContainsString('composer require zygma/trace', $log);
    }

    /** Termina diciendo qué historial hay y qué modelos se registran. */
    public function test_setup_surveys_the_system_after_adding_trace(): void
    {
        $setup = $this->runSetup('--nombre=tienda --con=trace --no-interaction');

        $this->assertSetupSucceeds($setup);
        $this->assertMatchesRegularExpression('/composer require zygma\/trace.*artisan activity:survey/s', $setup->output());

        // Un bloqueo se resuelve siguiendo la guía: la aplicación ya quedó instalada.
        $blocked = $this->runSetup('--nombre=tienda --con=trace --no-interaction', failing: 'artisan activity:survey');

        $this->assertSetupSucceeds($blocked);
        $this->assertStringContainsString('antes del paso 2', $blocked->output());
        $this->assertStringContainsString('vendor/zygma/trace/INSTALL.md', $blocked->output());
    }

    public function test_setup_installs_mariadb(): void
    {
        $this->assertSetupSucceeds($this->runSetup(input: "tienda\n3\ns\ns\n"));

        $this->assertStringContainsString('DB_CONNECTION=mariadb', $this->setupFile('.ddev/config.mariadb.yaml'));
        $this->assertFileDoesNotExist($this->setupPath('.ddev/config.mysql.yaml'));
        $this->assertFileDoesNotExist($this->setupPath('.ddev/docker-compose.db.yaml'));
        $log = $this->setupFile('ddev.log');
        $this->assertStringContainsString('CREATE DATABASE IF NOT EXISTS laravel_testing', $log);
        $this->assertStringContainsString('composer require zygma/trace', $log);

        $this->editSetupFile('.env', 'APP_KEY=', 'APP_KEY=base64:mia');
        $this->assertRepeatingChangesNothing(['.env', '.ddev/config.yaml', '.ddev/config.mariadb.yaml', '.ddev/config.local.yaml']);
        $this->assertFalse($this->runSetup('--motor=mysql --no-interaction', fresh: false)->successful());

        // Con los dos archivos, DDEV arrancaría uno y el resumen diría el otro.
        File::copy($this->setupPath('.ddev/config.mysql.yaml.example'), $this->setupPath('.ddev/config.mysql.yaml'));
        $this->assertStringContainsString('dos motores', $this->runSetup('--no-interaction', fresh: false)->errorOutput());
    }

    public function test_setup_changes_nothing_when_an_answer_is_wrong_or_not_confirmed(): void
    {
        $wrong = ['--nombre=Mi_Tienda', '--motor=oracle', '--con=facturas', '--motro=mysql'];

        foreach ($wrong as $option) {
            $this->assertFalse($this->runSetup("{$option} --no-interaction")->successful(), $option);
        }

        $this->runSetup(input: "tienda\n2\nn\nn\n");

        $this->assertStringContainsString('name: laravel-boilerplate', $this->setupFile('.ddev/config.yaml'));
        $this->assertFileDoesNotExist($this->setupPath('.ddev/config.mysql.yaml'));
        $this->assertFileDoesNotExist($this->setupPath('.env'));
        $this->assertStringNotContainsString('start', File::exists($this->setupPath('ddev.log')) ? $this->setupFile('ddev.log') : '');
    }

    /**
     * Quien clona un producto ya nombrado no elige otra vez, y repetir la
     * instalación no pisa su `.env`: ahí están sus claves.
     */
    public function test_setup_keeps_what_the_product_already_chose(): void
    {
        $this->assertSetupSucceeds($this->runSetup('--nombre=tienda --motor=mysql --no-interaction'));

        // La clave ya generada y otro proyecto de la misma máquina.
        $this->editSetupFile('.env', 'APP_KEY=', "INVENTORY_API=https://inventario.ddev.site\nAPP_KEY=base64:mia");
        // Un producto anterior, con datos en una base que no lleva su nombre.
        $this->editSetupFile('.ddev/config.yaml', 'tienda_db', 'laravel_boilerplate_db');
        $this->editSetupFile('.ddev/config.mysql.yaml', '"8.4"', '"8.0"');
        File::delete($this->setupPath('.ddev/config.mysql.yaml.example'));

        $this->assertRepeatingChangesNothing(['.env', '.ddev/config.yaml', '.ddev/config.mysql.yaml', '.ddev/config.local.yaml']);
        $this->assertFalse($this->runSetup('--motor=postgres --no-interaction', fresh: false)->successful());
        $this->assertFalse($this->runSetup('--nombre=otra --no-interaction', fresh: false)->successful());
    }

    /** Quien trabaja en el propio boilerplate no le cambia el nombre, y tiene datos. */
    public function test_setup_keeps_an_installed_checkout_of_the_boilerplate(): void
    {
        $this->assertSetupSucceeds($this->runSetup('--nombre=laravel-boilerplate --no-interaction'));
        $this->editSetupFile('.env', 'APP_KEY=', 'APP_KEY=base64:mia');

        $this->assertRepeatingChangesNothing(['.env', '.ddev/config.yaml', '.ddev/docker-compose.db.yaml', '.ddev/config.local.yaml']);
        $this->assertFalse($this->runSetup('--motor=mysql --no-interaction', fresh: false)->successful());
        $this->assertFileExists($this->setupPath('.ddev/docker-compose.db.yaml'));
    }

    public function test_setup_says_how_to_resume_when_a_step_fails(): void
    {
        $setup = $this->runSetup('--nombre=tienda --con=trace --no-interaction', failing: 'composer install');

        $this->assertFalse($setup->successful());
        $this->assertStringContainsString('bash setup.sh --con=trace', $setup->output().$setup->errorOutput());
    }

    /**
     * El router de DDEV es uno para todos los proyectos: si otro programa tiene
     * uno de sus puertos no arranca ninguno. Los que ya ocupa él sí se comparten.
     */
    public function test_setup_picks_other_ports_when_a_program_uses_them(): void
    {
        // Si ya está ocupado en esta máquina, la prueba vale igual.
        $busy = @stream_socket_server('tcp://127.0.0.1:8085');

        $this->assertSetupSucceeds($this->runSetup('--no-interaction --nombre=tienda'));
        $ports = $this->setupFile('.ddev/config.local.yaml');
        $this->assertStringNotContainsString('8085', $ports);
        $this->assertSame(1, preg_match('/ REVERB_PORT=(\d+)/', $ports, $reverb));
        $this->assertStringContainsString("https_port: {$reverb[1]}", $ports);

        $this->assertSetupSucceeds($this->runSetup('--no-interaction --nombre=tienda', router: '8085'));
        $this->assertStringContainsString('https_port: 8085', $this->setupFile('.ddev/config.local.yaml'));

        if ($busy !== false) {
            fclose($busy);
        }
    }

    /**
     * Corre `setup.sh` de verdad en una carpeta aparte, como recién clonada.
     *
     * `ddev` solo apunta cómo lo llaman, y `docker` responde los puertos que
     * tendría su router. La configuración sale de la del proyecto con el nombre
     * del boilerplate: en un producto ya instalado, la suya trae otro.
     */
    private function runSetup(string $options = '', string $input = '', string $router = '', string $failing = '', bool $fresh = true): ProcessResult
    {
        if ($fresh) {
            File::deleteDirectory($this->setupPath());
            File::makeDirectory($this->setupPath('bin'), recursive: true);
            File::makeDirectory($this->setupPath('.ddev'));
            File::makeDirectory($this->setupPath('scripts'));

            foreach (['setup.sh', '.env.example', '.ddev/config.local.yaml.example', '.ddev/config.mysql.yaml.example', '.ddev/config.mariadb.yaml.example', 'scripts/install-hooks.sh'] as $file) {
                File::copy(base_path($file), $this->setupPath($file));
            }

            File::put($this->setupPath('.ddev/config.yaml'), (string) preg_replace(
                ['/^name: .*$/m', '/[a-z0-9-]+\.ddev\.site/', '/(DB_DATABASE|POSTGRES_DB)=\w+/'],
                ['name: laravel-boilerplate', 'laravel-boilerplate.ddev.site', '$1=laravel_boilerplate_db'],
                File::get(base_path('.ddev/config.yaml')),
            ));
            File::put($this->setupPath('.ddev/docker-compose.db.yaml'), "      - POSTGRES_DB=laravel_boilerplate_db\n");
        }

        File::put($this->setupPath('bin/ddev'), "#!/bin/sh\necho \"\$*\" | tee -a ddev.log\ncase \"\$*\" in \"{$failing} \"*) exit 1 ;; esac\n");
        File::put($this->setupPath('bin/docker'), "#!/bin/sh\necho \"{$router}/tcp -> 127.0.0.1:{$router}\"\n");
        File::chmod($this->setupPath('bin/ddev'), 0755);
        File::chmod($this->setupPath('bin/docker'), 0755);

        return Process::path($this->setupPath())
            ->env(['PATH' => $this->setupPath('bin').':'.getenv('PATH')])
            ->input($input)
            ->run("bash setup.sh {$options}");
    }

    /** @param  list<string>  $files */
    private function assertRepeatingChangesNothing(array $files): void
    {
        $before = array_map($this->setupFile(...), $files);
        File::delete($this->setupPath('ddev.log'));

        $this->assertSetupSucceeds($this->runSetup('--no-interaction', fresh: false));

        $this->assertSame(array_combine($files, $before), array_combine($files, array_map($this->setupFile(...), $files)));
        $this->assertStringNotContainsString('key:generate', $this->setupFile('ddev.log'));
    }

    private function editSetupFile(string $file, string $search, string $replace): void
    {
        $this->assertStringContainsString($search, $this->setupFile($file));

        File::replaceInFile($search, $replace, $this->setupPath($file));
    }

    private function assertSetupSucceeds(ProcessResult $setup): void
    {
        $this->assertTrue($setup->successful(), $setup->output().$setup->errorOutput());
    }

    private function setupPath(string $file = ''): string
    {
        return rtrim(storage_path("framework/testing/setup/{$file}"), '/');
    }

    private function setupFile(string $file): string
    {
        return File::get($this->setupPath($file));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->setupPath());

        parent::tearDown();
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
