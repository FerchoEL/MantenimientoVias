<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService as AdminViewMaintenanceService;
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryAdjustmentsRelationManager;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\InventoryAdjustmentRegistration;
use App\InventoryEntryRegistration;
use App\InventoryExitRegistration;
use App\InventoryInitialMaterialization;
use App\InventoryLiftingCapture;
use App\InventoryLiftingReview;
use App\InventoryMovementType;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\MaterialType;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\MaintenanceActivity;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\Material;
use App\Models\Plant;
use App\Models\PlantMaterial;
use App\Models\ServiceMaterialBalance;
use App\Models\User;
use Brick\Math\BigDecimal;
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

class InventoryAdjustmentRegistrationTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 14)->startOfDay());
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_adjustment_in_increases_and_records_exact_audit_values(): void
    {
        [$service, $material, , $reviewer, $period] = $this->materializedService('50.125');

        $movement = $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '3.125');

        $this->assertSame(InventoryMovementType::AdjustmentIn, $movement->type);
        $this->assertSame('50.125', $movement->balance_before);
        $this->assertSame('3.125', $movement->quantity);
        $this->assertSame('53.250', $movement->balance_after);
        $this->assertSame($period->getKey(), $movement->maintenance_period_id);
        $this->assertSame('2026-12-12 00:00:00', $movement->occurred_at->toDateTimeString());
        $this->assertSame($reviewer->getKey(), $movement->performed_by);
        $this->assertNull($movement->maintenance_activity_id);
        $this->assertNull($movement->inventory_lifting_line_id);
        $this->assertSame('Diferencia detectada durante conteo físico.', $movement->reason);
        $this->assertSame('53.250', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
    }

    public function test_adjustment_out_decreases_balance_and_can_leave_exactly_zero(): void
    {
        [$service, $material, , $reviewer] = $this->materializedService('50.000');

        $movement = $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentOut->value, '50.000');

        $this->assertSame(InventoryMovementType::AdjustmentOut, $movement->type);
        $this->assertSame('50.000', $movement->balance_before);
        $this->assertSame('50.000', $movement->quantity);
        $this->assertSame('0.000', $movement->balance_after);
        $this->assertSame('0.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
    }

    public function test_identical_adjustment_submissions_are_preserved_as_distinct_auditable_movements(): void
    {
        [$service, $material, , $reviewer] = $this->materializedService('10.000');

        $first = $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.000');
        $second = $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.000');

        $this->assertNotSame($first->getKey(), $second->getKey());
        $this->assertSame('12.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(3, $service->inventoryMovements()->count());
    }

    public function test_later_adjustment_preserves_historical_entry_exit_and_recovery_movements(): void
    {
        $material = Material::factory()->create(['code' => 'KP-HISTORY-N', 'type' => MaterialType::Nuevo]);
        $recoveryMaterial = Material::factory()->create(['code' => 'KP-HISTORY-R', 'type' => MaterialType::Recobro]);
        [$service, , , $reviewer, $period] = $this->materializedService('10.000', $material, [[$recoveryMaterial, '5.000']]);
        $entry = app(InventoryEntryRegistration::class)->register($reviewer, $service->getKey(), $material->getKey(), '2.500', '2026-12-12', 'Entrada histórica.');
        $activity = MaintenanceActivity::factory()->for($service, 'service')->create();
        $exit = app(InventoryExitRegistration::class)->register($reviewer, $service->getKey(), $activity->getKey(), $material->getKey(), '1.250', '2026-12-12', 'Salida histórica.');
        $recovery = app(InventoryEntryRegistration::class)->register($reviewer, $service->getKey(), $recoveryMaterial->getKey(), '0.750', '2026-12-12', 'Recobro histórico.', $activity->getKey());
        $history = collect([$entry, $exit, $recovery])->mapWithKeys(fn (InventoryMovement $movement): array => [
            $movement->getKey() => collect([
                'service_material_balance_id',
                'maintenance_period_id',
                'maintenance_activity_id',
                'type',
                'quantity',
                'balance_before',
                'balance_after',
                'occurred_at',
                'performed_by',
                'reason',
            ])->mapWithKeys(function (string $attribute) use ($movement): array {
                $value = $movement->getRawOriginal($attribute);

                if (in_array($attribute, ['quantity', 'balance_before', 'balance_after'], true)) {
                    $value = BigDecimal::of((string) $value)->toScale(3)->__toString();
                }

                return [$attribute => $value];
            })->all(),
        ]);

        $adjustment = $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.125');

        foreach ($history as $movementId => $expectedAttributes) {
            $movement = InventoryMovement::query()->findOrFail($movementId);
            $actualAttributes = collect(array_keys($expectedAttributes))->mapWithKeys(function (string $attribute) use ($movement): array {
                $value = $movement->getRawOriginal($attribute);

                if (in_array($attribute, ['quantity', 'balance_before', 'balance_after'], true)) {
                    $value = BigDecimal::of((string) $value)->toScale(3)->__toString();
                }

                return [$attribute => $value];
            })->all();

            $this->assertSame($expectedAttributes, $actualAttributes);
        }
        $this->assertSame(InventoryMovementType::AdjustmentIn, $adjustment->type);
        $this->assertSame($period->getKey(), $adjustment->maintenance_period_id);
        $this->assertSame('12.375', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame('5.750', $service->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->value('quantity'));
    }

    public function test_insufficient_adjustment_out_is_rejected_without_writes(): void
    {
        [$service, $material, , $reviewer] = $this->materializedService('50.000');

        $this->expectValidationField('quantity', fn () => $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentOut->value, '60.000'));

        $this->assertSame('50.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(1, $service->inventoryMovements()->count());
    }

    public function test_adjustment_requires_positive_three_decimal_quantity_within_decimal_capacity(): void
    {
        [$service, $material, , $reviewer] = $this->materializedService('50.000');

        foreach (['0.000', '-1.000', '1.0001', '100000000000.000'] as $quantity) {
            try {
                $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, $quantity);
                $this->fail("La cantidad {$quantity} debía rechazarse.");
            } catch (ValidationException) {
                $this->assertSame('50.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
            }
        }

        $this->assertSame(1, $service->inventoryMovements()->count());

        [$fullService, $fullMaterial, , $fullReviewer] = $this->materializedService('99999999999.999');
        $this->expectValidationField('quantity', fn () => $this->register($fullReviewer, $fullService, $fullMaterial, InventoryMovementType::AdjustmentIn->value, '0.001'));
        $this->assertSame('99999999999.999', $fullService->serviceMaterialBalances()->where('material_id', $fullMaterial->getKey())->value('quantity'));
    }

    public function test_adjustment_rejects_blank_reason(): void
    {
        [$service, $material, , $reviewer] = $this->materializedService('10.000');

        foreach (['', "   \t"] as $reason) {
            try {
                app(InventoryAdjustmentRegistration::class)->register(
                    $reviewer,
                    $service->getKey(),
                    $material->getKey(),
                    InventoryMovementType::AdjustmentIn->value,
                    '1.000',
                    '2026-12-12',
                    $reason,
                );
                $this->fail('El motivo vacío debe rechazarse.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('reason', $exception->errors());
            }
        }

        $this->assertSame(1, $service->inventoryMovements()->count());
    }

    public function test_unmaterialized_inventory_cannot_be_adjusted(): void
    {
        [$service, $material, $reviewer] = $this->serviceWithoutMaterializedInventory();

        $this->expectValidationField('inventory', fn () => $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.000'));

        $this->assertSame(0, $service->inventoryMovements()->count());
        $this->assertSame(0, ServiceMaterialBalance::query()->where('maintenance_service_id', $service->getKey())->count());
    }

    public function test_active_material_can_be_adjusted_when_disabled_locally_but_balance_and_global_activity_are_still_required(): void
    {
        [$service, $material, , $reviewer] = $this->materializedService('5.000');
        PlantMaterial::query()->where('plant_id', $service->plant_id)->where('material_id', $material->getKey())->update(['is_enabled' => false]);

        $movement = $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.000');
        $this->assertSame('5.000', $movement->balance_before);
        $this->assertSame('6.000', $movement->balance_after);

        $materialWithoutBalance = Material::factory()->create();

        $this->expectValidationField('material_id', fn () => $this->register($reviewer, $service, $materialWithoutBalance, InventoryMovementType::AdjustmentIn->value, '1.000'));

        $material->forceFill(['is_active' => false])->save();
        $this->expectValidationField('material_id', fn () => $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.000'));

        $this->assertSame('6.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(2, $service->inventoryMovements()->count());
        $this->assertDatabaseHas('plant_materials', [
            'plant_id' => $service->plant_id,
            'material_id' => $material->getKey(),
            'is_enabled' => false,
        ]);
    }

    public function test_adjustments_are_independent_by_service_and_material_including_new_and_recovery_types(): void
    {
        $newMaterial = Material::factory()->create(['code' => 'KP-ADJ-N', 'type' => MaterialType::Nuevo]);
        $recoveryMaterial = Material::factory()->create(['code' => 'KP-ADJ-R', 'type' => MaterialType::Recobro]);
        [$serviceA, , , $reviewer] = $this->materializedService('10.000', $newMaterial, [[$recoveryMaterial, '7.000']]);
        [$serviceB] = $this->materializedService('30.000', $newMaterial, [], null, $reviewer, $serviceA->plant);

        $this->register($reviewer, $serviceA, $newMaterial, InventoryMovementType::AdjustmentOut->value, '2.000');

        $this->assertSame('8.000', $serviceA->serviceMaterialBalances()->where('material_id', $newMaterial->getKey())->value('quantity'));
        $this->assertSame('7.000', $serviceA->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->value('quantity'));
        $this->assertSame('30.000', $serviceB->serviceMaterialBalances()->where('material_id', $newMaterial->getKey())->value('quantity'));
    }

    public function test_only_administrator_and_jefe_with_permission_can_register_adjustments(): void
    {
        [$service, $material, $supervisor, $reviewer] = $this->materializedService('10.000');
        $administrator = User::factory()->create()->assignRole('Administrador');

        $first = $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.000');
        $second = $this->register($administrator, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.000');

        $this->assertSame('10.000', $first->balance_before);
        $this->assertSame('11.000', $second->balance_before);
        Role::findByName('Supervisor', 'web')->givePermissionTo(InventoryAdjustmentRegistration::PERMISSION);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->expectException(AuthorizationException::class);
        $this->register($supervisor, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.000');
    }

    public function test_closed_period_and_out_of_service_date_are_rejected(): void
    {
        [$service, $material, , $reviewer, $period] = $this->materializedService('5.000');

        $this->expectValidationField('effective_date', fn () => $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.000', '2026-12-17'));

        $period->update(['status' => MaintenancePeriodStatus::Submitted]);
        $this->expectValidationField('effective_date', fn () => $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.000'));
        $period->status = MaintenancePeriodStatus::Closed;
        $period->closed_at = now();
        $period->save();

        $this->expectValidationField('effective_date', fn () => $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.000'));
    }

    public function test_failure_after_movement_insert_rolls_back_movement_and_balance(): void
    {
        [$service, $material, , $reviewer] = $this->materializedService('8.000');
        Event::listen('eloquent.created: '.InventoryMovement::class, function (): void {
            throw new \RuntimeException('Falla controlada después de crear el ajuste.');
        });

        try {
            $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '2.000');
            $this->fail('La falla controlada debe propagarse.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Falla controlada después de crear el ajuste.', $exception->getMessage());
        }

        $this->assertSame('8.000', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame(1, $service->inventoryMovements()->count());
    }

    public function test_admin_relation_manager_registers_and_lists_adjustments_while_supervisor_cannot_register(): void
    {
        [$service, $material, $supervisor, $reviewer] = $this->materializedService('20.000');
        PlantMaterial::query()->where('plant_id', $service->plant_id)->delete();
        $this->actingAs($reviewer, 'web');

        Livewire::test(AdminViewMaintenanceService::class, ['record' => $service->getKey()])
            ->assertOk()
            ->assertActionDoesNotExist('registerInventoryAdjustment');

        $manager = Livewire::test(InventoryAdjustmentsRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => AdminViewMaintenanceService::class,
        ])->assertTableActionVisible('registerInventoryAdjustment')
            ->assertTableActionVisible('configureInventoryMinimum')
            ->callAction(TestAction::make('registerInventoryAdjustment')->table(), [
                'material_id' => $material->getKey(),
                'type' => InventoryMovementType::AdjustmentIn->value,
                'quantity' => '2.500',
                'effective_date' => '2026-12-12',
                'reason' => 'Corrección verificada de inventario.',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('El ajuste de inventario se registró correctamente.');

        $movement = InventoryMovement::query()->where('type', InventoryMovementType::AdjustmentIn->value)->firstOrFail();
        $manager->assertCanSeeTableRecords([$movement]);
        $this->assertSame('22.500', $service->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));

        $manager->callAction(TestAction::make('configureInventoryMinimum')->table(), [
            'material_id' => $material->getKey(),
            'minimum_quantity' => '25.000',
        ])->assertHasNoFormErrors()
            ->assertNotified('La existencia mínima se guardó correctamente.');

        $this->assertDatabaseHas('service_material_balances', [
            'maintenance_service_id' => $service->getKey(),
            'material_id' => $material->getKey(),
            'quantity' => '22.500',
            'minimum_quantity' => '25.000',
        ]);

        $this->actingAs($supervisor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        Livewire::test(InventoryAdjustmentsRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => SupervisorViewMaintenanceService::class,
        ])->assertTableActionHidden('registerInventoryAdjustment')
            ->assertTableActionHidden('configureInventoryMinimum')
            ->assertCanSeeTableRecords([$movement]);
    }

    public function test_adjustment_form_shows_period_and_chronology_errors_without_changing_balance(): void
    {
        [$service, $material, , $reviewer, $first] = $this->materializedService('20.000');
        $first->update(['status' => MaintenancePeriodStatus::Submitted]);
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-12-17', 'end_date' => '2026-12-23', 'status' => MaintenancePeriodStatus::Open]);
        $this->register($reviewer, $service, $material, InventoryMovementType::AdjustmentIn->value, '1.000', '2026-12-20');
        $this->actingAs($reviewer, 'web');
        $manager = Livewire::test(InventoryAdjustmentsRelationManager::class, ['ownerRecord' => $service, 'pageClass' => AdminViewMaintenanceService::class]);
        $manager->callAction(TestAction::make('registerInventoryAdjustment')->table(), [
            'material_id' => $material->id, 'type' => InventoryMovementType::AdjustmentIn->value,
            'quantity' => '1.000', 'effective_date' => '2026-12-11', 'reason' => 'Conteo',
        ])->assertNotified('La fecha debe pertenecer a un Periodo abierto. Un Periodo enviado a revisión no admite movimientos.');
        $manager->set('mountedActions.0.data.effective_date', '2026-12-19')->call('callMountedAction')
            ->assertNotified('La fecha mínima permitida para este material es 20/12/2026.');
        $this->assertSame('21.000', $service->serviceMaterialBalances()->where('material_id', $material->id)->value('quantity'));
        $this->assertSame(2, $service->inventoryMovements()->count());
    }

    private function register(
        User $actor,
        MaintenanceService $service,
        Material $material,
        string $type,
        string $quantity,
        string $effectiveDate = '2026-12-12',
    ): InventoryMovement {
        return app(InventoryAdjustmentRegistration::class)->register(
            $actor,
            $service->getKey(),
            $material->getKey(),
            $type,
            $quantity,
            $effectiveDate,
            'Diferencia detectada durante conteo físico.',
        );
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
    private function materializedService(string $initialQuantity, ?Material $material = null, array $additionalMaterials = [], ?User $supervisor = null, ?User $reviewer = null, ?Plant $plant = null): array
    {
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
    private function serviceWithoutMaterializedInventory(): array
    {
        $material = Material::factory()->create();
        $supervisor = User::factory()->create()->assignRole('Supervisor');
        $reviewer = User::factory()->create()->assignRole('Jefe de supervisores');
        $plant = Plant::factory()->for(Client::factory()->create(['active' => true]))->create(['active' => true]);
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
        PlantMaterial::query()->create(['plant_id' => $plant->getKey(), 'material_id' => $material->getKey(), 'is_enabled' => true]);

        return [$service, $material, $reviewer];
    }
}
