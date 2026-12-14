<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\MaintenanceServiceResource;
use App\Filament\Resources\MaintenanceServices\Pages\ReviewInventoryLifting;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ManageInventoryLifting;
use App\InventoryLiftingCapture;
use App\InventoryLiftingReview;
use App\InventoryLiftingStatus;
use App\MaintenanceServiceStatus;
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
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\DatabaseTestCase;

class InventoryLiftingReviewTest extends DatabaseTestCase
{
    private User $supervisor;

    private MaintenanceService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->supervisor = $this->userWithRole('Supervisor');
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

    public function test_administrator_and_jefe_can_consult_the_service_review_page_but_supervisor_cannot(): void
    {
        $lifting = $this->submittedLifting();
        $url = MaintenanceServiceResource::getUrl('inventory-lifting', ['record' => $this->service]);

        foreach (['Administrador', 'Jefe de supervisores'] as $roleName) {
            $this->actingAs($this->userWithRole($roleName), 'web')
                ->get($url)
                ->assertOk()
                ->assertSee('Revisión enviada 1')
                ->assertSee('KP-REVIEW-01')
                ->assertSee('10.125');
        }

        $this->actingAs($this->supervisor, 'web')->get($url)->assertForbidden();
        $this->assertSame(InventoryLiftingStatus::Submitted, $lifting->fresh()->status);
    }

    public function test_review_action_records_a_required_return_without_changing_the_sent_lines(): void
    {
        $lifting = $this->submittedLifting();
        $line = $lifting->lines->firstOrFail();
        $before = $line->only([
            'id', 'revision', 'material_id', 'quantity', 'observations', 'material_code_snapshot',
            'material_name_snapshot', 'material_type_snapshot', 'material_group_name_snapshot',
            'unit_name_snapshot', 'unit_symbol_snapshot',
        ]);
        $reviewer = $this->userWithRole('Jefe de supervisores');
        $this->actingAs($reviewer, 'web');

        Livewire::test(ReviewInventoryLifting::class, ['record' => $this->service->getKey()])
            ->callAction('requestChanges', ['reason' => '   '])
            ->assertHasErrors();

        $returned = app(InventoryLiftingReview::class)->requestChanges($reviewer, $lifting->getKey(), 1, 'La cantidad requiere reconteo.');

        $this->assertSame(InventoryLiftingStatus::ChangesRequested, $returned->status);
        $this->assertSame($before, $line->fresh()->only(array_keys($before)));
        $this->assertDatabaseHas('inventory_lifting_events', [
            'inventory_lifting_id' => $lifting->getKey(),
            'revision' => 1,
            'event' => 'changes_requested',
            'actor_id' => $reviewer->getKey(),
            'comment' => 'La cantidad requiere reconteo.',
        ]);
        $this->assertSame('2026-12-11 00:00:00', $returned->events->firstWhere('event', 'changes_requested')->created_at->format('Y-m-d H:i:s'));
        $this->assertSame(1, $returned->lines()->where('revision', 1)->count());
    }

    public function test_supervisor_opens_one_new_revision_with_frozen_snapshots_then_resubmits_corrections(): void
    {
        $lifting = $this->submittedLifting();
        $originalLine = $lifting->lines->firstOrFail();
        $reviewer = $this->userWithRole('Jefe de supervisores');
        app(InventoryLiftingReview::class)->requestChanges($reviewer, $lifting->getKey(), 1, 'Reconteo solicitado.');

        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        $this->actingAs($this->supervisor, 'web');

        Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()])
            ->assertSee('Reconteo solicitado.')
            ->assertActionVisible('openCorrections')
            ->assertActionHidden('addCount')
            ->assertDontSee('Editar')
            ->assertDontSee('Eliminar')
            ->call('openCorrections')
            ->assertHasNoErrors()
            ->assertSet('liftingStatus', InventoryLiftingStatus::Draft->value)
            ->assertSet('revision', 2);

        $reopened = InventoryLifting::query()->with('lines')->findOrFail($lifting->getKey());
        $revisionOne = $reopened->lines->firstWhere('revision', 1);
        $revisionTwo = $reopened->lines->firstWhere('revision', 2);

        $this->assertSame('10.125', $revisionOne->quantity);
        $this->assertSame('10.125', $revisionTwo->quantity);
        $this->assertSame($originalLine->material_code_snapshot, $revisionTwo->material_code_snapshot);
        $this->assertSame(3, $reopened->draft_version);
        $this->assertDatabaseHas('inventory_lifting_events', [
            'inventory_lifting_id' => $lifting->getKey(),
            'revision' => 2,
            'event' => 'revision_opened',
            'actor_id' => $this->supervisor->getKey(),
        ]);

        try {
            $revisionOne->delete();
            $this->fail('Las líneas históricas de una revisión devuelta deben permanecer congeladas.');
        } catch (ValidationException) {
            $this->assertSame(1, $reopened->lines()->where('revision', 1)->count());
        }

        $material = Material::factory()->create(['code' => 'KP-REVIEW-02']);
        $capture = app(InventoryLiftingCapture::class);
        $edited = $capture->saveDraft($this->supervisor, $this->service->getKey(), $lifting->getKey(), 2, 3, [
            'counted_at' => '2026-12-10',
            'observations' => 'Corrección de conteo',
            'lines' => [
                ['material_id' => $originalLine->material_id, 'quantity' => '9.500', 'observations' => 'Recontado'],
                ['material_id' => $material->getKey(), 'quantity' => '2.000', 'observations' => null],
            ],
        ]);
        $resubmitted = $capture->submit($this->supervisor, $this->service->getKey(), $lifting->getKey(), 2, $edited->draft_version, [
            'counted_at' => '2026-12-10',
            'observations' => 'Corrección enviada',
            'lines' => [
                ['material_id' => $originalLine->material_id, 'quantity' => '9.500', 'observations' => 'Recontado'],
                ['material_id' => $material->getKey(), 'quantity' => '2.000', 'observations' => null],
            ],
        ]);

        $this->assertSame(InventoryLiftingStatus::Submitted, $resubmitted->status);
        $this->assertSame(1, $resubmitted->lines()->where('revision', 1)->count());
        $this->assertSame('9.500', $resubmitted->lines->firstWhere('revision', 2)->quantity);
        $this->assertSame(1, $resubmitted->events->where('revision', 1)->where('event', 'submitted')->count());
        $this->assertSame(1, $resubmitted->events->where('revision', 2)->where('event', 'submitted')->count());

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($reviewer, 'web');
        Livewire::test(ReviewInventoryLifting::class, ['record' => $this->service->getKey()])
            ->assertSee('Diferencias de cantidades')
            ->assertSee('Revisión 2 frente a la revisión 1')
            ->assertSee('10.125')
            ->assertSee('9.500')
            ->assertSee('-0.625')
            ->assertSee('Motivo de devolución · antecedente atendido')
            ->assertSee('Reconteo solicitado.')
            ->assertActionVisible('requestChanges')
            ->assertActionVisible('approve');

        try {
            app(InventoryLiftingReview::class)->approve($reviewer, $lifting->getKey(), 1);
            $this->fail('No se debe aprobar una revisión anterior a la vigente.');
        } catch (ValidationException) {
            $this->assertSame(0, $lifting->fresh()->events()->where('event', 'approved')->count());
        }

        try {
            app(InventoryLiftingReview::class)->openCorrections($this->supervisor, $this->service->getKey(), $lifting->getKey(), 1, 2);
            $this->fail('Una segunda reapertura no debe crear otra revisión.');
        } catch (ValidationException) {
            $this->assertSame(2, $lifting->fresh()->revision);
        }
    }

    public function test_approval_freezes_the_current_revision_and_does_not_create_accounting_records(): void
    {
        $lifting = $this->submittedLifting();
        $reviewer = $this->userWithRole('Administrador');
        $countsBefore = [
            'movements' => InventoryMovement::query()->count(),
            'balances' => ServiceMaterialBalance::query()->count(),
            'periods' => MaintenancePeriod::query()->count(),
            'plant_materials' => $this->service->plant->plantMaterials()->count(),
        ];
        $this->actingAs($reviewer, 'web');

        Livewire::test(ReviewInventoryLifting::class, ['record' => $this->service->getKey()])
            ->assertActionVisible('approve')
            ->callAction(TestAction::make('approve'))
            ->assertNotified('Inventario inicial aprobado.');

        $approved = $lifting->fresh();
        $this->assertSame(InventoryLiftingStatus::Approved, $approved->status);
        $this->assertDatabaseHas('inventory_lifting_events', [
            'inventory_lifting_id' => $lifting->getKey(),
            'revision' => 1,
            'event' => 'approved',
            'actor_id' => $reviewer->getKey(),
        ]);
        $this->assertSame($countsBefore, [
            'movements' => InventoryMovement::query()->count(),
            'balances' => ServiceMaterialBalance::query()->count(),
            'periods' => MaintenancePeriod::query()->count(),
            'plant_materials' => $this->service->plant->plantMaterials()->count(),
        ]);

        Livewire::test(ReviewInventoryLifting::class, ['record' => $this->service->getKey()])
            ->assertActionHidden('requestChanges')
            ->assertActionHidden('approve')
            ->assertSee('Aprobado');

        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        $this->actingAs($this->supervisor, 'web');
        Livewire::test(ManageInventoryLifting::class, ['record' => $this->service->getKey()])
            ->assertActionHidden('addCount')
            ->assertActionHidden('submitForReview')
            ->assertDontSee('Editar')
            ->assertDontSee('Eliminar')
            ->assertSee('modo de consulta');

        try {
            $approved->lines()->firstOrFail()->update(['quantity' => '99.000']);
            $this->fail('Las líneas aprobadas deben permanecer inmutables.');
        } catch (ValidationException) {
            $this->assertSame('10.125', $approved->lines()->firstOrFail()->fresh()->quantity);
        }

        try {
            app(InventoryLiftingReview::class)->approve($reviewer, $lifting->getKey(), 1);
            $this->fail('No se debe aprobar dos veces una revisión.');
        } catch (ValidationException) {
            $this->assertSame(1, $approved->events()->where('event', 'approved')->count());
        }
    }

    public function test_approval_rejects_incomplete_snapshots_and_old_or_unsubmitted_revisions(): void
    {
        $lifting = $this->submittedLifting();
        $reviewer = $this->userWithRole('Jefe de supervisores');
        $lifting->lines()->where('revision', 1)->update(['unit_symbol_snapshot' => null]);

        try {
            app(InventoryLiftingReview::class)->approve($reviewer, $lifting->getKey(), 1);
            $this->fail('No se deben aprobar snapshots incompletos.');
        } catch (ValidationException) {
            $this->assertSame(0, $lifting->fresh()->events()->where('event', 'approved')->count());
            $this->assertSame(InventoryLiftingStatus::Submitted, $lifting->fresh()->status);
        }

        app(InventoryLiftingReview::class)->requestChanges($reviewer, $lifting->getKey(), 1, 'Snapshot incorrecto.');

        try {
            app(InventoryLiftingReview::class)->approve($reviewer, $lifting->getKey(), 1);
            $this->fail('No se debe aprobar una revisión devuelta.');
        } catch (ValidationException) {
            $this->assertSame(0, $lifting->fresh()->events()->where('event', 'approved')->count());
        }
    }

    public function test_review_requires_role_permission_service_scope_and_non_creator_actor(): void
    {
        $lifting = $this->submittedLifting();
        $review = app(InventoryLiftingReview::class);
        $noRole = User::factory()->create();
        $jefe = $this->userWithRole('Jefe de supervisores');
        $jefeRole = Role::findByName('Jefe de supervisores', 'web');
        $jefeRole->revokePermissionTo(InventoryLiftingReview::APPROVE_PERMISSION);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([
            fn () => $review->show($this->supervisor, $this->service->getKey()),
            fn () => $review->approve($this->supervisor, $lifting->getKey(), 1),
            fn () => $review->approve($noRole, $lifting->getKey(), 1),
            fn () => $review->approve($jefe, $lifting->getKey(), 1),
        ] as $operation) {
            try {
                $operation();
                $this->fail('La operación debía rechazarse por autorización.');
            } catch (AuthorizationException|HttpException $exception) {
                if ($exception instanceof HttpException) {
                    $this->assertSame(403, $exception->getStatusCode());
                }
            }
        }

        $this->assertSame(InventoryLiftingStatus::Submitted, $lifting->fresh()->status);
        $this->assertSame(0, $lifting->events()->whereIn('event', ['approved', 'changes_requested'])->count());
    }

    public function test_admin_url_rejects_user_outside_the_service_policy_scope(): void
    {
        $this->submittedLifting();
        $jefe = $this->userWithRole('Jefe de supervisores');
        $role = Role::findByName('Jefe de supervisores', 'web');
        $role->revokePermissionTo('maintenance.service.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($jefe, 'web')
            ->get(MaintenanceServiceResource::getUrl('inventory-lifting', ['record' => $this->service]))
            ->assertNotFound();
    }

    public function test_review_page_does_not_expose_actions_for_an_old_revision(): void
    {
        $lifting = $this->submittedLifting();
        $reviewer = $this->userWithRole('Jefe de supervisores');
        app(InventoryLiftingReview::class)->requestChanges($reviewer, $lifting->getKey(), 1, 'Revisión actualizada.');

        $this->actingAs($reviewer, 'web');
        $this->get(MaintenanceServiceResource::getUrl('inventory-lifting', ['record' => $this->service]))
            ->assertOk()
            ->assertSee('Revisión enviada 1')
            ->assertSee('Revisión actualizada.');

        $this->assertSame(InventoryLiftingStatus::ChangesRequested, $lifting->fresh()->status);
    }

    private function submittedLifting(): InventoryLifting
    {
        $material = Material::factory()->create(['code' => 'KP-REVIEW-01', 'name' => 'Material de revisión']);
        $capture = app(InventoryLiftingCapture::class);
        $draft = $capture->createDraft($this->supervisor, $this->service->getKey(), [
            'counted_at' => '2026-12-10',
            'observations' => 'Conteo de prueba',
            'lines' => [],
        ]);

        return $capture->submit($this->supervisor, $this->service->getKey(), $draft->getKey(), 1, 1, [
            'counted_at' => '2026-12-10',
            'observations' => 'Conteo de prueba',
            'lines' => [[
                'material_id' => $material->getKey(),
                'quantity' => '10.125',
                'observations' => 'Conteo físico',
            ]],
        ]);
    }

    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create();
        $user->assignRole($roleName);

        return $user;
    }
}
