<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use App\Console\Commands\Arch\Boundaries;
use App\Console\Commands\Arch\RuleCoverage;
use Illuminate\Support\Facades\File;
use Tests\Arch\ArchitectureRules;
use Tests\TestCase;

/** Que las reglas digan la verdad sobre quién las comprueba. */
class ReglasDeArquitecturaTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/reglas-'.getmypid());
        $this->place('scripts/arch-lint.sh', "check_R1() {\n}\n    for rule in R1 EXC; do\n");
        $this->place('tests/Arch/ArchitectureRules.php', '<?php function test_r2_algo() {}');
        $this->place('phpstan-disallowed.neon', "            message: 'no (R3)'\n");
        $this->place('app/Console/Commands/ArchCheck.php', "<?php 'fg=green>✓ R4</>  bien';");
        $this->place('tests/Feature/SomethingTest.php', '<?php');
        $this->place('tests/TestCase.php', '<?php $this->fail("Algo pasó (R7)");');
        $this->place('phpstan.neon', "includes:\n    - phpstan-disallowed.neon\nservices:\n    -\n        class: Tests\\Arch\\ArchitectureRules\n        tags:\n            - phpat.test\n");
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_a_rule_whose_verifier_is_gone_is_named(): void
    {
        $this->rules([
            'R1' => 'script propio · `scripts/arch-lint.sh` · Severidad: error',
            'R2' => 'PHPat · `vendor/bin/phpstan analyse` · Severidad: error',
            'R3' => 'phpstan-disallowed-calls · `vendor/bin/phpstan analyse` · Severidad: error',
            'R4' => 'script propio · `php artisan arch:check` · Severidad: error',
            'R5' => 'PHPUnit · `php artisan test --filter=Something` · Severidad: error',
            'R6' => '— · — · Severidad: guideline',
            'R7' => 'PHPUnit · `php artisan test` · Severidad: error',
        ]);
        $this->assertSame([], $this->coverage()->problems([]));

        $this->place('scripts/arch-lint.sh', "check_R1() {\n}\n    for rule in EXC; do\n");
        File::delete("{$this->root}/tests/Feature/SomethingTest.php");

        $this->assertSame(['R1', 'R5'], array_keys($this->coverage()->problems([])));
    }

    /** El verificador está escrito y nadie lo llama: es lo mismo que no tenerlo. */
    public function test_a_verifier_nobody_runs_does_not_count(): void
    {
        $this->rules([
            'R2' => 'PHPat · `vendor/bin/phpstan analyse` · Severidad: error',
            'R3' => 'phpstan-disallowed-calls · `vendor/bin/phpstan analyse` · Severidad: error',
            'R7' => 'PHPUnit · `php artisan test` · Severidad: error',
        ]);
        $this->place('phpstan.neon', "includes:\n    # - phpstan-disallowed.neon\n");
        $this->place('tests/TestCase.php', '<?php');

        $this->assertSame(['R2', 'R3', 'R7'], array_keys($this->coverage()->problems([])));
    }

    public function test_the_pending_list_matches_reality(): void
    {
        $this->rules([
            'R1' => 'script propio · `scripts/arch-lint.sh` · Severidad: error',
            'R7' => 'script propio · `php artisan arch:check` · Severidad: error',
        ]);

        $this->assertSame([], $this->coverage()->problems(['R7']));
        // Una que ya se comprueba y otra que no existe.
        $this->assertSame(['R1', 'R99'], array_keys($this->coverage()->problems(['R1', 'R7', 'R99'])));
    }

    /** PHPat da el namespace sin la clase: cinco reglas no miraban a casi nadie. */
    public function test_a_folder_pattern_takes_what_hangs_directly_from_it(): void
    {
        $pattern = ArchitectureRules::folder('Data');

        $this->assertMatchesRegularExpression($pattern, 'App\Modules\Billing\Data');
        $this->assertMatchesRegularExpression($pattern, 'App\Modules\Billing\Data\Reports');
        $this->assertDoesNotMatchRegularExpression($pattern, 'App\Modules\Billing\Database\Factories');
    }

    public function test_without_rules_to_read_it_does_not_pass(): void
    {
        $this->place('docs/ARCHITECTURE_RULES.md', '# Otro formato');

        $this->assertNotSame([], $this->coverage()->problems([]));
    }

    public function test_validating_against_the_table_of_another_business_module_is_named(): void
    {
        $this->module('Inventory', "Schema::create('inventory_items', fn () => null);");
        $this->module('Access', "Schema::create('users', fn () => null);");
        $this->module('Billing', "Schema::create('billing_invoices', fn () => null);");

        $this->place('app/Modules/Billing/Livewire/Forms/InvoiceForm.php', <<<'PHP'
            <?php
            ['item_id' => ['required', 'exists:inventory_items,id'],
             'folio' => Rule::unique('billing_invoices'),
             // La plataforma no cuenta: R27 deja que una FK apunte ahí.
             'user_id' => 'exists:users,id',
             'other_id' => Rule::exists('inventory_items', 'id'),
             'named' => Rule::exists(table: 'inventory_items'),
             'connection' => 'exists:pgsql.inventory_items,id',
             'model' => 'exists:App\Modules\Inventory\Models\Item,id',
             'own' => 'exists:App\Modules\Billing\Models\Invoice,id',
             'class' => Rule::unique(\App\Modules\Inventory\Models\Item::class)]
            PHP);

        $file = 'app/Modules/Billing/Livewire/Forms/InvoiceForm.php';
        $this->assertSame([
            "{$file}:2  inventory_items es de Inventory",
            "{$file}:6  inventory_items es de Inventory",
            "{$file}:7  inventory_items es de Inventory",
            "{$file}:8  inventory_items es de Inventory",
            "{$file}:9  App\Modules\Inventory\Models\Item es de Inventory",
            "{$file}:11  App\Modules\Inventory\Models\Item es de Inventory",
        ], new Boundaries($this->root)->foreignTables());
    }

    public function test_a_listener_of_another_module_has_to_be_queued(): void
    {
        $listener = "<?php\nuse App\\Modules\\Inventory\\Events\\ItemSold;\nclass Notify %s {}\n";
        $this->place('app/Modules/Billing/Listeners/Now.php', sprintf($listener, ''));
        $this->place('app/Modules/Billing/Listeners/Queued.php', sprintf($listener, 'implements ShouldQueue'));
        $this->place('app/Modules/Inventory/Listeners/Own.php', sprintf($listener, ''));
        $this->place('app/Modules/Billing/Listeners/Said.php', sprintf($listener, '/* sin ShouldQueue */'));
        $this->place('app/Modules/Billing/Listeners/Spelled.php', '<?php class A { function handle(\App\Modules\Inventory\Events\ItemSold $event) {} }');

        $this->assertSame([
            'app/Modules/Billing/Listeners/Now.php',
            'app/Modules/Billing/Listeners/Said.php',
            'app/Modules/Billing/Listeners/Spelled.php',
        ], new Boundaries($this->root)->syncListeners());
    }

    private function coverage(): RuleCoverage
    {
        return new RuleCoverage($this->root);
    }

    /** @param  array<string, string>  $rules */
    private function rules(array $rules): void
    {
        $this->place('docs/ARCHITECTURE_RULES.md', implode("\n", array_map(
            fn (string $rule, string $line): string => "## {$rule} — Algo.\n\n> Enforcement: {$line}\n> Escape: puntual\n",
            array_keys($rules),
            $rules,
        )));
    }

    private function module(string $name, string $up): void
    {
        $this->place("app/Modules/{$name}/Database/Migrations/2026_01_01_000000_create.php", "<?php {$up}");
    }

    private function place(string $file, string $content): void
    {
        File::ensureDirectoryExists(dirname("{$this->root}/{$file}"));
        File::put("{$this->root}/{$file}", $content);
    }
}
