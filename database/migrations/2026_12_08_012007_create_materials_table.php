<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique('materials_code_unique');
            $table->string('name', 160);
            $table->foreignId('material_group_id')->constrained('material_groups')->restrictOnDelete();
            $table->enum('type', ['N', 'R']);
            $table->foreignId('unit_id')->constrained('maintenance_units')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('type', 'materials_type_idx');
            $table->index('is_active', 'materials_active_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('materials');
    }
};
