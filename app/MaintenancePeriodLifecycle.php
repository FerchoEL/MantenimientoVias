<?php

namespace App;

use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;

class MaintenancePeriodLifecycle
{
    public function findOrOpenForCapture(MaintenanceService $service, CarbonImmutable $date, User $actor): MaintenancePeriod
    {
        $existing = $service->periods()->lockForUpdate()->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->first();
        if ($existing) {
            if ($existing->status !== MaintenancePeriodStatus::Open) {
                throw ValidationException::withMessages(['execution_date' => 'El periodo correspondiente no admite capturas ordinarias.']);
            }

            return $existing;
        }

        if ($date->lt($service->start_date) || ($service->end_date && $date->gt($service->end_date)) || $service->report_frequency === ReportFrequency::None) {
            throw ValidationException::withMessages(['execution_date' => 'La fecha debe pertenecer a la vigencia del Servicio y a un periodo disponible.']);
        }

        $periods = $service->periods()->lockForUpdate()->orderBy('start_date')->get();
        $start = CarbonImmutable::instance($service->start_date);
        foreach ($periods as $sequence => $period) {
            $end = $this->fullPeriodEnd($service, $sequence);
            if ($service->end_date && $service->end_date->lt($end)) {
                $end = CarbonImmutable::instance($service->end_date);
            }
            if (! $period->start_date->equalTo($start) || ! $period->end_date->equalTo($end)) {
                throw ValidationException::withMessages(['execution_date' => 'La secuencia de periodos del Servicio es inconsistente; no se puede abrir un corte para esta captura.']);
            }
            $start = $end->addDay();
        }

        for ($sequence = $periods->count(); $start->lte($date); $sequence++) {
            $end = $this->fullPeriodEnd($service, $sequence);
            if ($service->end_date && $service->end_date->lt($end)) {
                $end = CarbonImmutable::instance($service->end_date);
            }
            if ($end->lt($start)) {
                break;
            }
            $period = $service->periods()->create(['start_date' => $start, 'end_date' => $end, 'status' => MaintenancePeriodStatus::Open, 'created_by' => $actor->id]);
            $periods->push($period);
            if ($date->betweenIncluded($start, $end)) {
                return $period;
            }
            $start = $end->addDay();
        }

        throw ValidationException::withMessages(['execution_date' => 'No fue posible encontrar o abrir un periodo válido para la fecha de captura.']);
    }

    /** @param array<string, mixed> $dates */
    public function open(User $actor, int $serviceId, array $dates): MaintenancePeriod
    {
        return $this->transaction(function () use ($actor, $serviceId, $dates): MaintenancePeriod {
            // Lock the parent even when it has no periods; independent services remain independent.
            $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
            $authenticatedActor = User::query()->findOrFail($actor->getKey());
            Gate::forUser($authenticatedActor)->authorize('create', [MaintenancePeriod::class, $service]);
            if (! $authenticatedActor->hasRole(['Administrador', 'Jefe de supervisores'], 'web')) {
                throw new AuthorizationException;
            }

            $plant = $service->plant()->sharedLock()->firstOrFail();
            $client = $plant->client()->sharedLock()->firstOrFail();
            if ($service->status !== MaintenanceServiceStatus::Active || ! $client->active) {
                throw ValidationException::withMessages(['service' => 'La apertura requiere un Servicio activo y un Cliente activo.']);
            }

            $validated = Validator::make($dates, [
                'start_date' => ['required', 'date_format:Y-m-d'],
                'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            ])->validate();
            $start = CarbonImmutable::parse($validated['start_date']);
            $end = CarbonImmutable::parse($validated['end_date']);
            $suggested = $service->report_frequency === ReportFrequency::None ? null : $this->suggestNextDates($service);
            $this->validateDates($service, $start, $end);
            if ($service->report_frequency !== ReportFrequency::None && $suggested !== $validated) {
                throw ValidationException::withMessages(['dates' => 'La propuesta del Periodo cambió o la secuencia es inconsistente; vuelva a abrir el formulario.']);
            }

            return $service->periods()->create([
                'start_date' => $start,
                'end_date' => $end,
                'status' => MaintenancePeriodStatus::Open,
                'created_by' => $actor->getKey(),
            ]);
        });
    }

    /** Proposes the next periodic range without creating or changing any Periodo.
     *
     * @return array{start_date: string, end_date: string}|null
     */
    public function suggestNextDates(MaintenanceService $service): ?array
    {
        if ($service->report_frequency === ReportFrequency::None || $service->start_date === null) {
            return null;
        }

        $periods = $service->periods()->lockForUpdate()->orderBy('start_date')->orderBy('id')->get();
        $start = CarbonImmutable::instance($service->start_date);
        foreach ($periods as $sequence => $period) {
            $end = $this->fullPeriodEnd($service, $sequence);
            if ($service->end_date !== null && $service->end_date->lt($end)) {
                $end = CarbonImmutable::instance($service->end_date);
            }
            if ($end->lt($start) || ! $period->start_date->equalTo($start) || ! $period->end_date->equalTo($end)) {
                return null;
            }
            $start = $end->addDay();
        }
        if ($service->end_date !== null && $start->gt($service->end_date)) {
            return null;
        }
        $end = $this->fullPeriodEnd($service, $periods->count());
        if ($service->end_date !== null && $service->end_date->lt($end)) {
            $end = CarbonImmutable::instance($service->end_date);
        }

        return ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString()];
    }

    public function submit(User $actor, int $serviceId, int $periodId): MaintenancePeriod
    {
        return $this->transaction(function () use ($actor, $serviceId, $periodId): MaintenancePeriod {
            $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
            $period = $service->periods()->lockForUpdate()->findOrFail($periodId);
            $actor = User::query()->findOrFail($actor->getKey());
            Gate::forUser($actor)->authorize('submit', [$period, $service]);

            if ($period->status !== MaintenancePeriodStatus::Open || $period->submitted_at !== null || $period->submitted_by !== null) {
                throw ValidationException::withMessages(['period' => 'Solo se puede enviar a revisión un Periodo abierto que no haya sido enviado.']);
            }

            if ($service->report_frequency === ReportFrequency::None) {
                throw ValidationException::withMessages(['period' => 'Los Servicios sin reporte no se envían a revisión periódica.']);
            }

            if ($period->end_date->toDateString() > CarbonImmutable::now(config('app.timezone'))->toDateString()) {
                throw ValidationException::withMessages(['period' => 'El Periodo solo puede enviarse a partir de su fecha final.']);
            }

            $period->status = MaintenancePeriodStatus::Submitted;
            $period->submitted_by = $actor->id;
            $period->submitted_at = now(config('app.timezone'));
            $period->save();

            return $period;
        });
    }

    public function close(User $actor, int $periodId): MaintenancePeriod
    {
        $serviceId = MaintenancePeriod::query()->findOrFail($periodId)->maintenance_service_id;

        return $this->transaction(function () use ($actor, $periodId, $serviceId): MaintenancePeriod {
            $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
            $period = $service->periods()->lockForUpdate()->findOrFail($periodId);
            Gate::forUser(User::query()->findOrFail($actor->getKey()))->authorize('close', [$period, $service]);

            if ($period->status !== MaintenancePeriodStatus::Approved || $period->closed_at !== null) {
                throw ValidationException::withMessages(['status' => 'Solo se puede cerrar un periodo aprobado que no haya sido cerrado.']);
            }

            $periodHasInventoryMovements = $period->inventoryMovements()->exists();
            $continuesMaterializedInventory = $service->periods()
                ->whereDate('start_date', '<', $period->start_date)
                ->whereHas('inventory')
                ->exists();

            if (($periodHasInventoryMovements || $continuesMaterializedInventory) && ! $period->inventory()->exists()) {
                throw ValidationException::withMessages(['inventory' => 'No se puede cerrar este Periodo sin materializar el corte de inventario requerido.']);
            }

            $period->status = MaintenancePeriodStatus::Closed;
            $period->closed_at = now(config('app.timezone'));
            $period->save();

            return $period;
        });
    }

    /** A caller-owned repeatable-read snapshot may predate acquisition of the service lock. */
    private function transaction(Closure $operation): MaintenancePeriod
    {
        $connection = DB::connection();
        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true) && $connection->transactionLevel() > 0
            && strtoupper($connection->selectOne('SELECT @@tx_isolation AS isolation_level')->isolation_level) !== 'READ-COMMITTED') {
            throw new LogicException('Invoke period operations outside an existing MariaDB transaction, or use READ COMMITTED for the outer transaction.');
        }

        return $connection->transaction($operation);
    }

    private function validateDates(MaintenanceService $service, CarbonImmutable $start, CarbonImmutable $end): void
    {
        if (($service->start_date !== null && $start->lt($service->start_date))
            || ($service->end_date !== null && $end->gt($service->end_date))) {
            throw ValidationException::withMessages(['dates' => 'El periodo debe estar dentro de la vigencia del Servicio.']);
        }

        if ($service->periods()->lockForUpdate()
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->exists()) {
            throw ValidationException::withMessages(['dates' => 'El periodo se solapa con un periodo existente del Servicio.']);
        }

        $periods = $service->periods()->lockForUpdate()->orderBy('start_date')->orderBy('id')->get();

        if ($service->report_frequency === ReportFrequency::None) {
            return;
        }

        $expectedStart = $periods->last()?->end_date->copy()->addDay() ?? $service->start_date;
        if ($expectedStart === null || ! $start->equalTo($expectedStart)) {
            throw ValidationException::withMessages(['start_date' => 'El periodo debe continuar desde el fin del corte anterior o iniciar con el Servicio, sin huecos.']);
        }

        $fullEnd = $this->fullPeriodEnd($service, $periods->count());
        if ($service->end_date !== null && $service->end_date->lt($fullEnd)) {
            if ($end->equalTo($service->end_date)) {
                return;
            }

            throw ValidationException::withMessages(['end_date' => 'El último periodo parcial debe terminar exactamente en la fecha final del Servicio.']);
        }

        if (! $end->equalTo($fullEnd)) {
            throw ValidationException::withMessages(['end_date' => 'El periodo debe cubrir la duración completa definida por la periodicidad del Servicio.']);
        }
    }

    private function fullPeriodEnd(MaintenanceService $service, int $sequence): CarbonImmutable
    {
        $start = CarbonImmutable::instance($service->start_date);

        return match ($service->report_frequency) {
            ReportFrequency::Weekly => $start->addDays(($sequence + 1) * 7)->subDay(),
            ReportFrequency::Biweekly => $start->addDays(($sequence + 1) * 15)->subDay(),
            ReportFrequency::Monthly => $this->monthlyPeriodEnd($start, $sequence),
            ReportFrequency::None => throw new LogicException('Los Servicios sin reporte no calculan cortes automáticos.'),
        };
    }

    private function monthlyPeriodEnd(CarbonImmutable $serviceStart, int $sequence): CarbonImmutable
    {
        $nextAnniversary = $serviceStart->addMonthsNoOverflow($sequence + 1);

        return $nextAnniversary->subDay();
    }
}
