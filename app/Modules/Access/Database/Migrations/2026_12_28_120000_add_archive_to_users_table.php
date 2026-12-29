<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `archived_at` es archivar y `deleted_at` pasa a ser eliminar (R59).
 *
 * `alive` deja el correo y el usuario de una cuenta eliminada libres para otra: vale 1
 * mientras exista y nada después, y un índice único no compara lo vacío.
 */
return new class extends Migration
{
    private const array UNIQUE = ['username', 'email'];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable();
            $table->smallInteger('alive')->nullable()->storedAs('case when deleted_at is null then 1 end');

            foreach (self::UNIQUE as $column) {
                $table->dropUnique([$column]);
                $table->unique([$column, 'alive']);
            }
        });

        // Hasta hoy lo eliminado se podía restaurar: eso ahora es archivar.
        DB::table('users')->whereNotNull('deleted_at')->update(['archived_at' => DB::raw('deleted_at')]);
        DB::table('users')->whereNotNull('archived_at')->update(['deleted_at' => null]);

        // Aquí y no después: hasta que corra, el `delete` de antes sería irreversible.
        Artisan::call('access:split-delete');
    }

    /** Falla si otra cuenta ya usa el correo de una eliminada: se elige cuál queda. */
    public function down(): void
    {
        DB::table('users')->whereNull('deleted_at')->update(['deleted_at' => DB::raw('archived_at')]);

        Schema::table('users', function (Blueprint $table): void {
            foreach (self::UNIQUE as $column) {
                $table->dropUnique([$column, 'alive']);
                $table->unique([$column]);
            }

            $table->dropColumn(['alive', 'archived_at']);
        });
    }
};
