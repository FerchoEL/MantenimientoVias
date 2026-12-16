<?php

namespace App\Console\Commands;

use App\InventoryLiftingReview;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

#[Signature('inventory-lifting:sync-plant-materials
    {lifting : ID del levantamiento aprobado que se sincronizará}
    {--execute : Aplica las habilitaciones faltantes en la Planta del Servicio}')]
#[Description('Sincroniza de forma controlada las habilitaciones de un levantamiento inicial ya aprobado')]
class SyncApprovedInventoryLiftingPlantMaterials extends Command
{
    public function handle(InventoryLiftingReview $review): int
    {
        if (! $this->option('execute')) {
            $this->error('No se realizaron cambios. Confirma la operación con --execute y un ID de levantamiento aprobado.');

            return self::FAILURE;
        }

        try {
            $changes = $review->synchronizeApprovedPlantMaterials((int) $this->argument('lifting'));
        } catch (ValidationException $exception) {
            $this->error($exception->validator->errors()->first());

            return self::FAILURE;
        } catch (ModelNotFoundException) {
            $this->error('No se encontró el Servicio, Planta o levantamiento solicitado.');

            return self::FAILURE;
        }

        if ($changes === 0) {
            $this->info('La Planta ya tenía habilitados todos los materiales de la revisión aprobada. No hubo cambios.');

            return self::SUCCESS;
        }

        $this->info("Sincronización completada: {$changes} materiales habilitados para la Planta del Servicio.");

        return self::SUCCESS;
    }
}
