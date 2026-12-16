<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unique('razorpay_payment_id');
            $table->unique('proposal_booking_id');
        });

        Schema::table('payment_followups', function (Blueprint $table) {
            $table->unique('proposal_booking_id');
        });
    }

    public function down(): void
    {
        Schema::table('payment_followups', function (Blueprint $table) {
            $table->dropUnique(['proposal_booking_id']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['razorpay_payment_id']);
            $table->dropUnique(['proposal_booking_id']);
        });
    }
};
