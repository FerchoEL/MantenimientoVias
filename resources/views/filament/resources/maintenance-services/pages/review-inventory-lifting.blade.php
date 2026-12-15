<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <x-slot name="heading">{{ $service->name }}</x-slot>
            <x-slot name="description">{{ $service->plant->client->name }} · {{ $service->plant->name }}</x-slot>

            @if ($lifting)
                @php
                    $currentSubmission = $lifting->events->first(fn ($event) => $event->revision === $lifting->revision && $event->event === 'submitted');
                    $revisions = $lifting->lines->groupBy('revision')->sortKeysDesc();
                    $currentRevisionLines = $revisions->get($lifting->revision, collect());
                    $currentChangeRequest = $lifting->events->first(fn ($event) => $event->revision === $lifting->revision && $event->event === 'changes_requested');
                    $statusColor = match ($lifting->status->value) {'submitted' => 'info', 'changes_requested' => 'warning', 'approved' => 'success', default => 'gray'};
                @endphp

                <div class="mb-5 flex flex-wrap items-center gap-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                    <span class="text-sm font-medium text-gray-500 dark:text-gray-400">Estado de la revisión</span>
                    <x-filament::badge :color="$statusColor">{{ $lifting->status->getLabel() }}</x-filament::badge>
                    <span class="text-sm text-gray-600 dark:text-gray-300">Revisión {{ $lifting->revision }}</span>
                    @if ($lifting->status->value === 'submitted')
                        <span class="text-sm text-gray-500 dark:text-gray-400">Pendiente de decisión</span>
                    @endif
                </div>

                <dl class="grid grid-cols-1 gap-x-6 gap-y-4 text-sm sm:grid-cols-2 xl:grid-cols-3">
                    <div><dt class="font-medium text-gray-500 dark:text-gray-400">Supervisor creador</dt><dd class="mt-1">{{ $lifting->creator->name }}</dd></div>
                    <div><dt class="font-medium text-gray-500 dark:text-gray-400">Fecha del levantamiento</dt><dd class="mt-1">{{ $lifting->counted_at->format('d/m/Y') }}</dd></div>
                    <div><dt class="font-medium text-gray-500 dark:text-gray-400">Enviado por</dt><dd class="mt-1">{{ $currentSubmission?->actor?->name ?? 'Sin envío en esta revisión' }}</dd></div>
                    <div><dt class="font-medium text-gray-500 dark:text-gray-400">Fecha de envío</dt><dd class="mt-1">{{ $currentSubmission?->created_at?->format('d/m/Y H:i') ?? '—' }}</dd></div>
                    <div class="sm:col-span-2 xl:col-span-3">
                        <dt class="font-medium text-gray-500 dark:text-gray-400">Observaciones generales</dt>
                        <dd class="mt-1 whitespace-pre-line">{{ $lifting->observations ?: 'Sin observaciones' }}</dd>
                    </div>
                </dl>

                @if ($currentChangeRequest)
                    <div class="mt-5 rounded-lg border border-warning-300 bg-warning-50 p-4 text-sm text-warning-900 dark:border-warning-700 dark:bg-warning-950 dark:text-warning-100">
                        <p class="font-semibold">Motivo de devolución de esta revisión</p>
                        <p class="mt-1 whitespace-pre-line">{{ $currentChangeRequest->comment }}</p>
                        <p class="mt-2 text-xs">{{ $currentChangeRequest->actor->name }} · {{ $currentChangeRequest->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                @endif
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">Este Servicio todavía no tiene un levantamiento inicial.</p>
            @endif
        </x-filament::section>

        @if ($lifting)
            @if ($lifting->status->value === 'approved')
                <x-filament::section>
                    <x-slot name="heading">Aplicación al inventario del Servicio</x-slot>
                    <div class="space-y-4">
                        <div class="flex flex-wrap items-center gap-3">
                            <x-filament::badge :color="match ($materialization['state']) {'applied' => 'success', 'pending' => 'info', default => 'warning'}">
                                {{ match ($materialization['state']) {'applied' => 'Aplicado', 'pending' => 'Pendiente', default => 'Bloqueado'} }}
                            </x-filament::badge>
                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $materialization['message'] }}</p>
                        </div>

                        @if ($materialization['period'])
                            <p class="text-sm">Periodo: <span class="font-medium">{{ $materialization['period']->start_date->format('d/m/Y') }} – {{ $materialization['period']->end_date->format('d/m/Y') }}</span></p>
                        @endif

                        @if ($materialization['state'] === 'applied')
                            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                                <table class="w-full min-w-[560px] text-sm">
                                    <thead class="bg-gray-50 dark:bg-gray-800"><tr class="text-left text-xs font-semibold uppercase tracking-wide"><th class="px-3 py-3">Código KP</th><th class="px-3 py-3">Material</th><th class="px-3 py-3 text-right">Cantidad aplicada</th><th class="px-3 py-3">Fecha</th></tr></thead>
                                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                        @foreach ($materialization['lines'] as $row)
                                            <tr><td class="whitespace-nowrap px-3 py-3 font-semibold">{{ $row['line']->material_code_snapshot }}</td><td class="px-3 py-3">{{ $row['line']->material_name_snapshot }}</td><td class="whitespace-nowrap px-3 py-3 text-right font-mono tabular-nums">{{ $row['movement']?->quantity ?? $row['line']->quantity }}</td><td class="whitespace-nowrap px-3 py-3">{{ $row['movement']?->occurred_at?->format('d/m/Y') ?? $lifting->counted_at->format('d/m/Y') }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </x-filament::section>
            @endif

            @if ($currentSubmission)
                <x-filament::section>
                    <x-slot name="heading">Revisión enviada {{ $lifting->revision }}</x-slot>
                    <x-slot name="description">Snapshot congelado al enviar. Las cantidades se muestran para consulta.</x-slot>
                    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                        <table class="w-full min-w-[980px] text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-800">
                                <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-300">
                                    <th class="whitespace-nowrap px-3 py-3">Código KP</th>
                                    <th class="min-w-56 px-3 py-3">Material</th>
                                    <th class="px-3 py-3">Grupo</th>
                                    <th class="px-3 py-3">Tipo</th>
                                    <th class="px-3 py-3">Unidad</th>
                                    <th class="px-3 py-3 text-right">Cantidad</th>
                                    <th class="min-w-44 px-3 py-3">Habilitación local</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($currentRevisionLines as $line)
                                    @php
                                        $plantMaterial = $line->material->plantMaterials->first();
                                        $localState = match (true) {
                                            ! $line->material->is_active => 'Globalmente inactivo',
                                            $plantMaterial?->is_enabled === true => 'Habilitado en Planta',
                                            $plantMaterial !== null => 'Deshabilitado localmente',
                                            default => 'No agregado a la Planta',
                                        };
                                        $localStateColor = match (true) {
                                            ! $line->material->is_active => 'danger',
                                            $plantMaterial?->is_enabled === true => 'success',
                                            default => 'gray',
                                        };
                                    @endphp
                                    <tr class="align-top hover:bg-gray-50/70 dark:hover:bg-gray-800/50">
                                        <td class="whitespace-nowrap px-3 py-3 font-semibold">{{ $line->material_code_snapshot }}</td>
                                        <td class="px-3 py-3">{{ $line->material_name_snapshot }}@if ($line->observations)<p class="mt-1 whitespace-pre-line text-xs text-gray-500 dark:text-gray-400">{{ $line->observations }}</p>@endif</td>
                                        <td class="px-3 py-3">{{ $line->material_group_name_snapshot }}</td>
                                        <td class="px-3 py-3">{{ $line->material_type_snapshot }}</td>
                                        <td class="whitespace-nowrap px-3 py-3">{{ $line->unit_name_snapshot }} ({{ $line->unit_symbol_snapshot }})</td>
                                        <td class="whitespace-nowrap px-3 py-3 text-right font-mono tabular-nums">{{ $line->quantity }}</td>
                                        <td class="px-3 py-3"><x-filament::badge :color="$localStateColor">{{ $localState }}</x-filament::badge></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            @else
                <x-filament::section>
                    <x-slot name="heading">Sin revisión enviada vigente</x-slot>
                    <p class="text-sm text-gray-600 dark:text-gray-300">El estado actual no permite decidir esta captura. Las revisiones enviadas anteriores se conservan abajo.</p>
                </x-filament::section>
            @endif

            @if ($previousRevision !== null)
                <x-filament::section>
                    <x-slot name="heading">Diferencias de cantidades</x-slot>
                    <x-slot name="description">Revisión {{ $lifting->revision }} frente a la revisión {{ $previousRevision }}. Los materiales agregados o retirados aparecen con cero en la revisión donde no estaban.</x-slot>
                    @if ($lifting->status->value === 'draft')
                        <p class="mb-3 text-xs text-warning-700 dark:text-warning-300">La revisión vigente está en borrador; los cambios aún no se han enviado.</p>
                    @endif
                    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                        <table class="w-full min-w-[720px] text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-800">
                                <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-300">
                                    <th class="px-3 py-3">Código KP</th><th class="px-3 py-3">Material</th><th class="px-3 py-3 text-right">Rev. {{ $previousRevision }}</th><th class="px-3 py-3 text-right">Rev. {{ $lifting->revision }}</th><th class="px-3 py-3 text-right">Diferencia</th><th class="px-3 py-3">Cambio</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($comparisonLines as $line)
                                    <tr class="align-top">
                                        <td class="whitespace-nowrap px-3 py-3 font-semibold">{{ $line['code'] }}</td>
                                        <td class="px-3 py-3">{{ $line['name'] }}</td>
                                        <td class="whitespace-nowrap px-3 py-3 text-right font-mono tabular-nums">{{ $line['previous'] }}</td>
                                        <td class="whitespace-nowrap px-3 py-3 text-right font-mono tabular-nums">{{ $line['current'] }}</td>
                                        <td class="whitespace-nowrap px-3 py-3 text-right font-mono font-semibold tabular-nums">{{ $line['difference'] }}</td>
                                        <td class="px-3 py-3">{{ $line['change'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            @endif

            @if ($revisions->count() > 1)
                <x-filament::section>
                    <x-slot name="heading">Historial de revisiones</x-slot>
                    <div class="space-y-5">
                        @foreach ($revisions as $revisionNumber => $lines)
                            @continue((int) $revisionNumber === $lifting->revision)
                            @php($revisionEvents = $lifting->events->where('revision', (int) $revisionNumber)->sortBy('created_at'))
                            <div class="space-y-4 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                                <h3 class="font-semibold">Revisión {{ $revisionNumber }} · Histórica e inmutable</h3>
                                <div class="space-y-3">
                                    @foreach ($revisionEvents as $event)
                                        <div class="rounded-md bg-gray-50 p-3 text-sm dark:bg-gray-800">
                                            <p class="font-medium">{{ match ($event->event) {'submitted' => 'Enviada', 'changes_requested' => 'Devuelta', 'approved' => 'Aprobada', 'revision_opened' => 'Reabierta', default => $event->event} }} por {{ $event->actor->name }}</p>
                                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $event->created_at->format('d/m/Y H:i') }}</p>
                                            @if ($event->event === 'changes_requested' && $event->comment)
                                                <div class="mt-3 border-l-2 border-warning-500 pl-3">
                                                    <p class="text-xs font-semibold text-warning-700 dark:text-warning-300">Motivo de devolución · antecedente atendido</p>
                                                    <p class="mt-1 whitespace-pre-line">{{ $event->comment }}</p>
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                                    <table class="w-full min-w-[680px] text-sm">
                                        <thead class="bg-gray-50 dark:bg-gray-800"><tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-300"><th class="px-3 py-3">Código KP</th><th class="px-3 py-3">Material</th><th class="px-3 py-3">Tipo</th><th class="px-3 py-3">Unidad</th><th class="px-3 py-3 text-right">Cantidad</th><th class="px-3 py-3">Observaciones</th></tr></thead>
                                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                            @foreach ($lines as $line)
                                                <tr class="align-top"><td class="whitespace-nowrap px-3 py-3 font-semibold">{{ $line->material_code_snapshot }}</td><td class="px-3 py-3">{{ $line->material_name_snapshot }}</td><td class="px-3 py-3">{{ $line->material_type_snapshot }}</td><td class="whitespace-nowrap px-3 py-3">{{ $line->unit_name_snapshot }} ({{ $line->unit_symbol_snapshot }})</td><td class="whitespace-nowrap px-3 py-3 text-right font-mono tabular-nums">{{ $line->quantity }}</td><td class="px-3 py-3 whitespace-pre-line">{{ $line->observations ?: '—' }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </x-filament::section>
            @endif
        @endif
    </div>
</x-filament-panels::page>
