<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <x-slot name="heading">{{ $service->name }}</x-slot>
            <x-slot name="description">{{ $service->plant->client->name }} · {{ $service->plant->name }}</x-slot>

            @if ($lifting)
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <x-filament::badge color="{{ $lifting->status->value === 'draft' ? 'gray' : 'success' }}">
                        {{ $lifting->status->getLabel() }}
                    </x-filament::badge>
                    <span>Revisión {{ $lifting->revision }}</span>
                    <span>Última versión del borrador: {{ $lifting->draft_version }}</span>
                </div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">
                    No existe un borrador. Complete los datos y guarde para crear el levantamiento inicial.
                </p>
            @endif
        </x-filament::section>

        {{ $this->form }}

        @if ($this->liftingStatus === 'draft' || $this->liftingId === null)
            <div class="flex flex-wrap justify-end gap-3">
                @if ($this->liftingId === null)
                    <x-filament::button wire:click="createDraft" icon="heroicon-m-document-plus">
                        Guardar borrador
                    </x-filament::button>
                @else
                    <x-filament::button wire:click="saveDraft" icon="heroicon-m-check">
                        Guardar cambios
                    </x-filament::button>
                @endif
            </div>
        @else
            <x-filament::section>
                <x-slot name="heading">Cantidades congeladas de la revisión {{ $lifting->revision }}</x-slot>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="text-left"><th class="py-2">Código KP</th><th>Material</th><th>Grupo</th><th>Tipo</th><th>Unidad</th><th class="text-right">Cantidad</th></tr></thead>
                        <tbody>
                            @foreach ($lifting->lines->where('revision', $lifting->revision) as $line)
                                <tr class="border-t border-gray-200 dark:border-gray-700">
                                    <td class="py-2">{{ $line->material_code_snapshot }}</td>
                                    <td>{{ $line->material_name_snapshot }}</td>
                                    <td>{{ $line->material_group_name_snapshot }}</td>
                                    <td>{{ $line->material_type_snapshot }}</td>
                                    <td>{{ $line->unit_name_snapshot }} ({{ $line->unit_symbol_snapshot }})</td>
                                    <td class="text-right tabular-nums">{{ $line->quantity }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
