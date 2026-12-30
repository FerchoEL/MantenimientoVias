<div>
    <p><strong>Servicio:</strong> {{ $summary['service'] }}</p>
    @if (isset($summary['period']))
        <p><strong>Periodo:</strong> {{ $summary['period']->start_date->format('d/m/Y') }} – {{ $summary['period']->end_date->format('d/m/Y') }} · {{ match ($summary['period']->status) {
            \App\MaintenancePeriodStatus::Open => 'Abierto',
            \App\MaintenancePeriodStatus::Submitted => 'En revisión',
            \App\MaintenancePeriodStatus::ChangesRequested => 'Cambios solicitados',
            \App\MaintenancePeriodStatus::Approved => 'Aprobado',
            \App\MaintenancePeriodStatus::Closed => 'Cerrado',
        } }}</p>
    @endif
    @if (isset($summary['error']))
        <p role="alert">{{ $summary['error'] }}</p>
    @elseif (isset($summary['lines']))
        <p><strong>{{ $summary['kind'] }}</strong></p>
        <div style="overflow-x: auto; max-width: 100%;">
            <table style="width: 100%; min-width: 56rem; border-collapse: collapse; text-align: left;">
                <thead><tr>
                    <th>Material</th><th>Unidad</th><th>Inicial</th><th>Entradas</th><th>Salidas</th><th>Ajustes +</th><th>Ajustes −</th><th>Final</th>
                </tr></thead>
                <tbody>
                    @forelse ($summary['lines'] as $line)
                        <tr>
                            <td style="padding: .5rem;">{{ $line['material_code_snapshot'] }} · {{ $line['material_name_snapshot'] }} ({{ $line['material_type_snapshot'] }})</td>
                            <td style="padding: .5rem;">{{ $line['unit_symbol_snapshot'] }}</td>
                            @foreach (['initial_quantity', 'entries_quantity', 'exits_quantity', 'adjustment_in_quantity', 'adjustment_out_quantity', 'final_quantity'] as $field)
                                <td style="padding: .5rem; text-align: right; white-space: nowrap;">{{ $line[$field] }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="8">No hay materiales en este corte.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <p>Seleccione un Periodo para consultar su inventario.</p>
    @endif
</div>
