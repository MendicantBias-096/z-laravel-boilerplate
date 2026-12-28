<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use App\Modules\Platform\Services\RecordUsage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * R27, R30, R32 y R59 leen el esquema migrado. Con SQL de un solo motor, en los
 * demás se saltaban con un aviso y salida 0 (ZBLP-30).
 */
class SchemaRulesTest extends TestCase
{
    use RefreshDatabase;

    /** Que se comprueben, no que se cumplan: eso lo dice el propio comando. */
    public function test_the_three_rules_are_checked_on_the_engine_of_the_project(): void
    {
        foreach (['R27', 'R30', 'R32'] as $rule) {
            $this->assertMatchesRegularExpression("/[✓!✗] {$rule}  (?!sin base de datos)/u", $this->check($rule));
        }
    }

    public function test_a_table_that_breaks_them_is_named(): void
    {
        Schema::create('platform_probes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('profile_id')->constrained('access_profiles')->cascadeOnDelete();
        });

        try {
            $this->assertMatchesRegularExpression('/✗ R30 .*platform_probes \(/s', $this->check('R30'));
            $this->assertMatchesRegularExpression('/✗ R32 .*platform_probes → access_profiles/s', $this->check('R32'));
        } finally {
            Schema::drop('platform_probes'); // MySQL confirma un CREATE TABLE al momento.
        }
    }

    /** La papelera se salta la llave foránea: el modelo que otro usa lleva su guarda. */
    public function test_a_used_model_without_its_guard_is_named(): void
    {
        $this->assertStringContainsString('✓ R59', $this->check('R59'));

        Schema::create('platform_probes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('profile_id')->constrained('access_profiles');
        });
        $this->app->forgetInstance(RecordUsage::class);

        try {
            $this->assertMatchesRegularExpression('/✗ R59 .*Profile/s', $this->check('R59'));
        } finally {
            Schema::drop('platform_probes');
        }
    }

    private function check(string $rule): string
    {
        Artisan::call('arch:check', ['--rule' => $rule]);

        return Artisan::output();
    }
}
