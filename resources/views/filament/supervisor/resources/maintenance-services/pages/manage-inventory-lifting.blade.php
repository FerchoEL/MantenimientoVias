<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <x-slot name="heading">{{ $service->name }}</x-slot>
            <x-slot name="description">{{ $service->plant->client->name }} · {{ $service->plant->name }}</x-slot>

            @if ($lifting)
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <x-filament::badge :color="match ($lifting->status->value) {'draft' => 'gray', 'submitted' => 'info', 'changes_requested' => 'warning', 'approved' => 'success', default => 'gray'}">
                        {{ $lifting->status->getLabel() }}
                    </x-filament::badge>
                    <span>Revisión {{ $lifting->revision }}</span>
                    <span class="text-gray-500 dark:text-gray-400">Versión {{ $lifting->draft_version }}</span>
                </div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">
                    Aún no hay un borrador. Agregue el primer conteo para iniciar el levantamiento.
                </p>
            @endif
        </x-filament::section>

        @if ($lifting?->status === \App\InventoryLiftingStatus::ChangesRequested && $returnEvent)
            <x-filament::section>
                <x-slot name="heading">Correcciones solicitadas · Revisión {{ $lifting->revision }}</x-slot>
                <p class="whitespace-pre-line text-sm">{{ $returnEvent->comment }}</p>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ $returnEvent->actor->name }} · {{ $returnEvent->created_at->format('d/m/Y H:i') }}</p>
                <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">La revisión enviada no cambia. Inicie una revisión nueva para corregir las cantidades.</p>
            </x-filament::section>
        @endif

        @if ($this->liftingStatus === 'draft' || $this->liftingId === null)
            <x-filament::section>
                <x-slot name="heading">Datos del levantamiento</x-slot>
                <x-slot name="description">La cantidad cero es válida; una partida omitida no se considera cero.</x-slot>
                {{ $this->form }}
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Materiales capturados</x-slot>
                <x-slot name="description">Cada material aparece una sola vez. Si registra otro conteo del mismo material, su cantidad se consolida.</x-slot>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[680px] text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-3 py-3">Código KP</th>
                                <th class="px-3 py-3">Material</th>
                                <th class="px-3 py-3">Unidad</th>
                                <th class="px-3 py-3 text-right">Cantidad consolidada</th>
                                <th class="px-3 py-3">Observaciones</th>
                                <th class="px-3 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse (array_values($data['lines'] ?? []) as $index => $line)
                                @php($material = $materialsById[(int) $line['material_id']] ?? null)
                                <tr wire:key="lifting-material-{{ $line['material_id'] }}" class="align-top">
                                    <td class="whitespace-nowrap px-3 py-3 font-semibold">{{ $material?->code ?? '—' }}</td>
                                    <td class="px-3 py-3">{{ $material?->name ?? 'Material no disponible' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-gray-600 dark:text-gray-300">{{ $material?->unit?->name }}@if ($material?->unit?->symbol) ({{ $material->unit->symbol }})@endif</td>
                                    <td class="px-3 py-3 text-right font-mono tabular-nums">
                                        @if ($editingLineIndex === $index)
                                            <input aria-label="Cantidad física" type="text" inputmode="decimal" wire:model="editCountData.quantity" class="w-32 rounded-lg border-gray-300 bg-white text-right text-sm shadow-sm dark:border-gray-600 dark:bg-gray-900">
                                        @else
                                            {{ $line['quantity'] }}
                                        @endif
                                    </td>
                                    <td class="min-w-48 px-3 py-3 text-gray-600 dark:text-gray-300">
                                        @if ($editingLineIndex === $index)
                                            <textarea aria-label="Observación del conteo" wire:model="editCountData.observations" rows="2" class="w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-gray-600 dark:bg-gray-900"></textarea>
                                        @else
                                            <span class="whitespace-pre-line">{{ $line['observations'] ?: '—' }}</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right">
                                        @if ($editingLineIndex === $index)
                                            <div class="flex justify-end gap-2">
                                                <x-filament::button size="sm" wire:click="saveEditedCount">Guardar</x-filament::button>
                                                <x-filament::button size="sm" color="gray" wire:click="cancelEditingCount">Cancelar</x-filament::button>
                                            </div>
                                        @else
                                            <div class="flex justify-end gap-2">
                                                <x-filament::button size="sm" color="gray" wire:click="beginEditingCount({{ $index }})">Editar</x-filament::button>
                                                <x-filament::button size="sm" color="danger" wire:click="removeCount({{ $index }})" wire:confirm="¿Eliminar este material del borrador?">Eliminar</x-filament::button>
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-3 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Todavía no hay materiales. Use «Agregar conteo» para comenzar.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-gray-500 dark:text-gray-400">Los cambios de cantidades se guardan en el borrador con cada acción.</p>
                <div class="flex flex-wrap justify-end gap-3">
                    @if ($this->liftingId === null)
                        <x-filament::button color="gray" wire:click="createDraft" icon="heroicon-m-document-plus">Guardar borrador</x-filament::button>
                    @else
                        <x-filament::button color="gray" wire:click="saveDraft" icon="heroicon-m-check">Guardar borrador</x-filament::button>
                    @endif
                </div>
            </div>
        @else
            <x-filament::section>
                <x-slot name="heading">Cantidades de la revisión {{ $lifting->revision }}</x-slot>
                <x-slot name="description">Esta información está en modo de consulta y no admite cambios.</x-slot>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[680px] text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-3 py-3">Código KP</th><th class="px-3 py-3">Material</th><th class="px-3 py-3">Grupo</th><th class="px-3 py-3">Tipo</th><th class="px-3 py-3">Unidad</th><th class="px-3 py-3 text-right">Cantidad</th><th class="px-3 py-3">Observaciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($lifting->lines->where('revision', $lifting->revision) as $line)
                                <tr class="align-top">
                                    <td class="whitespace-nowrap px-3 py-3 font-semibold">{{ $line->material_code_snapshot }}</td>
                                    <td class="px-3 py-3">{{ $line->material_name_snapshot }}</td>
                                    <td class="px-3 py-3">{{ $line->material_group_name_snapshot }}</td>
                                    <td class="px-3 py-3">{{ $line->material_type_snapshot }}</td>
                                    <td class="whitespace-nowrap px-3 py-3">{{ $line->unit_name_snapshot }} ({{ $line->unit_symbol_snapshot }})</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right font-mono tabular-nums">{{ $line->quantity }}</td>
                                    <td class="px-3 py-3 whitespace-pre-line text-gray-600 dark:text-gray-300">{{ $line->observations ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
