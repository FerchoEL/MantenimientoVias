<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService as AdminViewMaintenanceService;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\InventoryAdjustmentRegistration;
use App\InventoryEntryRegistration;
use App\InventoryExitRegistration;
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
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\MaintenanceUnit;
use App\Models\Material;
use App\Models\Plant;
use App\Models\ServiceMaterialBalance;
use App\Models\User;
use App\ReportFrequency;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class MaintenancePeriodInventoryConsolidationTest extends DatabaseTestCase
{
    public function test_supervisor_views_provisional_inventory_without_changing_accounting(): void
    {
        $material = Material::factory()->create(['code' => 'KP-TEST']);
        $untouched = Material::factory()->create(['code' => 'KP-SIN-MOV']);
        [$service, $period, $manager, $supervisor] = $this->serviceWithAppliedInitial([[$material, '100.000'], [$untouched, '8.000']]);
        $this->addMovement($period, $service, $material, $manager, InventoryMovementType::Entry, '12.000');
        $this->addMovement($period, $service, $material, $manager, InventoryMovementType::Exit, '4.000');
        $this->addMovement($period, $service, $material, $manager, InventoryMovementType::AdjustmentIn, '2.000');
        $this->addMovement($period, $service, $material, $manager, InventoryMovementType::AdjustmentOut, '1.000');
        $new = Material::factory()->create(['code' => 'KP-NUEVO']);
        app(InventoryEntryRegistration::class)->register($manager, $service->id, $new->id, '3.000', '2026-12-12');
        $movements = InventoryMovement::query()->count();
        $balances = $service->serviceMaterialBalances()->orderBy('id')->pluck('quantity', 'id')->all();

        $this->actingAs($supervisor);
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        $component = Livewire::test(SupervisorViewMaintenanceService::class, ['record' => $service->id])
            ->assertActionVisible('reviewPeriodInventory')
            ->mountAction('reviewPeriodInventory')
            ->assertActionMounted('reviewPeriodInventory')
            ->set('mountedActions.0.data.period_id', $period->id);
        $html = $component->instance()->getSchema('mountedActionSchema0')->toHtml();
        foreach (['Provisional', 'KP-TEST', 'KP-SIN-MOV', 'KP-NUEVO', '100.000', '12.000', '4.000', '2.000', '1.000', '109.000'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertMatchesRegularExpression('/KP-TEST.*?100\.000.*?12\.000.*?4\.000.*?2\.000.*?1\.000.*?109\.000/s', $html);
        $this->assertMatchesRegularExpression('/KP-NUEVO.*?0\.000.*?3\.000.*?0\.000.*?0\.000.*?0\.000.*?3\.000/s', $html);

        $this->assertSame($movements, InventoryMovement::query()->count());
        $this->assertSame($balances, $service->serviceMaterialBalances()->orderBy('id')->pluck('quantity', 'id')->all());
        $this->assertDatabaseCount('maintenance_period_inventories', 0);
        $this->assertSame(MaintenancePeriodStatus::Open, $period->fresh()->status);
    }

    public function test_inventory_modal_rejects_foreign_period_and_explains_missing_previous_snapshot(): void
    {
        [$service, $first, , $supervisor] = $this->serviceWithAppliedInitial([[Material::factory()->create(), '1.000']]);
        [$other, $foreign] = $this->serviceWithAppliedInitial([[Material::factory()->create(), '2.000']]);
        $later = MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-12-17', 'end_date' => '2026-12-23']);
        $this->actingAs($supervisor);
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));

        $component = Livewire::test(SupervisorViewMaintenanceService::class, ['record' => $service->id])
            ->mountAction('reviewPeriodInventory');
        $options = $component->instance()->getSchema('mountedActionSchema0')->getComponent('period_id')->getOptions();
        $this->assertArrayHasKey($first->id, $options);
        $this->assertArrayHasKey($later->id, $options);
        $this->assertArrayNotHasKey($foreign->id, $options);
        $component->set('mountedActions.0.data.period_id', $foreign->id);
        $this->assertStringContainsString('Seleccione un Periodo válido de este Servicio.', $component->instance()->getSchema('mountedActionSchema0')->toHtml());
        $component->set('mountedActions.0.data.period_id', $later->id);
        $this->assertStringContainsString('Falta un corte definitivo anterior', $component->instance()->getSchema('mountedActionSchema0')->toHtml());
        $this->assertDatabaseCount('maintenance_period_inventories', 0);
    }

    public function test_supervisor_without_assignment_cannot_view_service_inventory(): void
    {
        [$service] = $this->serviceWithAppliedInitial([[Material::factory()->create(), '1.000']]);
        $outsider = User::factory()->create()->assignRole('Supervisor');
        $this->actingAs($outsider);
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        Livewire::test(SupervisorViewMaintenanceService::class, ['record' => $service->id])->assertNotFound();
    }

    public function test_inconsistent_movements_show_the_domain_error_without_a_technical_exception(): void
    {
        $material = Material::factory()->create();
        [$service, $period, $manager, $supervisor] = $this->serviceWithAppliedInitial([[$material, '10.000']]);
        $this->addMovement($period, $service, $material, $manager, InventoryMovementType::Entry, '1.000', '2026-12-13');
        $this->addMovement($period, $service, $material, $manager, InventoryMovementType::Entry, '2.000', '2026-12-12');
        $this->actingAs($supervisor);
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        $component = Livewire::test(SupervisorViewMaintenanceService::class, ['record' => $service->id])
            ->mountAction('reviewPeriodInventory')->set('mountedActions.0.data.period_id', $period->id);
        $html = $component->instance()->getSchema('mountedActionSchema0')->toHtml();
        $this->assertStringContainsString('La secuencia de saldos de los movimientos no coincide', $html);
        $this->assertStringNotContainsString('ValidationException', $html);
    }

    public function test_inventory_permission_is_required_even_when_service_is_visible(): void
    {
        [$service, , , $supervisor] = $this->serviceWithAppliedInitial([[Material::factory()->create(), '1.000']]);
        $supervisor->roles()->first()->revokePermissionTo('maintenance.inventory.view');
        $this->actingAs($supervisor);
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        Livewire::test(SupervisorViewMaintenanceService::class, ['record' => $service->id])
            ->assertActionHidden('reviewPeriodInventory');
    }

    public function test_admin_and_chief_can_open_inventory_review(): void
    {
        [$service, $period, $manager] = $this->serviceWithAppliedInitial([[Material::factory()->create(), '1.000']]);
        $admin = User::factory()->create()->assignRole('Administrador');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        foreach ([$manager, $admin] as $actor) {
            $this->actingAs($actor);
            $component = Livewire::test(AdminViewMaintenanceService::class, ['record' => $service->id])
                ->assertActionVisible('reviewPeriodInventory')->mountAction('reviewPeriodInventory')
                ->set('mountedActions.0.data.period_id', $period->id);
            $this->assertStringContainsString('Provisional', $component->instance()->getSchema('mountedActionSchema0')->toHtml());
        }
    }

    public function test_approved_period_displays_only_its_existing_historical_snapshot(): void
    {
        $material = Material::factory()->create(['code' => 'KP-HIST']);
        [$service, $period, $manager] = $this->serviceWithAppliedInitial([[$material, '9.000']]);
        $period->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $this->actingAs($manager);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $component = Livewire::test(AdminViewMaintenanceService::class, ['record' => $service->id])
            ->mountAction('reviewPeriodInventory')->set('mountedActions.0.data.period_id', $period->id);
        $this->assertStringContainsString('No hay un corte histórico definitivo disponible', $component->instance()->getSchema('mountedActionSchema0')->toHtml());
        app(MaintenancePeriodInventoryConsolidation::class)->materialize($manager, $period->id);
        $component = Livewire::test(AdminViewMaintenanceService::class, ['record' => $service->id])
            ->mountAction('reviewPeriodInventory')->set('mountedActions.0.data.period_id', $period->id);
        $html = $component->instance()->getSchema('mountedActionSchema0')->toHtml();
        $this->assertStringContainsString('Histórico definitivo', $html);
        $this->assertStringContainsString('KP-HIST', $html);
        $this->assertStringContainsString('9.000', $html);
    }

    public static function backdatedMovementTypes(): array
    {
        return ['entrada' => ['entry'], 'salida' => ['exit'], 'ajuste positivo' => ['adjustment_in'], 'ajuste negativo' => ['adjustment_out']];
    }

    #[DataProvider('backdatedMovementTypes')]
    public function test_backdated_operations_are_rejected_without_partial_writes(string $type): void
    {
        $material = Material::factory()->create();
        [$service, , $manager] = $this->serviceWithAppliedInitial([[$material, '100.000']]);
        $entry = app(InventoryEntryRegistration::class)->register($manager, $service->id, $material->id, '10.000', '2026-12-14');
        $activity = $service->activities()->create([
            'maintenance_activity_concept_id' => MaintenanceActivityConcept::factory()->create()->id,
            'maintenance_unit_id' => MaintenanceUnit::factory()->create()->id,
            'responsible_id' => $manager->id, 'origin' => 'unprogrammed', 'status' => 'pending',
            'created_by' => $manager->id, 'updated_by' => $manager->id,
        ]);

        try {
            match ($type) {
                'entry' => app(InventoryEntryRegistration::class)->register($manager, $service->id, $material->id, '1.000', '2026-12-13'),
                'exit' => app(InventoryExitRegistration::class)->register($manager, $service->id, $activity->id, $material->id, '1.000', '2026-12-13'),
                default => app(InventoryAdjustmentRegistration::class)->register($manager, $service->id, $material->id, $type, '1.000', '2026-12-13', 'Conteo'),
            };
            $this->fail('Se esperaba un rechazo cronológico.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('14/12/2026', $exception->errors()['effective_date'][0]);
        }

        $this->assertSame('110.000', $service->serviceMaterialBalances()->where('material_id', $material->id)->firstOrFail()->quantity);
        $this->assertSame('100.000', $entry->fresh()->balance_before);
        $this->assertSame('110.000', $entry->fresh()->balance_after);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_same_day_and_later_entries_are_allowed_and_other_materials_and_services_are_independent(): void
    {
        $material = Material::factory()->create();
        $other = Material::factory()->create();
        [$service, , $manager] = $this->serviceWithAppliedInitial([[$material, '100.000'], [$other, '20.000']]);
        [$secondService, , $secondManager] = $this->serviceWithAppliedInitial([[$material, '30.000']]);
        $registration = app(InventoryEntryRegistration::class);
        $registration->register($manager, $service->id, $material->id, '1.000', '2026-12-14');
        $same = $registration->register($manager, $service->id, $material->id, '2.000', '2026-12-14');
        $later = $registration->register($manager, $service->id, $material->id, '3.000', '2026-12-15');
        $independentMaterial = $registration->register($manager, $service->id, $other->id, '4.000', '2026-12-11');
        $independentService = $registration->register($secondManager, $secondService->id, $material->id, '5.000', '2026-12-11');

        $this->assertSame('101.000', $same->balance_before);
        $this->assertSame('106.000', $later->balance_after);
        $this->assertSame('24.000', $independentMaterial->balance_after);
        $this->assertSame('35.000', $independentService->balance_after);
        $this->assertRejected(fn () => $registration->register($manager, $service->id, $other->id, '1.000', '2026-12-09'), 'effective_date');
    }

    public function test_initial_movement_establishes_the_minimum_date_within_the_first_period(): void
    {
        $material = Material::factory()->create();
        [$service, , $manager] = $this->serviceWithAppliedInitial([[$material, '10.000']], countedAt: '2026-12-12');

        $this->assertRejected(fn () => app(InventoryEntryRegistration::class)->register($manager, $service->id, $material->id, '1.000', '2026-12-11'), 'effective_date');
        $this->assertSame('10.000', $service->serviceMaterialBalances()->sole()->quantity);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_chronological_november_and_december_entries_show_operational_balance_and_snapshot_continuity(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 12:00:00', config('app.timezone')));
        $material = Material::factory()->create();
        [$service, $november, $manager] = $this->serviceWithAppliedInitial([[$material, '100.000']], '2026-11-01', '2026-11-30', frequency: ReportFrequency::Monthly);
        $december = MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
        $registration = app(InventoryEntryRegistration::class);
        $novemberEntry = $registration->register($manager, $service->id, $material->id, '20.000', '2026-11-10');
        $decemberEntry = $registration->register($manager, $service->id, $material->id, '10.000', '2026-12-05');

        $this->assertSame('100.000', $novemberEntry->balance_before);
        $this->assertSame('120.000', $novemberEntry->balance_after);
        $this->assertSame('120.000', $decemberEntry->balance_before);
        $this->assertSame('130.000', $decemberEntry->balance_after);
        $this->assertSame('130.000', $service->serviceMaterialBalances()->where('material_id', $material->id)->firstOrFail()->quantity);
        $consolidation = app(MaintenancePeriodInventoryConsolidation::class);
        $preview = array_values($consolidation->calculate($manager, $november->id))[0];
        $this->assertSame('120.000', $preview['final_quantity']);
        $this->assertRejected(fn () => $consolidation->calculate($manager, $december->id), 'period');
        $this->assertDatabaseCount('maintenance_period_inventories', 0);

        // Approval is not implemented; setting the state is an isolated test fixture only.
        $november->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);
        $snapshot = $consolidation->materialize($manager, $november->id);
        $decemberPreview = array_values($consolidation->calculate($manager, $december->id))[0];
        $this->assertSame('120.000', $snapshot->lines()->sole()->final_quantity);
        $this->assertSame('120.000', $decemberPreview['initial_quantity']);
        $this->assertSame('10.000', $decemberPreview['entries_quantity']);
        $this->assertSame('130.000', $decemberPreview['final_quantity']);
    }

    public function test_backdated_november_entry_after_december_entry_is_rejected_without_corrupting_the_chain(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 12:00:00', config('app.timezone')));
        $material = Material::factory()->create();
        [$service, $november, $manager] = $this->serviceWithAppliedInitial([[$material, '100.000']], '2026-11-01', '2026-11-30', frequency: ReportFrequency::Monthly);
        $december = MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
        $registration = app(InventoryEntryRegistration::class);
        $decemberEntry = $registration->register($manager, $service->id, $material->id, '10.000', '2026-12-05');
        $this->assertRejected(fn () => $registration->register($manager, $service->id, $material->id, '20.000', '2026-11-10'), 'effective_date');

        $this->assertSame('100.000', $decemberEntry->balance_before);
        $this->assertSame('110.000', $decemberEntry->balance_after);
        $this->assertSame('110.000', $service->serviceMaterialBalances()->where('material_id', $material->id)->firstOrFail()->quantity);
        $consolidation = app(MaintenancePeriodInventoryConsolidation::class);
        $this->assertSame('100.000', array_values($consolidation->calculate($manager, $november->id))[0]['final_quantity']);
        $this->assertRejectedWithMessage(fn () => $consolidation->calculate($manager, $december->id), 'Falta un corte definitivo anterior del mismo Servicio; no se puede continuar la cadena.');
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('maintenance_period_inventories', 0);
    }

    public function test_backdated_entry_within_november_is_rejected_and_preview_remains_valid(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 12:00:00', config('app.timezone')));
        $material = Material::factory()->create();
        [$service, $november, $manager] = $this->serviceWithAppliedInitial([[$material, '100.000']], '2026-11-01', '2026-11-30', frequency: ReportFrequency::Monthly);
        $registration = app(InventoryEntryRegistration::class);
        $later = $registration->register($manager, $service->id, $material->id, '10.000', '2026-11-20');
        $this->assertRejected(fn () => $registration->register($manager, $service->id, $material->id, '20.000', '2026-11-10'), 'effective_date');

        $this->assertSame('100.000', $later->balance_before);
        $this->assertSame('110.000', array_values(app(MaintenancePeriodInventoryConsolidation::class)->calculate($manager, $november->id))[0]['final_quantity']);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_initial_lifting_dated_after_first_period_cannot_be_materialized(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 12:00:00', config('app.timezone')));
        $material = Material::factory()->create();
        [$service, , $manager] = $this->serviceWithAppliedInitial([[$material, '100.000']], '2026-11-01', '2026-11-30', '2026-12-02', ReportFrequency::Monthly, false);
        $this->assertSame('blocked', app(InventoryInitialMaterialization::class)->status($manager, $service->id)['state']);
        $this->assertRejected(fn () => app(InventoryInitialMaterialization::class)->materialize($manager, $service->id), 'inventory_materialization');
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('service_material_balances', 0);
        $this->assertDatabaseCount('maintenance_period_inventories', 0);
    }

    public static function subsequentInventoryOperations(): array
    {
        return ['salida' => ['exit'], 'ajuste' => ['adjustment'], 'material nuevo' => ['new_material']];
    }

    #[DataProvider('subsequentInventoryOperations')]
    public function test_initial_materialization_remains_applied_after_valid_subsequent_operations(string $operation): void
    {
        $material = Material::factory()->create();
        [$service, , $manager] = $this->serviceWithAppliedInitial([[$material, '100.000']]);
        if ($operation === 'exit') {
            $activity = $service->activities()->create([
                'maintenance_activity_concept_id' => MaintenanceActivityConcept::factory()->create()->id,
                'maintenance_unit_id' => MaintenanceUnit::factory()->create()->id,
                'responsible_id' => $manager->id, 'origin' => 'unprogrammed', 'status' => 'pending',
                'created_by' => $manager->id, 'updated_by' => $manager->id,
            ]);
            app(InventoryExitRegistration::class)->register($manager, $service->id, $activity->id, $material->id, '5.000', '2026-12-12');
        } elseif ($operation === 'adjustment') {
            app(InventoryAdjustmentRegistration::class)->register($manager, $service->id, $material->id, 'adjustment_in', '5.000', '2026-12-12', 'Conteo físico');
        } else {
            $new = Material::factory()->create();
            app(InventoryEntryRegistration::class)->register($manager, $service->id, $new->id, '5.000', '2026-12-12');
        }

        $state = app(InventoryInitialMaterialization::class)->status($manager, $service->id);
        $this->assertSame('applied', $state['state']);
        $this->assertSame('applied', app(InventoryInitialMaterialization::class)->materialize($manager, $service->id)['state']);
        $entry = app(InventoryEntryRegistration::class)->register($manager, $service->id, $material->id, '1.000', '2026-12-13');
        $this->assertSame('1.000', $entry->quantity);
        $this->assertDatabaseCount('inventory_movements', 3);
    }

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
    private function serviceWithAppliedInitial(array $materials, string $start = '2026-12-10', string $end = '2026-12-16', ?string $countedAt = null, ReportFrequency $frequency = ReportFrequency::Weekly, bool $materialize = true): array
    {
        $countedAt ??= $start;
        $supervisor = User::factory()->create();
        $supervisor->assignRole('Supervisor');
        $manager = User::factory()->create();
        $manager->assignRole('Jefe de supervisores');
        $client = Client::factory()->create(['active' => true]);
        $plant = Plant::factory()->for($client)->create(['active' => true]);
        $service = MaintenanceService::factory()->for($plant)->create([
            'status' => MaintenanceServiceStatus::Active, 'start_date' => $start, 'end_date' => null,
            'report_frequency' => $frequency,
        ]);
        MaintenanceServiceSupervisor::factory()->for($service, 'service')->forSupervisor($supervisor)->create([
            'start_date' => $start, 'end_date' => null, 'active' => true,
        ]);
        $period = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => $start, 'end_date' => $end, 'status' => MaintenancePeriodStatus::Open,
        ]);
        $capture = app(InventoryLiftingCapture::class);
        $lifting = $capture->createDraft($supervisor, $service->getKey(), ['counted_at' => $countedAt, 'observations' => null, 'lines' => []]);
        $lifting = $capture->submit($supervisor, $service->getKey(), $lifting->getKey(), 1, 1, [
            'counted_at' => $countedAt, 'observations' => null,
            'lines' => array_map(fn (array $row): array => ['material_id' => $row[0]->getKey(), 'quantity' => $row[1], 'observations' => null], $materials),
        ]);
        app(InventoryLiftingReview::class)->approve($manager, $lifting->getKey(), 1);
        if ($materialize) {
            app(InventoryInitialMaterialization::class)->materialize($manager, $service->getKey());
        }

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
            'reason' => in_array($type, [InventoryMovementType::AdjustmentIn, InventoryMovementType::AdjustmentOut], true) ? 'Conteo físico' : null,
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

    private function assertRejectedWithMessage(callable $operation, string $message): void
    {
        try {
            $operation();
            $this->fail('Expected validation rejection.');
        } catch (ValidationException $exception) {
            $this->assertSame($message, $exception->errors()['period'][0]);
        }
    }
}
