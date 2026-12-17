<?php

namespace Tests\Unit;

use App\InventoryConcurrencyFailure;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class InventoryConcurrencyFailureTest extends TestCase
{
    public function test_transient_lock_conflicts_become_comprehensible_validation_errors(): void
    {
        try {
            app(InventoryConcurrencyFailure::class)->rethrowIfTransient(
                new RuntimeException('Deadlock found when trying to get lock; try restarting transaction.'),
            );
            $this->fail('A transient lock conflict should be translated.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Otra operación está actualizando el inventario. No se guardaron cambios; espera un momento e inténtalo nuevamente.',
                $exception->errors()['inventory'][0],
            );
        }
    }

    public function test_non_concurrency_database_errors_are_not_hidden(): void
    {
        $exception = new RuntimeException('SQL syntax error.');

        try {
            app(InventoryConcurrencyFailure::class)->rethrowIfTransient($exception);
            $this->fail('An unrelated database failure must remain visible to error handling.');
        } catch (RuntimeException $caught) {
            $this->assertSame($exception, $caught);
        }
    }
}
