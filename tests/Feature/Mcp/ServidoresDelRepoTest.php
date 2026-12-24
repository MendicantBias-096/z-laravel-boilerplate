<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Lo que `.mcp.json` arranca en la máquina de cada quien que clona. */
class ServidoresDelRepoTest extends TestCase
{
    /** Un token que nadie tiene es un aviso de error en cada sesión. */
    public function test_no_server_asks_for_a_token_or_runs_an_unpinned_package(): void
    {
        $file = File::get(base_path('.mcp.json'));

        $this->assertStringNotContainsString('${', $file);
        $this->assertStringNotContainsString('npx', $file);
        $this->assertStringNotContainsString('@latest', $file);
    }
}
