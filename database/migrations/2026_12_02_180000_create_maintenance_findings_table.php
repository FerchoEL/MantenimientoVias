<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_findings', function (Blueprint $table): void {
            $table->id();
            foreach ([
                'maintenance_service_id' => ['maintenance_services', 'mf_service_fk'],
                'maintenance_period_id' => ['maintenance_periods', 'mf_period_fk'],
                'created_by' => ['users', 'mf_created_by_fk'],
            ] as $column => [$target, $index]) {
                $table->foreignId($column)->constrained($target, indexName: $index)->restrictOnDelete();
            }
            foreach ([
                'track_id' => ['tracks', 'mf_track_fk'],
                'track_section_id' => ['track_sections', 'mf_section_fk'],
                'track_switch_id' => ['track_switches', 'mf_switch_fk'],
            ] as $column => [$target, $index]) {
                $table->foreignId($column)->nullable()->constrained($target, indexName: $index)->restrictOnDelete();
            }
            $table->date('detected_at');
            $table->text('description');
            $table->timestamps();
            $table->index(['maintenance_service_id', 'detected_at'], 'mf_service_detected_index');
            $table->index(['maintenance_period_id', 'detected_at'], 'mf_period_detected_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_findings');
    }
};
