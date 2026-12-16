<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->decimal('on_season_rate', 10, 2)->nullable()->after('base_price');
            $table->enum('agent_discount_type', ['percentage', 'flat'])->nullable()->after('on_season_rate');
            $table->decimal('agent_discount_value', 10, 2)->nullable()->after('agent_discount_type');
        });
    }

    public function down(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->dropColumn(['on_season_rate', 'agent_discount_type', 'agent_discount_value']);
        });
    }
};
