<?php

declare(strict_types=1);

namespace App\Modules\Platform\Tests\Feature\Settings;

use App\Modules\Platform\Livewire\Settings\SystemForm;
use App\Modules\Platform\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** El nombre, el logo y el icono que se guardan en Ajustes salen en toda la app. */
class BrandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_only_who_manages_the_settings_sees_the_form(): void
    {
        $this->actingAs($this->createAdmin())->get(route('settings'))
            ->assertOk()
            ->assertSeeLivewire(SystemForm::class);

        $this->actingAs($this->createUser())->get(route('settings'))
            ->assertOk()
            ->assertDontSeeLivewire(SystemForm::class);
    }

    public function test_the_uploaded_brand_shows_inside_at_sign_in_and_on_the_public_page(): void
    {
        Livewire::actingAs($this->createAdmin())->test(SystemForm::class)
            ->set('app_name', 'Pérez & Hijos')
            ->set('logo', UploadedFile::fake()->image('logo.png', 512, 512))
            ->set('favicon', UploadedFile::fake()->image('icon.png', 256, 256))
            ->call('save')
            ->assertHasNoErrors();

        $logo = Storage::disk('public')->url(Setting::get('logo_path'));
        $icon = '<link rel="icon" href="'.Storage::disk('public')->url(Setting::get('favicon_path')).'">';

        foreach ([route('dashboard'), route('home')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('src="'.$logo.'"', false)
                ->assertSee($icon, false)
                ->assertSee('Pérez & Hijos')
                ->assertSee('<title>Pérez &amp; Hijos', false);
        }

        auth()->logout();

        foreach ([$this->get(route('login'))->getContent(), Blade::render('<x-layouts.guest-classic />')] as $html) {
            $this->assertStringContainsString('src="'.$logo.'"', $html);
            $this->assertStringContainsString($icon, $html);
            $this->assertStringContainsString('<title>Pérez &amp; Hijos</title>', $html);
        }
    }

    public function test_a_logo_the_disk_rejects_is_not_reported_as_saved(): void
    {
        Setting::set('logo_path', 'anterior.png');
        $form = Livewire::actingAs($this->createAdmin())->test(SystemForm::class)
            ->set('app_name', 'Otro nombre')
            ->set('logo', UploadedFile::fake()->image('logo.png'));

        Storage::disk('public')->makeDirectory('logo');
        chmod(Storage::disk('public')->path('logo'), 0555);

        $this->assertThrows(fn () => $form->call('save'), RuntimeException::class);

        $this->assertSame('anterior.png', Setting::get('logo_path'));
        $this->assertNull(Setting::get('app_name'));
    }

    public function test_a_project_without_a_brand_uses_the_icon_it_ships_with(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('<link rel="icon" href="'.asset('favicon.ico').'">', false);

        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));
    }

    public function test_a_file_that_is_not_an_accepted_image_is_refused_when_it_is_chosen(): void
    {
        $form = Livewire::actingAs($this->createAdmin())->test(SystemForm::class);

        foreach (['logo.svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>', 'logo.pdf' => '%PDF-1.4'] as $name => $content) {
            $form->set('logo', UploadedFile::fake()->createWithContent($name, $content))
                ->assertHasErrors('logo')
                ->assertSee('png, jpg, jpeg, webp');
        }
    }
}
