<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_work_programs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('maintenance_service_id')->unique('mwp_service_unique')->constrained(indexName: 'mwp_service_fk')->restrictOnDelete();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('revision')->default(0);
            $table->foreignId('activated_by')->nullable()->constrained('users', indexName: 'mwp_activated_by_fk')->restrictOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users', indexName: 'mwp_completed_by_fk')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('maintenance_work_program_items', function (Blueprint $table): void {
            $table->string('status', 20)->default('planned')->after('sort_order');
            $table->foreignId('cancelled_by')->nullable()->after('updated_by')->constrained('users', indexName: 'mwi_cancelled_by_fk')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');
            $table->string('cancellation_reason', 1000)->nullable()->after('cancelled_at');
            $table->index(['maintenance_service_id', 'status'], 'work_item_service_status_index');
        });

        Schema::create('maintenance_work_program_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('maintenance_work_program_id')->constrained(indexName: 'mwpe_program_fk')->restrictOnDelete();
            $table->foreignId('maintenance_work_program_item_id')->nullable()->constrained(indexName: 'mwpe_item_fk')->restrictOnDelete();
            $table->string('operation', 40);
            $table->unsignedInteger('revision')->nullable();
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->string('reason', 1000)->nullable();
            $table->foreignId('created_by')->constrained('users', indexName: 'mwpe_created_by_fk')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['maintenance_work_program_id', 'revision', 'id'], 'work_program_event_revision_index');
        });

        DB::table('maintenance_work_program_items')->select('maintenance_service_id')->distinct()->orderBy('maintenance_service_id')->each(function (object $item): void {
            DB::table('maintenance_work_programs')->insertOrIgnore([
                'maintenance_service_id' => $item->maintenance_service_id,
                'status' => 'draft',
                'revision' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_work_program_events');
        Schema::table('maintenance_work_program_items', function (Blueprint $table): void {
            $table->dropIndex('work_item_service_status_index');
            $table->dropForeign('mwi_cancelled_by_fk');
            $table->dropColumn('cancelled_by');
            $table->dropColumn(['status', 'cancelled_at', 'cancellation_reason']);
        });
        Schema::dropIfExists('maintenance_work_programs');
    }
};
