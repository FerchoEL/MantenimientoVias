<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_finding_evidences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('maintenance_finding_id')->constrained('maintenance_findings', indexName: 'mfe_finding_fk')->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users', indexName: 'mfe_uploaded_by_fk')->restrictOnDelete();
            $table->string('disk', 100);
            $table->string('path', 512);
            $table->string('thumbnail_path', 512);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['disk', 'path'], 'mfe_disk_path_unique');
            $table->index(['maintenance_finding_id', 'sort_order', 'id'], 'mfe_finding_sort_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_finding_evidences');
    }
};
