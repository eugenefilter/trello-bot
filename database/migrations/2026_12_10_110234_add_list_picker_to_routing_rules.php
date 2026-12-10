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
        Schema::table('routing_rules', function (Blueprint $table) {
            $table->boolean('ask_list')->default(false)->after('target_list_id');
            $table->json('picker_list_ids')->nullable()->after('ask_list');
        });
    }

    public function down(): void
    {
        Schema::table('routing_rules', function (Blueprint $table) {
            $table->dropColumn(['ask_list', 'picker_list_ids']);
        });
    }
};
