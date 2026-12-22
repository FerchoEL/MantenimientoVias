<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\MaintenanceServiceResource as AdminMaintenanceServiceResource;
use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService as AdminViewMaintenanceService;
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryMovementsRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\ServiceMaterialBalancesRelationManager;
use App\Filament\Supervisor\Resources\MaintenanceServices\MaintenanceServiceResource as SupervisorMaintenanceServiceResource;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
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
use App\Models\ServiceMaterialBalance;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class InventoryConsultationTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_service_balances_show_zero_minimum_status_and_inactive_material_without_other_service_rows(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $service = MaintenanceService::factory()->create();
        $otherService = MaintenanceService::factory()->create();
        $newMaterial = Material::factory()->create(['code' => 'KP-CONSULT-N', 'type' => MaterialType::Nuevo]);
        $inactiveRecoveryMaterial = Material::factory()->create([
            'code' => 'KP-CONSULT-R',
            'type' => MaterialType::Recobro,
            'is_active' => false,
        ]);
        $belowMinimumMaterial = Material::factory()->create(['code' => 'KP-BELOW-MINIMUM']);
        $otherMaterial = Material::factory()->create(['code' => 'KP-OTHER-SERVICE']);
        $zeroBalance = ServiceMaterialBalance::factory()->for($service, 'service')->for($newMaterial)->create([
            'quantity' => '0.000',
            'minimum_quantity' => '2.000',
        ]);
        $inactiveBalance = ServiceMaterialBalance::factory()->for($service, 'service')->for($inactiveRecoveryMaterial)->create([
            'quantity' => '4.000',
        ]);
        $belowMinimumBalance = ServiceMaterialBalance::factory()->for($service, 'service')->for($belowMinimumMaterial)->create([
            'quantity' => '1.000',
            'minimum_quantity' => '2.000',
        ]);
        $foreignBalance = ServiceMaterialBalance::factory()->for($otherService, 'service')->for($otherMaterial)->create([
            'quantity' => '99.000',
        ]);
        $this->actingAs($administrator, 'web');

        $this->get(AdminMaintenanceServiceResource::getUrl('view', ['record' => $service, 'relation' => 'existencias']))
            ->assertOk()
            ->assertSeeLivewire(ServiceMaterialBalancesRelationManager::class);
        $this->get(AdminMaintenanceServiceResource::getUrl('view', ['record' => $service, 'relation' => 'movimientos']))
            ->assertOk()
            ->assertSeeLivewire(InventoryMovementsRelationManager::class);

        $manager = Livewire::test(ServiceMaterialBalancesRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => AdminViewMaintenanceService::class,
        ]);

        $manager->assertCanSeeTableRecords([$zeroBalance, $inactiveBalance, $belowMinimumBalance])
            ->assertCanNotSeeTableRecords([$foreignBalance])
            ->assertSee('Nuevo (N)')
            ->assertSee('Recobro (R)')
            ->assertSee('Agotado')
            ->assertSee('Bajo mínimo')
            ->assertSee('Normal')
            ->assertSee('Sin mínimo')
            ->assertTableActionDoesNotExist('edit')
            ->assertTableActionDoesNotExist('delete');

        $this->assertSame('0.000', $zeroBalance->fresh()->quantity);
        $this->assertSame('2.000', $zeroBalance->fresh()->minimum_quantity);
        $this->assertSame('4.000', $inactiveBalance->fresh()->quantity);

        $jefe = User::factory()->create()->assignRole('Jefe de supervisores');
        $this->actingAs($jefe, 'web');
        Livewire::test(ServiceMaterialBalancesRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => AdminViewMaintenanceService::class,
        ])->assertCanSeeTableRecords([$zeroBalance, $inactiveBalance, $belowMinimumBalance]);
    }

    public function test_inventory_movements_show_all_operational_types_and_filters_without_writes(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $supervisor = User::factory()->create()->assignRole('Supervisor');
        $reviewer = User::factory()->create()->assignRole('Jefe de supervisores');
        $plant = Plant::factory()->for(Client::factory()->create(['active' => true]))->create(['active' => true]);
        $service = MaintenanceService::factory()->for($plant)->create([
            'status' => MaintenanceServiceStatus::Active,
            'start_date' => '2026-12-10',
        ]);
        MaintenanceServiceSupervisor::factory()->for($service, 'service')->forSupervisor($supervisor)->create([
            'start_date' => '2026-12-10',
        ]);
        $performer = User::factory()->create();
        $firstPeriod = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-16',
            'status' => MaintenancePeriodStatus::Open,
        ]);
        $secondPeriod = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-07',
            'status' => MaintenancePeriodStatus::Open,
        ]);
        $material = Material::factory()->create(['code' => 'KP-MOVEMENT-N', 'type' => MaterialType::Nuevo]);
        $capture = app(InventoryLiftingCapture::class);
        $lifting = $capture->createDraft($supervisor, $service->getKey(), [
            'counted_at' => '2026-12-10',
            'observations' => 'Conteo inicial de prueba.',
            'lines' => [],
        ]);
        $lifting = $capture->submit($supervisor, $service->getKey(), $lifting->getKey(), 1, 1, [
            'counted_at' => '2026-12-10',
            'observations' => 'Conteo inicial de prueba.',
            'lines' => [['material_id' => $material->getKey(), 'quantity' => '4.000', 'observations' => null]],
        ]);
        $lifting = app(InventoryLiftingReview::class)->approve($reviewer, $lifting->getKey(), 1);
        app(InventoryInitialMaterialization::class)->materialize($reviewer, $service->getKey());
        $balance = ServiceMaterialBalance::query()->where('maintenance_service_id', $service->getKey())->where('material_id', $material->getKey())->firstOrFail();
        $initial = InventoryMovement::query()->where('inventory_lifting_line_id', $lifting->lines->firstOrFail()->getKey())->firstOrFail();
        $entry = $this->movement($balance, $firstPeriod, $performer, InventoryMovementType::Entry, '1.000', '4.000', '5.000');
        $exit = $this->movement($balance, $firstPeriod, $performer, InventoryMovementType::Exit, '1.000', '5.000', '4.000');
        $adjustmentIn = $this->movement($balance, $secondPeriod, $performer, InventoryMovementType::AdjustmentIn, '2.000', '4.000', '6.000', 'Corrección positiva.');
        $adjustmentOut = $this->movement($balance, $secondPeriod, $performer, InventoryMovementType::AdjustmentOut, '1.000', '6.000', '5.000', 'Corrección negativa.');
        $movementCount = InventoryMovement::query()->count();
        $this->actingAs($administrator, 'web');

        $manager = Livewire::test(InventoryMovementsRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => AdminViewMaintenanceService::class,
        ]);

        $manager->assertCanSeeTableRecords([$initial, $entry, $exit, $adjustmentIn, $adjustmentOut])
            ->assertSee('Inventario inicial')
            ->assertSee('Entrada')
            ->assertSee('Salida')
            ->assertSee('Ajuste positivo')
            ->assertSee('Ajuste negativo')
            ->assertTableActionDoesNotExist('edit')
            ->assertTableActionDoesNotExist('delete');

        $manager->filterTable('maintenance_period_id', $firstPeriod->getKey())
            ->assertCanSeeTableRecords([$initial, $entry, $exit])
            ->assertCanNotSeeTableRecords([$adjustmentIn, $adjustmentOut]);
        $manager->resetTableFilters()->filterTable('material', $material->getKey())
            ->assertCanSeeTableRecords([$initial, $entry, $exit, $adjustmentIn, $adjustmentOut]);
        $manager->resetTableFilters()->filterTable('type', InventoryMovementType::Exit->value)
            ->assertCanSeeTableRecords([$exit])
            ->assertCanNotSeeTableRecords([$entry, $adjustmentIn, $adjustmentOut]);

        $this->assertSame($movementCount, InventoryMovement::query()->count());
        $this->assertSame('4.000', $balance->fresh()->quantity);
    }

    public function test_supervisor_can_consult_only_assigned_service_inventory(): void
    {
        $supervisor = User::factory()->create()->assignRole('Supervisor');
        $authorizedService = MaintenanceService::factory()->create();
        $foreignService = MaintenanceService::factory()->create();
        MaintenanceServiceSupervisor::factory()->for($authorizedService, 'service')->forSupervisor($supervisor)->create();
        $material = Material::factory()->create(['code' => 'KP-SUPERVISOR-CONSULT']);
        $authorizedBalance = ServiceMaterialBalance::factory()->for($authorizedService, 'service')->for($material)->create(['quantity' => '3.000']);
        $foreignBalance = ServiceMaterialBalance::factory()->for($foreignService, 'service')->for($material)->create(['quantity' => '8.000']);
        $this->actingAs($supervisor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));

        Livewire::test(ServiceMaterialBalancesRelationManager::class, [
            'ownerRecord' => $authorizedService,
            'pageClass' => SupervisorViewMaintenanceService::class,
        ])->assertCanSeeTableRecords([$authorizedBalance]);

        $this->get(SupervisorMaintenanceServiceResource::getUrl('view', ['record' => $authorizedService, 'relation' => 'existencias']))
            ->assertOk()
            ->assertSeeLivewire(ServiceMaterialBalancesRelationManager::class);
        $this->get(SupervisorMaintenanceServiceResource::getUrl('view', ['record' => $authorizedService, 'relation' => 'movimientos']))
            ->assertOk()
            ->assertSeeLivewire(InventoryMovementsRelationManager::class);
        $this->get(SupervisorMaintenanceServiceResource::getUrl('view', ['record' => $foreignService]))
            ->assertNotFound();

        $this->assertSame('3.000', $authorizedBalance->fresh()->quantity);
        $this->assertSame('8.000', $foreignBalance->fresh()->quantity);
    }

    private function movement(
        ServiceMaterialBalance $balance,
        MaintenancePeriod $period,
        User $performer,
        InventoryMovementType $type,
        string $quantity,
        string $before,
        string $after,
        ?string $reason = null,
    ): InventoryMovement {
        return InventoryMovement::query()->create([
            'service_material_balance_id' => $balance->getKey(),
            'maintenance_period_id' => $period->getKey(),
            'type' => $type,
            'quantity' => $quantity,
            'balance_before' => $before,
            'balance_after' => $after,
            'occurred_at' => $period->start_date,
            'performed_by' => $performer->getKey(),
            'reason' => $reason,
        ]);
    }
}
