<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_period_inventories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('maintenance_period_id');
            $table->timestamp('materialized_at');
            $table->foreignId('materialized_by');
            $table->timestamp('created_at')->useCurrent();

            $table->unique('maintenance_period_id', 'mpi_period_unique');
            $table->foreign('maintenance_period_id', 'mpi_period_fk')->references('id')->on('maintenance_periods')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('materialized_by', 'mpi_actor_fk')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_period_inventories');
    }
};
