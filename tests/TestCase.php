<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Access\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Access\Models\User;
use Closure;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Arch\ActionTransactions;

abstract class TestCase extends BaseTestCase
{
    private ActionTransactions $actionTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Un test afirma comportamiento, no que Vite haya compilado. Sin esto,
        // `public/build` ausente hace fallar «la página carga» con el nombre
        // equivocado, y el agente que lo lee va a arreglar código sano (R56).
        $this->withoutVite();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->actionTransactions = new ActionTransactions;
    }

    /** R22 en cada prueba. Sin aserción si todo va bien, para no tapar una vacía. */
    protected function assertPostConditions(): void
    {
        parent::assertPostConditions();

        if ($this->actionTransactions->violations() !== []) {
            $this->fail("Un Action escribe fuera de una transacción (R22):\n".implode("\n", $this->actionTransactions->violations()));
        }
    }

    /**
     * Crea un usuario con rol 'admin' y todos sus permisos.
     */
    protected function createAdmin(): User
    {
        $this->seedRoles();
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    /**
     * Crea un usuario con rol 'user' (sin permisos adicionales).
     */
    protected function createUser(): User
    {
        $this->seedRoles();
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    /**
     * Un listado hace las mismas consultas con dos filas que con cinco. Ve lo que
     * a Laravel se le escapa: las imágenes y los permisos cargan su relación con
     * `loadMissing`, y eso no cuenta como carga perezosa.
     *
     * @param  class-string<Component>  $listing
     * @param  Closure(int): mixed  $addRow
     */
    protected function assertQueriesDoNotGrowWithRows(string $listing, Closure $addRow): void
    {
        $queries = function (int $from, int $to) use ($listing, $addRow): array {
            array_map($addRow, range($from, $to));
            Livewire::test($listing); // Llena las cachés: eso se paga una vez.

            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test($listing);
            DB::disableQueryLog();

            // Los ids van en la consulta, escritos o como `?`. Se quitan para contarla.
            return array_count_values(array_map(
                fn (string $sql): string => (string) preg_replace('/(\?|\b\d+\b)(, (?1))*/', '…', $sql),
                array_column(DB::getQueryLog(), 'query'),
            ));
        };

        $few = $queries(1, 2);
        $repeated = array_filter(
            $queries(3, 5),
            fn (int $times, string $sql): bool => $times > ($few[$sql] ?? 0),
            ARRAY_FILTER_USE_BOTH,
        );

        $this->assertSame([], $repeated, "{$listing} repite estas consultas por cada fila. Carga la relación con with().");
    }

    protected function seedRoles(): void
    {
        new RolesAndPermissionsSeeder()->run();
    }
}
