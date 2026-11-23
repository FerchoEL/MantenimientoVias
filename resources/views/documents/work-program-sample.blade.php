@component('documents.layouts.institutional')
    <table class="document-header">
        <tr>
            <td class="logo-space"><img class="institutional-logo" src="{{ $logoDataUri }}" alt="K&amp;P Group"></td>
            <td class="document-title">
                PROGRAMA DE TRABAJO<br>
                <span class="document-subtitle">K&amp;P GROUP — MANTENIMIENTO DE VÍAS</span>
            </td>
            <td class="document-reference">
                <div class="document-reference-label">DOCUMENTO PRELIMINAR</div>
                <div class="document-reference-value">SERVICIO-{{ $service->id }} / REV-{{ $program->exists ? $program->revision : 'Borrador' }}</div>
            </td>
        </tr>
    </table>

    <table class="information-grid">
        <tr>
            <th>EMPRESA CONTRATANTE</th><td>{{ $service->plant?->client?->name ?? 'No registrado' }}</td>
            <th>PLANTA / UBICACIÓN</th><td>{{ $service->plant?->name ?? 'No registrado' }}</td>
        </tr>
        <tr>
            <th>SERVICIO</th><td>{{ $service->name }}</td>
            <th># PEDIDO DEL SERVICIO</th><td>{{ $service->order_number ?: 'No registrado' }}</td>
        </tr>
        <tr>
            <th>INICIO DEL SERVICIO</th><td>{{ $service->start_date?->format('d/m/Y') ?? 'No registrado' }}</td>
            <th>FIN DEL SERVICIO</th><td>{{ $service->end_date?->format('d/m/Y') ?? 'No registrado' }}</td>
        </tr>
        <tr>
            <th>ESTADO DEL PROGRAMA</th><td>{{ $program->status->getLabel() }}</td>
            <th>REVISIÓN</th><td>{{ $program->exists ? $program->revision : 'Borrador' }}</td>
        </tr>
        <tr>
            <th>FECHA DE ACTIVACIÓN</th><td>{{ $program->activated_at?->format('d/m/Y H:i') ?? 'No registrado' }}</td>
            <th>RESPONSABLE DE ACTIVACIÓN</th><td>{{ $program->activator?->name ?? 'No registrado' }}</td>
        </tr>
    </table>

    <div class="section-title">PROGRAMA DE ACTIVIDADES</div>
    @if ($items->isEmpty())
        <div class="empty-message">Este servicio no tiene partidas programadas.</div>
    @else
        <table class="operational-table">
            <thead><tr>
                <th style="width: 6%">ORDEN</th><th style="width: 8%">CÓDIGO</th><th style="width: 25%">ACTIVIDAD PROGRAMADA</th>
                <th style="width: 8%">CANTIDAD</th><th style="width: 7%">UNIDAD</th><th style="width: 12%">VÍA / CAMBIO</th>
                <th style="width: 12%">TRAMO</th><th style="width: 9%">ESTADO</th><th style="width: 13%">OBSERVACIONES</th>
            </tr></thead>
            <tbody>
                @foreach ($items as $item)
                    @php($isCancelled = $item->status === 'cancelled')
                    <tr>
                        <td class="align-center">{{ $item->sort_order }}</td>
                        <td class="align-center">{{ $item->concept_code ?: 'No registrado' }}</td>
                        <td>{{ $item->concept_name }}@if ($item->suboption_name)<br><span class="muted">{{ $item->suboption_name }}</span>@endif</td>
                        <td class="align-right">{{ number_format((float) $item->quantity, 2, '.', ',') }}</td>
                        <td class="align-center">{{ $item->unit_symbol ?: 'No registrado' }}</td>
                        <td>{{ $item->track?->name ?? $item->trackSwitch?->name ?? $item->trackSwitch?->code ?? 'Por definir' }}</td>
                        <td>{{ $item->section?->name ?? 'Por definir' }}</td>
                        <td class="align-center {{ $isCancelled ? 'cancelled' : '' }}">{{ $isCancelled ? 'Cancelada' : 'Vigente' }}</td>
                        <td>{{ $item->notes ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        <div class="footer-rule"></div>
        <div class="footer-left">Programa de trabajo · Servicio {{ $service->id }} · Generado {{ $generatedAt->format('d/m/Y H:i') }}<br>MUESTRA PRELIMINAR — Documento informativo. No certifica actividades ejecutadas ni constituye un reporte aprobado.</div>
        <div class="footer-right">Página <span class="page-number"></span></div>
    </div>
@endcomponent
