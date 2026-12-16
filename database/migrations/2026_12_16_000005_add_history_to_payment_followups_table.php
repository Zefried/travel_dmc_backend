<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_followups', function (Blueprint $table) {
            $table->json('history')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('payment_followups', function (Blueprint $table) {
            $table->dropColumn('history');
        });
    }
};
