<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_configurations', function (Blueprint $table) {
            $table->decimal('on_season_price', 10, 2)->nullable()->after('extra_price');
        });
    }

    public function down(): void
    {
        Schema::table('room_configurations', function (Blueprint $table) {
            $table->dropColumn('on_season_price');
        });
    }
};
