<x-filament-panels::page>
    <div class="grid gap-6">
        <x-filament::section
            heading="Materiales de la Planta"
            description="Administra qué materiales del catálogo global pueden utilizarse en esta Planta."
        >
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div class="rounded-lg bg-gray-50 p-4 dark:bg-white/5">
                    <dt class="font-medium text-gray-500 dark:text-gray-400">Cliente</dt>
                    <dd class="mt-1 text-base font-semibold text-gray-950 dark:text-white">{{ $plant->client->name }}</dd>
                </div>
                <div class="rounded-lg bg-gray-50 p-4 dark:bg-white/5">
                    <dt class="font-medium text-gray-500 dark:text-gray-400">Planta</dt>
                    <dd class="mt-1 text-base font-semibold text-gray-950 dark:text-white">{{ $plant->name }}</dd>
                </div>
            </dl>
        </x-filament::section>

        <section class="grid gap-4 sm:grid-cols-3" aria-label="Resumen de materiales">
            <article class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Catálogo global</p>
                <p class="mt-2 text-3xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $totalMaterials }}</p>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Materiales registrados en el catálogo.</p>
            </article>
            <article class="rounded-xl border border-success-200 bg-success-50 p-5 shadow-sm dark:border-success-900/60 dark:bg-success-950/20">
                <p class="text-sm font-medium text-success-700 dark:text-success-300">Habilitados</p>
                <p class="mt-2 text-3xl font-semibold tracking-tight text-success-700 dark:text-success-300">{{ $enabledMaterials }}</p>
                <p class="mt-1 text-xs text-success-700/80 dark:text-success-300/80">Disponibles localmente para la Planta.</p>
            </article>
            <article class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Deshabilitados localmente</p>
                <p class="mt-2 text-3xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $disabledMaterials }}</p>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Asociaciones históricas sin disponibilidad local.</p>
            </article>
        </section>

        <div class="rounded-xl border border-gray-200 bg-white p-2 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="flex flex-col gap-2 sm:flex-row" role="tablist" aria-label="Vista de materiales">
                <button
                    type="button"
                    wire:click="setViewMode('catalog')"
                    @class([
                        'min-h-11 rounded-lg px-4 py-2 text-left text-sm font-semibold transition sm:text-center',
                        'bg-primary-600 text-white shadow-sm' => $viewMode === 'catalog',
                        'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800' => $viewMode !== 'catalog',
                    ])
                    aria-selected="{{ $viewMode === 'catalog' ? 'true' : 'false' }}"
                    role="tab"
                >Catálogo general</button>
                <button
                    type="button"
                    wire:click="setViewMode('enabled')"
                    @class([
                        'min-h-11 rounded-lg px-4 py-2 text-left text-sm font-semibold transition sm:text-center',
                        'bg-primary-600 text-white shadow-sm' => $viewMode === 'enabled',
                        'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800' => $viewMode !== 'enabled',
                    ])
                    aria-selected="{{ $viewMode === 'enabled' ? 'true' : 'false' }}"
                    role="tab"
                >Habilitados en Planta</button>
            </div>
        </div>

        {{ $this->table }}

        <aside class="sticky bottom-4 z-10 rounded-xl border border-gray-200 bg-white p-4 shadow-lg dark:border-gray-700 dark:bg-gray-900" aria-live="polite">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div class="grid gap-1 text-sm sm:grid-cols-3 sm:gap-x-6">
                    <p><span class="font-semibold text-success-700 dark:text-success-300">{{ $this->enablingChangesCount() }}</span> por habilitar</p>
                    <p><span class="font-semibold text-warning-700 dark:text-warning-300">{{ $this->disablingChangesCount() }}</span> por deshabilitar</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">{{ count($pendingChanges) }}</span> cambios pendientes</p>
                </div>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <x-filament::button
                        type="button"
                        color="gray"
                        wire:click="discardChanges"
                        wire:confirm="¿Descartar todos los cambios pendientes?"
                        :disabled="$pendingChanges === []"
                    >Descartar</x-filament::button>
                    <x-filament::button
                        type="button"
                        wire:click="saveChanges"
                        wire:confirm="{{ $this->changesSummary() }}"
                        :disabled="$pendingChanges === []"
                    >Guardar cambios</x-filament::button>
                </div>
            </div>
        </aside>
    </div>
</x-filament-panels::page>
