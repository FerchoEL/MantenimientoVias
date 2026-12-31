<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService as AdminViewMaintenanceService;
use App\Filament\Resources\MaintenanceServices\RelationManagers\ActivitiesRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryEntriesRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryExitsRelationManager;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\InventoryEntryRegistration;
use App\InventoryExitRegistration;
use App\InventoryInitialMaterialization;
use App\InventoryLiftingCapture;
use App\InventoryLiftingReview;
use App\InventoryMovementType;
use App\MaintenanceActivityCapture;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\MaterialType;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\MaintenanceUnit;
use App\Models\Material;
use App\Models\Plant;
use App\Models\PlantMaterial;
use App\Models\TrackSwitch;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\DatabaseTestCase;

class InventoryExitRegistrationTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 15)->startOfDay());
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_exit_records_positive_quantity_and_exact_balance_effect_with_audit_references(): void
    {
        [$service, $material, $supervisor, , $period] = $this->materializedService('200.000');
        $activity = $this->activity($service, $supervisor, 'in_progress');

        $movement = $this->register($supervisor, $service, $activity, $material, '15.000');

        $this->assertSame(InventoryMovementType::Exit, $movement->type);
        $this->assertSame('200.000', $movement->balance_before);
        $this->assertSame('15.000', $movement->quantity);
        $this->assertSame('185.000', $movement->balance_after);
        $this->assertSame($activity->getKey(), $movement->maintenance_activity_id);
        $this->assertSame($period->getKey(), $movement->maintenance_period_id);
        $this->assertSame($supervisor->getKey(), $movement->performed_by);
        $this->assertSame('2026-12-12 00:00:00', $movement->occurred_at->toDateTimeString());
        $this->assertNull($movement->inventory_lifting_line_id);
        $this->assertSame('Prueba de salida.', $movement->reason);
        $this->assertSame('185.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(2, $service->inventoryMovements()->count());
        $this->assertSame('in_progress', $activity->fresh()->status);
        $this->assertSame(0, $activity->progresses()->count());
    }

    public function test_consecutive_exits_discount_the_previous_balance_without_using_float(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('20.125');
        $activity = $this->activity($service, $supervisor);

        $first = $this->register($supervisor, $service, $activity, $material, '1.125');
        $second = $this->register($supervisor, $service, $activity, $material, '2.375');

        $this->assertSame('20.125', $first->balance_before);
        $this->assertSame('19.000', $first->balance_after);
        $this->assertSame('19.000', $second->balance_before);
        $this->assertSame('16.625', $second->balance_after);
        $this->assertSame('16.625', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(3, $service->inventoryMovements()->count());
    }

    public function test_identical_exit_data_is_not_deduplicated_without_a_persistent_operation_key(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('20.000');
        $activity = $this->activity($service, $supervisor, 'in_progress');

        $first = $this->register($supervisor, $service, $activity, $material, '1.000');
        $second = $this->register($supervisor, $service, $activity, $material, '1.000');

        $this->assertNotSame($first->getKey(), $second->getKey());
        $this->assertSame('18.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(2, $activity->inventoryMovements()->where('type', InventoryMovementType::Exit->value)->count());
    }

    public function test_insufficient_stock_rejects_the_exit_without_partial_writes(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('10.000');
        $activity = $this->activity($service, $supervisor);

        $this->expectValidationField('quantity', fn () => $this->register($supervisor, $service, $activity, $material, '15.000'));

        $this->assertSame('10.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(1, $service->inventoryMovements()->count());
    }

    public function test_exact_consumption_leaves_zero_and_records_one_exit(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('50.000');
        $activity = $this->activity($service, $supervisor, 'in_progress');

        $movement = $this->register($supervisor, $service, $activity, $material, '50.000');

        $this->assertSame('50.000', $movement->balance_before);
        $this->assertSame('50.000', $movement->quantity);
        $this->assertSame('0.000', $movement->balance_after);
        $this->assertSame('0.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(1, $activity->inventoryMovements()->where('type', InventoryMovementType::Exit->value)->count());
    }

    public function test_exit_is_allowed_when_the_resulting_balance_falls_below_the_optional_minimum(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('5.000');
        $activity = $this->activity($service, $supervisor, 'in_progress');
        $balance = $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail();
        $balance->minimum_quantity = '4.000';
        $balance->save();

        $movement = $this->register($supervisor, $service, $activity, $material, '2.000');

        $this->assertSame('5.000', $movement->balance_before);
        $this->assertSame('2.000', $movement->quantity);
        $this->assertSame('3.000', $movement->balance_after);
        $this->assertSame('3.000', $balance->fresh()->quantity);
        $this->assertSame('4.000', $balance->fresh()->minimum_quantity);
        $this->assertTrue($balance->fresh()->isBelowMinimum());
        $this->assertSame(2, $service->inventoryMovements()->count());
    }

    public function test_zero_balance_cannot_be_consumed(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('0.000');
        $activity = $this->activity($service, $supervisor);

        $this->expectValidationField('quantity', fn () => $this->register($supervisor, $service, $activity, $material, '0.001'));

        $this->assertSame('0.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(1, $service->inventoryMovements()->count());
    }

    public function test_fractional_exit_rejects_one_thousandth_over_stock_and_accepts_exact_stock(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('1.250');
        $activity = $this->activity($service, $supervisor, 'in_progress');

        $this->expectValidationField('quantity', fn () => $this->register($supervisor, $service, $activity, $material, '1.251'));
        $movement = $this->register($supervisor, $service, $activity, $material, '1.250');

        $this->assertSame('1.250', $movement->balance_before);
        $this->assertSame('1.250', $movement->quantity);
        $this->assertSame('0.000', $movement->balance_after);
        $this->assertSame('0.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(1, $activity->inventoryMovements()->where('type', InventoryMovementType::Exit->value)->count());
    }

    public function test_material_with_stock_on_another_service_cannot_be_consumed_without_its_own_balance(): void
    {
        $sharedMaterial = Material::factory()->create();
        [$service, , $supervisor, $reviewer] = $this->materializedService('5.000');
        $plant = $service->plant;
        [$otherService] = $this->materializedService('10.000', $sharedMaterial, [], $supervisor, $reviewer, $plant);
        $activity = $this->activity($service, $supervisor);

        $this->expectValidationField('material_id', fn () => $this->register($supervisor, $service, $activity, $sharedMaterial, '1.000'));

        $this->assertNull($service->serviceMaterialBalances()->where('material_id', $sharedMaterial->getKey())->first());
        $this->assertSame('10.000', $otherService->serviceMaterialBalances()->where('material_id', $sharedMaterial->getKey())->value('quantity'));
        $this->assertSame(0, $activity->inventoryMovements()->where('type', InventoryMovementType::Exit->value)->count());
    }

    public function test_zero_negative_overprecision_and_out_of_range_quantities_are_rejected(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('10.000');
        $activity = $this->activity($service, $supervisor);

        foreach (['0.000', '-1.000', '1.1234', '100000000000.000'] as $quantity) {
            $this->expectValidationField('quantity', fn () => $this->register($supervisor, $service, $activity, $material, $quantity));
        }

        $this->assertSame('10.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(1, $service->inventoryMovements()->count());
    }

    public function test_activity_from_another_service_is_rejected_without_changing_either_balance(): void
    {
        [$service, $material, $supervisor, $reviewer] = $this->materializedService('20.000');
        [$otherService] = $this->materializedService('8.000', $material, [], $supervisor, $reviewer, $service->plant);
        $foreignActivity = $this->activity($otherService, $supervisor);

        $this->expectValidationField('activity_id', fn () => app(InventoryExitRegistration::class)->register(
            $supervisor,
            $service->getKey(),
            $foreignActivity->getKey(),
            $material->getKey(),
            '1.000',
            '2026-12-12',
        ));

        $this->assertSame('20.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame('8.000', $otherService->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
    }

    public function test_completed_or_cancelled_activity_cannot_receive_a_new_exit(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('20.000');
        $completed = $this->activity($service, $supervisor, 'completed');
        $cancelled = $this->activity($service, $supervisor, 'pending', ['cancelled_at' => now()]);

        foreach ([$completed, $cancelled] as $activity) {
            $this->expectValidationField('activity_id', fn () => $this->register($supervisor, $service, $activity, $material, '1.000'));
        }

        $this->assertSame('20.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(1, $service->inventoryMovements()->count());
    }

    public function test_active_n_and_r_materials_can_be_consumed_when_not_enabled_for_the_plant(): void
    {
        $recoveryMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);
        [$service, $material, $supervisor] = $this->materializedService('20.000', additionalMaterials: [[$recoveryMaterial, '10.000']]);
        $activity = $this->activity($service, $supervisor);
        PlantMaterial::query()->where('plant_id', $service->plant_id)->update(['is_enabled' => false]);

        $newExit = $this->register($supervisor, $service, $activity, $material, '1.000');
        $recoveryExit = $this->register($supervisor, $service, $activity, $recoveryMaterial, '2.000');

        $material->forceFill(['is_active' => false])->save();

        $this->expectValidationField('material_id', fn () => $this->register($supervisor, $service, $activity, $material, '1.000'));

        $this->assertSame('20.000', $newExit->balance_before);
        $this->assertSame('19.000', $newExit->balance_after);
        $this->assertSame('10.000', $recoveryExit->balance_before);
        $this->assertSame('8.000', $recoveryExit->balance_after);
        $this->assertSame('19.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame('8.000', $service->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->value('quantity'));
        $this->assertSame(4, $service->inventoryMovements()->count());
        $this->assertSame(2, PlantMaterial::query()->where('plant_id', $service->plant_id)->where('is_enabled', false)->count());
    }

    public function test_active_material_associated_to_another_plant_can_be_consumed_without_a_local_association(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('20.000');
        $activity = $this->activity($service, $supervisor);
        PlantMaterial::query()->where('plant_id', $service->plant_id)->where('material_id', $material->getKey())->update(['is_enabled' => false]);
        $otherPlant = Plant::factory()->create();
        PlantMaterial::query()->create(['plant_id' => $otherPlant->getKey(), 'material_id' => $material->getKey(), 'is_enabled' => true]);

        $exit = $this->register($supervisor, $service, $activity, $material, '1.000');

        $this->assertSame('20.000', $exit->balance_before);
        $this->assertSame('19.000', $exit->balance_after);
        $this->assertSame(2, $service->inventoryMovements()->count());
    }

    public function test_exit_is_rejected_without_materialized_initial_inventory_or_an_open_period(): void
    {
        [$service, $material, $supervisor] = $this->baseService(Material::factory()->create());
        PlantMaterial::query()->create(['plant_id' => $service->plant_id, 'material_id' => $material->getKey(), 'is_enabled' => true]);
        $activity = $this->activity($service, $supervisor);

        $this->expectValidationField('inventory', fn () => $this->register($supervisor, $service, $activity, $material, '1.000'));
        $this->assertSame(0, $service->inventoryMovements()->count());

        [$openService, $openMaterial, $openSupervisor, , $period] = $this->materializedService('5.000');
        $openActivity = $this->activity($openService, $openSupervisor);
        $period->update(['status' => MaintenancePeriodStatus::Submitted]);
        $this->expectValidationField('effective_date', fn () => $this->register($openSupervisor, $openService, $openActivity, $openMaterial, '1.000'));
        $period->forceFill(['status' => MaintenancePeriodStatus::Closed, 'closed_at' => now()])->save();

        $this->expectValidationField('effective_date', fn () => $this->register($openSupervisor, $openService, $openActivity, $openMaterial, '1.000'));
        $this->assertSame('5.000', $openService->serviceMaterialBalances()->where('material_id', $openMaterial->getKey())->value('quantity'));
        $this->assertSame(1, $openService->inventoryMovements()->count());
    }

    public function test_exit_isolated_by_service_and_new_material_does_not_change_recovery_material(): void
    {
        $newMaterial = Material::factory()->create(['code' => 'KP-EXIT-N', 'type' => MaterialType::Nuevo]);
        $recoveryMaterial = Material::factory()->create(['code' => 'KP-EXIT-R', 'type' => MaterialType::Recobro]);
        [$serviceA, , $supervisor, $reviewer] = $this->materializedService('15.000', $newMaterial, [[$recoveryMaterial, '7.000']]);
        [$serviceB] = $this->materializedService('30.000', $newMaterial, [], $supervisor, $reviewer, $serviceA->plant);
        $activity = $this->activity($serviceA, $supervisor);

        $this->register($supervisor, $serviceA, $activity, $newMaterial, '2.500');

        $this->assertSame('12.500', $serviceA->serviceMaterialBalances()->where('material_id', $newMaterial->getKey())->value('quantity'));
        $this->assertSame('7.000', $serviceA->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->value('quantity'));
        $this->assertSame('30.000', $serviceB->serviceMaterialBalances()->where('material_id', $newMaterial->getKey())->value('quantity'));
    }

    public function test_actor_must_be_authorized_and_supervisor_must_have_current_assignment(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('6.000');
        $activity = $this->activity($service, $supervisor);
        $unassigned = User::factory()->create()->assignRole('Supervisor');

        try {
            $this->register($unassigned, $service, $activity, $material, '1.000');
            $this->fail('Un Supervisor sin asignación vigente debe rechazarse.');
        } catch (AuthorizationException) {
            $this->assertSame('6.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        }

        $assignment = $service->supervisorAssignments()->where('user_id', $supervisor->getKey())->firstOrFail();
        $assignment->forceFill(['end_date' => '2026-12-14'])->save();

        try {
            $this->register($supervisor, $service, $activity, $material, '1.000');
            $this->fail('La asignación vencida del Supervisor debe rechazarse.');
        } catch (AuthorizationException) {
            $this->assertSame('6.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        }

        $unauthorized = User::factory()->create();

        try {
            $this->register($unauthorized, $service, $activity, $material, '1.000');
            $this->fail('Un usuario sin permiso debe rechazarse.');
        } catch (AuthorizationException) {
            $this->assertSame(1, $service->inventoryMovements()->count());
        }
    }

    public function test_jefe_and_administrator_can_use_the_existing_inventory_move_permission(): void
    {
        [$service, $material, $supervisor, $reviewer] = $this->materializedService('12.000');
        $administrator = User::factory()->create()->assignRole('Administrador');
        $activity = $this->activity($service, $supervisor);

        $jefeExit = $this->register($reviewer, $service, $activity, $material, '1.000');
        $adminExit = $this->register($administrator, $service, $activity, $material, '2.000');

        $this->assertSame('12.000', $jefeExit->balance_before);
        $this->assertSame('11.000', $adminExit->balance_before);
        $this->assertSame('9.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
    }

    public function test_service_must_still_accept_operations_and_effective_date_must_be_in_its_validity(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('6.000');
        $activity = $this->activity($service, $supervisor);
        $service->transitionTo(MaintenanceServiceStatus::Completed);

        try {
            $this->register($supervisor, $service, $activity, $material, '1.000');
            $this->fail('Un Servicio finalizado no debe aceptar salidas.');
        } catch (AuthorizationException) {
            $this->assertSame('6.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        }

        [$activeService, $activeMaterial, $activeSupervisor] = $this->materializedService('6.000');
        $activeActivity = $this->activity($activeService, $activeSupervisor);

        $this->expectValidationField('effective_date', fn () => $this->register(
            $activeSupervisor,
            $activeService,
            $activeActivity,
            $activeMaterial,
            '1.000',
            '2026-12-09',
        ));
    }

    public function test_failure_after_movement_insert_rolls_back_the_movement_and_balance(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('8.000');
        $activity = $this->activity($service, $supervisor);
        Event::listen('eloquent.created: '.InventoryMovement::class, function (): void {
            throw new \RuntimeException('Falla de prueba después de insertar el movimiento.');
        });

        try {
            $this->register($supervisor, $service, $activity, $material, '1.000');
            $this->fail('La falla controlada debe propagarse.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Falla de prueba después de insertar el movimiento.', $exception->getMessage());
        }

        $this->assertSame('8.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(1, $service->inventoryMovements()->count());
    }

    public function test_missing_component_installation_records_only_material_exits_when_recovery_is_empty(): void
    {
        $newMaterial = Material::factory()->create(['code' => 'KP-MV071-N', 'type' => MaterialType::Nuevo]);
        $recoveredStockMaterial = Material::factory()->create(['code' => 'KP-MV071-R', 'type' => MaterialType::Recobro]);
        [$service, , $supervisor, , $period] = $this->materializedService('20.000', $newMaterial, [[$recoveredStockMaterial, '10.000']]);

        $activity = $this->createActivity($supervisor, $service, [
            ['material_id' => $newMaterial->getKey(), 'quantity' => '5.000', 'observations' => 'Instalación de componente faltante.'],
            ['material_id' => $recoveredStockMaterial->getKey(), 'quantity' => '3.000', 'observations' => 'Instalación de material R existente.'],
        ], []);

        $movements = $activity->inventoryMovements()->orderBy('material_id')->get();

        $this->assertCount(2, $movements);
        $this->assertSame([InventoryMovementType::Exit, InventoryMovementType::Exit], $movements->pluck('type')->all());
        $this->assertSame('5.000', $movements[0]->quantity);
        $this->assertSame('3.000', $movements[1]->quantity);
        $this->assertSame($activity->getKey(), $movements[0]->maintenance_activity_id);
        $this->assertSame($period->getKey(), $movements[0]->maintenance_period_id);
        $this->assertSame($supervisor->getKey(), $movements[0]->performed_by);
        $this->assertSame('15.000', $service->serviceMaterialBalances()->where('material_id', $newMaterial->getKey())->value('quantity'));
        $this->assertSame('7.000', $service->serviceMaterialBalances()->where('material_id', $recoveredStockMaterial->getKey())->value('quantity'));
        $this->assertSame(0, $activity->inventoryMovements()->where('type', InventoryMovementType::Entry->value)->count());
    }

    public function test_supervisor_captures_an_activity_with_multiple_new_material_exits_in_the_same_form(): void
    {
        $firstMaterial = Material::factory()->create(['code' => 'KP-CAP-01']);
        $secondMaterial = Material::factory()->create(['code' => 'KP-CAP-02']);
        $recoveryMaterial = Material::factory()->create(['code' => 'KP-CAP-R', 'type' => MaterialType::Recobro]);
        $secondRecoveryMaterial = Material::factory()->create(['code' => 'KP-CAP-R2', 'type' => MaterialType::Recobro]);
        [$service, , $supervisor] = $this->materializedService('20.000', $firstMaterial, [[$secondMaterial, '10.000'], [$recoveryMaterial, '1.000'], [$secondRecoveryMaterial, '0.000']]);
        PlantMaterial::query()->where('plant_id', $service->plant_id)->delete();
        $concept = MaintenanceActivityConcept::factory()->create();
        $unit = MaintenanceUnit::factory()->create();
        $switch = TrackSwitch::factory()->for($service->plant)->create();
        $this->actingAs($supervisor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));

        $manager = Livewire::test(ActivitiesRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => SupervisorViewMaintenanceService::class,
        ]);
        $manager->call('mountAction', 'create', [], ['table' => true])
            ->set('mountedActions.0.data.execution_date', '2026-12-12')
            ->set('mountedActions.0.data.maintenance_activity_concept_id', $concept->getKey())
            ->set('mountedActions.0.data.maintenance_unit_id', $unit->getKey())
            ->set('mountedActions.0.data.location_type', 'switch')
            ->set('mountedActions.0.data.track_switch_id', $switch->getKey())
            ->set('mountedActions.0.data.responsible_id', $supervisor->getKey())
            ->set('mountedActions.0.data.quantity', '2.00')
            ->set('mountedActions.0.data.completion', 'completed')
            ->set('mountedActions.0.data.deviation_reason', 'Reparación no programada.')
            ->set('mountedActions.0.data.materials_used', [
                ['material_id' => $secondMaterial->getKey(), 'quantity' => '2.500', 'observations' => 'Segundo consumo.'],
                ['material_id' => $firstMaterial->getKey(), 'quantity' => '1.250', 'observations' => 'Primer consumo.'],
            ])
            ->set('mountedActions.0.data.materials_recovered', [
                ['material_id' => $recoveryMaterial->getKey(), 'quantity' => '0.750', 'observations' => 'Recobro desde Filament.'],
                ['material_id' => $secondRecoveryMaterial->getKey(), 'quantity' => '1.125', 'observations' => 'Segundo recobro desde Filament.'],
            ])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $activity = $service->activities()->sole();
        $exits = $activity->inventoryMovements()->where('type', InventoryMovementType::Exit->value)->orderBy('id')->get();
        $entries = $activity->inventoryMovements()->where('type', InventoryMovementType::Entry->value)->orderBy('id')->get();

        $this->assertSame('completed', $activity->status);
        $this->assertSame(1, $activity->progresses()->count());
        $this->assertCount(2, $exits);
        $this->assertSame('1.250', $exits[0]->quantity);
        $this->assertSame('2.500', $exits[1]->quantity);
        $this->assertSame($activity->getKey(), $exits[0]->maintenance_activity_id);
        $this->assertSame($activity->progresses()->sole()->maintenance_period_id, $exits[0]->maintenance_period_id);
        $this->assertSame('18.750', $service->serviceMaterialBalances()->where('material_id', $firstMaterial->getKey())->value('quantity'));
        $this->assertSame('7.500', $service->serviceMaterialBalances()->where('material_id', $secondMaterial->getKey())->value('quantity'));
        $this->assertCount(2, $entries);
        $this->assertSame('0.750', $entries[0]->quantity);
        $this->assertSame($activity->getKey(), $entries[0]->maintenance_activity_id);
        $this->assertSame('1.750', $service->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->value('quantity'));
        $this->assertSame('1.125', $entries[1]->quantity);
        $this->assertSame('1.125', $service->serviceMaterialBalances()->where('material_id', $secondRecoveryMaterial->getKey())->value('quantity'));
        $manager->assertCanSeeTableRecords([$activity]);
        $manager->mountTableAction('create')
            ->assertSchemaComponentExists('materials_recovered')
            ->assertSchemaComponentVisible('materials_recovered');

        Livewire::test(InventoryEntriesRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => SupervisorViewMaintenanceService::class,
        ])->assertCanSeeTableRecords($entries)
            ->assertTableColumnStateSet('activity.concept_name', $activity->concept_name, $entries[0]);
    }

    public function test_activity_capture_records_new_material_exit_and_recovery_entry_together(): void
    {
        $newMaterial = Material::factory()->create(['code' => 'KP-MV070-N', 'type' => MaterialType::Nuevo]);
        $recoveryMaterial = Material::factory()->create(['code' => 'KP-MV070-R', 'type' => MaterialType::Recobro]);
        [$service, , $supervisor] = $this->materializedService('20.000', $newMaterial, [[$recoveryMaterial, '1.000']]);
        $activity = $this->createActivity($supervisor, $service, [
            ['material_id' => $newMaterial->getKey(), 'quantity' => '5.000', 'observations' => 'Instalación nueva.'],
        ], [
            ['material_id' => $recoveryMaterial->getKey(), 'quantity' => '3.000', 'observations' => 'Recuperado aprovechable.'],
        ]);

        $exit = $activity->inventoryMovements()->where('type', InventoryMovementType::Exit->value)->sole();
        $entry = $activity->inventoryMovements()->where('type', InventoryMovementType::Entry->value)->sole();

        $this->assertSame('5.000', $exit->quantity);
        $this->assertSame('15.000', $service->serviceMaterialBalances()->where('material_id', $newMaterial->getKey())->value('quantity'));
        $this->assertSame('3.000', $entry->quantity);
        $this->assertSame('4.000', $entry->balance_after);
        $this->assertSame($activity->getKey(), $entry->maintenance_activity_id);
        $this->assertSame($activity->progresses()->sole()->maintenance_period_id, $entry->maintenance_period_id);
        $this->assertSame($supervisor->getKey(), $entry->performed_by);
        $this->assertSame('2026-12-12 00:00:00', $entry->occurred_at->toDateTimeString());
        $this->assertSame('Recuperado aprovechable.', $entry->reason);
        $this->assertSame('4.000', $service->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->value('quantity'));
        $this->assertSame(2, $activity->inventoryMovements()->count());
    }

    public function test_later_progress_can_record_recovery_without_repeating_previous_consumption(): void
    {
        $newMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        $recoveryMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);
        [$service, , $supervisor] = $this->materializedService('20.000', $newMaterial, [[$recoveryMaterial, '0.000']]);
        $activity = $this->activity($service, $supervisor, 'in_progress');
        $this->register($supervisor, $service, $activity, $newMaterial, '2.000');
        app(InventoryEntryRegistration::class)->register(
            $supervisor,
            $service->getKey(),
            $recoveryMaterial->getKey(),
            '0.500',
            '2026-12-12',
            'Recobro histórico.',
            $activity->getKey(),
        );

        app(MaintenanceActivityCapture::class)->addProgress($supervisor, $service->getKey(), $activity->getKey(), [
            'execution_date' => '2026-12-13',
            'quantity' => '1.00',
            'completion' => 'in_progress',
        ], [], [
            ['material_id' => $recoveryMaterial->getKey(), 'quantity' => '1.250', 'observations' => 'Recobro en avance posterior.'],
        ]);

        $this->assertSame(1, $activity->inventoryMovements()->where('type', InventoryMovementType::Exit->value)->count());
        $recoveries = $activity->inventoryMovements()->where('type', InventoryMovementType::Entry->value)->orderBy('id')->get();
        $this->assertCount(2, $recoveries);
        $this->assertSame('0.000', $recoveries[0]->balance_before);
        $this->assertSame('0.500', $recoveries[0]->balance_after);
        $this->assertSame('1.750', $recoveries[1]->balance_after);
        $this->assertSame(1, $activity->progresses()->count());
    }

    public function test_failed_consumption_rolls_back_activity_progress_and_recovery_entry(): void
    {
        $newMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        $recoveryMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);
        [$service, , $supervisor] = $this->materializedService('1.000', $newMaterial, [[$recoveryMaterial, '2.000']]);

        try {
            $this->createActivity($supervisor, $service, [
                ['material_id' => $newMaterial->getKey(), 'quantity' => '2.000'],
            ], [
                ['material_id' => $recoveryMaterial->getKey(), 'quantity' => '3.000'],
            ]);
            $this->fail('La salida sin existencia suficiente debe revertir también el recobro.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertSame(0, $service->activities()->count());
        $this->assertSame(2, $service->inventoryMovements()->count());
        $this->assertSame('1.000', $service->serviceMaterialBalances()->where('material_id', $newMaterial->getKey())->value('quantity'));
        $this->assertSame('2.000', $service->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->value('quantity'));
    }

    public function test_recovery_rejects_non_r_materials_and_invalid_quantities(): void
    {
        $newMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        [$service, , $supervisor] = $this->materializedService('10.000', $newMaterial);
        $data = [
            'execution_date' => '2026-12-12',
            'maintenance_activity_concept_id' => MaintenanceActivityConcept::factory()->create()->getKey(),
            'maintenance_unit_id' => MaintenanceUnit::factory()->create()->getKey(),
            'track_switch_id' => TrackSwitch::factory()->for($service->plant)->create()->getKey(),
            'responsible_id' => $supervisor->getKey(),
            'quantity' => '1.00',
            'completion' => 'in_progress',
            'deviation_reason' => 'Prueba de recobro.',
        ];

        $this->expectValidationField('materials_recovered', fn () => app(MaintenanceActivityCapture::class)->create($supervisor, $service->getKey(), $data, [], [
            ['material_id' => $newMaterial->getKey(), 'quantity' => '1.000'],
        ]));

        $inactiveRecovery = Material::factory()->create(['type' => MaterialType::Recobro, 'is_active' => false]);
        $this->expectValidationField('material_id', fn () => app(MaintenanceActivityCapture::class)->create($supervisor, $service->getKey(), $data, [], [
            ['material_id' => $inactiveRecovery->getKey(), 'quantity' => '1.000'],
        ]));

        foreach (['0.000', '-1.000', '1.1234', '100000000000.000'] as $quantity) {
            $recoveryMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);
            PlantMaterial::query()->create(['plant_id' => $service->plant_id, 'material_id' => $recoveryMaterial->getKey(), 'is_enabled' => true]);

            $field = $quantity === '1.1234' ? 'materials_recovered.0.quantity' : 'quantity';
            $this->expectValidationField($field, fn () => app(MaintenanceActivityCapture::class)->create($supervisor, $service->getKey(), $data, [], [
                ['material_id' => $recoveryMaterial->getKey(), 'quantity' => $quantity],
            ]));
        }

        $this->assertSame(0, $service->activities()->count());
        $this->assertSame(1, $service->inventoryMovements()->count());
    }

    public function test_first_recoveries_create_zero_balances_and_preserve_the_approved_initial_inventory(): void
    {
        $initialMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        [$service, , $supervisor] = $this->materializedService('10.000', $initialMaterial);
        $recoveryMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);
        $secondRecoveryMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);
        $initialMovement = $service->inventoryMovements()->where('type', InventoryMovementType::Initial->value)->sole();

        $activity = $this->createActivity($supervisor, $service, [], [
            ['material_id' => $recoveryMaterial->getKey(), 'quantity' => '1.000'],
            ['material_id' => $secondRecoveryMaterial->getKey(), 'quantity' => '2.125'],
        ]);
        $entries = $activity->inventoryMovements()->where('type', InventoryMovementType::Entry->value)->orderBy('id')->get();

        $this->assertCount(2, $entries);
        $this->assertSame('0.000', $entries[0]->balance_before);
        $this->assertSame('1.000', $entries[0]->quantity);
        $this->assertSame('1.000', $entries[0]->balance_after);
        $this->assertSame($activity->getKey(), $entries[0]->maintenance_activity_id);
        $this->assertSame('0.000', $entries[1]->balance_before);
        $this->assertSame('2.125', $entries[1]->quantity);
        $this->assertSame('2.125', $entries[1]->balance_after);
        $this->assertSame($activity->getKey(), $entries[1]->maintenance_activity_id);
        $this->assertSame('1.000', $service->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->value('quantity'));
        $this->assertSame(1, $service->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->count());
        $this->assertSame('2.125', $service->serviceMaterialBalances()->where('material_id', $secondRecoveryMaterial->getKey())->value('quantity'));
        $this->assertSame(1, $service->serviceMaterialBalances()->where('material_id', $secondRecoveryMaterial->getKey())->count());
        $this->assertSame(InventoryMovementType::Initial, $initialMovement->fresh()->type);
        $this->assertSame('10.000', $initialMovement->fresh()->quantity);
        $this->assertSame(1, $service->inventoryMovements()->where('type', InventoryMovementType::Initial->value)->count());
    }

    public function test_repeated_recoveries_increment_the_first_balance_without_duplicating_it(): void
    {
        $initialMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        [$service, , $supervisor] = $this->materializedService('10.000', $initialMaterial);
        $recoveryMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);
        $activity = $this->activity($service, $supervisor, 'in_progress');
        $registration = app(InventoryEntryRegistration::class);

        $first = $registration->register($supervisor, $service->getKey(), $recoveryMaterial->getKey(), '1.125', '2026-12-12', null, $activity->getKey());
        $second = $registration->register($supervisor, $service->getKey(), $recoveryMaterial->getKey(), '2.375', '2026-12-13', null, $activity->getKey());

        $this->assertSame('0.000', $first->balance_before);
        $this->assertSame('1.125', $first->balance_after);
        $this->assertSame('1.125', $second->balance_before);
        $this->assertSame('3.500', $second->balance_after);
        $this->assertSame('3.500', $service->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->value('quantity'));
        $this->assertSame(1, $service->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->count());
        $this->assertSame(2, $activity->inventoryMovements()->where('type', InventoryMovementType::Entry->value)->count());
    }

    public function test_recovery_without_plant_enablement_is_recorded_after_initial_inventory_is_applied(): void
    {
        $initialMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        [$service, , $supervisor] = $this->materializedService('10.000', $initialMaterial);
        $recoveryMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);

        $activity = $this->createActivity($supervisor, $service, [], [
            ['material_id' => $recoveryMaterial->getKey(), 'quantity' => '1.000'],
        ]);

        $entry = $activity->inventoryMovements()->where('type', InventoryMovementType::Entry->value)->sole();
        $this->assertSame('0.000', $entry->balance_before);
        $this->assertSame('1.000', $entry->balance_after);
        $this->assertSame($activity->getKey(), $entry->maintenance_activity_id);
        $this->assertDatabaseMissing('plant_materials', [
            'plant_id' => $service->plant_id,
            'material_id' => $recoveryMaterial->getKey(),
        ]);
        $this->assertSame(1, $service->activities()->count());
        $this->assertSame(2, $service->inventoryMovements()->count());
    }

    public function test_first_recovery_is_rejected_until_the_approved_initial_inventory_is_materialized(): void
    {
        $initialMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        [$service, , $supervisor] = $this->baseService($initialMaterial);
        $recoveryMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);
        PlantMaterial::query()->create(['plant_id' => $service->plant_id, 'material_id' => $recoveryMaterial->getKey(), 'is_enabled' => true]);

        $this->expectValidationField('inventory', fn () => $this->createActivity($supervisor, $service, [], [
            ['material_id' => $recoveryMaterial->getKey(), 'quantity' => '1.000'],
        ]));

        $this->assertDatabaseMissing('service_material_balances', [
            'maintenance_service_id' => $service->getKey(),
            'material_id' => $recoveryMaterial->getKey(),
        ]);
        $this->assertSame(0, $service->activities()->count());
        $this->assertSame(0, $service->inventoryMovements()->count());
    }

    public function test_failed_recovery_rolls_back_activity_and_previously_created_recovery_balance(): void
    {
        $initialMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        $firstRecovery = Material::factory()->create(['type' => MaterialType::Recobro]);
        $fullRecovery = Material::factory()->create(['type' => MaterialType::Recobro]);
        [$service, , $supervisor] = $this->materializedService('10.000', $initialMaterial, [[$fullRecovery, '99999999999.999']]);
        $initialCount = $service->inventoryMovements()->where('type', InventoryMovementType::Initial->value)->count();

        $this->expectValidationField('quantity', fn () => $this->createActivity($supervisor, $service, [], [
            ['material_id' => $firstRecovery->getKey(), 'quantity' => '1.000'],
            ['material_id' => $fullRecovery->getKey(), 'quantity' => '0.001'],
        ]));

        $this->assertSame(0, $service->activities()->count());
        $this->assertDatabaseMissing('service_material_balances', ['maintenance_service_id' => $service->getKey(), 'material_id' => $firstRecovery->getKey()]);
        $this->assertSame('99999999999.999', $service->serviceMaterialBalances()->where('material_id', $fullRecovery->getKey())->value('quantity'));
        $this->assertSame($initialCount, $service->inventoryMovements()->where('type', InventoryMovementType::Initial->value)->count());
        $this->assertSame($initialCount, $service->inventoryMovements()->count());
    }

    public function test_insufficient_material_rolls_back_the_activity_progress_and_prior_exits_in_the_capture(): void
    {
        $firstMaterial = Material::factory()->create(['code' => 'KP-ROLLBACK-01']);
        $secondMaterial = Material::factory()->create(['code' => 'KP-ROLLBACK-02']);
        [$service, , $supervisor] = $this->materializedService('20.000', $firstMaterial, [[$secondMaterial, '1.000']]);
        $concept = MaintenanceActivityConcept::factory()->create();
        $unit = MaintenanceUnit::factory()->create();
        $switch = TrackSwitch::factory()->for($service->plant)->create();

        try {
            app(MaintenanceActivityCapture::class)->create($supervisor, $service->getKey(), [
                'execution_date' => '2026-12-12',
                'maintenance_activity_concept_id' => $concept->getKey(),
                'maintenance_unit_id' => $unit->getKey(),
                'location_type' => 'switch',
                'track_switch_id' => $switch->getKey(),
                'responsible_id' => $supervisor->getKey(),
                'quantity' => '2.00',
                'completion' => 'completed',
                'deviation_reason' => 'Reparación no programada.',
            ], [
                ['material_id' => $firstMaterial->getKey(), 'quantity' => '2.000'],
                ['material_id' => $secondMaterial->getKey(), 'quantity' => '5.000'],
            ]);
            $this->fail('La captura con existencia insuficiente debe rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertSame(0, $service->activities()->count());
        $this->assertSame(2, $service->inventoryMovements()->count());
        $this->assertSame('20.000', $service->serviceMaterialBalances()->where('material_id', $firstMaterial->getKey())->value('quantity'));
        $this->assertSame('1.000', $service->serviceMaterialBalances()->where('material_id', $secondMaterial->getKey())->value('quantity'));
    }

    public function test_unassigned_supervisor_cannot_capture_an_activity_with_materials(): void
    {
        [$service, $material, , , $period] = $this->materializedService('5.000');
        $unassignedSupervisor = User::factory()->create()->assignRole('Supervisor');
        $concept = MaintenanceActivityConcept::factory()->create();
        $unit = MaintenanceUnit::factory()->create();
        $switch = TrackSwitch::factory()->for($service->plant)->create();

        try {
            app(MaintenanceActivityCapture::class)->create($unassignedSupervisor, $service->getKey(), [
                'execution_date' => $period->start_date->toDateString(),
                'maintenance_activity_concept_id' => $concept->getKey(),
                'maintenance_unit_id' => $unit->getKey(),
                'track_switch_id' => $switch->getKey(),
                'responsible_id' => $unassignedSupervisor->getKey(),
                'quantity' => '1.00',
                'completion' => 'in_progress',
                'deviation_reason' => 'Captura rechazada por asignación.',
            ], [
                ['material_id' => $material->getKey(), 'quantity' => '1.000'],
            ]);
            $this->fail('Un Supervisor sin asignación no debe registrar actividades ni salidas.');
        } catch (AuthorizationException) {
            $this->assertSame(0, $service->activities()->count());
            $this->assertSame('5.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
            $this->assertSame(1, $service->inventoryMovements()->count());
        }
    }

    public function test_adding_materials_with_a_later_progress_records_only_the_new_consumption_and_shows_history(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('20.000');
        $activity = $this->activity($service, $supervisor, 'in_progress');
        $this->register($supervisor, $service, $activity, $material, '2.000');
        $this->actingAs($supervisor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));

        $manager = Livewire::test(ActivitiesRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => SupervisorViewMaintenanceService::class,
        ]);
        $manager->assertActionVisible(TestAction::make('addProgress')->table($activity))
            ->callAction(TestAction::make('addProgress')->table($activity), data: [
                'execution_date' => '2026-12-13',
                'quantity' => '4.00',
                'completion' => 'in_progress',
                'materials_used' => [
                    ['material_id' => $material->getKey(), 'quantity' => '3.125', 'observations' => 'Consumo adicional.'],
                ],
            ])
            ->assertHasNoFormErrors()
            ->assertCanSeeTableRecords([$activity]);

        $activityExits = $activity->inventoryMovements()->where('type', InventoryMovementType::Exit->value)->orderBy('id')->get();

        $this->assertSame(1, $activity->fresh()->progresses()->count());
        $this->assertCount(2, $activityExits);
        $this->assertSame('2.000', $activityExits[0]->quantity);
        $this->assertSame('3.125', $activityExits[1]->quantity);
        $this->assertSame('14.875', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $manager->mountTableAction('addProgress', $activity)
            ->assertSchemaComponentExists('previous_materials_used')
            ->assertSchemaComponentVisible('previous_materials_used')
            ->assertSchemaComponentExists('materials_recovered')
            ->assertSchemaComponentVisible('materials_recovered');
    }

    public function test_supervisor_can_register_exit_from_the_relation_manager_and_see_read_only_history(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('20.000');
        PlantMaterial::query()->where('plant_id', $service->plant_id)->delete();
        $activity = $this->activity($service, $supervisor, 'in_progress');
        $this->actingAs($supervisor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));

        Livewire::test(SupervisorViewMaintenanceService::class, ['record' => $service->getKey()])
            ->assertOk()
            ->assertActionDoesNotExist('registerInventoryExit');

        $manager = Livewire::test(InventoryExitsRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => SupervisorViewMaintenanceService::class,
        ])->assertTableActionVisible('registerInventoryExit')
            ->callAction(TestAction::make('registerInventoryExit')->table(), [
                'activity_id' => $activity->getKey(),
                'material_id' => $material->getKey(),
                'quantity' => '2.750',
                'effective_date' => '2026-12-12',
                'observations' => 'Consumo validado desde Filament.',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('La salida de material se registró correctamente.');

        $exit = InventoryMovement::query()->where('type', InventoryMovementType::Exit->value)->firstOrFail();
        $manager->assertCanSeeTableRecords([$exit]);
        $this->assertSame('17.250', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
    }

    public function test_admin_relation_manager_is_authorized_and_revoked_permission_hides_the_action(): void
    {
        [$service, $material, $supervisor, $reviewer] = $this->materializedService('10.000');
        $activity = $this->activity($service, $supervisor);
        $this->actingAs($reviewer, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(InventoryExitsRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => AdminViewMaintenanceService::class,
        ])->assertTableActionVisible('registerInventoryExit')
            ->callAction(TestAction::make('registerInventoryExit')->table(), [
                'activity_id' => $activity->getKey(),
                'material_id' => $material->getKey(),
                'quantity' => '1.000',
                'effective_date' => '2026-12-12',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('La salida de material se registró correctamente.');

        Role::findByName('Jefe de supervisores', 'web')->revokePermissionTo(InventoryExitRegistration::PERMISSION);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Livewire::test(InventoryExitsRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => AdminViewMaintenanceService::class,
        ])->assertTableActionHidden('registerInventoryExit');
    }

    public function test_supervisor_sees_period_and_chronology_rejections_without_partial_exits(): void
    {
        [$service, $material, $supervisor, , $first] = $this->materializedService('20.000');
        $activity = $this->activity($service, $supervisor);
        $first->update(['status' => MaintenancePeriodStatus::Submitted]);
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-12-17', 'end_date' => '2026-12-23', 'status' => MaintenancePeriodStatus::Open]);
        $this->register($supervisor, $service, $activity, $material, '1.000', '2026-12-20');
        $this->actingAs($supervisor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        $action = TestAction::make('registerInventoryExit')->table();
        $manager = Livewire::test(InventoryExitsRelationManager::class, ['ownerRecord' => $service, 'pageClass' => SupervisorViewMaintenanceService::class]);
        $manager->callAction($action, ['activity_id' => $activity->id, 'material_id' => $material->id, 'quantity' => '1.000', 'effective_date' => '2026-12-11'])
            ->assertNotified('La fecha debe pertenecer a un Periodo abierto. Un Periodo enviado a revisión no admite movimientos.');
        $this->assertSame('19.000', $service->serviceMaterialBalances()->where('material_id', $material->id)->value('quantity'));
        $this->assertSame(2, $service->inventoryMovements()->count());
        $manager->set('mountedActions.0.data.effective_date', '2026-12-19')->call('callMountedAction')
            ->assertNotified('La fecha mínima permitida para este material es 20/12/2026.');
        $this->assertSame('19.000', $service->serviceMaterialBalances()->where('material_id', $material->id)->value('quantity'));
        $this->assertSame(2, $service->inventoryMovements()->count());
        $manager->set('mountedActions.0.data.effective_date', '2026-12-21')->call('callMountedAction')
            ->assertNotified('La salida de material se registró correctamente.');
        $this->assertSame('18.000', $service->serviceMaterialBalances()->where('material_id', $material->id)->value('quantity'));
        $this->assertSame(3, $service->inventoryMovements()->count());
    }

    private function register(
        User $actor,
        MaintenanceService $service,
        MaintenanceActivity $activity,
        Material $material,
        string $quantity,
        string $effectiveDate = '2026-12-12',
    ): InventoryMovement {
        return app(InventoryExitRegistration::class)->register(
            $actor,
            $service->getKey(),
            $activity->getKey(),
            $material->getKey(),
            $quantity,
            $effectiveDate,
            'Prueba de salida.',
        );
    }

    private function activity(MaintenanceService $service, User $actor, string $status = 'pending', array $attributes = []): MaintenanceActivity
    {
        $concept = MaintenanceActivityConcept::factory()->create();
        $unit = MaintenanceUnit::factory()->create();

        return $service->activities()->create([
            'maintenance_activity_concept_id' => $concept->getKey(),
            'maintenance_unit_id' => $unit->getKey(),
            'responsible_id' => $actor->getKey(),
            'origin' => 'unprogrammed',
            'status' => $status,
            'started_at' => now(),
            'created_by' => $actor->getKey(),
            'updated_by' => $actor->getKey(),
            ...$attributes,
        ]);
    }

    private function expectValidationField(string $field, callable $operation): void
    {
        try {
            $operation();
            $this->fail("La operación debía fallar en {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors(), json_encode($exception->errors(), JSON_UNESCAPED_UNICODE));
        }
    }

    /** @param array<int, array{material_id: int, quantity: string, observations?: string}> $materialsUsed
     * @param  array<int, array{material_id: int, quantity: string, observations?: string}>  $materialsRecovered
     */
    private function createActivity(User $supervisor, MaintenanceService $service, array $materialsUsed, array $materialsRecovered): MaintenanceActivity
    {
        $switch = TrackSwitch::factory()->for($service->plant)->create();

        return app(MaintenanceActivityCapture::class)->create($supervisor, $service->getKey(), [
            'execution_date' => '2026-12-12',
            'maintenance_activity_concept_id' => MaintenanceActivityConcept::factory()->create()->getKey(),
            'maintenance_unit_id' => MaintenanceUnit::factory()->create()->getKey(),
            'track_switch_id' => $switch->getKey(),
            'responsible_id' => $supervisor->getKey(),
            'quantity' => '1.00',
            'completion' => 'completed',
            'deviation_reason' => 'Sustitución de prueba.',
        ], $materialsUsed, $materialsRecovered);
    }

    /** @param array<int, array{0: Material, 1: string}> $additionalMaterials
     * @return array{MaintenanceService, Material, User, User, MaintenancePeriod}
     */
    private function materializedService(
        string $initialQuantity,
        ?Material $material = null,
        array $additionalMaterials = [],
        ?User $supervisor = null,
        ?User $reviewer = null,
        ?Plant $plant = null,
    ): array {
        $material ??= Material::factory()->create();
        $supervisor ??= User::factory()->create()->assignRole('Supervisor');
        $reviewer ??= User::factory()->create()->assignRole('Jefe de supervisores');
        $client = $plant === null ? Client::factory()->create(['active' => true]) : $plant->client;
        $plant ??= Plant::factory()->for($client)->create(['active' => true]);
        $service = MaintenanceService::factory()->for($plant)->create([
            'status' => MaintenanceServiceStatus::Active,
            'start_date' => '2026-12-10',
        ]);
        MaintenanceServiceSupervisor::factory()->for($service, 'service')->forSupervisor($supervisor)->create([
            'start_date' => '2026-12-10',
            'active' => true,
        ]);
        $period = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-16',
            'status' => MaintenancePeriodStatus::Open,
        ]);
        $materials = array_merge([[$material, $initialQuantity]], $additionalMaterials);
        $lifting = app(InventoryLiftingCapture::class)->createDraft($supervisor, $service->getKey(), [
            'counted_at' => '2026-12-10',
            'observations' => 'Levantamiento inicial de prueba.',
            'lines' => [],
        ]);
        app(InventoryLiftingCapture::class)->submit($supervisor, $service->getKey(), $lifting->getKey(), 1, 1, [
            'counted_at' => '2026-12-10',
            'observations' => 'Levantamiento inicial de prueba.',
            'lines' => array_map(fn (array $line): array => [
                'material_id' => $line[0]->getKey(),
                'quantity' => $line[1],
                'observations' => null,
            ], $materials),
        ]);
        app(InventoryLiftingReview::class)->approve($reviewer, $lifting->getKey(), 1);
        app(InventoryInitialMaterialization::class)->materialize($reviewer, $service->getKey());

        return [$service, $material, $supervisor, $reviewer, $period];
    }

    /** @return array{MaintenanceService, Material, User} */
    private function baseService(Material $material): array
    {
        $supervisor = User::factory()->create()->assignRole('Supervisor');
        $client = Client::factory()->create(['active' => true]);
        $plant = Plant::factory()->for($client)->create(['active' => true]);
        $service = MaintenanceService::factory()->for($plant)->create([
            'status' => MaintenanceServiceStatus::Active,
            'start_date' => '2026-12-10',
        ]);
        MaintenanceServiceSupervisor::factory()->for($service, 'service')->forSupervisor($supervisor)->create([
            'start_date' => '2026-12-10',
            'active' => true,
        ]);
        MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-16',
            'status' => MaintenancePeriodStatus::Open,
        ]);

        return [$service, $material, $supervisor];
    }
}
