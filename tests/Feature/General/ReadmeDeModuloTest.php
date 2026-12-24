<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use App\Console\Commands\Arch\ModuleReadme;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** R4 · La zona generada del README dice lo que hay en el módulo, y solo eso. */
class ReadmeDeModuloTest extends TestCase
{
    private string $module;

    protected function setUp(): void
    {
        parent::setUp();

        $this->module = storage_path('framework/testing/readme-'.getmypid().'/Billing');

        $this->place('README.md', "# Billing\n\n## Propósito\n\nCobrar.\n");
        $this->place('Models/Invoice.php', "<?php\n\nuse App\\Modules\\Access\\Models\\User;\n");
        $this->place('Tests/Unit/InvoiceTest.php', "<?php\n\nuse App\\Modules\\Inventory\\Models\\Product;\n");
        $this->place('Database/Migrations/2026_01_01_000000_create_bills.php', <<<'PHP'
            <?php
            public function up(): void {
                Schema::create('bills', fn () => null);
                Schema::create('billing_drafts', fn () => null);
            }
            public function down(): void { Schema::dropIfExists('bills'); }
            PHP);
        $this->place('Database/Migrations/2026_02_01_000000_rename_bills.php', <<<'PHP'
            <?php
            public function up(): void {
                Schema::rename('bills', 'billing_invoices');
                Schema::dropIfExists('billing_drafts');
            }
            public function down(): void { Schema::rename('billing_invoices', 'bills'); }
            PHP);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->module));

        parent::tearDown();
    }

    public function test_it_writes_what_the_code_says_and_keeps_the_rest(): void
    {
        new ModuleReadme($this->module)->write();

        $readme = File::get("{$this->module}/README.md");
        $this->assertStringContainsString("## Propósito\n\nCobrar.", $readme);
        $this->assertStringContainsString("## Tablas\n\n`billing_invoices`\n", $readme);
        // Lo que importa una prueba no es una dependencia del módulo.
        $this->assertStringContainsString("## Depende de\n\n`Access`\n", $readme);
        $this->assertStringContainsString("## Contrato público\n\nNinguno.\n", $readme);
    }

    public function test_a_new_contract_leaves_it_out_of_date_until_it_is_written_again(): void
    {
        $readme = new ModuleReadme($this->module);
        $this->assertFalse($readme->isCurrent());
        $readme->write();
        $this->assertTrue($readme->isCurrent());

        $this->place('Contracts/InvoiceLookup.php', <<<'PHP'
            <?php
            /**
             * Busca una factura por su folio,
             * sin exponer el modelo.
             *
             * Otro párrafo.
             */
            interface InvoiceLookup {}
            PHP);

        $this->assertFalse($readme->isCurrent());
        $readme->write();
        $this->assertStringContainsString(
            '- `InvoiceLookup`: Busca una factura por su folio, sin exponer el modelo.',
            File::get("{$this->module}/README.md"),
        );
        $this->assertSame(1, substr_count(File::get("{$this->module}/README.md"), 'arch:auto:start'));
    }

    /** Los de auditoría y Spatie: el nombre sale de la configuración. */
    public function test_a_table_named_in_a_variable_is_read(): void
    {
        $this->place('Database/Migrations/2026_03_01_000000_create_audits.php', <<<'PHP'
            <?php
            public function up(): void {
                $connection = config('audit.connection', config('database.default'));
                $table = config('audit.table', 'audits');
                Schema::connection($connection)->create($table, fn () => null);
                Schema::dropColumns('billing_invoices', ['legacy_total']);
            }
            PHP);

        $this->assertSame(['billing_invoices', 'audits'], new ModuleReadme($this->module)->tables());
    }

    public function test_what_hangs_from_a_subfolder_or_is_written_in_full_counts(): void
    {
        $this->place('Contracts/Catalog.php', '<?php interface Catalog { /** Por folio. */ public function find(); }');
        $this->place('Contracts/Data/ItemSummary.php', "<?php\n/** Lo que se ve de un artículo. */\nfinal readonly class ItemSummary {}");
        $this->place('Events/Invoices/InvoicePaid.php', '<?php class InvoicePaid {}');
        $this->place('Listeners/Reorder.php', <<<'PHP'
            <?php
            use App\Modules\Inventory\Events\{StockLow, StockOut as Out};
            use App\Modules\Sales\Events\OrderPlaced as Placed;
            PHP);
        $this->place('Config/billing.php', '<?php return ["owner" => \App\Modules\Suppliers\Models\Supplier::class]; // App\Modules\Nobody\Thing');

        new ModuleReadme($this->module)->write();

        $readme = File::get("{$this->module}/README.md");
        $this->assertStringContainsString("- `Catalog`\n- `ItemSummary`: Lo que se ve de un artículo.\n", $readme);
        $this->assertStringContainsString("Emite: `InvoicePaid`\n", $readme);
        $this->assertStringContainsString('Escucha: `App\Modules\Inventory\Events\StockLow`, `App\Modules\Inventory\Events\StockOut`, `App\Modules\Sales\Events\OrderPlaced`', $readme);
        $this->assertStringContainsString("## Depende de\n\n`Access`, `Inventory`, `Sales`, `Suppliers`\n", $readme);
    }

    public function test_a_lost_mark_is_put_back_in_one_run(): void
    {
        $this->place('README.md', "# Billing\n\n<!-- arch:auto:start -->\nviejo\n");

        $readme = new ModuleReadme($this->module);
        $readme->write();

        $this->assertTrue($readme->isCurrent());
        $this->assertSame(1, substr_count(File::get("{$this->module}/README.md"), 'arch:auto:start'));
    }

    private function place(string $file, string $content): void
    {
        File::ensureDirectoryExists(dirname("{$this->module}/{$file}"));
        File::put("{$this->module}/{$file}", $content);
    }
}
