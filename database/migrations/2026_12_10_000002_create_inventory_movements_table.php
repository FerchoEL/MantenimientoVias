<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_material_balance_id');
            $table->foreignId('maintenance_period_id');
            $table->foreignId('maintenance_activity_id')->nullable();
            $table->string('type', 30);
            $table->decimal('quantity', 14, 3)->unsigned();
            $table->decimal('balance_before', 14, 3)->unsigned();
            $table->decimal('balance_after', 14, 3)->unsigned();
            $table->dateTime('occurred_at');
            $table->foreignId('performed_by');
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['service_material_balance_id', 'occurred_at', 'id'], 'im_balance_occurred_index');
            $table->index(['maintenance_period_id', 'occurred_at', 'id'], 'im_period_occurred_index');
            $table->index('maintenance_activity_id', 'im_activity_index');
        });

        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->foreign('service_material_balance_id', 'im_balance_fk')
                ->references('id')
                ->on('service_material_balances')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreign('maintenance_period_id', 'im_period_fk')
                ->references('id')
                ->on('maintenance_periods')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreign('maintenance_activity_id', 'im_activity_fk')
                ->references('id')
                ->on('maintenance_activities')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreign('performed_by', 'im_performed_by_fk')
                ->references('id')
                ->on('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};
