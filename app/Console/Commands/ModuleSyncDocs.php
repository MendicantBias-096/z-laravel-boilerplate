<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Arch\ModuleReadme;
use Illuminate\Console\Command;

/** Pone al día la zona generada del README de cada módulo (R4). */
class ModuleSyncDocs extends Command
{
    protected $signature = 'module:sync-docs {module? : Solo este, por ejemplo Billing}';

    protected $description = 'Escribe en el README de cada módulo sus contratos, eventos, tablas y dependencias';

    public function handle(): int
    {
        $module = $this->argument('module') ?? '*';
        $folders = glob(base_path("app/Modules/{$module}"), GLOB_ONLYDIR) ?: [];

        if ($folders === []) {
            $this->components->error("No existe app/Modules/{$module}.");

            return self::FAILURE;
        }

        foreach ($folders as $folder) {
            $readme = new ModuleReadme($folder);
            $wasCurrent = $readme->isCurrent();
            $readme->write();
            $this->components->twoColumnDetail(basename($folder), $wasCurrent ? 'ya estaba al día' : '<fg=green>escrito</>');
        }

        return self::SUCCESS;
    }
}
