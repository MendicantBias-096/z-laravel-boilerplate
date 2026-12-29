<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use App\Modules\Platform\Services\RecordUsage;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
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
            $table->foreignId('profile_id')->constrained('access_profiles');
        });

        try {
            $this->assertMatchesRegularExpression('/✗ R30 .*platform_probes \(/s', $this->check('R30'));
            $this->assertMatchesRegularExpression('/✗ R27 .*platform_probes → access_profiles/s', $this->check('R27'));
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

    /** Declarada, la llave entre módulos vale; en cascada no, ni declarada. */
    public function test_a_key_between_modules_is_allowed_when_it_is_declared(): void
    {
        $key = fn (Blueprint $table) => $table->foreignId('probe_id')->constrained('sales_probes');
        $cascade = fn (Blueprint $table) => $key($table)->cascadeOnDelete();

        $this->withProbes('shop', $key, fn () => $this->assertFails('R27', 'shop_probes → sales_probes: Shop no declara'));

        config(['arch.module_dependencies' => ['Shop' => ['Sales']]]);

        $this->withProbes('shop', $key, fn () => $this->assertStringNotContainsString('✗', $this->check('R27')));
        $this->withProbes('shop', $cascade, fn () => $this->assertFails('R27', 'shop_probes → sales_probes: borra en cascada'));
    }

    /** Access y Platform van en todos los productos (R5): no hay que declararlos. */
    public function test_a_business_module_points_to_access_without_declaring_it(): void
    {
        $key = fn (Blueprint $table) => $table->foreignId('profile_id')->constrained('access_profiles');
        $cascade = fn (Blueprint $table) => $key($table)->cascadeOnDelete();

        $this->withProbes('shop', $key, fn () => $this->assertStringNotContainsString('✗', $this->check('R27')));
        $this->withProbes('shop', $cascade, fn () => $this->assertFails('R27', 'shop_probes → access_profiles: borra en cascada'));
    }

    /** Y no dependen de nadie (R9): ni declarándolo. */
    #[TestWith(['access', 'sales_probes', 'Access'])]
    #[TestWith(['platform', 'access_profiles', 'Platform'])]
    public function test_the_base_cannot_depend_on_a_module(string $source, string $target, string $module): void
    {
        config(['arch.module_dependencies' => [$module => ['Sales', 'Access']]]);

        $this->withProbes($source, fn (Blueprint $table) => $table->foreignId('other_id')->constrained($target), function () use ($source, $target, $module): void {
            $this->assertFails('R27', "{$source}_probes → {$target}: {$module} es la base");
            $this->assertFails('R27', "{$module}: es la base y no va en la lista");
        });
    }

    /** Una tabla sin clave propia que une dos módulos no es de ninguno. */
    #[TestWith(['sales_probes'])]
    #[TestWith(['access_profiles'])]
    public function test_a_pivot_between_modules_is_rejected_even_when_declared(string $target): void
    {
        config(['arch.module_dependencies' => ['Shop' => ['Sales']]]);

        $this->withProbes(
            'shop',
            fn (Blueprint $table) => $table->foreignId('other_id')->constrained($target),
            fn () => $this->assertFails('R32', "shop_probes → {$target}"),
            withId: false,
        );
    }

    /** @param  array<string, list<string>>  $declared */
    #[TestWith([['Shop' => ['Sales'], 'Sales' => ['Shop']], 'Shop, Sales: se necesitan entre sí'])]
    #[TestWith([['Shop' => ['Inventory']], 'Inventory: está en la lista y no en'])]
    public function test_a_circle_or_a_missing_module_in_the_list_is_named(array $declared, string $named): void
    {
        config(['arch.module_prefixes' => ['access', 'platform', 'sales', 'shop'], 'arch.module_dependencies' => $declared]);

        $this->assertFails('R27', $named);
    }

    /** Sin llave ni declaración, el registro que usa se borraría sin que nadie avise. */
    public function test_an_id_that_nobody_declared_is_pointed_out(): void
    {
        $columns = function (Blueprint $table): void {
            $table->uuid('customer_id');
            $table->morphs('source');
        };

        $this->withProbes('shop', $columns, function (): void {
            $output = $this->check('R59');
            $this->assertMatchesRegularExpression('/! R59 .*shop_probes\.customer_id/s', $output);
            $this->assertStringNotContainsString('source_id', $output);
        });

        config(['usage.shop' => ['sales_customers' => ['shop_probes.customer_id']]]);

        $this->withProbes('shop', $columns, fn () => $this->assertStringNotContainsString('! R59', $this->check('R59')));
    }

    /**
     * Dos módulos de negocio que aquí no existen: `{$module}_probes` apunta, y
     * `sales_probes` es a quien se apunta.
     *
     * @param  Closure(Blueprint): mixed  $columns
     * @param  Closure(): void  $assert
     */
    private function withProbes(string $module, Closure $columns, Closure $assert, bool $withId = true): void
    {
        config(['arch.module_prefixes' => ['access', 'platform', 'sales', 'shop']]);
        $this->app->forgetInstance(RecordUsage::class);
        Schema::create('sales_probes', fn (Blueprint $table) => $table->id());

        try {
            Schema::create("{$module}_probes", function (Blueprint $table) use ($columns, $withId): void {
                $withId && $table->id();
                $columns($table);
            });
            $assert();
        } finally {
            // MySQL confirma un CREATE TABLE al momento: la prueba no lo deshace.
            Schema::dropIfExists("{$module}_probes");
            Schema::drop('sales_probes');
        }
    }

    private function assertFails(string $rule, string $named): void
    {
        $this->assertMatchesRegularExpression('/✗ '.$rule.' .*'.preg_quote($named, '/').'/s', $this->check($rule));
    }

    private function check(string $rule): string
    {
        Artisan::call('arch:check', ['--rule' => $rule]);

        return Artisan::output();
    }
}
