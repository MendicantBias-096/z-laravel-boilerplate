<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use App\Modules\Access\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BarraSuperiorTest extends TestCase
{
    use RefreshDatabase;

    /**
     * El rastro es lo único que dice en qué pantalla estás: la barra lo pinta
     * si la ruta lo declara, y si no, calla. Por eso se recorren las rutas y no
     * una lista escrita a mano: una pantalla nueva sin rastro sale aquí.
     */
    public function test_every_screen_says_where_you_are_in_the_top_bar_and_nowhere_else(): void
    {
        $this->actingAs($this->createAdmin());

        $screens = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RegisteredRoute $route): bool => in_array('GET', $route->methods(), true)
                && in_array('auth', $route->gatherMiddleware(), true)
                && $route->parameterNames() === []
                && $route->getName() !== null)
            ->mapWithKeys(fn (RegisteredRoute $route): array => [$route->getName() => (string) $this->get(route($route->getName()))->getContent()])
            ->filter(fn (string $html): bool => str_contains($html, 'id="page-header"'));

        $this->assertContains('access.users.index', $screens->keys());
        $this->assertContains('dashboard', $screens->keys());

        foreach ($screens as $name => $html) {
            $page = $this->page($html);

            $this->assertSame(1, $page->query('//header[@id="page-header"]//nav//*[@aria-current="page"]')->length, "{$name} no tiene rastro en la barra: decláralo en Routes/breadcrumbs.php de su módulo.");
            $this->assertSame(1, $page->query('//header[@id="page-header"]//h1')->length, "{$name} no tiene encabezado: un lector de pantalla no sabe cómo se llama.");
            $this->assertSame(0, $page->query('//main//nav[contains(translate(@aria-label, "B", "b"), "breadcrumb")]')->length, "{$name} repite el rastro dentro del contenido.");
        }
    }

    public function test_the_trail_of_a_record_names_it_and_links_to_its_list(): void
    {
        $this->actingAs($this->createAdmin());
        $user = User::factory()->create(['username' => 'persona']);

        $page = $this->page((string) $this->get(route('access.users.edit', $user))->getContent());

        $this->assertSame($user->name, trim((string) $page->query('//header//nav//*[@aria-current="page"]')->item(0)?->textContent));
        $this->assertSame(1, $page->query('//header//nav//a[@href="'.route('access.users.index').'"]')->length);
    }

    /**
     * La barra se repinta al guardar el perfil, en una petición de Livewire
     * que ya no sabe qué ruta se está viendo. Sin `wire:ignore`, el rastro
     * desaparece hasta recargar.
     */
    public function test_repainting_the_bar_does_not_touch_the_trail(): void
    {
        $this->actingAs($this->createAdmin());

        $page = $this->page((string) $this->get(route('dashboard'))->getContent());

        $this->assertSame(1, $page->query('//header//*[@*[name()="wire:ignore"]]//*[@aria-current="page"]')->length);
    }

    private function page(string $html): DOMXPath
    {
        $document = new DOMDocument;
        // El HTML5 de la página trae etiquetas y atributos que libxml no conoce.
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($document);
    }
}
