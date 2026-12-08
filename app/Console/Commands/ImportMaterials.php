<?php

namespace App\Console\Commands;

use App\MaterialType;
use App\Models\MaintenanceUnit;
use App\Models\Material;
use App\Models\MaterialGroup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

#[Signature('materials:import
    {path : Ruta absoluta o relativa al directorio del proyecto del CSV UTF-8}
    {--dry-run : Valida el archivo sin escribir materiales}
    {--execute : Inserta los materiales únicamente si no hay incidencias}')]
#[Description('Importa controladamente el catálogo inicial de materiales KP')]
class ImportMaterials extends Command
{
    /** @var list<string> */
    private const REQUIRED_COLUMNS = ['code', 'material_group', 'name', 'type', 'unit_name'];

    public function handle(): int
    {
        if ($this->option('dry-run') && $this->option('execute')) {
            $this->error('Use sólo una modalidad: --dry-run o --execute.');

            return self::FAILURE;
        }

        $path = $this->resolvePath((string) $this->argument('path'));

        if (! is_file($path) || ! is_readable($path)) {
            $this->error("No se puede leer el archivo CSV: {$path}");

            return self::FAILURE;
        }

        if (! Schema::hasTable('material_groups') || ! Schema::hasTable('maintenance_units') || ! Schema::hasTable('materials')) {
            $this->error('La estructura de MV-060 no está disponible en la conexión configurada. No se importó ningún material.');

            return self::FAILURE;
        }

        try {
            $import = $this->validateFile($path);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->renderSummary($import['summary']);

        if ($import['incidences'] !== []) {
            $report = $this->writeIncidenceReport($path, $import['incidences']);

            foreach ($import['incidences'] as $incidence) {
                $this->line("Fila {$incidence['line']} | {$incidence['code']} | {$incidence['reason']}");
            }

            $this->error('La importación fue rechazada: no se escribió ningún material.');
            $this->line("Reporte de incidencias: {$report}");

            return self::FAILURE;
        }

        if (! $this->option('execute')) {
            $this->info('Dry-run aprobado: no se escribió ningún material.');

            return self::SUCCESS;
        }

        try {
            DB::transaction(function () use ($import): void {
                foreach ($import['rows'] as $row) {
                    Material::query()->create([
                        'code' => $row['code'],
                        'name' => $row['name'],
                        'material_group_id' => $row['material_group_id'],
                        'type' => $row['type'],
                        'unit_id' => $row['unit_id'],
                        'is_active' => true,
                    ]);
                }
            });
        } catch (Throwable $exception) {
            $this->error('La importación se revirtió por un error inesperado; no se escribió ningún material.');
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Importación completada: {$import['summary']['to_insert']} materiales insertados.");

        return self::SUCCESS;
    }

    /**
     * @return array{rows: list<array{line: int, code: string, name: string, material_group_id: int, type: string, unit_id: int}>, incidences: list<array{line: int, code: string, reason: string}>, summary: array{total: int, valid: int, existing: int, duplicates: int, unknown_groups: int, invalid_units: int, errors: int, to_insert: int}}
     */
    private function validateFile(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException("No se puede abrir el archivo CSV: {$path}");
        }

        try {
            $header = fgetcsv($handle);

            if ($header === false) {
                throw new RuntimeException('El archivo CSV está vacío.');
            }

            $header = array_map(fn (?string $column): string => trim((string) $column), $header);
            $header[0] = Str::replaceStart("\xEF\xBB\xBF", '', $header[0] ?? '');
            $columns = array_flip($header);
            $missing = array_values(array_diff(self::REQUIRED_COLUMNS, $header));

            if ($missing !== [] || count($columns) !== count($header)) {
                $details = $missing === [] ? 'Los encabezados están duplicados.' : 'Faltan: '.implode(', ', $missing);

                throw new RuntimeException("Encabezado CSV inválido. {$details}");
            }

            $rawRows = [];
            $line = 1;

            while (($fields = fgetcsv($handle)) !== false) {
                $line++;

                if ($fields === [null] || $fields === []) {
                    continue;
                }

                if (count($fields) !== count($header)) {
                    $rawRows[] = ['line' => $line, 'code' => '', 'invalid_columns' => true];

                    continue;
                }

                $rawRows[] = [
                    'line' => $line,
                    'code' => Str::upper(trim((string) $fields[$columns['code']])),
                    'material_group' => trim((string) $fields[$columns['material_group']]),
                    'name' => trim((string) $fields[$columns['name']]),
                    'type' => Str::upper(trim((string) $fields[$columns['type']])),
                    'unit_name' => trim((string) $fields[$columns['unit_name']]),
                ];
            }
        } finally {
            fclose($handle);
        }

        return $this->validateRows($rawRows);
    }

    /**
     * @param  list<array{line: int, code: string, material_group?: string, name?: string, type?: string, unit_name?: string, invalid_columns?: true}>  $rawRows
     * @return array{rows: list<array{line: int, code: string, name: string, material_group_id: int, type: string, unit_id: int}>, incidences: list<array{line: int, code: string, reason: string}>, summary: array{total: int, valid: int, existing: int, duplicates: int, unknown_groups: int, invalid_units: int, errors: int, to_insert: int}}
     */
    private function validateRows(array $rawRows): array
    {
        $summary = ['total' => count($rawRows), 'valid' => 0, 'existing' => 0, 'duplicates' => 0, 'unknown_groups' => 0, 'invalid_units' => 0, 'errors' => 0, 'to_insert' => 0];
        $incidences = [];
        $seenCodes = [];
        $groupIds = MaterialGroup::query()->where('is_active', true)->get(['id', 'name'])
            ->mapWithKeys(fn (MaterialGroup $group): array => [Str::lower(trim($group->name)) => $group->id])->all();
        $units = MaintenanceUnit::query()->where('active', true)->get(['id', 'name', 'symbol'])
            ->keyBy(fn (MaintenanceUnit $unit): string => Str::lower(trim($unit->name)));
        $codes = array_values(array_unique(array_filter(array_map(fn (array $row): string => $row['code'], $rawRows))));
        $existingCodes = Material::query()->whereIn('code', $codes)->pluck('code')
            ->mapWithKeys(fn (string $code): array => [$code => true])->all();
        $rows = [];

        foreach ($rawRows as $row) {
            $line = $row['line'];
            $code = $row['code'];
            $rowErrors = [];

            if (($row['invalid_columns'] ?? false) === true) {
                $rowErrors[] = 'El número de columnas no coincide con el encabezado.';
            }

            if ($code === '' || Str::length($code) > 30) {
                $rowErrors[] = 'El código KP es obligatorio y debe tener máximo 30 caracteres.';
            } elseif (isset($seenCodes[$code])) {
                $summary['duplicates']++;
                $rowErrors[] = "Código KP duplicado en CSV; primera aparición en fila {$seenCodes[$code]}.";
            } else {
                $seenCodes[$code] = $line;
            }

            if (isset($existingCodes[$code])) {
                $summary['existing']++;
                $rowErrors[] = 'El código KP ya existe en el catálogo y no será sobrescrito.';
            }

            $name = $row['name'] ?? '';
            if ($name === '' || Str::length($name) > 160) {
                $rowErrors[] = 'La descripción es obligatoria y debe tener máximo 160 caracteres.';
            }

            $groupName = $row['material_group'] ?? '';
            $groupId = $groupIds[Str::lower($groupName)] ?? null;
            if ($groupId === null) {
                $summary['unknown_groups']++;
                $rowErrors[] = 'El grupo no existe o está inactivo.';
            }

            $type = $row['type'] ?? '';
            if (! in_array($type, array_map(fn (MaterialType $type): string => $type->value, MaterialType::cases()), true)) {
                $rowErrors[] = 'El tipo debe ser N o R.';
            }

            $unitName = $row['unit_name'] ?? '';
            $unit = $units->get(Str::lower($unitName));
            if ($unit === null || (Str::lower($unitName) === 'pieza' && Str::lower(trim($unit->symbol)) !== 'pza')) {
                $summary['invalid_units']++;
                $rowErrors[] = 'La unidad no existe, está inactiva o Pieza no tiene símbolo pza.';
            }

            if ($rowErrors !== []) {
                foreach ($rowErrors as $reason) {
                    $incidences[] = ['line' => $line, 'code' => $code, 'reason' => $reason];
                }

                continue;
            }

            $summary['valid']++;
            $rows[] = ['line' => $line, 'code' => $code, 'name' => $name, 'material_group_id' => $groupId, 'type' => $type, 'unit_id' => $unit->id];
        }

        $summary['errors'] = count($incidences);
        $summary['to_insert'] = $incidences === [] ? count($rows) : 0;

        return compact('rows', 'incidences', 'summary');
    }

    /** @param array{total: int, valid: int, existing: int, duplicates: int, unknown_groups: int, invalid_units: int, errors: int, to_insert: int} $summary */
    private function renderSummary(array $summary): void
    {
        $this->table(['Métrica', 'Total'], [
            ['Filas', $summary['total']], ['Materiales válidos', $summary['valid']], ['Materiales existentes', $summary['existing']], ['Duplicados en CSV', $summary['duplicates']], ['Grupos no reconocidos', $summary['unknown_groups']], ['Unidades inválidas', $summary['invalid_units']], ['Errores', $summary['errors']], ['Total que sería insertado', $summary['to_insert']],
        ]);
    }

    /** @param list<array{line: int, code: string, reason: string}> $incidences */
    private function writeIncidenceReport(string $path, array $incidences): string
    {
        $report = sprintf('%s/%s-incidencias.csv', dirname($path), pathinfo($path, PATHINFO_FILENAME));
        $handle = fopen($report, 'wb');

        if ($handle === false) {
            throw new RuntimeException("No se pudo crear el reporte de incidencias: {$report}");
        }

        fputcsv($handle, ['line', 'code', 'reason']);
        foreach ($incidences as $incidence) {
            fputcsv($handle, [$incidence['line'], $incidence['code'], $incidence['reason']]);
        }
        fclose($handle);

        return $report;
    }

    private function resolvePath(string $path): string
    {
        return Str::startsWith($path, DIRECTORY_SEPARATOR) ? $path : base_path($path);
    }
}
