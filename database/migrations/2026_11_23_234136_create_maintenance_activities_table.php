<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_activities', function (Blueprint $table): void {
            $table->id();
            foreach (['maintenance_service_id' => ['maintenance_services', 'ma_service_fk'], 'maintenance_activity_concept_id' => ['maintenance_activity_concepts', 'ma_concept_fk'], 'maintenance_unit_id' => ['maintenance_units', 'ma_unit_fk'], 'responsible_id' => ['users', 'ma_responsible_fk'], 'created_by' => ['users', 'ma_created_by_fk'], 'updated_by' => ['users', 'ma_updated_by_fk']] as $column => [$target, $index]) {
                $table->foreignId($column)->constrained($target, indexName: $index)->restrictOnDelete();
            }
            foreach (['maintenance_work_program_item_id' => ['maintenance_work_program_items', 'ma_program_item_fk'], 'maintenance_activity_suboption_id' => ['maintenance_activity_suboptions', 'ma_suboption_fk'], 'track_id' => ['tracks', 'ma_track_fk'], 'track_section_id' => ['track_sections', 'ma_section_fk'], 'track_switch_id' => ['track_switches', 'ma_switch_fk'], 'cancelled_by' => ['users', 'ma_cancelled_by_fk']] as $column => [$target, $index]) {
                $table->foreignId($column)->nullable()->constrained($target, indexName: $index)->restrictOnDelete();
            }
            $table->string('origin', 30)->default('programmed');
            $table->string('status', 20)->default('pending');
            $table->string('concept_code', 30)->nullable();
            $table->string('concept_name', 160);
            $table->string('suboption_name', 160)->nullable();
            $table->string('unit_name', 100);
            $table->string('unit_symbol', 20);
            $table->string('track_name', 120)->nullable();
            $table->string('track_section_name', 120)->nullable();
            $table->string('track_switch_name', 120)->nullable();
            $table->unsignedInteger('program_revision')->nullable();
            $table->decimal('planned_quantity_reference', 12, 2)->nullable();
            $table->json('program_snapshot')->nullable();
            $table->text('deviation_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
            $table->index(['maintenance_service_id', 'status'], 'ma_service_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_activities');
    }
};
