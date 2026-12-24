<?php

declare(strict_types=1);

namespace App\Modules\Platform\Tests\Unit;

use App\Modules\Platform\Actions\SaveBrand;
use App\Modules\Platform\Data\BrandData;
use App\Modules\Platform\Models\Setting;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\Events\ForgettingKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class SaveBrandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_a_new_logo_gets_another_address_and_the_old_file_goes_away(): void
    {
        $actor = $this->createAdmin();

        $this->save($actor, UploadedFile::fake()->image('logo.png'));
        $first = Setting::get('logo_path');
        $this->save($actor, UploadedFile::fake()->image('logo.png'));
        $second = Setting::get('logo_path');

        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first)->assertExists($second);
    }

    public function test_saving_only_the_name_keeps_the_logo(): void
    {
        $actor = $this->createAdmin();
        $this->save($actor, UploadedFile::fake()->image('logo.png'));
        $logo = Setting::get('logo_path');

        $this->save($actor);

        $this->assertSame($logo, Setting::get('logo_path'));
        Storage::disk('public')->assertExists($logo);
    }

    public function test_the_extension_comes_from_the_content_and_not_from_the_name(): void
    {
        $image = UploadedFile::fake()->image('logo.png');

        $this->save($this->createAdmin(), new UploadedFile($image->getRealPath(), 'logo.html', test: true));

        $this->assertStringEndsWith('.png', Setting::get('logo_path'));
    }

    public function test_a_save_that_fails_keeps_the_previous_brand(): void
    {
        $actor = $this->createAdmin();
        $this->save($actor, UploadedFile::fake()->image('logo.png'), name: 'Antes');
        $logo = Setting::get('logo_path');

        Setting::saving(function (Setting $setting): void {
            throw_if($setting->key === 'favicon_path', RuntimeException::class);
        });

        $this->assertThrows(
            fn () => $this->save($actor, UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.png'), 'Después'),
            RuntimeException::class,
        );

        $this->assertSame('Antes', Setting::get('app_name'));
        $this->assertSame([$logo], Storage::disk('public')->allFiles());
    }

    public function test_a_failure_after_the_commit_leaves_both_files_in_place(): void
    {
        $actor = $this->createAdmin();
        $this->save($actor, UploadedFile::fake()->image('logo.png'));
        $cached = Setting::get('logo_path');

        Event::listen(ForgettingKey::class, fn (ForgettingKey $event) => throw_if(
            $event->key === 'setting:logo_path',
            RuntimeException::class,
        ));

        $this->assertThrows(
            fn () => $this->save($actor, UploadedFile::fake()->image('logo.png')),
            RuntimeException::class,
        );

        $saved = Setting::query()->where('key', 'logo_path')->value('value');
        $this->assertNotSame($cached, $saved);
        Storage::disk('public')->assertExists([$cached, $saved]);
    }

    public function test_it_refuses_an_actor_without_permission(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->save($this->createUser());
    }

    private function save(mixed $actor, ?UploadedFile $logo = null, ?UploadedFile $favicon = null, string $name = 'Acme'): void
    {
        app(SaveBrand::class)->handle($actor, new BrandData($name, 'Acme', $logo, $favicon));
    }
}
