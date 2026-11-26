<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_activity_progresses', function (Blueprint $table): void {
            $table->id();
            foreach (['maintenance_activity_id' => ['maintenance_activities', 'map_activity_fk'], 'maintenance_period_id' => ['maintenance_periods', 'map_period_fk'], 'captured_by' => ['users', 'map_captured_by_fk'], 'created_by' => ['users', 'map_created_by_fk'], 'updated_by' => ['users', 'map_updated_by_fk']] as $column => [$target, $index]) {
                $table->foreignId($column)->constrained($target, indexName: $index)->restrictOnDelete();
            }
            $table->date('execution_date');
            $table->decimal('quantity', 12, 2);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['maintenance_activity_id', 'execution_date'], 'map_activity_date_index');
            $table->index(['maintenance_period_id', 'execution_date'], 'map_period_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_activity_progresses');
    }
};
