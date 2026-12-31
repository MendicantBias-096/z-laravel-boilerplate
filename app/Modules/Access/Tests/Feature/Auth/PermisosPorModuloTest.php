<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Auth;

use App\Mcp\Servers\BoilerplateServer;
use App\Mcp\Tools\ListPermissionsTool;
use App\Modules\Access\Enums\Roles;
use App\Modules\Access\Livewire\Roles\Form;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Services\PermissionCatalog;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Un módulo o un paquete trae sus permisos en su carpeta: nadie edita Access.
 *
 * El de mentira se registra antes del arranque, como lo haría uno de verdad
 * desde `bootstrap/providers.php` o desde su `composer.json`.
 */
class PermisosPorModuloTest extends TestCase
{
    use RefreshDatabase;

    private const INVOICES = [
        'billing.invoices.view',
        'billing.invoices.create',
        'billing.invoices.update',
        'billing.invoices.archive',
        'billing.invoices.delete',
    ];

    public function createApplication(): Application
    {
        $app = require Application::inferBasePath().'/bootstrap/app.php';

        $app->beforeBootstrapping(
            BootProviders::class,
            fn (Application $app): ServiceProvider => $app->register(BillingDePrueba::class),
        );
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    /** Un recurso sin lista recibe los básicos; con lista, solo los suyos. */
    public function test_the_seeder_creates_them_and_the_admin_gets_them(): void
    {
        $this->seedRoles();

        $expected = [...self::INVOICES, 'billing.credit-notes.view'];
        $created = Permission::query()->where('name', 'like', 'billing.%')->pluck('name')->all();
        $admin = Role::findByName(Roles::ADMIN->value)->permissions->pluck('name')->all();

        $this->assertEqualsCanonicalizing($expected, $created);
        $this->assertSame([], array_diff($expected, $admin));
        $this->assertSame([], Role::findByName(Roles::USER->value)->permissions->pluck('name')->all());
    }

    public function test_the_sync_command_creates_them_too(): void
    {
        $this->artisan('roles:sync')->assertSuccessful();

        $this->assertDatabaseHas('permissions', ['name' => 'billing.invoices.archive']);
    }

    /**
     * Un producto que ya tenía usuarios: quien mandaba a la papelera sigue archivando, y
     * a nadie le cae el eliminar para siempre. Da igual si el seeder corrió antes.
     */
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_who_could_send_to_the_trash_can_archive_and_nothing_else(bool $seededBefore): void
    {
        foreach (['delete', 'restore'] as $verb) {
            Permission::create(['name' => "access.users.{$verb}"]);
        }
        $remover = User::factory()->create()->givePermissionTo('access.users.delete');
        $restorer = User::factory()->create()->givePermissionTo('access.users.restore');

        if ($seededBefore) {
            $this->seedRoles();
        }

        $this->artisan('roles:sync')->assertSuccessful();
        $this->artisan('roles:sync')->assertSuccessful();

        $this->assertSame(['access.users.archive'], $remover->fresh()?->getAllPermissions()->pluck('name')->all());
        $this->assertSame([], $restorer->fresh()?->getAllPermissions()->pluck('name')->all());
        $this->assertTrue($this->createAdmin()->can('access.users.delete'));
    }

    /** Los permisos en español son de antes: su «eliminar» también era la papelera. */
    public function test_renaming_the_old_ones_does_not_hand_out_the_final_delete(): void
    {
        foreach (['eliminar usuarios', 'restaurar usuarios'] as $old) {
            Permission::create(['name' => $old]);
        }
        $remover = User::factory()->create()->givePermissionTo('eliminar usuarios');

        $this->artisan('access:rename-permissions')->assertSuccessful();

        $this->assertSame(['access.users.archive'], $remover->fresh()?->getAllPermissions()->pluck('name')->all());
    }

    /** Por el rol, sin copiárselo a cada uno. */
    public function test_a_new_permission_reaches_who_has_the_role(): void
    {
        $users = [$this->createAdmin(), $this->createAdmin()];
        Permission::findByName('billing.invoices.archive')->delete();

        $this->artisan('roles:sync')->assertSuccessful();

        foreach ($users as $user) {
            $this->assertTrue($user->fresh()?->can('billing.invoices.archive'));
        }
    }

    public function test_the_matrix_shows_them_with_the_names_the_module_gives(): void
    {
        $form = Livewire::actingAs($this->createAdmin())->test(Form::class);
        $table = $form->instance()->permissionMatrix()['tables']['billing'];

        $this->assertSame(['view', 'create', 'update', 'archive', 'delete'], $table['columns']);
        $this->assertContains('Facturación › Facturas', array_column($form->instance()->moduleOptions(), 'label'));

        $form->assertSee('Facturación')
            ->assertSee('Facturas')
            // «Archivar» es de los básicos: el módulo no lo tiene que nombrar.
            ->assertSeeHtml(__('access::roles.matrix.cell', ['permission' => 'Archivar', 'module' => 'Facturas']))
            // Sin nombre se lee igual, en vez de enseñar una clave.
            ->assertSee('Credit Notes')
            ->assertSee('Permite cambiar el nombre, logo y favicon de la aplicación.')
            ->assertDontSee(['billing::', 'platform::', 'access::roles.groups', 'access::roles.modules', 'access::roles.verbs']);
    }

    public function test_the_settings_screen_lists_them_among_mine(): void
    {
        $this->actingAs($this->createAdmin())
            ->get(route('settings'))
            ->assertSee('Facturación')
            ->assertSee('Facturas')
            ->assertDontSee('billing::')
            ->assertDontSee('access::roles');
    }

    public function test_the_mcp_tool_reports_them(): void
    {
        BoilerplateServer::tool(ListPermissionsTool::class)
            ->assertOk()
            ->assertSee(self::INVOICES);
    }

    /** Con la configuración en caché ya vienen sumados, y no se pueden repetir. */
    public function test_adding_them_twice_changes_nothing(): void
    {
        $this->assertSame(config('roles'), PermissionCatalog::merge(config('roles'), config('permissions')));
    }

    /** Sin permisos nadie entra, ni el admin, y no hay un error que lo diga. */
    public function test_the_architecture_check_names_a_module_with_screens_and_no_permissions(): void
    {
        $this->artisan('arch:check --rule=R41')->assertSuccessful();

        config(['roles.permissions' => array_diff_key(config('roles.permissions'), ['platform_settings' => true])]);

        $this->artisan('arch:check --rule=R41')
            ->expectsOutputToContain('platform: decláralos')
            ->assertFailed();
    }

    public function test_every_module_of_the_project_names_what_it_declares(): void
    {
        $missing = [];
        $modules = array_diff_key(config('permissions'), ['billing' => true]);

        $this->assertArrayHasKey('platform', $modules);

        foreach ($modules as $module => $declared) {
            foreach (['es', 'en'] as $locale) {
                $keys = ['group', ...array_map(
                    fn (int|string $key): string => 'resources.'.(is_int($key) ? $declared['resources'][$key] : $key),
                    array_keys($declared['resources']),
                )];

                foreach ($keys as $key) {
                    if (! Lang::hasForLocale("{$module}::permissions.{$key}", $locale)) {
                        $missing[] = "{$locale}: {$module}::permissions.{$key}";
                    }
                }
            }
        }

        $this->assertSame([], $missing);
    }
}

class BillingDePrueba extends ServiceProvider
{
    public function register(): void
    {
        config(['permissions.billing' => [
            'icon' => 'lucide-receipt',
            'resources' => ['invoices', 'credit-notes' => ['view']],
        ]]);
    }

    public function boot(): void
    {
        // En los dos: un producto con su módulo Billing ya trae los suyos en inglés.
        foreach (['es', 'en'] as $locale) {
            Lang::addLines([
                'permissions.group' => 'Facturación',
                'permissions.resources.invoices' => 'Facturas',
            ], $locale, 'billing');
        }
    }
}
