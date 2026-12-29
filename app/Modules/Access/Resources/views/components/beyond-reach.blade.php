@props(['title', 'permissions' => []])

{{-- Quien edita no puede asignar ni quitar algo de lo que hay aquí, así que no se guarda. --}}
@if ($permissions !== [])
    <div role="status" class="mb-4 flex items-start gap-3 rounded-lg border border-amber-400/40 bg-amber-50 px-4 py-3 dark:border-amber-600/40 dark:bg-amber-950/30">
        @svg('lucide-lock', 'mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400', ['aria-hidden' => 'true'])
        <div>
            <p class="text-sm font-semibold text-amber-900 dark:text-amber-200">{{ $title }}</p>
            <p class="text-xs text-amber-800 dark:text-amber-300/80">
                {{ __('access::roles.beyond_reach', ['permissions' => \App\Modules\Access\Services\PermissionCatalog::summary($permissions)]) }}
            </p>
        </div>
    </div>
@endif
