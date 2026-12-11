<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routing_rules', function (Blueprint $table) {
            $table->boolean('ask_members')->default(false)->after('picker_list_ids');
        });
    }

    public function down(): void
    {
        Schema::table('routing_rules', function (Blueprint $table) {
            $table->dropColumn('ask_members');
        });
    }
};
