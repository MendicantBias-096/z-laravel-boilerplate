<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * `access:migrate-morph-types` con la auditoría normal y con la que deja el
 * paquete de trazabilidad: encadenada, y con la base rechazando los cambios.
 *
 * Corre en una base en memoria: crear tablas en la de pruebas confirma la
 * transacción en MySQL, y lo de aquí se quedaría para la siguiente.
 */
class MigrarAliasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);

        foreach (['model_has_roles' => 'model_type', 'audits' => 'auditable_type', 'passkeys' => 'authenticatable_type'] as $table => $column) {
            Schema::create($table, fn (Blueprint $t) => $t->string($column));
            DB::table($table)->insert([$column => 'App\Models\User']);
        }
        DB::table('audits')->insert(['auditable_type' => 'App\Models\Role']);
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');

        parent::tearDown();
    }

    public function test_sin_proteccion_reescribe_todas_las_tablas(): void
    {
        $this->artisan('access:migrate-morph-types')
            ->expectsOutputToContain('Reescritas 4 filas.')
            ->assertExitCode(0);

        $this->assertSame([['user'], ['user', 'role'], ['user']], $this->types());
    }

    public function test_no_toca_una_auditoria_encadenada_y_termina_las_demas(): void
    {
        $this->chainAudits();

        $this->artisan('access:migrate-morph-types')
            ->expectsOutputToContain('Filas que se quedan con el nombre viejo: 2.')
            ->expectsOutputToContain('Reescritas 2 filas.')
            ->assertExitCode(0);

        $this->assertSame([['user'], ['App\Models\User', 'App\Models\Role'], ['user']], $this->types());
    }

    public function test_el_ensayo_dice_lo_mismo_y_no_cambia_nada(): void
    {
        $this->chainAudits();

        $this->artisan('access:migrate-morph-types --dry-run')
            ->expectsOutputToContain('Filas que se quedan con el nombre viejo: 2.')
            ->expectsOutputToContain('Se reescribirían 2 filas.')
            ->assertExitCode(0);

        $this->assertSame([['App\Models\User'], ['App\Models\User', 'App\Models\Role'], ['App\Models\User']], $this->types());
    }

    public function test_con_la_auditoria_ya_al_dia_no_la_menciona(): void
    {
        DB::table('audits')->delete();
        $this->chainAudits();

        $this->artisan('access:migrate-morph-types')
            ->doesntExpectOutputToContain('nombre viejo')
            ->assertExitCode(0);
    }

    private function chainAudits(): void
    {
        Schema::table('audits', fn (Blueprint $t) => $t->char('hash', 64)->nullable());
        DB::unprepared("CREATE TRIGGER audits_protegida BEFORE UPDATE ON audits BEGIN SELECT RAISE(ABORT, 'La auditoría no se modifica'); END");
    }

    /** @return list<list<string>> */
    private function types(): array
    {
        return [
            DB::table('model_has_roles')->pluck('model_type')->all(),
            DB::table('audits')->pluck('auditable_type')->all(),
            DB::table('passkeys')->pluck('authenticatable_type')->all(),
        ];
    }
}
