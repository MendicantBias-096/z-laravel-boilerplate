<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Tools\GetMenuStructureTool;
use App\Mcp\Tools\ListPermissionsTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Boilerplate')]
#[Version('1.0.0')]
#[Instructions('Introspection server for the Laravel Boilerplate. Answers what is only known once every module has booted: the permissions they all declare, and the sidebar menu. For the modules themselves, read app/Modules/*/README.md.')]
class BoilerplateServer extends Server
{
    protected array $tools = [
        ListPermissionsTool::class,
        GetMenuStructureTool::class,
    ];

    protected array $resources = [];

    protected array $prompts = [];
}
