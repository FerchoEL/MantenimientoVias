<x-filament-panels::page>
    <div class="grid gap-4">
        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Mi jornada</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Selecciona un Servicio para registrar el trabajo realizado hoy.</p>
        </div>

        @if ($services->isNotEmpty())
            <div class="grid gap-4 md:grid-cols-2">
                @foreach ($services as $service)
                    <article data-testid="supervisor-service-card" class="flex h-full min-w-0 flex-col gap-5 rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                        <header class="flex flex-col gap-3 border-b border-gray-200 pb-4 dark:border-gray-700 sm:flex-row sm:items-start sm:justify-between">
                            <h3 class="break-words text-base font-semibold text-gray-950 dark:text-white">{{ $service->name }}</h3>
                            <span class="w-fit rounded-full bg-primary-50 px-2.5 py-1 text-xs font-medium text-primary-700 dark:bg-primary-400/10 dark:text-primary-300">{{ $service->status->getLabel() }}</span>
                        </header>

                        <dl class="grid gap-4 text-sm sm:grid-cols-2">
                            <div class="min-w-0">
                                <dt class="font-medium text-gray-500 dark:text-gray-400">Cliente</dt>
                                <dd class="mt-1 break-words text-gray-950 dark:text-white">{{ $service->plant->client->name }}</dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="font-medium text-gray-500 dark:text-gray-400">Planta</dt>
                                <dd class="mt-1 break-words text-gray-950 dark:text-white">{{ $service->plant->name }}</dd>
                            </div>
                            <div class="min-w-0 sm:col-span-2">
                                <dt class="font-medium text-gray-500 dark:text-gray-400">Vigencia</dt>
                                <dd class="mt-1 text-gray-950 dark:text-white">{{ $service->start_date->format('d/m/Y') }}@if ($service->end_date) — {{ $service->end_date->format('d/m/Y') }}@endif</dd>
                            </div>
                        </dl>

                        <div class="grid gap-2 border-t border-gray-200 pt-4 dark:border-gray-700 sm:grid-cols-3">
                            @if (auth()->user()?->can('operate', [$service, 'maintenance.activity.create']))
                                <a class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary-600 px-3 py-2 text-center text-sm font-semibold text-white shadow-sm hover:bg-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-600 focus:ring-offset-2 dark:focus:ring-offset-gray-900" href="{{ $this->captureUrl($service) }}">Registrar actividad</a>
                            @else
                                <span class="inline-flex min-h-11 items-center justify-center rounded-lg bg-gray-100 px-3 py-2 text-center text-sm text-gray-600 dark:bg-gray-800 dark:text-gray-400">Captura no disponible</span>
                            @endif
                            <a class="inline-flex min-h-11 items-center justify-center rounded-lg border border-gray-300 px-3 py-2 text-center text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-primary-600 focus:ring-offset-2 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800 dark:focus:ring-offset-gray-900" href="{{ $this->serviceUrl($service, 'programa') }}">Programa de trabajo</a>
                            <a class="inline-flex min-h-11 items-center justify-center rounded-lg border border-gray-300 px-3 py-2 text-center text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-primary-600 focus:ring-offset-2 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800 dark:focus:ring-offset-gray-900" href="{{ $this->serviceUrl($service, 'actividades') }}">Mis registros</a>
                        </div>
                    </article>
                @endforeach
            </div>
        @else
            <div class="rounded-xl border border-dashed border-gray-300 p-6 text-sm text-gray-600 dark:border-gray-600 dark:text-gray-400">No tienes Servicios activos asignados para registrar actividades. Contacta a tu Jefe de supervisores si necesitas una asignación.</div>
        @endif
    </div>
</x-filament-panels::page>
