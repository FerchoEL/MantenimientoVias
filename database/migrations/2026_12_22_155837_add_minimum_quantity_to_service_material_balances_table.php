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
        Schema::table('service_material_balances', function (Blueprint $table): void {
            $table->decimal('minimum_quantity', 14, 3)->unsigned()->nullable()->after('quantity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_material_balances', function (Blueprint $table): void {
            $table->dropColumn('minimum_quantity');
        });
    }
};
