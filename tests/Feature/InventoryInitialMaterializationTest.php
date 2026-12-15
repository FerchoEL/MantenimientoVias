<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\Pages\ReviewInventoryLifting as ReviewInventoryLiftingPage;
use App\InventoryInitialMaterialization;
use App\InventoryLiftingCapture;
use App\InventoryLiftingReview;
use App\InventoryLiftingStatus;
use App\InventoryMovementType;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\MaterialType;
use App\Models\Client;
use App\Models\InventoryLifting;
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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\DatabaseTestCase;

class InventoryInitialMaterializationTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 14)->startOfDay());
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_approved_lines_materialize_exact_quantities_and_zero_in_the_first_open_period(): void
    {
        $materials = [
            Material::factory()->create(['code' => 'KP-INIT-01', 'type' => MaterialType::Nuevo]),
            Material::factory()->create(['code' => 'KP-INIT-02', 'type' => MaterialType::Recobro]),
            Material::factory()->create(['code' => 'KP-INIT-03', 'type' => MaterialType::Nuevo]),
            Material::factory()->create(['code' => 'KP-INIT-04', 'type' => MaterialType::Recobro]),
        ];
        [$service, $lifting, $period, $reviewer] = $this->approvedLifting([
            [$materials[0], '100.000'],
            [$materials[1], '250.125'],
            [$materials[2], '400.000'],
            [$materials[3], '0.000'],
        ]);

        $result = app(InventoryInitialMaterialization::class)->materialize($reviewer, $service->getKey());

        $this->assertSame('applied', $result['state']);
        $this->assertSame($period->getKey(), $result['period']->getKey());
        $this->assertSame(4, InventoryMovement::query()->count());
        $this->assertSame(4, ServiceMaterialBalance::query()->count());
        $this->assertSame(0, $service->inventoryMovements()->where('type', '!=', InventoryMovementType::Initial->value)->count());

        foreach ($lifting->lines as $line) {
            $movement = InventoryMovement::query()->where('inventory_lifting_line_id', $line->getKey())->firstOrFail();
            $balance = ServiceMaterialBalance::query()
                ->where('maintenance_service_id', $service->getKey())
                ->where('material_id', $line->material_id)
                ->firstOrFail();

            $this->assertSame($line->quantity, $movement->quantity);
            $this->assertSame('0.000', $movement->balance_before);
            $this->assertSame($line->quantity, $movement->balance_after);
            $this->assertSame($line->quantity, $balance->quantity);
            $this->assertSame($period->getKey(), $movement->maintenance_period_id);
            $this->assertSame('2026-12-10 00:00:00', $movement->occurred_at->toDateTimeString());
            $this->assertSame($reviewer->getKey(), $movement->performed_by);
            $this->assertSame(InventoryMovementType::Initial, $movement->type);
        }
    }

    public function test_repeated_materialization_is_idempotent_and_page_displays_the_applied_state(): void
    {
        [$service, , , $reviewer] = $this->approvedLifting([
            [Material::factory()->create(['code' => 'KP-IDEMPOTENT']), '19.375'],
        ]);
        $materialization = app(InventoryInitialMaterialization::class);

        $first = $materialization->materialize($reviewer, $service->getKey());
        $second = $materialization->materialize($reviewer, $service->getKey());

        $this->assertSame('applied', $first['state']);
        $this->assertStringContainsString('ya fue aplicado', $second['message']);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('service_material_balances', 1);

        $this->actingAs($reviewer, 'web');
        Livewire::test(ReviewInventoryLiftingPage::class, ['record' => $service->getKey()])
            ->assertSee('Aplicación al inventario del Servicio')
            ->assertSee('Aplicado')
            ->assertSee('KP-IDEMPOTENT')
            ->assertSee('19.375')
            ->assertActionHidden('materialize');
    }

    public function test_no_open_first_period_rejects_the_complete_operation_without_creating_a_period_or_accounting_rows(): void
    {
        [$service, , , $reviewer] = $this->approvedLifting([
            [Material::factory()->create(['code' => 'KP-NOPERIOD']), '4.000'],
        ], createPeriod: false);

        try {
            app(InventoryInitialMaterialization::class)->materialize($reviewer, $service->getKey());
            $this->fail('La materialización no debe crear Periodos automáticamente.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('inventory_materialization', $exception->errors());
        }

        $this->assertDatabaseCount('maintenance_periods', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('service_material_balances', 0);
    }

    public function test_admin_can_materialize_from_the_existing_review_page(): void
    {
        [$service] = $this->approvedLifting([
            [Material::factory()->create(['code' => 'KP-ADMIN-UI']), '6.500'],
        ]);
        $administrator = $this->userWithRole('Administrador');
        $this->actingAs($administrator, 'web');

        Livewire::test(ReviewInventoryLiftingPage::class, ['record' => $service->getKey()])
            ->assertSee('Pendiente')
            ->assertActionVisible('materialize')
            ->callAction('materialize')
            ->assertNotified('El inventario inicial aprobado se aplicó correctamente.');

        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('service_material_balances', 1);
    }

    public function test_preexisting_balance_without_matching_initial_movements_blocks_the_whole_operation(): void
    {
        [$service, $lifting, , $reviewer] = $this->approvedLifting([
            [Material::factory()->create(['code' => 'KP-CONFLICT']), '11.000'],
        ]);
        ServiceMaterialBalance::query()->create([
            'maintenance_service_id' => $service->getKey(),
            'material_id' => $lifting->lines->firstOrFail()->material_id,
            'quantity' => '0.000',
        ]);

        try {
            app(InventoryInitialMaterialization::class)->materialize($reviewer, $service->getKey());
            $this->fail('No se deben sobrescribir saldos preexistentes.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('inventory_materialization', $exception->errors());
        }

        $this->assertDatabaseCount('service_material_balances', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame('0.000', ServiceMaterialBalance::query()->firstOrFail()->quantity);
    }

    public function test_only_the_current_approved_revision_is_materialized(): void
    {
        [$service, $lifting, , $reviewer, $supervisor] = $this->approvedLifting([
            [Material::factory()->create(['code' => 'KP-REVISION']), '8.000'],
        ], approve: false);
        app(InventoryLiftingReview::class)->requestChanges($reviewer, $lifting->getKey(), 1, 'Ajustar cantidad.');
        app(InventoryLiftingReview::class)->openCorrections($supervisor, $service->getKey(), $lifting->getKey(), 1, $lifting->draft_version);

        $newQuantity = '10.250';
        app(InventoryLiftingCapture::class)->submit($supervisor, $service->getKey(), $lifting->getKey(), 2, 3, [
            'counted_at' => '2026-12-10',
            'observations' => 'Revisión corregida',
            'lines' => [[
                'material_id' => $lifting->lines()->where('revision', 1)->value('material_id'),
                'quantity' => $newQuantity,
                'observations' => null,
            ]],
        ]);
        app(InventoryLiftingReview::class)->approve($reviewer, $lifting->getKey(), 2);

        app(InventoryInitialMaterialization::class)->materialize($reviewer, $service->getKey());

        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('inventory_movements', [
            'inventory_lifting_line_id' => $lifting->lines()->where('revision', 2)->value('id'),
            'quantity' => $newQuantity,
        ]);
        $this->assertDatabaseMissing('inventory_movements', [
            'inventory_lifting_line_id' => $lifting->lines()->where('revision', 1)->value('id'),
        ]);
    }

    public function test_materialization_rechecks_permission_and_rejects_supervisors(): void
    {
        [$service, $lifting, , $reviewer, , $supervisor] = $this->approvedLifting([
            [Material::factory()->create(['code' => 'KP-AUTH']), '1.000'],
        ]);
        $role = Role::findByName('Jefe de supervisores', 'web');
        $role->revokePermissionTo(InventoryInitialMaterialization::PERMISSION);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([$reviewer, $supervisor] as $actor) {
            try {
                app(InventoryInitialMaterialization::class)->materialize($actor, $service->getKey());
                $this->fail('El actor sin permiso debía ser rechazado.');
            } catch (AuthorizationException|HttpException $exception) {
                if ($exception instanceof HttpException) {
                    $this->assertSame(403, $exception->getStatusCode());
                }
            }
        }

        $this->assertSame(InventoryLiftingStatus::Approved, $lifting->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('service_material_balances', 0);
    }

    public function test_draft_submitted_and_returned_liftings_cannot_be_materialized(): void
    {
        foreach (['draft', 'submitted', 'changes_requested'] as $status) {
            [$service, $lifting, , $reviewer] = $this->approvedLifting([
                [Material::factory()->create(['code' => 'KP-STATE-'.$status]), '3.000'],
            ]);
            DB::table('inventory_liftings')->where('id', $lifting->getKey())->update(['status' => $status]);

            try {
                app(InventoryInitialMaterialization::class)->materialize($reviewer, $service->getKey());
                $this->fail("No debe materializarse un levantamiento con estado {$status}.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('inventory_materialization', $exception->errors());
            }
        }

        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('service_material_balances', 0);
    }

    public function test_failure_on_a_later_line_rolls_back_all_balances_and_movements(): void
    {
        [$service, $lifting, , $reviewer] = $this->approvedLifting([
            [Material::factory()->create(['code' => 'KP-ROLLBACK-1']), '1.000'],
            [Material::factory()->create(['code' => 'KP-ROLLBACK-2']), '2.000'],
        ]);
        $secondLineId = (int) $lifting->lines()->where('revision', 1)->orderBy('id')->skip(1)->value('id');
        InventoryMovement::creating(function (InventoryMovement $movement) use ($secondLineId): void {
            if ((int) $movement->inventory_lifting_line_id === $secondLineId) {
                throw ValidationException::withMessages(['inventory_materialization' => 'Falla de prueba.']);
            }
        });

        try {
            app(InventoryInitialMaterialization::class)->materialize($reviewer, $service->getKey());
            $this->fail('La segunda línea debió provocar el rollback.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('inventory_movements', 0);
            $this->assertDatabaseCount('service_material_balances', 0);
        }
    }

    public function test_same_material_and_new_recovery_materials_remain_independent_by_service_and_material_id(): void
    {
        $newMaterial = Material::factory()->create(['code' => 'KP-N-MATERIAL', 'type' => MaterialType::Nuevo]);
        $recoveryMaterial = Material::factory()->create(['code' => 'KP-R-MATERIAL', 'type' => MaterialType::Recobro]);
        [$firstService, , , $reviewer] = $this->approvedLifting([
            [$newMaterial, '5.000'],
            [$recoveryMaterial, '2.000'],
        ]);
        [$secondService] = $this->approvedLifting([
            [$newMaterial, '9.000'],
        ]);
        $materialization = app(InventoryInitialMaterialization::class);

        $materialization->materialize($reviewer, $firstService->getKey());
        $materialization->materialize($reviewer, $secondService->getKey());

        $this->assertSame('5.000', ServiceMaterialBalance::query()->where('maintenance_service_id', $firstService->getKey())->where('material_id', $newMaterial->getKey())->value('quantity'));
        $this->assertSame('2.000', ServiceMaterialBalance::query()->where('maintenance_service_id', $firstService->getKey())->where('material_id', $recoveryMaterial->getKey())->value('quantity'));
        $this->assertSame('9.000', ServiceMaterialBalance::query()->where('maintenance_service_id', $secondService->getKey())->where('material_id', $newMaterial->getKey())->value('quantity'));
        $this->assertDatabaseCount('inventory_movements', 3);
    }

    /** @param array<int, array{0: Material, 1: string}> $materialQuantities
     * @return array{MaintenanceService, InventoryLifting, ?MaintenancePeriod, User, User, User}
     */
    private function approvedLifting(array $materialQuantities, bool $createPeriod = true, bool $approve = true): array
    {
        $supervisor = $this->userWithRole('Supervisor');
        $reviewer = $this->userWithRole('Jefe de supervisores');
        $client = Client::factory()->create(['active' => true]);
        $plant = Plant::factory()->for($client)->create(['active' => true]);
        $service = MaintenanceService::factory()->for($plant)->create([
            'status' => MaintenanceServiceStatus::Active,
            'start_date' => '2026-12-10',
            'end_date' => null,
        ]);
        MaintenanceServiceSupervisor::factory()->for($service, 'service')->forSupervisor($supervisor)->create([
            'start_date' => '2026-12-10',
            'end_date' => null,
            'active' => true,
        ]);
        $period = $createPeriod
            ? MaintenancePeriod::factory()->for($service, 'service')->create([
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-16',
                'status' => MaintenancePeriodStatus::Open,
            ])
            : null;
        $capture = app(InventoryLiftingCapture::class);
        $lifting = $capture->createDraft($supervisor, $service->getKey(), [
            'counted_at' => '2026-12-10',
            'observations' => 'Conteo físico inicial',
            'lines' => [],
        ]);
        $lifting = $capture->submit($supervisor, $service->getKey(), $lifting->getKey(), 1, 1, [
            'counted_at' => '2026-12-10',
            'observations' => 'Conteo físico inicial',
            'lines' => array_map(fn (array $item): array => [
                'material_id' => $item[0]->getKey(),
                'quantity' => $item[1],
                'observations' => null,
            ], $materialQuantities),
        ]);
        if ($approve) {
            $lifting = app(InventoryLiftingReview::class)->approve($reviewer, $lifting->getKey(), 1);
        }

        return [$service, $lifting, $period, $reviewer, $supervisor, $supervisor];
    }

    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create();
        $user->assignRole($roleName);

        return $user;
    }
}
