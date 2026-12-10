<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_material_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('maintenance_service_id');
            $table->foreignId('material_id');
            $table->decimal('quantity', 14, 3)->unsigned()->default('0.000');
            $table->timestamps();

            $table->unique(['maintenance_service_id', 'material_id'], 'smb_service_material_unique');
        });

        Schema::table('service_material_balances', function (Blueprint $table): void {
            $table->foreign('maintenance_service_id', 'smb_service_fk')
                ->references('id')
                ->on('maintenance_services')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreign('material_id', 'smb_material_fk')
                ->references('id')
                ->on('materials')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_material_balances');
    }
};
