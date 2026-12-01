<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_activity_evidences', function (Blueprint $table): void {
            $table->id();
            foreach ([
                'maintenance_activity_id' => ['maintenance_activities', 'maev_activity_fk'],
                'maintenance_activity_progress_id' => ['maintenance_activity_progresses', 'maev_progress_fk'],
                'uploaded_by' => ['users', 'maev_uploaded_by_fk'],
            ] as $column => [$target, $index]) {
                $table->foreignId($column)->constrained($target, indexName: $index)->restrictOnDelete();
            }
            $table->string('disk', 100);
            $table->string('path', 512);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['disk', 'path'], 'maev_disk_path_unique');
            $table->index(['maintenance_activity_progress_id', 'sort_order', 'id'], 'maev_progress_sort_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_activity_evidences');
    }
};
