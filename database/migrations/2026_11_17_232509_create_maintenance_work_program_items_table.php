<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_work_program_items', function (Blueprint $table): void {
            $table->id();
            foreach (['maintenance_service_id' => 'maintenance_services', 'maintenance_activity_concept_id' => 'maintenance_activity_concepts', 'maintenance_unit_id' => 'maintenance_units', 'created_by' => 'users', 'updated_by' => 'users'] as $column => $target) {
                $table->foreignId($column)->constrained($target, indexName: 'work_item_'.$column.'_fk')->restrictOnDelete();
            }
            foreach (['maintenance_activity_suboption_id' => 'maintenance_activity_suboptions', 'track_id' => 'tracks', 'track_section_id' => 'track_sections', 'track_switch_id' => 'track_switches'] as $column => $target) {
                $table->foreignId($column)->nullable()->constrained($target, indexName: 'work_item_'.$column.'_fk')->restrictOnDelete();
            }
            $table->decimal('quantity', 12, 2);
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('concept_code', 30)->nullable();
            $table->string('concept_name', 160);
            $table->string('suboption_name', 160)->nullable();
            $table->string('unit_name', 100);
            $table->string('unit_symbol', 20);
            $table->timestamps();
            $table->index(['maintenance_service_id', 'sort_order', 'id'], 'work_item_service_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_work_program_items');
    }
};
