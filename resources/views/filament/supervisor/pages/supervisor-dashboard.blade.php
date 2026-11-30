<x-filament-panels::page>
    <div class="grid gap-4">
        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Mi jornada</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Selecciona un Servicio para registrar el trabajo realizado hoy.</p>
        </div>

        @forelse ($services as $service)
            <article class="grid gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <div>
                    <h3 class="font-semibold text-gray-950 dark:text-white">{{ $service->name }}</h3>
                    <p class="text-sm text-gray-600 dark:text-gray-400">{{ $service->plant->client->name }} · {{ $service->plant->name }}</p>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $service->start_date->format('d/m/Y') }}@if ($service->end_date) — {{ $service->end_date->format('d/m/Y') }}@endif</p>
                </div>
                <div class="grid gap-2 sm:grid-cols-3">
                    @if (auth()->user()?->can('operate', [$service, 'maintenance.activity.create']))
                        <a class="rounded-lg bg-primary-600 px-3 py-2 text-center text-sm font-semibold text-white" href="{{ $this->serviceUrl($service, 'actividades') }}">Registrar actividad</a>
                    @else
                        <span class="rounded-lg bg-gray-100 px-3 py-2 text-center text-sm text-gray-600 dark:bg-gray-800 dark:text-gray-400">Captura no disponible</span>
                    @endif
                    <a class="rounded-lg border border-gray-300 px-3 py-2 text-center text-sm font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200" href="{{ $this->serviceUrl($service, 'programa') }}">Programa de trabajo</a>
                    <a class="rounded-lg border border-gray-300 px-3 py-2 text-center text-sm font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200" href="{{ $this->serviceUrl($service, 'actividades') }}">Mis registros</a>
                </div>
            </article>
        @empty
            <div class="rounded-xl border border-dashed border-gray-300 p-6 text-sm text-gray-600 dark:border-gray-600 dark:text-gray-400">No tienes Servicios activos asignados para registrar actividades. Contacta a tu Jefe de supervisores si necesitas una asignación.</div>
        @endforelse
    </div>
</x-filament-panels::page>
