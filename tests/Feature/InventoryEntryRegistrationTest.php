<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService as AdminViewMaintenanceService;
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryEntriesRelationManager;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\InventoryEntryRegistration;
use App\InventoryInitialMaterialization;
use App\InventoryLiftingCapture;
use App\InventoryLiftingReview;
use App\InventoryMovementType;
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
use App\Models\PlantMaterial;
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

class InventoryEntryRegistrationTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 14)->startOfDay());
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_entry_increases_the_service_balance_with_exact_audit_data(): void
    {
        [$service, $material, $supervisor, $reviewer, $period] = $this->materializedService('100.000');

        $movement = app(InventoryEntryRegistration::class)->register(
            $supervisor,
            $service->getKey(),
            $material->getKey(),
            '50.000',
            '2026-12-12',
            'Recepción de material.',
        );
        $balance = $service->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail();

        $this->assertSame(InventoryMovementType::Entry, $movement->type);
        $this->assertSame('100.000', $movement->balance_before);
        $this->assertSame('50.000', $movement->quantity);
        $this->assertSame('150.000', $movement->balance_after);
        $this->assertSame('2026-12-12 00:00:00', $movement->occurred_at->toDateTimeString());
        $this->assertSame($period->getKey(), $movement->maintenance_period_id);
        $this->assertSame($supervisor->getKey(), $movement->performed_by);
        $this->assertNull($movement->inventory_lifting_line_id);
        $this->assertSame('Recepción de material.', $movement->reason);
        $this->assertSame('150.000', $balance->quantity);
        $this->assertSame(2, InventoryMovement::query()->count());
        $this->assertSame('applied', app(InventoryInitialMaterialization::class)->status($reviewer, $service->getKey())['state']);
        $this->assertSame('applied', app(InventoryInitialMaterialization::class)->materialize($reviewer, $service->getKey())['state']);
        $this->assertSame('150.000', $balance->fresh()->quantity);
        $this->assertSame(2, InventoryMovement::query()->count());
        $this->assertDatabaseHas('plant_materials', [
            'plant_id' => $service->plant_id,
            'material_id' => $material->getKey(),
            'is_enabled' => true,
        ]);
    }

    public function test_consecutive_entries_increment_the_previous_balance_without_overwriting(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('10.250');
        $registration = app(InventoryEntryRegistration::class);

        $first = $registration->register($supervisor, $service->getKey(), $material->getKey(), '1.125', '2026-12-12');
        $second = $registration->register($supervisor, $service->getKey(), $material->getKey(), '2.375', '2026-12-13');

        $this->assertSame('10.250', $first->balance_before);
        $this->assertSame('11.375', $first->balance_after);
        $this->assertSame('11.375', $second->balance_before);
        $this->assertSame('13.750', $second->balance_after);
        $this->assertSame('13.750', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(3, InventoryMovement::query()->count());
    }

    public function test_identical_entry_data_is_not_deduplicated_without_a_persistent_operation_key(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('100.000');
        $registration = app(InventoryEntryRegistration::class);

        $first = $registration->register($supervisor, $service->getKey(), $material->getKey(), '20.000', '2026-12-12');
        $second = $registration->register($supervisor, $service->getKey(), $material->getKey(), '20.000', '2026-12-12');

        $this->assertNotSame($first->getKey(), $second->getKey());
        $this->assertSame('140.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(2, $service->inventoryEntries()->count());
    }

    public function test_zero_balance_from_the_initial_lifting_can_receive_a_positive_entry(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('0.000');

        $movement = app(InventoryEntryRegistration::class)->register($supervisor, $service->getKey(), $material->getKey(), '0.125', '2026-12-12');

        $this->assertSame('0.000', $movement->balance_before);
        $this->assertSame('0.125', $movement->balance_after);
        $this->assertSame('0.125', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
    }

    public function test_first_general_entries_for_active_n_and_r_create_zero_balances_without_plant_enablement(): void
    {
        $initialMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        [$service, , $supervisor] = $this->materializedService('5.000', $initialMaterial);
        $newMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        $recoveryMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);
        $registration = app(InventoryEntryRegistration::class);
        $newEntry = $registration->register($supervisor, $service->getKey(), $newMaterial->getKey(), '1.000', '2026-12-12');
        $recoveryEntry = $registration->register($supervisor, $service->getKey(), $recoveryMaterial->getKey(), '2.000', '2026-12-12');

        $this->assertSame('0.000', $newEntry->balance_before);
        $this->assertSame('1.000', $newEntry->balance_after);
        $this->assertSame('0.000', $recoveryEntry->balance_before);
        $this->assertSame('2.000', $recoveryEntry->balance_after);
        $this->assertDatabaseHas('service_material_balances', [
            'maintenance_service_id' => $service->getKey(),
            'material_id' => $newMaterial->getKey(),
            'quantity' => '1.000',
        ]);
        $this->assertDatabaseHas('service_material_balances', [
            'maintenance_service_id' => $service->getKey(),
            'material_id' => $recoveryMaterial->getKey(),
            'quantity' => '2.000',
        ]);
        $this->assertDatabaseMissing('plant_materials', [
            'plant_id' => $service->plant_id,
            'material_id' => $newMaterial->getKey(),
        ]);
        $this->assertDatabaseMissing('plant_materials', [
            'plant_id' => $service->plant_id,
            'material_id' => $recoveryMaterial->getKey(),
        ]);
        $this->assertSame(2, $service->inventoryMovements()->where('type', InventoryMovementType::Entry->value)->count());
    }

    public function test_zero_negative_overprecision_and_out_of_range_entries_are_rejected_without_writes(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('10.000');
        $registration = app(InventoryEntryRegistration::class);

        foreach (['0.000', '-1.000', '1.1234', '100000000000.000'] as $quantity) {
            try {
                $registration->register($supervisor, $service->getKey(), $material->getKey(), $quantity, '2026-12-12');
                $this->fail("La cantidad {$quantity} debió rechazarse.");
            } catch (ValidationException) {
                $this->assertSame('10.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
                $this->assertSame(1, InventoryMovement::query()->where('type', InventoryMovementType::Initial->value)->count());
            }
        }

        [$fullService, $fullMaterial, $fullSupervisor] = $this->materializedService('99999999999.000');

        try {
            $registration->register($fullSupervisor, $fullService->getKey(), $fullMaterial->getKey(), '1.000', '2026-12-12');
            $this->fail('El saldo posterior fuera de DECIMAL(14,3) debió rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertSame('99999999999.000', $fullService->serviceMaterialBalances()->where('material_id', $fullMaterial->getKey())->value('quantity'));
        $this->assertSame(1, $fullService->inventoryMovements()->count());
    }

    public function test_entry_is_rejected_until_approved_initial_inventory_is_materialized(): void
    {
        [$service, $material, $supervisor] = $this->baseService(Material::factory()->create());
        PlantMaterial::query()->create(['plant_id' => $service->plant_id, 'material_id' => $material->getKey(), 'is_enabled' => true]);

        $this->expectValidationField('inventory', fn () => app(InventoryEntryRegistration::class)->register(
            $supervisor,
            $service->getKey(),
            $material->getKey(),
            '5.000',
            '2026-12-12',
        ));

        $this->assertDatabaseCount('service_material_balances', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_entry_is_rejected_when_the_effective_date_has_no_open_period(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('4.000');

        $this->expectValidationField('effective_date', fn () => app(InventoryEntryRegistration::class)->register(
            $supervisor,
            $service->getKey(),
            $material->getKey(),
            '1.000',
            '2026-12-17',
        ));

        $this->assertSame('4.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(1, InventoryMovement::query()->count());
        $this->assertSame(1, $service->periods()->count());
    }

    public function test_active_material_is_receivable_when_locally_disabled_but_inactive_global_material_is_rejected(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('3.000');
        PlantMaterial::query()->where('plant_id', $service->plant_id)->where('material_id', $material->getKey())->update(['is_enabled' => false]);

        $movement = app(InventoryEntryRegistration::class)->register(
            $supervisor,
            $service->getKey(),
            $material->getKey(),
            '1.000',
            '2026-12-12',
        );
        $material->forceFill(['is_active' => false])->save();
        $this->expectValidationField('material_id', fn () => app(InventoryEntryRegistration::class)->register(
            $supervisor,
            $service->getKey(),
            $material->getKey(),
            '1.000',
            '2026-12-12',
        ));

        $this->assertSame('3.000', $movement->balance_before);
        $this->assertSame('4.000', $movement->balance_after);
        $this->assertSame('4.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(2, InventoryMovement::query()->count());
        $this->assertDatabaseHas('plant_materials', [
            'plant_id' => $service->plant_id,
            'material_id' => $material->getKey(),
            'is_enabled' => false,
        ]);
    }

    public function test_global_inactive_material_is_rejected_but_other_plant_association_does_not_block_entry(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('3.000');
        $material->forceFill(['is_active' => false])->save();

        $this->expectValidationField('material_id', fn () => app(InventoryEntryRegistration::class)->register(
            $supervisor,
            $service->getKey(),
            $material->getKey(),
            '1.000',
            '2026-12-12',
        ));

        $material->forceFill(['is_active' => true])->save();
        $otherPlant = Plant::factory()->create();
        $otherMaterial = Material::factory()->create();
        PlantMaterial::query()->create(['plant_id' => $otherPlant->getKey(), 'material_id' => $otherMaterial->getKey(), 'is_enabled' => true]);

        $otherPlantEntry = app(InventoryEntryRegistration::class)->register(
            $supervisor,
            $service->getKey(),
            $otherMaterial->getKey(),
            '1.000',
            '2026-12-12',
        );

        $this->assertSame('3.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame('0.000', $otherPlantEntry->balance_before);
        $this->assertSame('1.000', $otherPlantEntry->balance_after);
        $this->assertSame(2, InventoryMovement::query()->count());
    }

    public function test_entry_is_rejected_for_a_closed_period_or_a_service_that_no_longer_accepts_operations(): void
    {
        [$service, $material, $supervisor, , $period] = $this->materializedService('3.000');
        $period->update(['status' => MaintenancePeriodStatus::Submitted]);
        $this->expectValidationField('effective_date', fn () => app(InventoryEntryRegistration::class)->register($supervisor, $service->getKey(), $material->getKey(), '1.000', '2026-12-12'));
        $period->status = MaintenancePeriodStatus::Closed;
        $period->closed_at = now();
        $period->save();

        $this->expectValidationField('effective_date', fn () => app(InventoryEntryRegistration::class)->register(
            $supervisor,
            $service->getKey(),
            $material->getKey(),
            '1.000',
            '2026-12-12',
        ));

        [$completedService, $completedMaterial, $completedSupervisor] = $this->materializedService('3.000');
        $completedService->transitionTo(MaintenanceServiceStatus::Completed);

        try {
            app(InventoryEntryRegistration::class)->register($completedSupervisor, $completedService->getKey(), $completedMaterial->getKey(), '1.000', '2026-12-12');
            $this->fail('Un Servicio finalizado no debe aceptar entradas.');
        } catch (AuthorizationException) {
            $this->assertSame('3.000', $completedService->serviceMaterialBalances()->where('material_id', $completedMaterial->getKey())->value('quantity'));
            $this->assertSame(1, $completedService->inventoryMovements()->count());
        }
    }

    public function test_entry_is_independent_by_service_and_new_material_does_not_change_recovery_material(): void
    {
        $newMaterial = Material::factory()->create(['code' => 'KP-ENTRY-N', 'type' => MaterialType::Nuevo]);
        $recoveryMaterial = Material::factory()->create(['code' => 'KP-ENTRY-R', 'type' => MaterialType::Recobro]);
        [$serviceA, , $supervisor, $reviewer] = $this->materializedService('10.000', $newMaterial, [[$recoveryMaterial, '7.000']]);
        [$serviceB] = $this->materializedService('30.000', $newMaterial, [], $supervisor, $reviewer, $serviceA->plant);

        app(InventoryEntryRegistration::class)->register($supervisor, $serviceA->getKey(), $newMaterial->getKey(), '2.500', '2026-12-12');

        $this->assertSame('12.500', $serviceA->serviceMaterialBalances()->where('material_id', $newMaterial->getKey())->value('quantity'));
        $this->assertSame('7.000', $serviceA->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->value('quantity'));
        $this->assertSame('30.000', $serviceB->serviceMaterialBalances()->where('material_id', $newMaterial->getKey())->value('quantity'));
        $this->assertSame(4, InventoryMovement::query()->count());
    }

    public function test_unassigned_supervisor_cannot_register_an_entry(): void
    {
        [$service, $material] = $this->materializedService('6.000');
        $unassigned = User::factory()->create()->assignRole('Supervisor');

        try {
            app(InventoryEntryRegistration::class)->register($unassigned, $service->getKey(), $material->getKey(), '1.000', '2026-12-12');
            $this->fail('El Supervisor sin asignación debe ser rechazado.');
        } catch (AuthorizationException) {
            $this->assertSame('6.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
            $this->assertSame(1, InventoryMovement::query()->count());
        }
    }

    public function test_administrator_and_jefe_can_register_using_existing_permissions(): void
    {
        [$service, $material, , $reviewer] = $this->materializedService('5.000');
        $administrator = User::factory()->create()->assignRole('Administrador');
        $registration = app(InventoryEntryRegistration::class);

        $first = $registration->register($reviewer, $service->getKey(), $material->getKey(), '1.000', '2026-12-12');
        $second = $registration->register($administrator, $service->getKey(), $material->getKey(), '2.000', '2026-12-12');

        $this->assertSame('5.000', $first->balance_before);
        $this->assertSame('6.000', $second->balance_before);
        $this->assertSame('8.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
    }

    public function test_revoked_inventory_move_permission_is_rechecked_before_registering(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('6.000');
        Role::findByName('Supervisor', 'web')->revokePermissionTo(InventoryEntryRegistration::PERMISSION);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($supervisor->fresh(), 'web');
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));

        Livewire::test(SupervisorViewMaintenanceService::class, ['record' => $service->getKey()])
            ->assertOk()
            ->assertActionDoesNotExist('registerInventoryEntry');

        Livewire::test(InventoryEntriesRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => SupervisorViewMaintenanceService::class,
        ])->assertTableActionHidden('registerInventoryEntry');

        try {
            app(InventoryEntryRegistration::class)->register($supervisor, $service->getKey(), $material->getKey(), '1.000', '2026-12-12');
            $this->fail('El permiso revocado debe volver a validarse en servidor.');
        } catch (AuthorizationException) {
            $this->assertSame('6.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
            $this->assertSame(1, InventoryMovement::query()->count());
        }
    }

    public function test_failure_after_movement_insert_rolls_back_movement_and_balance(): void
    {
        [$service, , $supervisor] = $this->materializedService('8.000');
        $material = Material::factory()->create(['type' => MaterialType::Recobro]);
        Event::listen('eloquent.created: '.InventoryMovement::class, function (): void {
            throw new \RuntimeException('Falla de prueba después de insertar el movimiento.');
        });

        try {
            app(InventoryEntryRegistration::class)->register($supervisor, $service->getKey(), $material->getKey(), '1.000', '2026-12-12');
            $this->fail('La falla controlada debe propagarse.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Falla de prueba después de insertar el movimiento.', $exception->getMessage());
        }

        $this->assertDatabaseMissing('service_material_balances', [
            'maintenance_service_id' => $service->getKey(),
            'material_id' => $material->getKey(),
        ]);
        $this->assertSame(1, InventoryMovement::query()->count());
        $this->assertDatabaseMissing('inventory_movements', ['type' => InventoryMovementType::Entry->value]);
    }

    public function test_supervisor_can_register_an_entry_from_the_service_page_and_consult_its_history(): void
    {
        [$service, , $supervisor] = $this->materializedService('20.000');
        $material = Material::factory()->create(['type' => MaterialType::Nuevo]);
        $this->assertDatabaseMissing('plant_materials', [
            'plant_id' => $service->plant_id,
            'material_id' => $material->getKey(),
        ]);
        $this->actingAs($supervisor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));

        Livewire::test(SupervisorViewMaintenanceService::class, ['record' => $service->getKey()])
            ->assertOk()
            ->assertActionDoesNotExist('registerInventoryEntry');

        $manager = Livewire::test(InventoryEntriesRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => SupervisorViewMaintenanceService::class,
        ])
            ->assertTableActionVisible('registerInventoryEntry')
            ->callAction(TestAction::make('registerInventoryEntry')->table(), [
                'material_id' => $material->getKey(),
                'quantity' => '2.750',
                'effective_date' => '2026-12-12',
                'observations' => 'Recepción validada desde Filament.',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('La entrada de material se registró correctamente.');

        $entry = InventoryMovement::query()->where('type', InventoryMovementType::Entry->value)->firstOrFail();

        $initialMovement = InventoryMovement::query()->where('type', InventoryMovementType::Initial->value)->firstOrFail();

        $manager->assertCanSeeTableRecords([$entry])->assertCanNotSeeTableRecords([$initialMovement]);

        $this->assertSame('0.000', $entry->balance_before);
        $this->assertSame('2.750', $entry->balance_after);
        $this->assertSame('2.750', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(2, $service->inventoryMovements()->count());
    }

    public function test_administrator_can_register_from_the_admin_inventory_relation_manager_without_a_duplicate_page_action(): void
    {
        [$service, $material, , $reviewer] = $this->materializedService('20.000');
        $this->actingAs($reviewer, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(AdminViewMaintenanceService::class, ['record' => $service->getKey()])
            ->assertOk()
            ->assertActionDoesNotExist('registerInventoryEntry');

        $manager = Livewire::test(InventoryEntriesRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => AdminViewMaintenanceService::class,
        ])
            ->assertTableActionVisible('registerInventoryEntry')
            ->callAction(TestAction::make('registerInventoryEntry')->table(), [
                'material_id' => $material->getKey(),
                'quantity' => '1.250',
                'effective_date' => '2026-12-12',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('La entrada de material se registró correctamente.');

        $entry = InventoryMovement::query()->where('type', InventoryMovementType::Entry->value)->firstOrFail();

        $manager->assertCanSeeTableRecords([$entry]);
        $this->assertSame('21.250', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
    }

    public function test_supervisor_sees_period_and_chronology_rejections_without_partial_entries(): void
    {
        [$service, $material, $supervisor, , $first] = $this->materializedService('20.000');
        $first->update(['status' => MaintenancePeriodStatus::Submitted]);
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-12-17', 'end_date' => '2026-12-23', 'status' => MaintenancePeriodStatus::Open]);
        app(InventoryEntryRegistration::class)->register($supervisor, $service->id, $material->id, '1.000', '2026-12-20');
        $this->actingAs($supervisor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        $action = TestAction::make('registerInventoryEntry')->table();
        $manager = Livewire::test(InventoryEntriesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => SupervisorViewMaintenanceService::class]);
        $manager->callAction($action, ['material_id' => $material->id, 'quantity' => '1.000', 'effective_date' => '2026-12-11'])
            ->assertNotified('La fecha debe pertenecer a un Periodo abierto. Un Periodo enviado a revisión no admite movimientos.');
        $this->assertSame('21.000', $service->serviceMaterialBalances()->where('material_id', $material->id)->value('quantity'));
        $this->assertSame(2, $service->inventoryMovements()->count());
        $manager->set('mountedActions.0.data.effective_date', '2026-12-19')->call('callMountedAction')
            ->assertNotified('La fecha mínima permitida para este material es 20/12/2026.');
        $this->assertSame('21.000', $service->serviceMaterialBalances()->where('material_id', $material->id)->value('quantity'));
        $this->assertSame(2, $service->inventoryMovements()->count());
        $manager->set('mountedActions.0.data.effective_date', '2026-12-21')->call('callMountedAction')
            ->assertNotified('La entrada de material se registró correctamente.');
        $this->assertSame('22.000', $service->serviceMaterialBalances()->where('material_id', $material->id)->value('quantity'));
        $this->assertSame(3, $service->inventoryMovements()->count());
    }

    public function test_unexpected_entry_failure_is_not_disguised_as_a_validation_error(): void
    {
        [$service, $material, $supervisor] = $this->materializedService('20.000');
        $this->actingAs($supervisor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        Event::listen('eloquent.creating: '.InventoryMovement::class, fn () => throw new \RuntimeException('Falla inesperada de prueba'));
        try {
            Livewire::test(InventoryEntriesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => SupervisorViewMaintenanceService::class])
                ->callAction(TestAction::make('registerInventoryEntry')->table(), [
                    'material_id' => $material->id, 'quantity' => '1.000', 'effective_date' => '2026-12-12',
                ]);
            $this->fail('La falla inesperada debe propagarse.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Falla inesperada de prueba', $exception->getMessage());
        }
        $this->assertSame('20.000', $service->serviceMaterialBalances()->where('material_id', $material->id)->value('quantity'));
        $this->assertSame(1, $service->inventoryMovements()->count());
    }

    private function expectValidationField(string $field, callable $operation): void
    {
        try {
            $operation();
            $this->fail("La operación debía fallar en {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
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
            'lines' => array_map(fn (array $item): array => [
                'material_id' => $item[0]->getKey(),
                'quantity' => $item[1],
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
