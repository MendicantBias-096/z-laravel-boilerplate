<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\BoilerplateServer;
use App\Mcp\Tools\GetMenuStructureTool;
use App\Mcp\Tools\ListPermissionsTool;
use Tests\TestCase;

/**
 * Lo que contestan, no solo que contesten: una herramienta que responde «no hay
 * nada» empuja al agente a crear lo que ya existe (ZBLP-55).
 */
class IntrospectionToolsTest extends TestCase
{
    public function test_list_permissions_names_what_every_module_declares(): void
    {
        BoilerplateServer::tool(ListPermissionsTool::class)
            ->assertOk()
            ->assertSee(['access.users.view', 'platform.settings.manage', 'Administrador']);
    }

    public function test_get_menu_structure_names_the_screens(): void
    {
        BoilerplateServer::tool(GetMenuStructureTool::class)
            ->assertOk()
            ->assertSee(['access.users.index', 'access.roles.index']);
    }
}
