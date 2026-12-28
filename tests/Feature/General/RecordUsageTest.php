<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use App\Modules\Platform\Services\RecordUsage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Qué cuenta como uso lo dice la llave foránea (R59). */
class RecordUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_foreign_key_without_cascade_is_a_use(): void
    {
        Schema::create('platform_probes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seller_id')->constrained('users');
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('part_of_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
        });

        try {
            $this->assertEqualsCanonicalizing(
                ['seller_id', 'buyer_id'],
                array_keys(app(RecordUsage::class)->references()['users']['platform_probes']),
            );
        } finally {
            Schema::drop('platform_probes'); // MySQL confirma un CREATE TABLE al momento.
        }
    }

    /** Entre módulos de negocio no hay llave (R27): lo declara el que usa. */
    public function test_a_module_declares_what_it_uses_without_a_foreign_key(): void
    {
        config(['usage.shop' => ['users' => ['shop_invoices.customer_id']]]);

        $this->assertSame(['customer_id' => 'id'], app(RecordUsage::class)->references()['users']['shop_invoices']);
    }

    /** MySQL y MariaDB no distinguen mayúsculas: juntos o de a uno, dicen lo mismo. */
    public function test_one_by_one_and_together_agree_on_every_engine(): void
    {
        config(['usage.shop' => ['sessions' => ['password_reset_tokens.email']]]);
        DB::table('sessions')->insert(['id' => 'AB-1', 'payload' => '', 'last_activity' => 0]);
        DB::table('password_reset_tokens')->insert(['email' => 'ab-1', 'token' => '']);

        $record = new class extends Model
        {
            protected $table = 'sessions';

            protected $keyType = 'string';
        };
        $found = $record->newQuery()->findOrFail('AB-1');
        $usage = app(RecordUsage::class);

        $this->assertSame($usage->of($found) !== [], $usage->among(new Collection([$found]))->isNotEmpty());
        $this->assertSame(DB::getDriverName() !== 'pgsql', $usage->of($found) !== []);
    }

    /** El nombre de la tabla lleva al texto que el módulo ya tiene. */
    public function test_it_names_each_use_with_the_words_of_its_module(): void
    {
        app('translator')->addLines(['credit-notes.entity' => 'notas de crédito'], app()->getLocale(), 'shop');

        $this->assertSame(
            'notas de crédito (3), '.__('platform::table.in_use.other').' (3)',
            app(RecordUsage::class)->describe(['shop_credit_notes' => 3, 'sessions' => 1, 'model_has_roles' => 2]),
        );
    }
}
