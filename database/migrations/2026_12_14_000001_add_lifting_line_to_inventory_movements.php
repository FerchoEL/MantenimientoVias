<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->foreignId('inventory_lifting_line_id')->nullable()->after('maintenance_activity_id');
            $table->unique('inventory_lifting_line_id', 'im_lifting_line_unique');
            $table->foreign('inventory_lifting_line_id', 'im_lifting_line_fk')
                ->references('id')
                ->on('inventory_lifting_lines')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('inventory_movements', function (Blueprint $table): void {
                $table->dropForeign(['inventory_lifting_line_id']);
                $table->dropUnique('im_lifting_line_unique');
                $table->dropColumn('inventory_lifting_line_id');
            });

            return;
        }

        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->dropForeign('im_lifting_line_fk');
            $table->dropUnique('im_lifting_line_unique');
            $table->dropColumn('inventory_lifting_line_id');
        });
    }
};
