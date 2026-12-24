<?php

declare(strict_types=1);

namespace App\Modules\Platform\Livewire\Settings;

use App\Modules\Platform\Actions\SaveBrand;
use App\Modules\Platform\Data\BrandData;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Services\Brand;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use TallStackUi\Traits\Interactions;

class SystemForm extends Component
{
    use Interactions, WithFileUploads;

    public string $app_name = '';

    public string $app_short_name = '';

    /** @var TemporaryUploadedFile|null */
    public $logo;

    /** @var TemporaryUploadedFile|null */
    public $favicon;

    public function mount(): void
    {
        $this->authorize('platform.settings.manage');

        $this->app_name = Brand::name();
        $this->app_short_name = Setting::get('app_short_name', '');
    }

    /** Un archivo que no vale se dice al elegirlo, no al guardar. */
    public function updated(string $property): void
    {
        if (in_array($property, ['logo', 'favicon'], true)) {
            $this->validateOnly($property);
        }
    }

    public function save(SaveBrand $save): void
    {
        $this->authorize('platform.settings.manage');

        $this->validate();

        $actor = auth()->user();
        assert($actor !== null);

        $save->handle($actor, new BrandData($this->app_name, $this->app_short_name, $this->logo, $this->favicon));

        $this->reset('logo', 'favicon');

        $this->dispatch('system-updated',
            name: Brand::shortName(),
            logoUrl: Brand::logoUrl(),
            faviconUrl: Brand::iconUrl(),
        );

        $this->toast()->success(__('platform::settings.system_updated'), __('platform::settings.system_saved'))->send();
    }

    /**
     * Sin SVG: puede traer código, y se sirve desde el mismo dominio.
     *
     * @return array<string, list<string>>
     */
    protected function rules(): array
    {
        return [
            'app_name' => ['required', 'string', 'max:100'],
            'app_short_name' => ['nullable', 'string', 'max:20'],
            'logo' => ['nullable', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'favicon' => ['nullable', 'mimes:png,jpg,jpeg,webp', 'max:512'],
        ];
    }

    public function render(): Factory|View
    {
        return view('platform::settings._system-form');
    }
}
