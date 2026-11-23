@component('documents.layouts.institutional')
    <table class="document-header"><tr>
        <td class="logo-space"><img class="institutional-logo" src="{{ $logoDataUri }}" alt="K&amp;P Group"></td>
        <td class="document-title">HISTORIAL DE MODIFICACIONES<br><span class="document-subtitle">DEL PROGRAMA DE TRABAJO</span></td>
        <td class="document-reference"><div class="document-reference-label">DOCUMENTO PRELIMINAR</div><div class="document-reference-value">SERVICIO-{{ $service->id }} / REV-{{ $program->exists ? $program->revision : 'Borrador' }}</div></td>
    </tr></table>
    <table class="information-grid"><tr><th>CLIENTE</th><td>{{ $service->plant?->client?->name ?? 'No registrado' }}</td><th>PLANTA</th><td>{{ $service->plant?->name ?? 'No registrado' }}</td></tr><tr><th>SERVICIO</th><td>{{ $service->name }}</td><th>ESTADO DEL PROGRAMA</th><td>{{ $program->status->getLabel() }}</td></tr><tr><th>REVISIÓN ACTUAL</th><td>{{ $program->exists ? $program->revision : 'Borrador' }}</td><th>FECHA DE GENERACIÓN</th><td>{{ $generatedAt->format('d/m/Y H:i') }}</td></tr></table>
    <div class="section-title">HISTORIAL DE MODIFICACIONES</div>
    @if ($events->isEmpty())
        <div class="empty-message">Este programa no tiene eventos históricos registrados.</div>
    @else
        @php($summary = fn (?array $values): string => collect($values ?? [])->except(['id', 'maintenance_service_id', 'created_by', 'updated_by'])->map(fn ($value, $key): string => str($key)->headline().': '.(is_scalar($value) || $value === null ? ($value ?? '—') : 'Información registrada'))->implode(' · '))
        <table class="operational-table"><thead><tr><th style="width:6%">REVISIÓN</th><th style="width:11%">FECHA</th><th style="width:12%">OPERACIÓN</th><th style="width:15%">ACTIVIDAD</th><th style="width:17%">VALOR ANTERIOR</th><th style="width:17%">VALOR NUEVO</th><th style="width:11%">RESPONSABLE</th><th style="width:11%">MOTIVO</th></tr></thead><tbody>
            @foreach ($events as $event)
                @php($operation = ['activated' => 'Activación', 'item_reprogrammed' => 'Reprogramación', 'item_cancelled' => 'Cancelación', 'administrative_update' => 'Actualización administrativa', 'completed' => 'Finalización'][$event->operation] ?? $event->operation)
                <tr><td class="align-center">{{ $event->revision ?? '—' }}</td><td>{{ $event->created_at?->format('d/m/Y H:i') ?? 'No registrado' }}</td><td>{{ $operation }}</td><td>{{ $event->item?->concept_name ?? 'Programa de trabajo' }}</td><td>{{ $summary($event->before_values) ?: '—' }}</td><td>{{ $summary($event->after_values) ?: '—' }}</td><td>{{ $event->creator?->name ?? 'No registrado' }}</td><td>{{ $event->reason ?: '—' }}</td></tr>
            @endforeach
        </tbody></table>
    @endif
    <div class="footer"><div class="footer-rule"></div><div class="footer-left">Historial del programa · Servicio {{ $service->id }} · Generado {{ $generatedAt->format('d/m/Y H:i') }}<br>MUESTRA PRELIMINAR — Documento informativo. No certifica actividades ejecutadas ni constituye un reporte aprobado.</div><div class="footer-right">Página <span class="page-number"></span></div></div>
@endcomponent
