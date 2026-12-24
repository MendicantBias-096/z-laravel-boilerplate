<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Make\Draft;
use App\Console\Commands\Make\GeneratesFiles;
use App\Console\Commands\Make\ModuleGenerator;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use Illuminate\Support\Str;

/** Un módulo de negocio vacío: provider, permisos, rutas, rastro y textos. */
class MakeModule extends Command implements PromptsForMissingInput
{
    use GeneratesFiles;

    protected $signature = 'make:module
        {name : El módulo, en inglés: Billing}
        {--es= : Su nombre en pantalla: Facturación}
        {--icon= : Su icono en el menú, de lucide.dev: lucide-receipt}';

    protected $description = 'Crea un módulo en app/Modules y lo registra';

    public function handle(): int
    {
        $written = $this->generate(function (Draft $draft): void {
            $module = new ModuleGenerator($this->argument('name'));

            $module->generate(
                $draft,
                $this->askFor('es', '¿Cómo se llama en pantalla?', 'Facturación', Str::headline($module->name)),
                $this->askFor('icon', '¿Qué icono lleva en el menú?', 'lucide-receipt', 'lucide-box', ModuleGenerator::checkIcon(...)),
            );
        });

        if (! $written) {
            return self::FAILURE;
        }

        $this->components->info("El módulo no tiene pantallas todavía: php artisan make:crud {$this->argument('name')}");

        return self::SUCCESS;
    }

    /** @return array<string, array{string, string}> */
    protected function promptForMissingArgumentsUsing(): array
    {
        return ['name' => ['¿Qué módulo? En inglés, con mayúscula inicial', 'Billing']];
    }
}
