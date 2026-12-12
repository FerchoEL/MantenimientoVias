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
        Schema::create('inventory_liftings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('maintenance_service_id');
            $table->foreignId('created_by');
            $table->string('status', 20)->default('draft');
            $table->date('counted_at');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('draft_version')->default(1);
            $table->text('observations')->nullable();
            $table->timestamps();

            $table->unique('maintenance_service_id', 'inventory_liftings_service_unique');
        });

        Schema::table('inventory_liftings', function (Blueprint $table): void {
            $table->foreign('maintenance_service_id', 'inventory_liftings_service_fk')
                ->references('id')->on('maintenance_services')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('created_by', 'inventory_liftings_creator_fk')
                ->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('inventory_lifting_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_lifting_id');
            $table->unsignedInteger('revision');
            $table->foreignId('material_id');
            $table->decimal('quantity', 14, 3)->unsigned();
            $table->text('observations')->nullable();
            $table->string('material_code_snapshot', 30)->nullable();
            $table->string('material_name_snapshot', 160)->nullable();
            $table->string('material_type_snapshot', 1)->nullable();
            $table->string('material_group_name_snapshot', 100)->nullable();
            $table->string('unit_name_snapshot', 100)->nullable();
            $table->string('unit_symbol_snapshot', 20)->nullable();
            $table->timestamps();

            $table->unique(['inventory_lifting_id', 'revision', 'material_id'], 'inventory_lifting_lines_revision_material_unique');
            $table->index('material_id', 'inventory_lifting_lines_material_index');
        });

        Schema::table('inventory_lifting_lines', function (Blueprint $table): void {
            $table->foreign('inventory_lifting_id', 'inventory_lifting_lines_lifting_fk')
                ->references('id')->on('inventory_liftings')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('material_id', 'inventory_lifting_lines_material_fk')
                ->references('id')->on('materials')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('inventory_lifting_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_lifting_id');
            $table->unsignedInteger('revision');
            $table->string('event', 30);
            $table->foreignId('actor_id');
            $table->text('comment')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['inventory_lifting_id', 'revision', 'event'], 'inventory_lifting_events_revision_event_unique');
        });

        Schema::table('inventory_lifting_events', function (Blueprint $table): void {
            $table->foreign('inventory_lifting_id', 'inventory_lifting_events_lifting_fk')
                ->references('id')->on('inventory_liftings')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('actor_id', 'inventory_lifting_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_lifting_events');
        Schema::dropIfExists('inventory_lifting_lines');
        Schema::dropIfExists('inventory_liftings');
    }
};
