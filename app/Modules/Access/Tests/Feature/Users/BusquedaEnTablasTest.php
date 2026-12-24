<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Roles\Table as RolesTable;
use App\Modules\Access\Livewire\Users\Table as UsersTable;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * La búsqueda y los filtros de las tablas, iguales en Postgres y en MySQL.
 *
 * Buscaban con `ilike`, que solo existe en Postgres: en MySQL la consulta
 * moría con un error de SQL, y ningún test de la suite buscaba nada, así que
 * los dos motores salían en verde (ZBLP-26). El contrato que fijan estos tests
 * es el que ya tenía Postgres: no distingue mayúsculas y sí distingue acentos.
 */
class BusquedaEnTablasTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_search_ignores_case(): void
    {
        $this->actingAs($this->createAdmin());
        $this->userNamed('maria.lopez', 'Carmen', 'Soto');
        $this->userNamed('pedro.ruiz', 'Pedro', 'Ruiz');

        Livewire::test(UsersTable::class)
            ->set('search', 'MARIA')
            ->assertSee('maria.lopez')
            ->assertDontSee('pedro.ruiz');
    }

    /**
     * `jose` no encuentra a «José». Postgres siempre lo hizo así; MySQL, con
     * una colación `_ai_` o con `unicode_ci`, da los dos por iguales.
     */
    public function test_user_search_distinguishes_accents(): void
    {
        $this->actingAs($this->createAdmin());
        $this->userNamed('jose.garcia', 'Pepe', 'Soto');
        $this->userNamed('pepe.ruiz', 'José', 'Ruiz');

        Livewire::test(UsersTable::class)
            ->set('search', 'jose')
            ->assertSee('jose.garcia')
            ->assertDontSee('pepe.ruiz');
    }

    /**
     * El nombre vive en el perfil, otra tabla. Las mayúsculas con acento
     * también se pliegan: «JOSÉ» encuentra a «José».
     */
    public function test_user_search_reaches_the_profile_name(): void
    {
        $this->actingAs($this->createAdmin());
        $this->userNamed('pepe.ruiz', 'José', 'Ruiz');
        $this->userNamed('maria.lopez', 'Carmen', 'Soto');

        Livewire::test(UsersTable::class)
            ->set('search', 'JOSÉ')
            ->assertSee('pepe.ruiz')
            ->assertDontSee('maria.lopez');
    }

    public function test_the_email_filter_ignores_case(): void
    {
        $this->actingAs($this->createAdmin());
        $this->userNamed('maria.lopez', 'Carmen', 'Soto');
        $this->userNamed('pedro.ruiz', 'Pedro', 'Ruiz');

        Livewire::test(UsersTable::class)
            ->set('filterEmail', 'MARIA.LOPEZ@')
            ->assertSee('maria.lopez')
            ->assertDontSee('pedro.ruiz');
    }

    /**
     * Roles busca solo en sus columnas; Usuarios, además, en una relación con
     * una búsqueda escrita a mano.
     */
    public function test_role_search_ignores_case(): void
    {
        $this->actingAs($this->createAdmin());
        Role::create(['name' => 'contabilidad', 'display_name' => 'Contabilidad']);
        Role::create(['name' => 'bodega', 'display_name' => 'Bodega']);

        Livewire::test(RolesTable::class)
            ->set('search', 'CONTABIL')
            ->assertSee('contabilidad')
            ->assertDontSee('bodega');
    }

    /**
     * La fábrica rellena el perfil con nombres al azar, que podrían contener
     * por casualidad el texto buscado: aquí se fijan los dos.
     */
    private function userNamed(string $username, string $firstName, string $lastName): User
    {
        $user = User::factory()->create([
            'username' => $username,
            'email' => $username.'@example.com',
        ]);

        $user->profile->update(['first_name' => $firstName, 'last_name' => $lastName]);

        return $user;
    }
}
