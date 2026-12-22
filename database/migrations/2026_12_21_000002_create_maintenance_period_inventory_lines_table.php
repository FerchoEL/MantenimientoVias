<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_period_inventory_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('maintenance_period_inventory_id');
            $table->foreignId('material_id');
            $table->string('material_code_snapshot', 30);
            $table->string('material_name_snapshot', 160);
            $table->string('material_type_snapshot', 1);
            $table->string('unit_name_snapshot', 100);
            $table->string('unit_symbol_snapshot', 20);
            $table->decimal('initial_quantity', 14, 3)->unsigned();
            $table->decimal('entries_quantity', 65, 3)->unsigned();
            $table->decimal('exits_quantity', 65, 3)->unsigned();
            $table->decimal('adjustment_in_quantity', 65, 3)->unsigned();
            $table->decimal('adjustment_out_quantity', 65, 3)->unsigned();
            $table->decimal('final_quantity', 14, 3)->unsigned();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['maintenance_period_inventory_id', 'material_id'], 'mpil_inventory_material_unique');
            $table->index('material_id', 'mpil_material_index');
            $table->foreign('maintenance_period_inventory_id', 'mpil_inventory_fk')->references('id')->on('maintenance_period_inventories')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('material_id', 'mpil_material_fk')->references('id')->on('materials')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_period_inventory_lines');
    }
};
