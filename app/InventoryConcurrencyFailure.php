<?php

namespace App;

use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Validation\ValidationException;
use Throwable;

class InventoryConcurrencyFailure
{
    public function rethrowIfTransient(Throwable $exception, string $field = 'inventory'): never
    {
        if (app(ConcurrencyErrorDetector::class)->causedByConcurrencyError($exception)) {
            throw ValidationException::withMessages([
                $field => 'Otra operación está actualizando el inventario. No se guardaron cambios; espera un momento e inténtalo nuevamente.',
            ]);
        }

        throw $exception;
    }
}
