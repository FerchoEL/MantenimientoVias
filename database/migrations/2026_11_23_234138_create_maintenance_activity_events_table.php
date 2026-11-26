<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_activity_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('maintenance_activity_id')->constrained(indexName: 'mae_activity_fk')->restrictOnDelete();
            $table->foreignId('maintenance_activity_progress_id')->nullable()->constrained(indexName: 'mae_progress_fk')->restrictOnDelete();
            $table->string('operation', 40);
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->constrained('users', indexName: 'mae_created_by_fk')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['maintenance_activity_id', 'created_at', 'id'], 'mae_activity_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_activity_events');
    }
};
