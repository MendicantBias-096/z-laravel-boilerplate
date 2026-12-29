<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Un producto que ya tenía usuarios y solo corre `migrate`, como dice la guía.
 *
 * Sin `RefreshDatabase`: la migración cambia tablas, y MySQL las confirma al momento.
 */
class DeLaPapeleraAlArchivoTest extends TestCase
{
    public function test_migrating_keeps_what_each_one_could_do(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        $migration = require base_path('app/Modules/Access/Database/Migrations/2026_12_28_120000_add_archive_to_users_table.php');
        assert($migration instanceof Migration && method_exists($migration, 'up') && method_exists($migration, 'down'));

        try {
            $migration->down();
            $trashed = User::factory()->create();
            DB::table('users')->where('id', $trashed->id)->update(['deleted_at' => '2026-12-01 10:00:00']);
            foreach (['delete', 'restore'] as $verb) {
                Permission::create(['name' => "access.users.{$verb}"]);
            }
            $remover = User::factory()->create()->givePermissionTo('access.users.delete');

            $migration->up();

            $trashed = User::query()->findOrFail($trashed->id);
            $this->assertSame('2026-12-01 10:00:00', $trashed->archived_at?->toDateTimeString());
            $this->assertSame(['access.users.archive'], $remover->fresh()?->getAllPermissions()->pluck('name')->all());
        } finally {
            $this->artisan('migrate:fresh')->assertSuccessful();
        }
    }
}
