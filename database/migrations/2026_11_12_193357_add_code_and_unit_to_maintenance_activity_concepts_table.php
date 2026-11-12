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
        Schema::table('maintenance_activity_concepts', function (Blueprint $table) {
            $table->string('code', 30)->nullable()->after('maintenance_activity_category_id');
            $table->foreignId('maintenance_unit_id')->nullable()->after('code')->constrained('maintenance_units', 'id', 'mac_unit_fk')->restrictOnDelete();
            $table->index('code', 'mac_concept_code_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('maintenance_activity_concepts', function (Blueprint $table) {
            $table->dropForeign('mac_unit_fk');
            $table->dropIndex('mac_concept_code_index');
            $table->dropColumn(['code', 'maintenance_unit_id']);
        });
    }
};
