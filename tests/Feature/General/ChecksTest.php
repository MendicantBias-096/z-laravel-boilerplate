<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Los hooks se prueban en un repo aparte, con el Pint de verdad: que el archivo
 * exista no dice que git lo llame.
 */
class ChecksTest extends TestCase
{
    private string $repo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repo = sys_get_temp_dir().'/hooks-'.uniqid();
        File::makeDirectory($this->repo.'/scripts', recursive: true);
        File::copyDirectory(base_path('.githooks'), $this->repo.'/.githooks');
        File::copy(base_path('pint.json'), $this->repo.'/pint.json');
        symlink(base_path('vendor'), $this->repo.'/vendor');

        foreach (['check.sh', 'install-hooks.sh'] as $script) {
            File::copy(base_path("scripts/{$script}"), "{$this->repo}/scripts/{$script}");
        }

        // `arch-lint.sh` pide el repo entero: aquí solo se prueba que lo llaman.
        File::put($this->repo.'/scripts/arch-lint.sh', "#!/usr/bin/env bash\necho \"\$@\" > linted\n");
        $this->shell('chmod +x scripts/*.sh .githooks/*');
        $this->shell('git init -q && git config user.name Test && git config user.email test@example.com');
    }

    protected function tearDown(): void
    {
        unlink($this->repo.'/vendor');
        File::deleteDirectory($this->repo);

        parent::tearDown();
    }

    public function test_a_commit_with_unformatted_code_is_stopped(): void
    {
        $this->shell('scripts/install-hooks.sh');
        File::put($this->repo.'/Ugly.php', "<?php\nclass   Ugly { function a( ){return 1 ;} }\n");

        $commit = $this->shell('git add Ugly.php && git commit -qm x');

        $this->assertFalse($commit->successful());
        $this->assertStringContainsString('✗ pint', $commit->output().$commit->errorOutput());
        $this->assertFalse($this->shell('git rev-parse -q --verify HEAD')->successful());
    }

    public function test_a_commit_with_formatted_code_goes_through(): void
    {
        $this->shell('scripts/install-hooks.sh');
        File::put($this->repo.'/Tidy.php', "<?php\n\ndeclare(strict_types=1);\n\nclass Tidy {}\n");

        $commit = $this->shell('git add Tidy.php && git commit -qm x');

        $this->assertTrue($commit->successful(), $commit->output().$commit->errorOutput());
        $this->assertStringContainsString('--files=Tidy.php', File::get($this->repo.'/linted'));
    }

    /** El arreglo se quedó en disco: el commit llevaría la versión sin formato. */
    public function test_a_file_with_changes_left_out_of_the_commit_is_stopped(): void
    {
        $this->shell('scripts/install-hooks.sh');
        File::put($this->repo.'/Tidy.php', "<?php\nclass   Tidy { }\n");
        $this->shell('git add Tidy.php');
        File::put($this->repo.'/Tidy.php', "<?php\n\ndeclare(strict_types=1);\n\nclass Tidy {}\n");

        $commit = $this->shell('git commit -qm x');

        $this->assertFalse($commit->successful());
        $this->assertStringContainsString('git add Tidy.php', $commit->output().$commit->errorOutput());
    }

    /** Pint se los salta cuando corre entero, y con la ruta escrita los miraba. */
    public function test_what_a_package_publishes_is_not_formatted(): void
    {
        $this->shell('scripts/install-hooks.sh');
        File::ensureDirectoryExists($this->repo.'/lang/vendor/ui');
        File::put($this->repo.'/lang/vendor/ui/es.php', "<?php\nreturn   [ ];\n");
        File::put($this->repo.'/page.blade.php', "<div>{{   \$x }}</div>\n");

        $commit = $this->shell('git add lang page.blade.php && git commit -qm x');

        $this->assertTrue($commit->successful(), $commit->output().$commit->errorOutput());
    }

    public function test_what_failed_in_the_host_is_not_lost_when_ddev_is_stopped(): void
    {
        File::put($this->repo.'/scripts/arch-lint.sh', "#!/usr/bin/env bash\nexit 1\n");
        File::makeDirectory($this->repo.'/bin');
        File::put($this->repo.'/bin/ddev', "#!/usr/bin/env bash\nexit 1\n");
        // Una máquina con DDEV y sin PHP; BASH_ENV devolvería el del contenedor.
        $this->shell('chmod +x bin/ddev; for t in bash env git dirname mktemp rm sed grep; do ln -s "$(command -v $t)" bin/$t; done');
        $check = "BASH_ENV= IS_DDEV_PROJECT= PATH={$this->repo}/bin scripts/check.sh pint arch-lint";

        $this->assertSame(1, $this->shell($check)->exitCode());
        File::put($this->repo.'/scripts/arch-lint.sh', "#!/usr/bin/env bash\n");
        $this->assertSame(3, $this->shell($check)->exitCode());
    }

    public function test_the_hooks_of_the_machine_are_kept(): void
    {
        $this->shell('git config core.hooksPath /home/someone/.git-hooks');

        $this->shell('scripts/install-hooks.sh');

        $this->assertSame('/home/someone/.git-hooks', trim($this->shell('git config core.hooksPath')->output()));
        $this->assertSame('true', trim($this->shell('git config hooks.chainLocal')->output()));
    }

    /** R37 pide `down()` a las migraciones, y con `--files` se lo pedía a todo. */
    public function test_arch_lint_applies_each_rule_only_to_its_files(): void
    {
        $lint = Process::path(base_path())->run('scripts/arch-lint.sh --rule=R37 --files=config/app.php');

        $this->assertTrue($lint->successful(), $lint->output());
    }

    /** Con un solo archivo, `grep` no escribe su nombre y la válvula se leía corrida. */
    public function test_a_valid_exception_passes_in_a_commit_of_one_file(): void
    {
        $file = 'app/Example'.getmypid().'.php';
        File::put(base_path($file), "<?php\n// arch-accepted".": R52 · tabla de conversiones · @someone\n");

        try {
            $lint = Process::path(base_path())->run("scripts/arch-lint.sh --rule=EXC --files={$file}");
        } finally {
            File::delete(base_path($file));
        }

        $this->assertTrue($lint->successful(), $lint->output());
    }

    public function test_ci_runs_every_check(): void
    {
        $steps = array_filter(explode("\n", $this->shell('scripts/check.sh --list')->output()));

        preg_match_all('/scripts\/check\.sh ([a-z -]+)|^\s+step: ([a-z-]+)$/m', File::get(base_path('.github/workflows/ci.yml')), $calls);

        $this->assertEqualsCanonicalizing(
            $steps,
            array_values(array_unique(array_filter(explode(' ', implode(' ', [...$calls[1], ...$calls[2]]))))),
        );
    }

    private function shell(string $command): ProcessResult
    {
        return Process::path($this->repo)
            ->env(['GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_CONFIG_SYSTEM' => '/dev/null'])
            ->run($command);
    }
}
