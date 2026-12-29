<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Roles\Table as RolesTable;
use App\Modules\Access\Livewire\Users\Table as UsersTable;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Usuarios y Roles sobre `zygma/tables` (ZBLP-21).
 *
 * No prueba el motor, que tiene su suite: prueba lo que estas dos pantallas le
 * declaran y lo que ganan con él. La búsqueda y el filtro están en
 * `BusquedaEnTablasTest`.
 */
class TablasDeZygmaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * `quantity` es pública: llega del navegador, no del selector. Sin techo,
     * un número grande trae la tabla entera en una petición.
     */
    public function test_the_page_size_has_a_ceiling_and_a_floor(): void
    {
        $this->actingAs($this->createAdmin());

        foreach ([UsersTable::class, RolesTable::class] as $table) {
            Livewire::test($table)
                ->set('quantity', 5000)
                ->assertSet('quantity', 100)
                ->set('quantity', 0)
                ->assertSet('quantity', 1);
        }
    }

    /** Solo se ordena por una columna que la tabla ofrece para ordenar. */
    public function test_sorting_by_a_column_the_table_does_not_offer_is_ignored(): void
    {
        $this->actingAs($this->createAdmin());
        User::factory()->create(['username' => 'zoe.primera']);
        User::factory()->create(['username' => 'ana.segunda']);

        Livewire::test(UsersTable::class)
            ->call('sortBy', 'id')
            ->assertSeeInOrder(['ana.segunda', 'zoe.primera']);
    }

    public function test_sorting_by_an_offered_column_works(): void
    {
        $this->actingAs($this->createAdmin());
        User::factory()->create(['username' => 'zoe', 'email' => 'a@example.com']);
        User::factory()->create(['username' => 'ana', 'email' => 'z@example.com']);

        Livewire::test(UsersTable::class)
            ->assertSeeInOrder(['z@example.com', 'a@example.com'])
            ->call('sortBy', 'email')
            ->assertSeeInOrder(['a@example.com', 'z@example.com']);
    }

    /**
     * Cada tabla pagina con su nombre en la URL. Las dos clases se llaman
     * `Table`, de donde el paquete saca el mismo nombre —vacío— para las dos.
     */
    public function test_each_table_paginates_under_its_own_name(): void
    {
        $this->actingAs($this->createAdmin());

        User::factory()->count(26)->sequence(
            fn ($sequence): array => ['username' => sprintf('persona.%02d', $sequence->index + 1)],
        )->create();

        Livewire::withQueryParams(['users-page' => 2])
            ->test(UsersTable::class)
            ->assertSee('persona.26')
            ->assertDontSee('persona.01');

        $this->assertSame('roles-page', Livewire::test(RolesTable::class)->instance()->pageName());
    }

    public function test_more_rows_do_not_mean_more_queries(): void
    {
        $this->actingAs($this->createAdmin());

        $this->assertQueriesDoNotGrowWithRows(UsersTable::class, fn (): User => $this->createUser());
        $this->assertQueriesDoNotGrowWithRows(RolesTable::class, fn (int $number): Role => Role::create(['name' => "rol-{$number}"]));
    }

    public function test_a_user_row_offers_the_actions_of_its_state(): void
    {
        $this->actingAs($this->createAdmin());
        $active = User::factory()->create(['username' => 'activa']);
        $archived = User::factory()->create(['username' => 'archivada']);
        $archived->archive();

        Livewire::test(UsersTable::class)
            ->set('status', 'todos')
            ->assertSeeHtml(route('access.users.edit', $active))
            ->assertSeeHtml("confirmArchive({$active->id})")
            ->assertDontSeeHtml("confirmDelete({$active->id})")
            ->assertSeeHtml("confirmRestore({$archived->id})")
            ->assertSeeHtml("confirmDelete({$archived->id})")
            ->assertDontSeeHtml("confirmArchive({$archived->id})")
            ->assertDontSeeHtml(route('access.users.edit', $archived));
    }

    public function test_a_user_row_shows_its_role_its_status_and_its_extra_permissions(): void
    {
        $this->actingAs($this->createAdmin());
        Role::create(['name' => 'bodega', 'display_name' => 'Encargado de bodega'])->givePermissionTo('access.users.view');

        $user = User::factory()->create(['username' => 'inactiva', 'is_active' => false]);
        $user->assignRole('bodega');
        $user->givePermissionTo('access.users.view');
        $user->permissions()->attach(Permission::findByName('access.users.create'), ['expires_on' => '2099-01-15']);

        $row = Livewire::test(UsersTable::class)
            ->set('search', 'inactiva')
            ->assertSeeText('Encargado de bodega')
            ->assertSeeText(__('access::users.table.status_inactive'))
            ->assertSeeText('hasta 15 ene. 2099')
            ->assertSeeHtml('title="Usuarios › Crear (hasta 15 ene. 2099)"')
            ->viewData('users')
            ->first();

        $this->assertSame(1, (int) $row->extra_permissions_count);
    }

    public function test_a_role_row_counts_its_users_and_its_permissions(): void
    {
        $this->actingAs($this->createAdmin());
        $role = Role::create(['name' => 'bodega', 'display_name' => 'Bodega']);
        $role->givePermissionTo('access.users.view', 'access.users.create');
        User::factory()->count(3)->create()->each->assignRole('bodega');

        $row = Livewire::test(RolesTable::class)
            ->set('search', 'bodega')
            ->viewData('roles')
            ->first();

        $this->assertSame(3, (int) $row->users_count);
        $this->assertSame(2, (int) $row->permissions_count);
    }

    /** El paquete pide el texto de ese botón sin su prefijo, y no lo trae (LDT-159). */
    public function test_the_button_that_pins_a_row_says_what_it_does(): void
    {
        $this->actingAs($this->createAdmin());
        $rows = [[UsersTable::class, User::factory()->create()->id], [RolesTable::class, Role::findByName('admin')->id]];

        foreach (['es' => ['Fijar arriba', 'Soltar'], 'en' => ['Pin to top', 'Unpin']] as $locale => [$pin, $unpin]) {
            app()->setLocale($locale);

            foreach ($rows as [$table, $id]) {
                Livewire::test($table)
                    ->assertSeeHtml($pin)
                    ->call('togglePinnedRow', $id)
                    ->assertSeeHtml($unpin)
                    ->assertDontSeeHtml('table.unpin_row')
                    ->assertDontSeeHtml('table.pin_row');
            }
        }
    }

    public function test_both_tables_speak_only_english_to_an_english_user(): void
    {
        $this->actingAs($this->createAdmin());
        User::factory()->create();
        app()->setLocale('en');

        Livewire::test(UsersTable::class)
            ->assertSeeText('users')
            ->assertSeeHtml('Edit user')
            ->assertDontSeeHtml('usuario');

        Livewire::test(RolesTable::class)
            ->assertSeeText('roles')
            ->assertSeeHtml('Edit role')
            ->assertDontSeeHtml('Edit rol"');
    }
}
