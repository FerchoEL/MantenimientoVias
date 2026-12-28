<?php

namespace Tests\Feature;

use App\InventoryAdjustmentRegistration;
use App\InventoryEntryRegistration;
use App\InventoryInitialMaterialization;
use App\InventoryLiftingCapture;
use App\InventoryLiftingReview;
use App\InventoryMovementType;
use App\MaintenancePeriodInventoryConsolidation;
use App\MaintenancePeriodLifecycle;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\MaterialType;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\Material;
use App\Models\Plant;
use App\Models\ServiceMaterialBalance;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\DatabaseTestCase;

class MaintenancePeriodInventoryConsolidationTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 14)->startOfDay());
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_first_period_consolidates_initial_entry_and_exit_without_creating_movements(): void
    {
        $material = Material::factory()->create(['code' => 'KP-SNAPSHOT-01']);
        [$service, $period, $manager] = $this->serviceWithAppliedInitial([[$material, '100.000']]);
        app(InventoryEntryRegistration::class)->register($manager, $service->getKey(), $material->getKey(), '20.000', '2026-12-12');
        $this->addMovement($period, $service, $material, $manager, InventoryMovementType::Exit, '15.000');
        $period->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $beforeCount = InventoryMovement::query()->count();

        $snapshot = app(MaintenancePeriodInventoryConsolidation::class)->materialize($manager, $period->getKey());
        $line = $snapshot->lines()->sole();

        $this->assertSame('100.000', $line->initial_quantity);
        $this->assertSame('20.000', $line->entries_quantity);
        $this->assertSame('15.000', $line->exits_quantity);
        $this->assertSame('105.000', $line->final_quantity);
        $this->assertSame($beforeCount, InventoryMovement::query()->count());
    }

    public function test_first_period_with_only_its_existing_initial_balance_can_be_materialized_without_extra_movements(): void
    {
        $material = Material::factory()->create(['code' => 'KP-INITIAL-ONLY']);
        [$service, $period, $manager] = $this->serviceWithAppliedInitial([[$material, '18.375']]);
        $period->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $movementCount = InventoryMovement::query()->count();
        $balance = $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail();
        $balance->minimum_quantity = '20.000';
        $balance->save();
        $balanceBefore = $balance->quantity;

        $line = app(MaintenancePeriodInventoryConsolidation::class)->materialize($manager, $period->getKey())->lines()->sole();

        $this->assertSame('18.375', $line->initial_quantity);
        $this->assertSame('18.375', $line->final_quantity);
        $this->assertSame($movementCount, InventoryMovement::query()->count());
        $this->assertSame($balanceBefore, $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail()->quantity);
        $this->assertSame('20.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail()->minimum_quantity);
    }

    public function test_new_material_is_included_and_zero_and_exhausted_materials_are_preserved(): void
    {
        $held = Material::factory()->create(['code' => 'KP-HELD']);
        $exhausted = Material::factory()->create(['code' => 'KP-EXHAUSTED']);
        $new = Material::factory()->create(['code' => 'KP-NEW', 'type' => MaterialType::Recobro]);
        [$service, $period, $manager] = $this->serviceWithAppliedInitial([[$held, '50.000'], [$exhausted, '10.000']]);
        $this->addMovement($period, $service, $exhausted, $manager, InventoryMovementType::Exit, '10.000');
        $newBalance = ServiceMaterialBalance::query()->create(['maintenance_service_id' => $service->getKey(), 'material_id' => $new->getKey(), 'quantity' => '0.000']);
        InventoryMovement::query()->create([
            'service_material_balance_id' => $newBalance->getKey(), 'maintenance_period_id' => $period->getKey(),
            'type' => InventoryMovementType::Entry, 'quantity' => '10.000', 'balance_before' => '0.000', 'balance_after' => '10.000',
            'occurred_at' => '2026-12-12 00:00:00', 'performed_by' => $manager->getKey(),
        ]);
        $newBalance->update(['quantity' => '10.000']);
        $this->addMovement($period, $service, $new, $manager, InventoryMovementType::Exit, '2.000');
        $period->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);

        $lines = app(MaintenancePeriodInventoryConsolidation::class)->materialize($manager, $period->getKey())->lines->keyBy('material_id');

        $this->assertSame('50.000', $lines->get($held->getKey())->final_quantity);
        $this->assertSame('0.000', $lines->get($exhausted->getKey())->final_quantity);
        $this->assertSame('8.000', $lines->get($new->getKey())->final_quantity);
        $this->assertSame('R', $lines->get($new->getKey())->material_type_snapshot);
    }

    public function test_repeated_materialization_returns_the_immutable_snapshot_without_recalculation(): void
    {
        $material = Material::factory()->create(['code' => 'KP-IDEMPOTENT-SNAPSHOT']);
        [$service, $period, $manager] = $this->serviceWithAppliedInitial([[$material, '4.125']]);
        $period->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $movementCount = InventoryMovement::query()->count();
        $balanceBefore = $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail()->quantity;
        $consolidation = app(MaintenancePeriodInventoryConsolidation::class);
        $first = $consolidation->materialize($manager, $period->getKey());
        $line = $first->lines()->sole();
        $second = $consolidation->materialize($manager, $period->getKey());

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame(1, $period->inventory()->count());
        $this->assertSame(1, $first->lines()->count());
        $this->assertSame($movementCount, InventoryMovement::query()->count());
        $this->assertSame($balanceBefore, $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail()->quantity);
        $this->expectException(ValidationException::class);
        $line->update(['final_quantity' => '99.000']);
    }

    public function test_materialized_snapshot_and_lines_reject_update_and_delete(): void
    {
        $material = Material::factory()->create(['code' => 'KP-IMMUTABLE-SNAPSHOT']);
        [$service, $period, $manager] = $this->serviceWithAppliedInitial([[$material, '4.125']]);
        $period->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $snapshot = app(MaintenancePeriodInventoryConsolidation::class)->materialize($manager, $period->getKey());
        $line = $snapshot->lines()->sole();
        $originalMaterializedAt = $snapshot->materialized_at->toDateTimeString();
        $originalFinalQuantity = $line->final_quantity;

        foreach ([
            fn () => $snapshot->update(['materialized_at' => now()->addSecond()]),
            fn () => $snapshot->delete(),
            fn () => $line->delete(),
        ] as $operation) {
            try {
                $operation();
                $this->fail('El snapshot o sus líneas no deben poder modificarse ni eliminarse.');
            } catch (ValidationException) {
                $this->assertModelExists($snapshot);
                $this->assertModelExists($line);
            }
        }

        $this->assertSame($originalMaterializedAt, $snapshot->fresh()->materialized_at->toDateTimeString());
        $this->assertSame($originalFinalQuantity, $line->fresh()->final_quantity);
    }

    public function test_second_period_uses_previous_snapshot_and_does_not_create_continuity_movements(): void
    {
        $material = Material::factory()->create(['code' => 'KP-CONTINUITY']);
        [$service, $firstPeriod, $manager] = $this->serviceWithAppliedInitial([[$material, '100.000']]);
        app(InventoryEntryRegistration::class)->register($manager, $service->getKey(), $material->getKey(), '20.000', '2026-12-12');
        $this->addMovement($firstPeriod, $service, $material, $manager, InventoryMovementType::Exit, '15.000');
        $firstPeriod->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $firstSnapshot = app(MaintenancePeriodInventoryConsolidation::class)->materialize($manager, $firstPeriod->getKey());

        $secondPeriod = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-17', 'end_date' => '2026-12-23', 'status' => MaintenancePeriodStatus::Open,
        ]);
        $this->travelTo(now()->setDate(2026, 12, 24)->startOfDay());
        app(InventoryEntryRegistration::class)->register($manager, $service->getKey(), $material->getKey(), '10.000', '2026-12-18');
        $this->addMovement($secondPeriod, $service, $material, $manager, InventoryMovementType::Exit, '30.000', '2026-12-19');
        $secondPeriod->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $movementCount = InventoryMovement::query()->count();

        $line = app(MaintenancePeriodInventoryConsolidation::class)->materialize($manager, $secondPeriod->getKey())->lines()->sole();

        $this->assertSame('105.000', $line->initial_quantity);
        $this->assertSame('10.000', $line->entries_quantity);
        $this->assertSame('30.000', $line->exits_quantity);
        $this->assertSame('85.000', $line->final_quantity);
        $this->assertSame('105.000', $firstSnapshot->lines()->sole()->final_quantity);
        $this->assertSame($movementCount, InventoryMovement::query()->count());
    }

    public function test_same_material_has_independent_snapshots_for_two_services(): void
    {
        $material = Material::factory()->create(['code' => 'KP-INDEPENDENT-SNAPSHOT']);
        [$firstService, $firstPeriod, $firstManager] = $this->serviceWithAppliedInitial([[$material, '100.000']]);
        [$secondService, $secondPeriod, $secondManager] = $this->serviceWithAppliedInitial([[$material, '250.000']]);
        $firstPeriod->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $secondPeriod->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);

        $first = app(MaintenancePeriodInventoryConsolidation::class)->materialize($firstManager, $firstPeriod->getKey());
        $second = app(MaintenancePeriodInventoryConsolidation::class)->materialize($secondManager, $secondPeriod->getKey());

        $this->assertSame('100.000', $first->lines()->sole()->final_quantity);
        $this->assertSame('250.000', $second->lines()->sole()->final_quantity);
        $this->assertNotSame($firstService->getKey(), $secondService->getKey());
    }

    public function test_materializing_later_period_before_previous_snapshot_is_rejected(): void
    {
        $material = Material::factory()->create(['code' => 'KP-ORDER']);
        [$service, $firstPeriod, $manager] = $this->serviceWithAppliedInitial([[$material, '2.000']]);
        $firstPeriod->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $later = MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-12-17', 'end_date' => '2026-12-23', 'status' => MaintenancePeriodStatus::Approved]);

        try {
            app(MaintenancePeriodInventoryConsolidation::class)->materialize($manager, $later->getKey());
            $this->fail('No debe saltarse el corte anterior.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('period', $exception->errors());
        }
        $this->assertDatabaseCount('maintenance_period_inventories', 0);
        $this->assertSame(MaintenancePeriodStatus::Approved, $firstPeriod->fresh()->status);
    }

    public function test_supervisor_cannot_materialize_even_with_the_existing_period_permission(): void
    {
        $material = Material::factory()->create(['code' => 'KP-DENIED']);
        [$service, $period, , $supervisor] = $this->serviceWithAppliedInitial([[$material, '1.000']]);
        $supervisor->givePermissionTo('maintenance.period.manage');
        $period->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);

        $this->expectException(AuthorizationException::class);
        app(MaintenancePeriodInventoryConsolidation::class)->materialize($supervisor, $period->getKey());
    }

    public function test_provisional_calculation_does_not_write_a_snapshot(): void
    {
        $material = Material::factory()->create(['code' => 'KP-PROVISIONAL']);
        [$service, $period, $manager] = $this->serviceWithAppliedInitial([[$material, '50.000']]);
        $this->assertSame(1, $period->inventoryMovements()->count());
        $this->assertFalse($period->inventoryMovements()->firstOrFail()->occurred_at->greaterThan(CarbonImmutable::now(config('app.timezone'))));

        $lines = app(MaintenancePeriodInventoryConsolidation::class)->calculate($manager, $period->getKey());

        $this->assertSame('50.000', array_values($lines)[0]['initial_quantity']);
        $this->assertSame('50.000', array_values($lines)[0]['final_quantity']);
        $this->assertDatabaseCount('maintenance_period_inventories', 0);
    }

    public function test_adjustments_are_consolidated_separately_with_exact_three_decimal_precision(): void
    {
        $material = Material::factory()->create(['code' => 'KP-ADJUSTMENT']);
        [$service, $period, $manager] = $this->serviceWithAppliedInitial([[$material, '20.125']]);
        $adjustments = app(InventoryAdjustmentRegistration::class);
        $adjustments->register($manager, $service->getKey(), $material->getKey(), 'adjustment_in', '3.250', '2026-12-12', 'Ajuste positivo.');
        $adjustments->register($manager, $service->getKey(), $material->getKey(), 'adjustment_out', '2.125', '2026-12-12', 'Ajuste negativo.');
        $period->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);

        $line = app(MaintenancePeriodInventoryConsolidation::class)->materialize($manager, $period->getKey())->lines()->sole();

        $this->assertSame('20.125', $line->initial_quantity);
        $this->assertSame('3.250', $line->adjustment_in_quantity);
        $this->assertSame('2.125', $line->adjustment_out_quantity);
        $this->assertSame('21.250', $line->final_quantity);
    }

    public function test_close_rejects_inventory_movements_without_a_materialized_cut(): void
    {
        $material = Material::factory()->create(['code' => 'KP-CLOSE-GUARD']);
        [$service, $period, $manager] = $this->serviceWithAppliedInitial([[$material, '1.000']]);
        $period->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);

        try {
            app(MaintenancePeriodLifecycle::class)->close($manager, $period->getKey());
            $this->fail('Un Periodo con inventario no debe cerrar sin snapshot.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('inventory', $exception->errors());
        }
        $this->assertSame(MaintenancePeriodStatus::Approved, $period->fresh()->status);
    }

    public function test_empty_period_after_materialized_inventory_requires_its_own_snapshot_before_close(): void
    {
        $material = Material::factory()->create(['code' => 'KP-EMPTY-CUT']);
        [$service, $firstPeriod, $manager] = $this->serviceWithAppliedInitial([[$material, '12.500']]);
        $firstPeriod->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $consolidation = app(MaintenancePeriodInventoryConsolidation::class);
        $firstSnapshot = $consolidation->materialize($manager, $firstPeriod->getKey());
        $this->travelTo(now()->setDate(2026, 12, 24)->startOfDay());
        $secondPeriod = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-17', 'end_date' => '2026-12-23', 'status' => MaintenancePeriodStatus::Approved, 'approved_at' => now(),
        ]);

        $this->assertSame(0, $secondPeriod->inventoryMovements()->count());
        $this->assertRejected(fn () => app(MaintenancePeriodLifecycle::class)->close($manager, $secondPeriod->getKey()), 'inventory');

        $secondLine = $consolidation->materialize($manager, $secondPeriod->getKey())->lines()->sole();
        $closed = app(MaintenancePeriodLifecycle::class)->close($manager, $secondPeriod->getKey());

        $this->assertSame('12.500', $secondLine->initial_quantity);
        $this->assertSame('12.500', $secondLine->final_quantity);
        $this->assertSame('12.500', $firstSnapshot->lines()->sole()->final_quantity);
        $this->assertSame(MaintenancePeriodStatus::Closed, $closed->status);
    }

    public function test_empty_period_continues_a_zero_balance_without_creating_movements(): void
    {
        $material = Material::factory()->create(['code' => 'KP-ZERO-CONTINUITY']);
        [$service, $firstPeriod, $manager] = $this->serviceWithAppliedInitial([[$material, '0.000']]);
        $firstPeriod->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $consolidation = app(MaintenancePeriodInventoryConsolidation::class);
        $firstSnapshot = $consolidation->materialize($manager, $firstPeriod->getKey());
        $this->travelTo(now()->setDate(2026, 12, 24)->startOfDay());
        $secondPeriod = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-17', 'end_date' => '2026-12-23', 'status' => MaintenancePeriodStatus::Approved, 'approved_at' => now(),
        ]);
        $movementCount = InventoryMovement::query()->count();

        $secondLine = $consolidation->materialize($manager, $secondPeriod->getKey())->lines()->sole();

        $this->assertSame('0.000', $firstSnapshot->lines()->sole()->final_quantity);
        $this->assertSame('0.000', $secondLine->initial_quantity);
        $this->assertSame('0.000', $secondLine->final_quantity);
        $this->assertSame($movementCount, InventoryMovement::query()->count());
    }

    public function test_service_history_without_a_prior_snapshot_does_not_block_an_empty_current_period_close(): void
    {
        $material = Material::factory()->create(['code' => 'KP-HISTORIC-ONLY']);
        [$service, , $manager] = $this->serviceWithAppliedInitial([[$material, '6.000']]);
        $currentPeriod = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-17', 'end_date' => '2026-12-23', 'status' => MaintenancePeriodStatus::Approved, 'approved_at' => now(),
        ]);

        $this->assertGreaterThan(0, $service->inventoryMovements()->count());
        $this->assertSame(0, $currentPeriod->inventoryMovements()->count());

        $closed = app(MaintenancePeriodLifecycle::class)->close($manager, $currentPeriod->getKey());

        $this->assertSame(MaintenancePeriodStatus::Closed, $closed->status);
        $this->assertDatabaseCount('maintenance_period_inventories', 0);
    }

    public function test_future_period_cannot_be_materialized_before_its_start_date(): void
    {
        $material = Material::factory()->create(['code' => 'KP-FUTURE-CUT']);
        [$service, $firstPeriod, $manager] = $this->serviceWithAppliedInitial([[$material, '8.000']]);
        $firstPeriod->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $consolidation = app(MaintenancePeriodInventoryConsolidation::class);
        $consolidation->materialize($manager, $firstPeriod->getKey());
        $futurePeriod = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-17', 'end_date' => '2026-12-23', 'status' => MaintenancePeriodStatus::Approved, 'approved_at' => now(),
        ]);
        $movementCount = InventoryMovement::query()->count();
        $balanceBefore = $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail()->quantity;

        $this->assertRejected(fn () => $consolidation->materialize($manager, $futurePeriod->getKey()), 'period');

        $this->assertSame(1, $service->periods()->whereHas('inventory')->count());
        $this->assertSame($movementCount, InventoryMovement::query()->count());
        $this->assertSame($balanceBefore, $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail()->quantity);
    }

    public function test_definitive_materialization_rejects_valid_period_movement_after_the_consolidation_instant(): void
    {
        $material = Material::factory()->create(['code' => 'KP-AFTER-AS-OF']);
        [$service, $period, $manager] = $this->serviceWithAppliedInitial([[$material, '10.000']]);
        $this->addMovement($period, $service, $material, $manager, InventoryMovementType::Entry, '2.000', '2026-12-15');
        $period->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $movementCount = InventoryMovement::query()->count();
        $balanceBefore = $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail()->quantity;

        $this->assertRejected(fn () => app(MaintenancePeriodInventoryConsolidation::class)->materialize($manager, $period->getKey()), 'period');

        $this->assertDatabaseCount('maintenance_period_inventories', 0);
        $this->assertSame($movementCount, InventoryMovement::query()->count());
        $this->assertSame($balanceBefore, $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail()->quantity);
    }

    public function test_materialization_rejects_a_movement_outside_the_period_dates(): void
    {
        $material = Material::factory()->create(['code' => 'KP-OUTSIDE-DATE']);
        [$service, $period, $manager] = $this->serviceWithAppliedInitial([[$material, '1.000']]);
        $balance = $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail();
        InventoryMovement::query()->create([
            'service_material_balance_id' => $balance->getKey(), 'maintenance_period_id' => $period->getKey(),
            'type' => InventoryMovementType::Entry, 'quantity' => '1.000', 'balance_before' => '1.000', 'balance_after' => '2.000',
            'occurred_at' => '2026-12-17 00:00:00', 'performed_by' => $manager->getKey(),
        ]);
        $period->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);

        try {
            app(MaintenancePeriodInventoryConsolidation::class)->materialize($manager, $period->getKey());
            $this->fail('El movimiento fuera del rango debe invalidar el corte.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('period', $exception->errors());
        }
        $this->assertDatabaseCount('maintenance_period_inventories', 0);
    }

    /** @param array<int, array{0: Material, 1: string}> $materials
     * @return array{MaintenanceService, MaintenancePeriod, User, User}
     */
    private function serviceWithAppliedInitial(array $materials): array
    {
        $supervisor = User::factory()->create();
        $supervisor->assignRole('Supervisor');
        $manager = User::factory()->create();
        $manager->assignRole('Jefe de supervisores');
        $client = Client::factory()->create(['active' => true]);
        $plant = Plant::factory()->for($client)->create(['active' => true]);
        $service = MaintenanceService::factory()->for($plant)->create([
            'status' => MaintenanceServiceStatus::Active, 'start_date' => '2026-12-10', 'end_date' => null,
        ]);
        MaintenanceServiceSupervisor::factory()->for($service, 'service')->forSupervisor($supervisor)->create([
            'start_date' => '2026-12-10', 'end_date' => null, 'active' => true,
        ]);
        $period = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-10', 'end_date' => '2026-12-16', 'status' => MaintenancePeriodStatus::Open,
        ]);
        $capture = app(InventoryLiftingCapture::class);
        $lifting = $capture->createDraft($supervisor, $service->getKey(), ['counted_at' => '2026-12-10', 'observations' => null, 'lines' => []]);
        $lifting = $capture->submit($supervisor, $service->getKey(), $lifting->getKey(), 1, 1, [
            'counted_at' => '2026-12-10', 'observations' => null,
            'lines' => array_map(fn (array $row): array => ['material_id' => $row[0]->getKey(), 'quantity' => $row[1], 'observations' => null], $materials),
        ]);
        app(InventoryLiftingReview::class)->approve($manager, $lifting->getKey(), 1);
        app(InventoryInitialMaterialization::class)->materialize($manager, $service->getKey());

        return [$service, $period, $manager, $supervisor];
    }

    private function addMovement(MaintenancePeriod $period, MaintenanceService $service, Material $material, User $actor, InventoryMovementType $type, string $quantity, string $date = '2026-12-12'): InventoryMovement
    {
        $balance = $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail();
        $before = BigDecimal::of((string) $balance->quantity);
        $amount = BigDecimal::of($quantity);
        $after = $type === InventoryMovementType::Entry || $type === InventoryMovementType::AdjustmentIn
            ? $before->plus($amount)
            : $before->minus($amount);
        $movement = InventoryMovement::query()->create([
            'service_material_balance_id' => $balance->getKey(), 'maintenance_period_id' => $period->getKey(),
            'type' => $type, 'quantity' => $amount->__toString(), 'balance_before' => $before->__toString(),
            'balance_after' => $after->__toString(), 'occurred_at' => $date.' 00:00:00', 'performed_by' => $actor->getKey(),
        ]);
        $balance->update(['quantity' => $after->__toString()]);

        return $movement;
    }

    private function assertRejected(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Expected validation rejection.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
