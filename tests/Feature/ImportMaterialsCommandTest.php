<?php

namespace Tests\Feature;

use App\Models\MaintenanceUnit;
use App\Models\Material;
use App\Models\MaterialGroup;
use Tests\DatabaseTestCase;

class ImportMaterialsCommandTest extends DatabaseTestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
            @unlink(dirname($file).'/'.pathinfo($file, PATHINFO_FILENAME).'-incidencias.csv');
        }

        parent::tearDown();
    }

    public function test_dry_run_validates_a_valid_catalog_without_writing_materials(): void
    {
        $this->createReferences();
        $file = $this->csv([
            ['KP001', 'Durmientes', 'Durmiente de pino', 'N', 'Pieza'],
            ['KP018', 'Durmientes', 'Durmiente de pino', 'R', 'Pieza'],
        ]);

        $this->artisan('materials:import', ['path' => $file])
            ->expectsOutputToContain('Dry-run aprobado')
            ->assertExitCode(0);

        $this->assertDatabaseCount('materials', 0);
    }

    public function test_execute_inserts_valid_new_and_recobro_materials_as_independent_records(): void
    {
        $references = $this->createReferences();
        $file = $this->csv([
            ['KP001', 'Durmientes', 'Durmiente de pino', 'N', 'Pieza'],
            ['KP018', 'Durmientes', 'Durmiente de pino', 'R', 'Pieza'],
        ]);

        $this->artisan('materials:import', ['path' => $file, '--execute' => true])
            ->expectsOutputToContain('Importación completada: 2 materiales insertados.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('materials', 2);
        $this->assertDatabaseHas('materials', [
            'code' => 'KP001',
            'name' => 'Durmiente de pino',
            'type' => 'N',
            'material_group_id' => $references['group']->id,
            'unit_id' => $references['unit']->id,
        ]);
        $this->assertDatabaseHas('materials', ['code' => 'KP018', 'type' => 'R']);
    }

    public function test_duplicate_codes_reject_the_complete_file_and_generate_an_incidence_report(): void
    {
        $this->createReferences();
        $file = $this->csv([
            ['KP001', 'Durmientes', 'Durmiente de pino', 'N', 'Pieza'],
            [' kp001 ', 'Durmientes', 'Otro durmiente', 'R', 'Pieza'],
        ]);

        $this->artisan('materials:import', ['path' => $file, '--execute' => true])
            ->expectsOutputToContain('La importación fue rechazada')
            ->assertExitCode(1);

        $this->assertDatabaseCount('materials', 0);
        $this->assertFileExists(dirname($file).'/'.pathinfo($file, PATHINFO_FILENAME).'-incidencias.csv');
    }

    public function test_unknown_group_inactive_unit_and_invalid_type_reject_the_complete_file(): void
    {
        MaterialGroup::factory()->create(['name' => 'Durmientes']);
        MaintenanceUnit::factory()->create(['name' => 'Pieza', 'symbol' => 'pza', 'active' => false]);
        $file = $this->csv([
            ['KP001', 'Desconocido', 'Durmiente de pino', 'X', 'Pieza'],
        ]);

        $this->artisan('materials:import', ['path' => $file])
            ->expectsOutputToContain('Grupos no reconocidos')
            ->expectsOutputToContain('Unidades inválidas')
            ->assertExitCode(1);

        $this->assertDatabaseCount('materials', 0);
    }

    public function test_missing_required_column_rejects_the_file_without_writing_materials(): void
    {
        $this->createReferences();
        $file = tempnam(sys_get_temp_dir(), 'materials-import-');
        file_put_contents($file, "code,material_group,name,type\nKP001,Durmientes,Durmiente de pino,N\n");
        $this->files[] = $file;

        $this->artisan('materials:import', ['path' => $file, '--dry-run' => true])
            ->expectsOutputToContain('Faltan: unit_name')
            ->assertExitCode(1);

        $this->assertDatabaseCount('materials', 0);
    }

    public function test_existing_material_is_not_overwritten_and_prevents_all_writes(): void
    {
        $references = $this->createReferences();
        $existing = Material::factory()->create([
            'code' => 'KP001',
            'name' => 'Descripción histórica',
            'material_group_id' => $references['group']->id,
            'unit_id' => $references['unit']->id,
        ]);
        $file = $this->csv([
            ['KP001', 'Durmientes', 'Descripción nueva', 'N', 'Pieza'],
            ['KP002', 'Durmientes', 'Otro material válido', 'N', 'Pieza'],
        ]);

        $this->artisan('materials:import', ['path' => $file, '--execute' => true])
            ->expectsOutputToContain('Materiales existentes')
            ->assertExitCode(1);

        $this->assertDatabaseCount('materials', 1);
        $this->assertSame('Descripción histórica', $existing->fresh()->name);
        $this->assertDatabaseMissing('materials', ['code' => 'KP002']);
    }

    public function test_execute_does_not_duplicate_materials_when_the_file_is_repeated(): void
    {
        $this->createReferences();
        $file = $this->csv([
            ['KP001', 'Durmientes', 'Durmiente de pino', 'N', 'Pieza'],
        ]);

        $this->artisan('materials:import', ['path' => $file, '--execute' => true])->assertExitCode(0);
        $this->artisan('materials:import', ['path' => $file, '--execute' => true])->assertExitCode(1);

        $this->assertDatabaseCount('materials', 1);
    }

    /** @return array{group: MaterialGroup, unit: MaintenanceUnit} */
    private function createReferences(): array
    {
        return [
            'group' => MaterialGroup::factory()->create(['name' => 'Durmientes']),
            'unit' => MaintenanceUnit::factory()->create(['name' => 'Pieza', 'symbol' => 'pza', 'active' => true]),
        ];
    }

    /** @param list<array{string, string, string, string, string}> $rows */
    private function csv(array $rows): string
    {
        $file = tempnam(sys_get_temp_dir(), 'materials-import-');
        $handle = fopen($file, 'wb');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['code', 'material_group', 'name', 'type', 'unit_name']);

        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }

        fclose($handle);
        $this->files[] = $file;

        return $file;
    }
}
