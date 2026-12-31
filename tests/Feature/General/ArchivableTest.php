<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use App\Modules\Access\Models\User;
use App\Modules\Platform\Exceptions\RecordInUseException;
use App\Modules\Platform\Services\RecordUsage;
use App\Modules\Platform\Traits\Archivable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/** Los tres niveles para retirar un registro: archivar, eliminar y borrar (R59). */
class ArchivableTest extends TestCase
{
    use RefreshDatabase;

    public function test_what_is_archived_leaves_the_current_ones_and_comes_back(): void
    {
        $user = User::factory()->create();

        $user->archive();

        $this->assertTrue($user->fresh()?->isArchived());
        $this->assertFalse(User::query()->current()->whereKey($user->id)->exists());

        $user->unarchive();

        $this->assertFalse($user->fresh()?->isArchived());
        $this->assertTrue(User::query()->current()->whereKey($user->id)->exists());
    }

    public function test_deleting_what_nobody_uses_takes_the_row_out(): void
    {
        $user = User::factory()->create();

        $this->assertTrue($user->delete());

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_deleting_what_is_in_use_keeps_the_row_marked(): void
    {
        $user = $this->usedUser();

        $this->assertTrue($user->delete());

        $this->assertSoftDeleted($user);
        $this->assertNull(User::query()->find($user->id));
        $this->assertFalse($user->isForceDeleting());
    }

    /** Pedir el borrado de verdad no se salta la regla. */
    public function test_nobody_erases_what_is_in_use(): void
    {
        $user = $this->usedUser();

        $this->assertThrows(fn () => $user->forceDelete(), RecordInUseException::class);

        $this->assertNotSoftDeleted($user);
    }

    /**
     * Alguien lo usa entre la pregunta y el borrado. La llave detiene el `DELETE`, y en
     * Postgres eso deja inservible la transacción si no va en su propio punto de retorno.
     */
    public function test_a_use_that_arrives_in_between_also_keeps_the_row(): void
    {
        Schema::create('platform_probes', function (Blueprint $table): void {
            $table->id();
            $table->timestamp('archived_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        app(RecordUsage::class)->references(); // Lo que se sabía antes de que llegara.
        Schema::create('platform_probe_uses', function (Blueprint $table): void {
            $table->foreignId('probe_id')->constrained('platform_probes');
        });

        // MySQL y MariaDB cierran la transacción de la prueba al crear una tabla.
        if (! DB::getPdo()->inTransaction()) {
            DB::getPdo()->beginTransaction();
        }

        try {
            $probe = Probe::create();
            DB::table('platform_probe_uses')->insert(['probe_id' => $probe->id]);

            $this->assertTrue(DB::transaction(fn (): ?bool => $probe->delete()));

            $this->assertSoftDeleted($probe);
        } finally {
            Schema::drop('platform_probe_uses');
            Schema::drop('platform_probes');
        }
    }

    /** Soltar su rol o auditarla entra junto con la marca, o no entra nada. */
    public function test_a_failure_while_deleting_leaves_the_row_as_it_was(): void
    {
        $user = $this->usedUser();
        User::deleted(fn () => throw new RuntimeException('Falla al avisar.'));

        $this->assertThrows(fn () => $user->delete(), RuntimeException::class);

        $this->assertNotSoftDeleted($user);
    }

    /** Lo que se declara sin llave solo tiene este bloqueo: se toma antes de contar. */
    public function test_the_row_is_locked_before_counting_who_uses_it(): void
    {
        $user = $this->usedUser();
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $user->delete();

        $lock = array_find_key($queries, fn (string $sql): bool => str_contains($sql, 'for update'));
        $count = array_find_key($queries, fn (string $sql): bool => str_contains($sql, 'count(') && str_contains($sql, 'sessions'));
        $this->assertNotNull($lock);
        $this->assertGreaterThan($lock, $count);
    }

    /** Usa `sessions` como si un módulo hubiera declarado que apunta a `users`. */
    private function usedUser(): User
    {
        config(['usage.shop' => ['users' => ['sessions.user_id']]]);
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => "s{$user->id}", 'user_id' => $user->id, 'payload' => '', 'last_activity' => 0]);

        return $user;
    }
}

class Probe extends Model
{
    use Archivable;

    protected $table = 'platform_probes';
}
