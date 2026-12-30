<?php

namespace Tests\Feature;

use App\InventoryInitialMaterialization;
use App\InventoryLiftingCapture;
use App\InventoryLiftingReview;
use App\InventoryMovementType;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\MaterialType;
use App\Models\Client;
use App\Models\InventoryLifting;
use App\Models\InventoryMovement;
use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\MaintenanceUnit;
use App\Models\Material;
use App\Models\Plant;
use App\Models\ServiceMaterialBalance;
use App\Models\TrackSwitch;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Tests\MariaDbTestCase;
use Throwable;

class InventoryConcurrencyMariaDbTest extends MariaDbTestCase
{
    /** @var list<Process> */
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertInventoryTablesUseInnoDb();
        DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $this->seed(RolePermissionSeeder::class);
    }

    protected function tearDown(): void
    {
        if ($this->app && config('database.default') === 'mv030_test') {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        foreach ($this->workers as $worker) {
            $worker->stop();
        }

        parent::tearDown();
    }

    public function test_two_concurrent_exits_serialize_and_only_one_can_consume_the_remaining_balance(): void
    {
        $material = Material::factory()->create();
        $context = $this->serviceWithApprovedInventory([[$material, '150.000']]);
        $activity = $this->activity($context['service'], $context['supervisor']);

        $results = $this->runConcurrent([$context['service']->getKey()], [
            $this->operation('exit', $context, ['activity_id' => $activity->getKey(), 'material_id' => $material->getKey(), 'quantity' => '100.000']),
            $this->operation('exit', $context, ['activity_id' => $activity->getKey(), 'material_id' => $material->getKey(), 'quantity' => '100.000']),
        ]);

        sort($results);
        $balance = $context['service']->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail();
        $exits = $balance->movements()->where('type', InventoryMovementType::Exit->value)->get();

        $this->assertSame(['ok', 'validation'], $results);
        $this->assertSame('50.000', $balance->quantity);
        $this->assertCount(1, $exits);
        $this->assertSame('150.000', $exits->sole()->balance_before);
        $this->assertSame('50.000', $exits->sole()->balance_after);
    }

    public function test_two_concurrent_entries_preserve_both_distinct_movements_and_balance_sequence(): void
    {
        $material = Material::factory()->create();
        $context = $this->serviceWithApprovedInventory([[$material, '100.000']]);

        $results = $this->runConcurrent([$context['service']->getKey()], [
            $this->operation('entry', $context, ['material_id' => $material->getKey(), 'quantity' => '20.000']),
            $this->operation('entry', $context, ['material_id' => $material->getKey(), 'quantity' => '20.000']),
        ]);

        $balance = $context['service']->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail();
        $entries = $balance->movements()->where('type', InventoryMovementType::Entry->value)->orderBy('id')->get();

        $this->assertSame(['ok', 'ok'], $results);
        $this->assertSame('140.000', $balance->quantity);
        $this->assertCount(2, $entries);
        $this->assertSame('100.000', $entries[0]->balance_before);
        $this->assertSame('120.000', $entries[0]->balance_after);
        $this->assertSame('120.000', $entries[1]->balance_before);
        $this->assertSame('140.000', $entries[1]->balance_after);
    }

    public function test_concurrent_entries_with_different_dates_never_commit_a_backdated_sequence(): void
    {
        $material = Material::factory()->create();
        $context = $this->serviceWithApprovedInventory([[$material, '100.000']]);
        $results = $this->runConcurrent([$context['service']->getKey()], [
            $this->operation('entry', $context, ['material_id' => $material->getKey(), 'quantity' => '10.000', 'date' => '2026-12-12']),
            $this->operation('entry', $context, ['material_id' => $material->getKey(), 'quantity' => '20.000', 'date' => '2026-12-13']),
        ]);
        $balance = $context['service']->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail();
        $entries = $balance->movements()->where('type', InventoryMovementType::Entry->value)->orderBy('id')->get();

        $this->assertContains($results, [['ok', 'ok'], ['ok', 'validation'], ['validation', 'ok']]);
        $this->assertSame(count(array_filter($results, fn (string $result): bool => $result === 'ok')), $entries->count());
        if ($entries->count() === 2) {
            $this->assertSame('2026-12-12', $entries[0]->occurred_at->toDateString());
            $this->assertSame('2026-12-13', $entries[1]->occurred_at->toDateString());
            $this->assertSame('130.000', $balance->quantity);
        } else {
            $this->assertSame('2026-12-13', $entries->sole()->occurred_at->toDateString());
            $this->assertSame('120.000', $balance->quantity);
        }
    }

    public function test_two_concurrent_first_general_entries_create_one_service_balance(): void
    {
        $initialMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        $receiptMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);
        $context = $this->serviceWithApprovedInventory([[$initialMaterial, '10.000']]);

        $results = $this->runConcurrent([$context['service']->getKey()], [
            $this->operation('entry', $context, ['material_id' => $receiptMaterial->getKey(), 'quantity' => '1.250']),
            $this->operation('entry', $context, ['material_id' => $receiptMaterial->getKey(), 'quantity' => '2.375']),
        ]);

        $balance = $context['service']->serviceMaterialBalances()->where('material_id', $receiptMaterial->getKey())->firstOrFail();
        $entries = $balance->movements()->where('type', InventoryMovementType::Entry->value)->orderBy('id')->get();

        $this->assertSame(['ok', 'ok'], $results);
        $this->assertSame(1, $context['service']->serviceMaterialBalances()->where('material_id', $receiptMaterial->getKey())->count());
        $this->assertSame('3.625', $balance->quantity);
        $this->assertCount(2, $entries);
        $this->assertSame('0.000', $entries[0]->balance_before);
        $this->assertSame('1.250', $entries[0]->balance_after);
        $this->assertSame('1.250', $entries[1]->balance_before);
        $this->assertSame('3.625', $entries[1]->balance_after);
    }

    public function test_two_concurrent_first_recoveries_create_one_service_balance(): void
    {
        $initialMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        $recoveryMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);
        $context = $this->serviceWithApprovedInventory([[$initialMaterial, '10.000']]);
        $activity = $this->activity($context['service'], $context['supervisor']);
        $base = $this->operation('recovery-entry', $context, [
            'actor_id' => $context['supervisor']->getKey(),
            'activity_id' => $activity->getKey(),
            'material_id' => $recoveryMaterial->getKey(),
        ]);
        $results = $this->runConcurrent([$context['service']->getKey()], [
            [...$base, 'quantity' => '1.250'],
            [...$base, 'quantity' => '2.375'],
        ]);

        $balance = $context['service']->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->firstOrFail();
        $entries = $balance->movements()->where('type', InventoryMovementType::Entry->value)->orderBy('id')->get();

        $this->assertSame(['ok', 'ok'], $results);
        $this->assertSame(1, $context['service']->serviceMaterialBalances()->where('material_id', $recoveryMaterial->getKey())->count());
        $this->assertSame('3.625', $balance->quantity);
        $this->assertCount(2, $entries);
        $this->assertSame('0.000', $entries[0]->balance_before);
        $this->assertSame('1.250', $entries[0]->balance_after);
        $this->assertSame('1.250', $entries[1]->balance_before);
        $this->assertSame('3.625', $entries[1]->balance_after);
    }

    public function test_concurrent_entry_and_exit_preserve_the_same_final_balance_in_either_order(): void
    {
        $material = Material::factory()->create();
        $context = $this->serviceWithApprovedInventory([[$material, '100.000']]);
        $activity = $this->activity($context['service'], $context['supervisor']);

        $results = $this->runConcurrent([$context['service']->getKey()], [
            $this->operation('entry', $context, ['material_id' => $material->getKey(), 'quantity' => '30.000']),
            $this->operation('exit', $context, ['activity_id' => $activity->getKey(), 'material_id' => $material->getKey(), 'quantity' => '40.000']),
        ]);

        $balance = $context['service']->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail();
        $movements = $balance->movements()->whereIn('type', [InventoryMovementType::Entry->value, InventoryMovementType::Exit->value])->orderBy('id')->get();

        $this->assertSame(['ok', 'ok'], $results);
        $this->assertSame('90.000', $balance->quantity);
        $this->assertCount(2, $movements);
        $this->assertSame($movements[0]->balance_after, $movements[1]->balance_before);
        $this->assertSame('90.000', $movements[1]->balance_after);
    }

    public function test_concurrent_adjustment_and_entry_preserve_both_balance_changes(): void
    {
        $material = Material::factory()->create();
        $context = $this->serviceWithApprovedInventory([[$material, '100.000']]);

        $results = $this->runConcurrent([$context['service']->getKey()], [
            $this->operation('entry', $context, ['material_id' => $material->getKey(), 'quantity' => '30.000']),
            $this->operation('adjustment', $context, [
                'material_id' => $material->getKey(),
                'movement_type' => InventoryMovementType::AdjustmentOut->value,
                'quantity' => '40.000',
            ]),
        ]);

        $balance = $context['service']->serviceMaterialBalances()->where('material_id', $material->getKey())->firstOrFail();
        $movements = $balance->movements()
            ->whereIn('type', [InventoryMovementType::Entry->value, InventoryMovementType::AdjustmentOut->value])
            ->orderBy('id')
            ->get();

        $this->assertSame(['ok', 'ok'], $results);
        $this->assertSame('90.000', $balance->quantity);
        $this->assertCount(2, $movements);
        $this->assertSame($movements[0]->balance_after, $movements[1]->balance_before);
        $this->assertSame('90.000', $movements[1]->balance_after);
    }

    public function test_concurrent_materialization_applies_each_approved_line_once(): void
    {
        $material = Material::factory()->create();
        $context = $this->serviceWithApprovedInventory([[$material, '75.125']], materialize: false);

        $results = $this->runConcurrent([$context['service']->getKey()], [
            $this->operation('materialize', $context),
            $this->operation('materialize', $context),
        ]);

        $this->assertSame(['ok', 'ok'], $results);
        $this->assertSame(1, ServiceMaterialBalance::query()->where('maintenance_service_id', $context['service']->getKey())->where('material_id', $material->getKey())->count());
        $this->assertSame(1, InventoryMovement::query()->where('type', InventoryMovementType::Initial->value)->whereHas('balance', fn ($query) => $query->where('maintenance_service_id', $context['service']->getKey()))->count());
        $this->assertSame('75.125', $context['service']->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
    }

    public function test_concurrent_period_snapshot_materialization_creates_one_immutable_cut(): void
    {
        $material = Material::factory()->create();
        $context = $this->serviceWithApprovedInventory([[$material, '75.125']]);
        $period = $context['service']->periods()->sole();
        $period->update(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => now()]);

        $results = $this->runConcurrent([$context['service']->getKey()], [
            $this->operation('period-snapshot', $context, ['period_id' => $period->getKey()]),
            $this->operation('period-snapshot', $context, ['period_id' => $period->getKey()]),
        ]);

        $this->assertSame(['ok', 'ok'], $results);
        $this->assertSame(1, $period->inventory()->count());
        $this->assertSame(1, $period->inventory()->firstOrFail()->lines()->count());
        $this->assertSame('75.125', $period->inventory()->firstOrFail()->lines()->sole()->final_quantity);
        $this->assertSame(1, InventoryMovement::query()->where('type', InventoryMovementType::Initial->value)->count());
    }

    public function test_concurrent_captures_lock_shared_materials_in_sorted_order_and_remain_atomic(): void
    {
        $firstMaterial = Material::factory()->create();
        $secondMaterial = Material::factory()->create();
        $first = $this->serviceWithApprovedInventory([[$firstMaterial, '10.000'], [$secondMaterial, '10.000']]);
        $second = $this->serviceWithApprovedInventory([[$firstMaterial, '10.000'], [$secondMaterial, '10.000']]);
        $concept = MaintenanceActivityConcept::factory()->create();
        $unit = MaintenanceUnit::factory()->create();
        $firstSwitch = TrackSwitch::factory()->for($first['service']->plant)->create();
        $secondSwitch = TrackSwitch::factory()->for($second['service']->plant)->create();
        $usedMaterials = [
            ['material_id' => $secondMaterial->getKey(), 'quantity' => '1.000'],
            ['material_id' => $firstMaterial->getKey(), 'quantity' => '1.000'],
        ];

        $results = $this->runConcurrent([$first['service']->getKey(), $second['service']->getKey()], [
            $this->operation('capture', $first, ['concept_id' => $concept->getKey(), 'unit_id' => $unit->getKey(), 'switch_id' => $firstSwitch->getKey(), 'materials_used' => $usedMaterials]),
            $this->operation('capture', $second, ['concept_id' => $concept->getKey(), 'unit_id' => $unit->getKey(), 'switch_id' => $secondSwitch->getKey(), 'materials_used' => array_reverse($usedMaterials)]),
        ]);

        $this->assertSame(['ok', 'ok'], $results);

        foreach ([$first, $second] as $context) {
            $service = $context['service'];
            $this->assertSame(1, $service->activities()->count());
            $this->assertSame(2, $service->inventoryExits()->count());
            $this->assertSame('9.000', $service->serviceMaterialBalances()->where('material_id', $firstMaterial->getKey())->value('quantity'));
            $this->assertSame('9.000', $service->serviceMaterialBalances()->where('material_id', $secondMaterial->getKey())->value('quantity'));
        }
    }

    public function test_shared_material_updates_on_distinct_services_keep_independent_balances(): void
    {
        $material = Material::factory()->create();
        $first = $this->serviceWithApprovedInventory([[$material, '100.000']]);
        $second = $this->serviceWithApprovedInventory([[$material, '250.000']]);

        $results = $this->runConcurrent([$first['service']->getKey(), $second['service']->getKey()], [
            $this->operation('entry', $first, ['material_id' => $material->getKey(), 'quantity' => '10.000']),
            $this->operation('entry', $second, ['material_id' => $material->getKey(), 'quantity' => '20.000']),
        ]);

        $this->assertSame(['ok', 'ok'], $results);
        $this->assertSame('110.000', $first['service']->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
        $this->assertSame('270.000', $second['service']->serviceMaterialBalances()->where('material_id', $material->getKey())->value('quantity'));
    }

    /** @param list<int> $serviceIds
     * @param  list<array<string, mixed>>  $operations
     * @return list<string>
     */
    private function runConcurrent(array $serviceIds, array $operations): array
    {
        DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        DB::beginTransaction();
        MaintenanceService::query()->whereKey($serviceIds)->orderBy('id')->lockForUpdate()->get();
        $workers = array_map(fn (array $operation): Process => $this->startWorker($operation), $operations);

        try {
            $this->assertWorkersWaiting($workers);
            DB::commit();
        } catch (Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }

        $results = [];

        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertSame(0, $worker->getExitCode(), $worker->getErrorOutput());
            preg_match('/result:(ok|validation)/', $worker->getOutput(), $matches);
            $this->assertNotEmpty($matches, $worker->getOutput());
            $results[] = $matches[1];
        }

        return $results;
    }

    /** @param array<string, mixed> $operation */
    private function startWorker(array $operation): Process
    {
        $code = <<<'PHPWORKER'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Tests\MariaDbTestCase::configureIsolatedDatabase($argv[1]);
Illuminate\Support\Facades\DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
$connection = Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS id');
echo 'ready:'.$connection->id."\n";
$operation = json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR);
try {
    $actor = App\Models\User::findOrFail($operation['actor_id']);
    $serviceId = (int) $operation['service_id'];
    if ($operation['type'] === 'entry') {
        app(App\InventoryEntryRegistration::class)->register($actor, $serviceId, (int) $operation['material_id'], $operation['quantity'], $operation['date'] ?? '2026-12-12');
    } elseif ($operation['type'] === 'recovery-entry') {
        app(App\InventoryEntryRegistration::class)->register($actor, $serviceId, (int) $operation['material_id'], $operation['quantity'], '2026-12-12', null, (int) $operation['activity_id']);
    } elseif ($operation['type'] === 'exit') {
        app(App\InventoryExitRegistration::class)->register($actor, $serviceId, (int) $operation['activity_id'], (int) $operation['material_id'], $operation['quantity'], '2026-12-12');
    } elseif ($operation['type'] === 'adjustment') {
        app(App\InventoryAdjustmentRegistration::class)->register($actor, $serviceId, (int) $operation['material_id'], $operation['movement_type'], $operation['quantity'], '2026-12-12', 'Prueba de ajuste concurrente.');
    } elseif ($operation['type'] === 'materialize') {
        app(App\InventoryInitialMaterialization::class)->materialize($actor, $serviceId);
    } elseif ($operation['type'] === 'period-snapshot') {
        app(App\MaintenancePeriodInventoryConsolidation::class)->materialize($actor, (int) $operation['period_id']);
    } else {
        app(App\MaintenanceActivityCapture::class)->create($actor, $serviceId, [
            'execution_date' => '2026-12-12',
            'maintenance_activity_concept_id' => (int) $operation['concept_id'],
            'maintenance_unit_id' => (int) $operation['unit_id'],
            'track_switch_id' => (int) $operation['switch_id'],
            'responsible_id' => (int) $actor->getKey(),
            'quantity' => '1.00',
            'completion' => 'in_progress',
            'deviation_reason' => 'Prueba de concurrencia.',
        ], $operation['materials_used']);
    }
    echo "result:ok\n";
} catch (Illuminate\Validation\ValidationException $exception) {
    echo "result:validation\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage());
    exit(1);
}
PHPWORKER;

        $worker = new Process([
            PHP_BINARY,
            '-r',
            $code,
            (string) getenv('MV030_MARIADB_SOCKET'),
            json_encode($operation, JSON_THROW_ON_ERROR),
        ], base_path(), [
            'APP_ENV' => 'testing',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'DB_URL' => '',
        ], timeout: 30);
        $this->workers[] = $worker;
        $worker->start();

        return $worker;
    }

    /** @param list<Process> $workers */
    private function assertWorkersWaiting(array $workers): void
    {
        $deadline = microtime(true) + 12;

        do {
            $connectionIds = [];

            foreach ($workers as $worker) {
                if (! preg_match('/ready:(\d+)/', $worker->getOutput(), $matches)) {
                    continue;
                }

                $connectionIds[] = (int) $matches[1];
            }

            if (count($connectionIds) === count($workers)) {
                $waiting = DB::selectOne(
                    'SELECT COUNT(*) AS total FROM information_schema.INNODB_LOCK_WAITS w '
                    .'JOIN information_schema.INNODB_TRX t ON t.trx_id = w.requesting_trx_id '
                    .'WHERE t.trx_mysql_thread_id IN ('.implode(',', $connectionIds).')',
                );

                if ((int) $waiting->total >= count($workers)) {
                    return;
                }
            }

            usleep(200000);
        } while (collect($workers)->contains(fn (Process $worker): bool => $worker->isRunning()) && microtime(true) < $deadline);

        Assert::fail('Workers did not enter the expected InnoDB lock waits. '.collect($workers)->map(fn (Process $worker): string => $worker->getOutput().$worker->getErrorOutput())->implode(' '));
    }

    /** @param list<array{0: Material, 1: string}> $materialQuantities
     * @return array{service: MaintenanceService, supervisor: User, reviewer: User, lifting: InventoryLifting, materials: list<Material>}
     */
    private function serviceWithApprovedInventory(array $materialQuantities, bool $materialize = true): array
    {
        $supervisor = User::factory()->create()->assignRole('Supervisor');
        $reviewer = User::factory()->create()->assignRole('Administrador');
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
        $materials = array_map(fn (array $line): Material => $line[0], $materialQuantities);
        $capture = app(InventoryLiftingCapture::class);
        $lifting = $capture->createDraft($supervisor, $service->getKey(), [
            'counted_at' => '2026-12-10',
            'observations' => 'Levantamiento concurrente de prueba.',
            'lines' => [],
        ]);
        $lifting = $capture->submit($supervisor, $service->getKey(), $lifting->getKey(), 1, 1, [
            'counted_at' => '2026-12-10',
            'observations' => 'Levantamiento concurrente de prueba.',
            'lines' => array_map(fn (array $line): array => [
                'material_id' => $line[0]->getKey(),
                'quantity' => $line[1],
                'observations' => null,
            ], $materialQuantities),
        ]);
        $lifting = app(InventoryLiftingReview::class)->approve($reviewer, $lifting->getKey(), 1);

        if ($materialize) {
            app(InventoryInitialMaterialization::class)->materialize($reviewer, $service->getKey());
        }

        return compact('service', 'supervisor', 'reviewer', 'lifting', 'materials');
    }

    private function activity(MaintenanceService $service, User $actor): MaintenanceActivity
    {
        $concept = MaintenanceActivityConcept::factory()->create();
        $unit = MaintenanceUnit::factory()->create();

        return $service->activities()->create([
            'maintenance_activity_concept_id' => $concept->getKey(),
            'maintenance_unit_id' => $unit->getKey(),
            'responsible_id' => $actor->getKey(),
            'origin' => 'unprogrammed',
            'status' => 'in_progress',
            'started_at' => now(),
            'created_by' => $actor->getKey(),
            'updated_by' => $actor->getKey(),
        ]);
    }

    /** @param array<string, mixed> $context
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function operation(string $type, array $context, array $values = []): array
    {
        return [
            'type' => $type,
            'actor_id' => $context['reviewer']->getKey(),
            'service_id' => $context['service']->getKey(),
            ...$values,
        ];
    }

    private function assertInventoryTablesUseInnoDb(): void
    {
        foreach ([
            'maintenance_services',
            'maintenance_periods',
            'maintenance_activities',
            'inventory_liftings',
            'inventory_lifting_lines',
            'inventory_lifting_events',
            'service_material_balances',
            'inventory_movements',
            'maintenance_period_inventories',
            'maintenance_period_inventory_lines',
        ] as $table) {
            $engine = DB::selectOne(
                'SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table],
            )?->engine;

            $this->assertSame('InnoDB', $engine, "{$table} must use InnoDB for row-level transactional locks.");
        }
    }
}
