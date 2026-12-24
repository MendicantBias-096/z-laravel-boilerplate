<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Roles\Table;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * La tabla de roles, con las mismas piezas que la de usuarios. Lo suyo es qué
 * se puede borrar: ni un rol de plataforma ni uno con usuarios.
 */
class TablaDeRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_search_can_be_narrowed_to_the_chosen_columns(): void
    {
        $this->actingAs($this->createAdmin());
        $this->role('almacen', 'Uno');
        $this->role('otro', 'Almacen general');

        Livewire::test(Table::class)
            ->assertSeeHtml("toggleSearchScope('name')")
            ->set('search', 'almacen')
            ->assertSee('Uno')
            ->assertSee('Almacen general')
            ->call('toggleSearchScope', 'name')
            ->assertDontSee('Uno')
            ->assertSee('Almacen general');
    }

    public function test_the_filters_narrow_by_kind_and_by_use(): void
    {
        $this->actingAs($this->createAdmin());
        $this->role('libre', 'Rol libre');
        $this->createUser()->assignRole($this->role('ocupado', 'Rol ocupado'));

        Livewire::test(Table::class)
            ->assertSeeHtml("entangle('filterKind')")
            ->assertSeeHtml("entangle('filterUse')")
            ->set('filterKind', 'plataforma')
            ->assertSee('Administrador')
            ->assertDontSee('Rol libre')
            ->set('filterKind', 'propio')
            ->assertDontSee('Administrador')
            ->assertSee('Rol libre')
            ->set('filterUse', 'con')
            ->assertSee('Rol ocupado')
            ->assertDontSee('Rol libre')
            ->set('filterUse', 'sin')
            ->assertDontSee('Rol ocupado')
            ->assertSee('Rol libre');
    }

    public function test_every_column_can_be_arranged_and_sorted_by_its_count(): void
    {
        $this->actingAs($this->createAdmin());
        $this->role('a-vacio', 'Rol libre');
        $busy = $this->role('b-ocupado', 'Rol ocupado');
        $this->createUser()->assignRole($busy);

        Livewire::test(Table::class)
            ->assertViewHas('headers', fn (array $headers): bool => collect($headers)->every(fn (array $header): bool => filled($header['width'])))
            ->set('filterKind', 'propio')
            ->assertSeeInOrder(['Rol libre', 'Rol ocupado'])
            ->call('sortBy', 'users_count')
            ->call('sortBy', 'users_count')
            ->assertSeeInOrder(['Rol ocupado', 'Rol libre'])
            ->assertSee('b-ocupado')
            ->call('toggleColumn', 'name')
            ->assertDontSee('b-ocupado')
            ->assertSeeHtml('wire:click="resetTableView"');
    }

    public function test_a_pinned_role_stays_while_the_search_hides_the_rest(): void
    {
        $this->actingAs($this->createAdmin());
        $pinned = $this->role('fijado', 'Rol fijado');
        $this->role('buscado', 'Rol buscado');

        Livewire::test(Table::class)
            ->assertSeeHtml("togglePinnedRow({$pinned->id})")
            ->call('togglePinnedRow', $pinned->id)
            ->set('search', 'buscado')
            ->assertSeeHtml('<tbody data-banda>')
            ->assertSee('Rol fijado')
            ->assertSee('Rol buscado');
    }

    public function test_the_selection_is_exported_without_formulas(): void
    {
        $this->actingAs($this->createAdmin());
        $role = $this->role('peligroso', '=1+1');
        $this->role('otro', 'Rol sin marcar');

        $csv = Livewire::test(Table::class)
            ->assertSeeHtml('wire:model.live="selected"')
            ->set('selected', [(string) $role->id])
            ->call('exportSelected')
            ->effects['download']['content'];

        $csv = (string) base64_decode((string) $csv, true);
        $lines = array_filter(explode("\n", $csv));

        $this->assertSame(["'=1+1", 'peligroso', '0', '0'], str_getcsv((string) end($lines), escape: ''));
        $this->assertStringNotContainsString('Rol sin marcar', $csv);
    }

    /** La selección llega del navegador: lo que solo no se borra, junto tampoco. */
    public function test_a_bulk_delete_spares_platform_roles_and_roles_in_use(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);
        $free = [$this->role('uno', 'Uno'), $this->role('dos', 'Dos')];
        $busy = $this->role('ocupado', 'Rol ocupado');
        $this->createUser()->assignRole($busy);
        // De plataforma y sin nadie: que se salve por ser de plataforma.
        $platform = $this->role('plataforma', 'De plataforma', protected: true);

        Livewire::test(Table::class)
            ->set('selected', array_map(fn (Role $role): string => (string) $role->id, [...$free, $busy, $platform]))
            ->call('confirmDeleteSelected')
            ->assertDispatched('ts-ui:dialog', function (string $event, array $params): bool {
                $dialog = (string) json_encode($params, JSON_UNESCAPED_UNICODE);

                return str_contains($dialog, trans_choice('platform::table.roles.bulk.delete_title', 2))
                    && str_contains($dialog, __('platform::table.roles.bulk.delete_description'))
                    && str_contains($dialog, trans_choice('platform::table.roles.bulk.delete_kept', 2));
            })
            ->call('deleteSelected')
            ->assertSet('selected', []);

        $this->assertSame([], Role::query()->whereKey(array_column($free, 'id'))->get()->all());
        $this->assertModelExists($busy);
        $this->assertModelExists($platform);
        // Un aviso con la cuenta, no uno por rol.
        $this->assertStringContainsString('2', $admin->notifications->sole()->data['message']);
    }

    /** Al restaurarlo volvería sin rol y con los permisos que aquel le dio. */
    public function test_a_role_whose_only_user_is_in_the_trash_counts_as_in_use(): void
    {
        $this->actingAs($this->createAdmin());
        $role = $this->role('ventas', 'Ventas');
        $user = User::factory()->create()->assignRole($role);
        $user->delete();

        Livewire::test(Table::class)
            ->set('filterUse', 'sin')
            ->assertViewHas('roles', fn ($roles): bool => ! $roles->contains($role))
            ->set('filterUse', 'con')
            ->assertViewHas('roles', fn ($roles): bool => $roles->find($role->id)?->users_count === 1)
            ->call('delete', $role->id)
            ->set('selected', [(string) $role->id])
            ->call('deleteSelected');

        $this->assertModelExists($role);
        $user->restore();
        $this->assertSame(['ventas'], $user->fresh()?->getRoleNames()->all());
    }

    /** Un comando lo crea sin rótulo, y la columna «Nombre» busca y ordena por él. */
    public function test_a_role_created_without_a_label_is_found_by_the_name_it_shows(): void
    {
        $this->actingAs($this->createAdmin());
        $role = Role::create(['name' => 'almacen']);

        Livewire::test(Table::class)
            ->call('toggleSearchScope', 'name')
            ->set('search', 'almacen')
            ->assertViewHas('roles', fn ($roles): bool => $roles->contains($role));
    }

    public function test_everything_that_matches_can_be_deleted_at_once(): void
    {
        $this->actingAs($this->createAdmin());
        foreach (range(1, 30) as $number) {
            $this->role("rol-{$number}", "Rol {$number}");
        }

        Livewire::test(Table::class)->call('selectAllMatching')->call('deleteSelected');

        $this->assertEqualsCanonicalizing(['admin', 'user'], Role::query()->pluck('name')->all());
    }

    public function test_with_nothing_to_delete_it_says_so_and_asks_nothing(): void
    {
        $this->actingAs($this->createAdmin());

        Livewire::test(Table::class)
            ->set('selected', [(string) Role::findByName('admin')->id])
            ->call('confirmDeleteSelected')
            ->assertNotDispatched('ts-ui:dialog')
            ->assertDispatched('ts-ui:toast');
    }

    public function test_a_role_deleted_on_its_own_leaves_the_selection(): void
    {
        $this->actingAs($this->createAdmin());
        [$first, $second] = [$this->role('uno', 'Uno'), $this->role('dos', 'Dos')];

        Livewire::test(Table::class)
            ->set('selected', [(string) $first->id, (string) $second->id])
            ->call('delete', $first->id)
            ->assertSet('selected', [(string) $second->id]);
    }

    /** @return array<string, array{string}> */
    public static function guardedActions(): array
    {
        return [
            'bajar' => ['exportSelected'],
            'preguntar' => ['confirmDeleteSelected'],
            'eliminar' => ['deleteSelected'],
        ];
    }

    #[DataProvider('guardedActions')]
    public function test_an_action_on_the_selection_asks_for_its_permission(string $action): void
    {
        $this->actingAs($this->createUser());
        $role = $this->role('uno', 'Uno');

        Livewire::test(Table::class)
            ->set('selected', [(string) $role->id])
            ->call($action)
            ->assertForbidden();

        $this->assertModelExists($role);
    }

    private function role(string $name, string $label, bool $protected = false): Role
    {
        $role = Role::create(['name' => $name, 'display_name' => $label, 'is_protected' => $protected]);
        assert($role instanceof Role);

        return $role;
    }
}
