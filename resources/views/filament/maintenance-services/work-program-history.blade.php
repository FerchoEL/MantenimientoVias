@php
    $labels = ['quantity' => 'Cantidad programada', 'notes' => 'Observaciones', 'sort_order' => 'Orden', 'concept_name' => 'Concepto', 'suboption_name' => 'Subopción', 'unit_symbol' => 'Unidad', 'track_id' => 'Vía', 'track_section_id' => 'Tramo', 'track_switch_id' => 'Cambio de vía', 'status' => 'Estado'];
    $operation = ['activated' => 'Activación', 'item_reprogrammed' => 'Reprogramación', 'item_cancelled' => 'Cancelación', 'administrative_update' => 'Actualización administrativa', 'completed' => 'Finalización'];
    $value = function (string $field, mixed $value): string {
        if ($value === null || $value === '') {
            return 'Sin registro';
        }

        if (is_array($value)) {
            return 'Información registrada';
        }

        if (str_ends_with($field, '_id')) {
            return 'Referencia histórica #'.$value;
        }

        return match ((string) $value) {
            'planned' => 'Vigente',
            'cancelled' => 'Cancelada',
            default => (string) $value,
        };
    };
@endphp
<div class="space-y-5">
    <div class="rounded-lg bg-gray-50 p-4 text-sm dark:bg-gray-800">
        <div class="font-semibold">{{ $service->name }}</div>
        <div class="text-gray-600 dark:text-gray-300">{{ $program->status->getLabel() }} · Revisión {{ $program->revision }}</div>
    </div>
    @forelse ($events as $event)
        @php
            $before = $event->before_values ?? [];
            $after = $event->after_values ?? [];
            $changes = collect(array_unique(array_merge(array_keys($before), array_keys($after))))
                ->filter(fn ($key) => array_key_exists($key, $labels) && ($before[$key] ?? null) !== ($after[$key] ?? null));
            $activationItems = collect($after['items'] ?? []);
            $activationQuantities = $activationItems
                ->groupBy(fn (array $item): string => filled($item['unit_symbol'] ?? null) ? $item['unit_symbol'] : 'Sin unidad')
                ->map(fn ($items, string $unit): string => number_format((float) $items->sum('quantity'), 2, '.', ',').' '.$unit)
                ->values()
                ->join(' · ');
        @endphp
        <section class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div class="font-semibold">{{ $operation[$event->operation] ?? $event->operation }}</div>
                    <div class="text-sm text-gray-600 dark:text-gray-300">
                        {{ $event->item?->concept_name ?? 'Programa de trabajo' }} · {{ $event->created_at?->format('d/m/Y H:i') ?? 'No registrado' }} · {{ $event->creator?->name ?? 'No registrado' }}
                    </div>
                </div>
                <span class="rounded bg-gray-100 px-2 py-1 text-xs dark:bg-gray-700">
                    {{ $event->revision === null ? 'Actualización administrativa' : 'Revisión '.$event->revision }}
                </span>
            </div>
            @if ($event->reason)
                <p class="mt-3 text-sm"><span class="font-medium">Motivo:</span> {{ $event->reason }}</p>
            @endif
            @if ($event->operation === 'activated')
                <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">
                    Activación inicial registrada: {{ $activationItems->count() }} {{ $activationItems->count() === 1 ? 'partida' : 'partidas' }}.
                    @if ($activationQuantities)
                        Cantidades programadas: {{ $activationQuantities }}.
                    @endif
                </p>
            @elseif ($changes->isNotEmpty())
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-left text-gray-600 dark:text-gray-300">
                            <tr><th class="pr-3">Campo</th><th class="pr-3">Antes</th><th>Después</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($changes as $field)
                                <tr class="border-t border-gray-100 dark:border-gray-700">
                                    <td class="py-2 pr-3 font-medium">{{ $labels[$field] }}</td>
                                    <td class="py-2 pr-3">{{ $value($field, $before[$field] ?? null) }}</td>
                                    <td class="py-2">{{ $value($field, $after[$field] ?? null) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">No hay valores comparables para este evento.</p>
            @endif
        </section>
    @empty
        <p class="rounded-lg border border-dashed border-gray-300 p-5 text-sm text-gray-600 dark:border-gray-700 dark:text-gray-300">Este programa no tiene eventos históricos registrados.</p>
    @endforelse
</div>
