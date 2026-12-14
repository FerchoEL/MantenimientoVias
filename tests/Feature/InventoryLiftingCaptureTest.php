<?php

namespace Tests\Feature;

use App\Filament\Supervisor\Resources\MaintenanceServices\MaintenanceServiceResource;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ManageInventoryLifting;
use App\InventoryLiftingCapture;
use App\InventoryLiftingStatus;
use App\MaintenanceServiceStatus;
use App\MaterialType;
use App\Models\Client;
use App\Models\InventoryLiftingEvent;
use App\Models\InventoryLiftingLine;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\Material;
use App\Models\Plant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\DatabaseTestCase;

class InventoryLiftingCaptureTest extends DatabaseTestCase
{
    private User $supervisor;

    private MaintenanceService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 10)->startOfDay());
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));

        $this->supervisor = User::factory()->create();
        $this->supervisor->assignRole('Supervisor');

        $client = Client::factory()->create(['active' => true]);
        $plant = Plant::factory()->for($client)->create(['active' => true]);
        $this->service = MaintenanceService::factory()->for($plant)->create([
            'status' => MaintenanceServiceStatus::Active,
            'start_date' => '2026-11-05',
            'end_date' => null,
        ]);

        MaintenanceServiceSupervisor::factory()->for($this->service, 'service')->forSupervisor($this->supervisor)->create([
            'start_date' => '2026-11-01',
            'end_date' => null,
            'active' => true,
        ]);
    }

    public function test_supervisor_can_create_save_and_submit_a_unique_initial_lifting_with_exact_snapshots(): void
    {
        $material = Material::factory()->create([
            'code' => 'KP-LIFT-01',
            'name' => 'Grava graduada',
        ]);
        $capture = app(InventoryLiftingCapture::class);

        $draft = $capture->createDraft($this->supervisor, $this->service->id, [
            'counted_at' => '2026-12-09',
            'observations' => 'Borrador inicial',
            'lines' => [],
        ]);

        $this->assertSame(InventoryLiftingStatus::Draft, $draft->status);
        $this->assertSame(1, $draft->revision);
        $this->assertSame(1, $draft->draft_version);
        $this->assertSame($draft->id, $capture->createDraft($this->supervisor, $this->service->id, [
            'counted_at' => '2026-12-09', 'observations' => null, 'lines' => [],
        ])->id);

        $saved = $capture->saveDraft($this->supervisor, $this->service->id, $draft->id, 1, 1, [
            'counted_at' => '2026-12-09',
            'observations' => 'Conteo físico',
            'lines' => [['material_id' => $material->id, 'quantity' => '123456789.125', 'observations' => 'Patio norte']],
        ]);

        $this->assertSame(2, $saved->draft_version);
        $this->assertSame('123456789.125', $saved->lines->first()->quantity);
        $this->assertNull($saved->lines->first()->material_code_snapshot);

        $submitted = $capture->submit($this->supervisor, $this->service->id, $saved->id, 1, 2, [
            'counted_at' => '2026-12-09',
            'observations' => 'Conteo enviado',
            'lines' => [['material_id' => $material->id, 'quantity' => '123456789.125', 'observations' => 'Patio norte']],
        ]);

        $line = $submitted->lines->first();
        $this->assertSame(InventoryLiftingStatus::Submitted, $submitted->status);
        $this->assertSame('KP-LIFT-01', $line->material_code_snapshot);
        $this->assertSame($material->name, $line->material_name_snapshot);
        $this->assertSame(1, $submitted->events->where('event', 'submitted')->count());
        $this->assertDatabaseCount('inventory_liftings', 1);
        $this->assertDatabaseCount('inventory_lifting_events', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('service_material_balances', 0);
        $this->assertDatabaseCount('plant_materials', 0);
        $this->assertDatabaseCount('maintenance_periods', 0);
    }

    public function test_zero_is_valid_and_material_does_not_need_local_plant_enablement(): void
    {
        $material = Material::factory()->create();
        $draft = app(InventoryLiftingCapture::class)->createDraft($this->supervisor, $this->service->id, [
            'counted_at' => '2026-12-10', 'observations' => null, 'lines' => [],
        ]);

        $saved = app(InventoryLiftingCapture::class)->saveDraft($this->supervisor, $this->service->id, $draft->id, 1, 1, [
            'counted_at' => '2026-12-10', 'observations' => null,
            'lines' => [['material_id' => $material->id, 'quantity' => '0.000', 'observations' => null]],
        ]);

        $this->assertSame('0.000', $saved->lines->first()->quantity);
        $this->assertDatabaseCount('plant_materials', 0);
    }

    public function test_invalid_quantities_or_inactive_materials_are_rejected_without_partial_changes(): void
    {
        $material = Material::factory()->create();
        $draft = app(InventoryLiftingCapture::class)->createDraft($this->supervisor, $this->service->id, [
            'counted_at' => '2026-12-10', 'observations' => null, 'lines' => [],
        ]);

        foreach (['-0.001', '1.2345', '100000000000.000'] as $quantity) {
            try {
                app(InventoryLiftingCapture::class)->saveDraft($this->supervisor, $this->service->id, $draft->id, 1, 1, [
                    'counted_at' => '2026-12-10', 'observations' => null,
                    'lines' => [['material_id' => $material->id, 'quantity' => $quantity, 'observations' => null]],
                ]);
                $this->fail("La cantidad {$quantity} debía rechazarse.");
            } catch (ValidationException) {
                $this->assertDatabaseCount('inventory_lifting_lines', 0);
            }
        }

        $material->update(['is_active' => false]);
        try {
            app(InventoryLiftingCapture::class)->saveDraft($this->supervisor, $this->service->id, $draft->id, 1, 1, [
                'counted_at' => '2026-12-10', 'observations' => null,
                'lines' => [['material_id' => $material->id, 'quantity' => '1', 'observations' => null]],
            ]);
            $this->fail('No se debe aceptar un material global inactivo.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('inventory_lifting_lines', 0);
        }
    }

    public function test_domain_consolidates_repeated_materials_with_exact_quantities_and_observations(): void
    {
        $newMaterial = Material::factory()->create(['code' => 'KP001', 'type' => MaterialType::Nuevo]);
        $recobroMaterial = Material::factory()->create(['code' => 'KP001-R', 'type' => MaterialType::Recobro]);
        $otherMaterial = Material::factory()->create(['code' => 'KP003', 'type' => MaterialType::Nuevo]);
        $capture = app(InventoryLiftingCapture::class);
        $draft = $capture->createDraft($this->supervisor, $this->service->getKey(), [
            'counted_at' => '2026-12-10',
            'observations' => null,
            'lines' => [],
        ]);

        $saved = $capture->saveDraft($this->supervisor, $this->service->getKey(), $draft->getKey(), 1, 1, [
            'counted_at' => '2026-12-10',
            'observations' => null,
            'lines' => [
                ['material_id' => $newMaterial->getKey(), 'quantity' => '105.000', 'observations' => 'Patio norte'],
                ['material_id' => $otherMaterial->getKey(), 'quantity' => '200.000', 'observations' => 'Vía 3'],
                ['material_id' => $newMaterial->getKey(), 'quantity' => '10.000', 'observations' => 'Patio sur'],
                ['material_id' => $newMaterial->getKey(), 'quantity' => '0.000', 'observations' => 'Patio lateral'],
                ['material_id' => $recobroMaterial->getKey(), 'quantity' => '2.000', 'observations' => null],
            ],
        ]);

        $this->assertSame(3, $saved->lines->count());
        $this->assertSame('115.000', $saved->lines->firstWhere('material_id', $newMaterial->getKey())->quantity);
        $this->assertSame('200.000', $saved->lines->firstWhere('material_id', $otherMaterial->getKey())->quantity);
        $this->assertSame('2.000', $saved->lines->firstWhere('material_id', $recobroMaterial->getKey())->quantity);
        $this->assertSame(
            "Patio norte\nPatio sur\nPatio lateral",
            $saved->lines->firstWhere('material_id', $newMaterial->getKey())->observations,
        );

        $resaved = $capture->saveDraft($this->supervisor, $this->service->getKey(), $saved->getKey(), 1, $saved->draft_version, [
            'counted_at' => '2026-12-10',
            'observations' => null,
            'lines' => $saved->lines->map(fn (InventoryLiftingLine $line): array => [
                'material_id' => $line->material_id,
                'quantity' => $line->quantity,
                'observations' => $line->observations,
            ])->all(),
        ]);

        $this->assertSame('115.000', $resaved->lines->firstWhere('material_id', $newMaterial->getKey())->quantity);
        $this->assertSame(3, $resaved->lines->count());

        $edited = $capture->saveDraft($this->supervisor, $this->service->getKey(), $resaved->getKey(), 1, $resaved->draft_version, [
            'counted_at' => '2026-12-10',
            'observations' => null,
            'lines' => [
                ['material_id' => $newMaterial->getKey(), 'quantity' => '110.000', 'observations' => "Patio norte\nPatio sur\nPatio lateral"],
                ['material_id' => $otherMaterial->getKey(), 'quantity' => '200.000', 'observations' => 'Vía 3'],
                ['material_id' => $recobroMaterial->getKey(), 'quantity' => '2.000', 'observations' => null],
            ],
        ]);

        $this->assertSame('110.000', $edited->lines->firstWhere('material_id', $newMaterial->getKey())->quantity);
        $this->assertSame(3, $edited->lines->count());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('service_material_balances', 0);
        $this->assertDatabaseCount('plant_materials', 0);
        $this->assertDatabaseCount('maintenance_periods', 0);
    }

    public function test_consolidated_quantity_cannot_overflow_and_other_services_keep_independent_counts(): void
    {
        $material = Material::factory()->create(['code' => 'KP-IND-01']);
        $capture = app(InventoryLiftingCapture::class);
        $draft = $capture->createDraft($this->supervisor, $this->service->getKey(), [
            'counted_at' => '2026-12-10',
            'observations' => null,
            'lines' => [],
        ]);
        $saved = $capture->saveDraft($this->supervisor, $this->service->getKey(), $draft->getKey(), 1, 1, [
            'counted_at' => '2026-12-10',
            'observations' => null,
            'lines' => [['material_id' => $material->getKey(), 'quantity' => '2.000', 'observations' => 'Original']],
        ]);

        try {
            $capture->saveDraft($this->supervisor, $this->service->getKey(), $saved->getKey(), 1, $saved->draft_version, [
                'counted_at' => '2026-12-10',
                'observations' => null,
                'lines' => [
                    ['material_id' => $material->getKey(), 'quantity' => '99999999999.999', 'observations' => null],
                    ['material_id' => $material->getKey(), 'quantity' => '0.001', 'observations' => null],
                ],
            ]);

            $this->fail('La suma consolidada superior a DECIMAL(14,3) debe rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lines.1.quantity', $exception->errors());
        }

        $this->assertSame(2, $saved->fresh()->draft_version);
        $this->assertSame('2.000', $saved->fresh()->lines->first()->quantity);

        $otherService = MaintenanceService::factory()->for($this->service->plant)->create([
            'status' => MaintenanceServiceStatus::Active,
            'start_date' => '2026-11-05',
            'end_date' => null,
        ]);
        MaintenanceServiceSupervisor::factory()->for($otherService, 'service')->forSupervisor($this->supervisor)->create([
            'start_date' => '2026-11-01',
            'end_date' => null,
            'active' => true,
        ]);

        $otherDraft = $capture->createDraft($this->supervisor, $otherService->getKey(), [
            'counted_at' => '2026-12-10',
            'observations' => null,
            'lines' => [],
        ]);
        $otherSaved = $capture->saveDraft($this->supervisor, $otherService->getKey(), $otherDraft->getKey(), 1, 1, [
            'counted_at' => '2026-12-10',
            'observations' => null,
            'lines' => [['material_id' => $material->getKey(), 'quantity' => '7.500', 'observations' => null]],
        ]);

        $this->assertSame('2.000', $saved->fresh()->lines->first()->quantity);
        $this->assertSame('7.500', $otherSaved->lines->first()->quantity);
    }

    public function test_livewire_consolidates_repeated_materials_and_reloads_the_single_normalized_line(): void
    {
        $this->actingAs($this->supervisor, 'web');
        $material = Material::factory()->create(['code' => 'KP001', 'name' => 'Material de prueba']);

        $component = Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()])
            ->set('data.counted_at', '2026-12-10')
            ->call('createDraft')
            ->set('data.lines', [
                (string) Str::uuid() => ['material_id' => (string) $material->getKey(), 'quantity' => '105.000', 'observations' => 'Patio norte'],
                (string) Str::uuid() => ['material_id' => (string) $material->getKey(), 'quantity' => '10.000', 'observations' => 'Patio sur'],
            ])
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->assertNotified('Partidas repetidas consolidadas');

        $lifting = $this->service->inventoryLifting()->firstOrFail();
        $this->assertSame(1, $lifting->lines()->where('revision', $lifting->revision)->count());
        $this->assertSame('115.000', $lifting->lines->first()->quantity);
        $this->assertSame("Patio norte\nPatio sur", $lifting->lines->first()->observations);
        $this->assertSame(['KP001' => '115.000'], $this->quantitiesFromComponent($component));

        $reloaded = Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()])
            ->assertHasNoErrors();
        $this->assertSame(['KP001' => '115.000'], $this->quantitiesFromComponent($reloaded));

        $reloaded->call('saveDraft')->assertHasNoErrors();
        $this->assertSame(1, $lifting->fresh()->lines()->where('revision', 1)->count());
        $this->assertSame('115.000', $lifting->fresh()->lines->first()->quantity);
    }

    public function test_stale_draft_version_and_dates_outside_service_are_rejected(): void
    {
        $material = Material::factory()->create();
        $draft = app(InventoryLiftingCapture::class)->createDraft($this->supervisor, $this->service->id, [
            'counted_at' => '2026-12-10', 'observations' => null, 'lines' => [],
        ]);
        $payload = ['counted_at' => '2026-12-10', 'observations' => null, 'lines' => []];

        $saved = app(InventoryLiftingCapture::class)->saveDraft($this->supervisor, $this->service->id, $draft->id, 1, 1, $payload);

        $this->expectException(ValidationException::class);
        app(InventoryLiftingCapture::class)->saveDraft($this->supervisor, $this->service->id, $saved->id, 1, 1, [
            'counted_at' => '2026-10-01', 'observations' => null,
            'lines' => [['material_id' => $material->id, 'quantity' => '1', 'observations' => null]],
        ]);
    }

    public function test_administrator_without_supervisor_role_is_rejected_from_capture(): void
    {
        $administrator = User::factory()->create();
        $administrator->assignRole('Administrador');
        $this->expectException(HttpException::class);
        app(InventoryLiftingCapture::class)->createDraft($administrator, $this->service->id, [
            'counted_at' => '2026-12-10', 'observations' => null, 'lines' => [],
        ]);
    }

    public function test_supervisor_page_is_authorized_and_unassigned_service_is_not_visible(): void
    {
        $this->actingAs($this->supervisor, 'web');
        $url = MaintenanceServiceResource::getUrl('inventory-lifting', ['record' => $this->service]);

        $this->get($url)->assertOk()->assertSee('Inventario inicial');

        $otherService = MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Active]);
        $this->get(MaintenanceServiceResource::getUrl('inventory-lifting', ['record' => $otherService]))->assertNotFound();

        Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()])
            ->assertSee('Guardar borrador')
            ->assertSee('Materiales capturados')
            ->assertActionVisible('addCount');
    }

    public function test_page_creates_and_saves_a_draft_through_the_domain_service(): void
    {
        $this->actingAs($this->supervisor, 'web');
        $material = Material::factory()->create(['code' => 'KP-REMOTE-01', 'name' => 'Balasto fino']);

        Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()])
            ->set('data.counted_at', '2026-12-10')
            ->call('createDraft')
            ->set('data.lines', [['material_id' => (string) $material->id, 'quantity' => '12.375', 'observations' => 'Patio']])
            ->call('saveDraft')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inventory_lifting_lines', [
            'material_id' => $material->id,
            'quantity' => '12.375',
            'observations' => 'Patio',
        ]);
    }

    public function test_livewire_page_preserves_all_draft_lines_across_reload_edit_add_and_remove(): void
    {
        $this->actingAs($this->supervisor, 'web');
        $materials = collect([
            Material::factory()->create(['code' => 'KP001', 'name' => 'Material 001']),
            Material::factory()->create(['code' => 'KP002', 'name' => 'Material 002']),
            Material::factory()->create(['code' => 'KP003', 'name' => 'Material 003']),
            Material::factory()->create(['code' => 'KP004', 'name' => 'Material 004']),
        ])->keyBy('code');

        $component = Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()])
            ->set('data.counted_at', '2026-12-10')
            ->call('createDraft')
            ->set('data.lines', [
                (string) Str::uuid() => ['material_id' => (string) $materials['KP001']->id, 'quantity' => '12.000', 'observations' => null],
                (string) Str::uuid() => ['material_id' => (string) $materials['KP002']->id, 'quantity' => '2.125', 'observations' => 'Línea dos'],
                (string) Str::uuid() => ['material_id' => (string) $materials['KP003']->id, 'quantity' => '0.000', 'observations' => null],
            ])
            ->call('saveDraft')
            ->assertHasNoErrors();

        $lifting = $this->service->inventoryLifting()->firstOrFail();
        $this->assertSame(2, $lifting->draft_version);
        $this->assertSame([
            'KP001' => '12.000',
            'KP002' => '2.125',
            'KP003' => '0.000',
        ], $this->quantitiesByMaterialCode($lifting->lines));

        $reloaded = Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()])
            ->assertHasNoErrors();

        $this->assertSame([
            'KP001' => '12.000',
            'KP002' => '2.125',
            'KP003' => '0.000',
        ], $this->quantitiesFromComponent($reloaded));

        $reloaded->set('data.lines', [
            ['material_id' => (string) $materials['KP001']->id, 'quantity' => '10.500', 'observations' => null],
            ['material_id' => (string) $materials['KP002']->id, 'quantity' => '2.125', 'observations' => 'Línea dos'],
            ['material_id' => (string) $materials['KP003']->id, 'quantity' => '0.000', 'observations' => null],
        ])->call('saveDraft')->assertHasNoErrors();

        $lifting->refresh();
        $this->assertSame([
            'KP001' => '10.500',
            'KP002' => '2.125',
            'KP003' => '0.000',
        ], $this->quantitiesByMaterialCode($lifting->lines));

        $reloaded->set('data.lines', [
            ['material_id' => (string) $materials['KP001']->id, 'quantity' => '10.500', 'observations' => null],
            ['material_id' => (string) $materials['KP002']->id, 'quantity' => '2.125', 'observations' => 'Línea dos'],
            ['material_id' => (string) $materials['KP003']->id, 'quantity' => '0.000', 'observations' => null],
            ['material_id' => (string) $materials['KP004']->id, 'quantity' => '4.000', 'observations' => 'Agregado'],
        ])->call('saveDraft')->assertHasNoErrors();

        $lifting->refresh();
        $this->assertSame(4, $lifting->lines()->where('revision', $lifting->revision)->count());
        $this->assertSame('4.000', $lifting->lines->firstWhere('material_id', $materials['KP004']->id)->quantity);

        $reloaded->set('data.lines', [
            ['material_id' => (string) $materials['KP001']->id, 'quantity' => '10.500', 'observations' => null],
            ['material_id' => (string) $materials['KP003']->id, 'quantity' => '0.000', 'observations' => null],
            ['material_id' => (string) $materials['KP004']->id, 'quantity' => '4.000', 'observations' => 'Agregado'],
        ])->call('saveDraft')->assertHasNoErrors();

        $lifting->refresh();
        $this->assertSame(3, $lifting->lines()->where('revision', $lifting->revision)->count());
        $this->assertSame([
            'KP001' => '10.500',
            'KP003' => '0.000',
            'KP004' => '4.000',
        ], $this->quantitiesByMaterialCode($lifting->lines));

        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('service_material_balances', 0);
        $this->assertDatabaseCount('plant_materials', 0);
        $this->assertDatabaseCount('maintenance_periods', 0);
    }

    public function test_compact_count_actions_consolidate_edit_remove_submit_and_lock_the_reviewed_screen(): void
    {
        $this->actingAs($this->supervisor, 'web');
        $materials = collect([
            Material::factory()->create(['code' => 'KP-UX-01', 'name' => 'Material UX uno']),
            Material::factory()->create(['code' => 'KP-UX-02', 'name' => 'Material UX dos']),
        ]);

        $component = Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()])
            ->set('data.counted_at', '2026-12-10')
            ->callAction('addCount', [
                'material_id' => (string) $materials[0]->getKey(),
                'quantity' => '105.000',
                'observations' => 'Primer conteo',
            ])
            ->assertHasNoErrors()
            ->callAction('addCount', [
                'material_id' => (string) $materials[0]->getKey(),
                'quantity' => '10.000',
                'observations' => 'Segundo conteo',
            ])
            ->assertHasNoErrors()
            ->callAction('addCount', [
                'material_id' => (string) $materials[1]->getKey(),
                'quantity' => '2.500',
                'observations' => null,
            ])
            ->assertHasNoErrors();

        $this->assertSame([
            'KP-UX-01' => '115.000',
            'KP-UX-02' => '2.500',
        ], $this->quantitiesFromComponent($component));

        $component
            ->call('beginEditingCount', 0)
            ->set('editCountData.quantity', '110.000')
            ->set('editCountData.observations', 'Cantidad ajustada')
            ->call('saveEditedCount')
            ->assertHasNoErrors()
            ->call('removeCount', 1)
            ->assertHasNoErrors();

        $lifting = $this->service->inventoryLifting()->firstOrFail();
        $this->assertSame([
            'KP-UX-01' => '110.000',
        ], $this->quantitiesByMaterialCode($lifting->lines));
        $this->assertSame('Cantidad ajustada', $lifting->lines->first()->observations);

        $reloaded = Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()])
            ->assertHasNoErrors()
            ->assertSee('110.000')
            ->assertSee('Cantidad ajustada');

        $reloaded->callAction('submitForReview')->assertHasNoErrors();

        Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()])
            ->assertHasNoErrors()
            ->assertActionHidden('addCount')
            ->assertActionHidden('submitForReview')
            ->assertDontSee('Eliminar')
            ->assertDontSee('Editar')
            ->assertSee('modo de consulta');

        $this->assertSame(InventoryLiftingStatus::Submitted, $lifting->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('service_material_balances', 0);
    }

    public function test_livewire_page_rejects_a_stale_draft_without_overwriting_newer_lines(): void
    {
        $this->actingAs($this->supervisor, 'web');
        $material = Material::factory()->create(['code' => 'KP-STALE-01']);
        $payload = [
            'counted_at' => '2026-12-10',
            'observations' => null,
            'lines' => [['material_id' => (string) $material->id, 'quantity' => '8.250', 'observations' => null]],
        ];

        $component = Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()])
            ->set('data.counted_at', '2026-12-10')
            ->call('createDraft')
            ->set('data.lines', $payload['lines'])
            ->call('saveDraft')
            ->assertHasNoErrors();

        $lifting = $this->service->inventoryLifting()->firstOrFail();
        $staleComponent = Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()]);

        app(InventoryLiftingCapture::class)->saveDraft(
            $this->supervisor,
            $this->service->getKey(),
            $lifting->getKey(),
            $lifting->revision,
            $lifting->draft_version,
            [...$payload, 'lines' => [['material_id' => $material->id, 'quantity' => '6.000', 'observations' => null]]],
        );

        $staleComponent
            ->set('data.lines', [['material_id' => (string) $material->id, 'quantity' => '1.000', 'observations' => null]])
            ->call('saveDraft')
            ->assertHasErrors();

        $this->assertSame('6.000', $lifting->fresh()->lines->first()->quantity);
    }

    public function test_failed_draft_line_insert_rolls_back_the_version_increment(): void
    {
        $material = Material::factory()->create();
        $draft = app(InventoryLiftingCapture::class)->createDraft($this->supervisor, $this->service->getKey(), [
            'counted_at' => '2026-12-10',
            'observations' => null,
            'lines' => [],
        ]);

        DB::statement("CREATE TRIGGER reject_lifting_line BEFORE INSERT ON inventory_lifting_lines BEGIN SELECT RAISE(ABORT, 'forced line failure'); END");

        try {
            app(InventoryLiftingCapture::class)->saveDraft(
                $this->supervisor,
                $this->service->getKey(),
                $draft->getKey(),
                $draft->revision,
                $draft->draft_version,
                [
                    'counted_at' => '2026-12-10',
                    'observations' => null,
                    'lines' => [['material_id' => $material->getKey(), 'quantity' => '3.125', 'observations' => null]],
                ],
            );

            $this->fail('El error de inserción debe abortar el guardado completo.');
        } catch (QueryException) {
            $this->assertSame(1, $draft->fresh()->draft_version);
            $this->assertSame(0, $draft->lines()->count());
        }
    }

    /** @param Collection<int, InventoryLiftingLine> $lines
     * @return array<string, string>
     */
    private function quantitiesByMaterialCode($lines): array
    {
        return $lines->where('revision', 1)
            ->mapWithKeys(fn (InventoryLiftingLine $line): array => [$line->material->code => $line->quantity])
            ->sortKeys()
            ->all();
    }

    /** @return array<string, string> */
    private function quantitiesFromComponent(Testable $component): array
    {
        $state = $component->get('data.lines');
        $quantities = [];

        foreach (array_values($state) as $line) {
            $material = Material::query()->findOrFail($line['material_id']);
            $quantities[$material->code] = $line['quantity'];
        }

        ksort($quantities);

        return $quantities;
    }

    public function test_failed_event_insert_rolls_back_submission_lines_and_header_status(): void
    {
        $material = Material::factory()->create();
        $draft = app(InventoryLiftingCapture::class)->createDraft($this->supervisor, $this->service->id, [
            'counted_at' => '2026-12-10', 'observations' => null, 'lines' => [],
        ]);
        DB::statement("CREATE TRIGGER reject_lifting_event BEFORE INSERT ON inventory_lifting_events BEGIN SELECT RAISE(ABORT, 'forced event failure'); END");

        try {
            app(InventoryLiftingCapture::class)->submit($this->supervisor, $this->service->id, $draft->id, 1, 1, [
                'counted_at' => '2026-12-10', 'observations' => null,
                'lines' => [['material_id' => $material->id, 'quantity' => '2.125', 'observations' => null]],
            ]);
            $this->fail('El fallo de inserción del evento debe revertir el envío.');
        } catch (QueryException) {
            $this->assertSame(InventoryLiftingStatus::Draft, $draft->fresh()->status);
            $this->assertSame(0, InventoryLiftingLine::query()->count());
            $this->assertSame(0, InventoryLiftingEvent::query()->count());
        }
    }
}
