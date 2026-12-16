<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->string('customer_name')->nullable()->after('title');
            $table->string('customer_type')->nullable()->after('customer_name');
            $table->date('estimated_booking_date')->nullable()->after('customer_type');
            $table->boolean('flights_booked')->default(false)->after('estimated_booking_date');
            $table->string('markup_type')->default('percentage')->after('flights_booked');
            $table->decimal('markup_value', 10, 2)->default(0)->after('markup_type');
            $table->decimal('net_price', 12, 2)->default(0)->after('total_nights');
            $table->decimal('gross_price', 12, 2)->default(0)->after('net_price');
        });

        Schema::create('payment_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('partial_payment_enabled')->default(true);
            $table->decimal('partial_payment_percent', 5, 2)->default(30.00);
            $table->timestamps();
        });

        DB::table('payment_settings')->insert([
            'partial_payment_enabled' => true,
            'partial_payment_percent' => 30.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('proposal_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_reference')->unique();
            $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->string('payment_mode')->default('net'); // net | gross
            $table->string('payment_plan')->default('full'); // full | partial
            $table->decimal('net_amount', 12, 2)->default(0);
            $table->decimal('markup_amount', 12, 2)->default(0);
            $table->decimal('gross_amount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->decimal('remaining_amount', 12, 2)->default(0);
            $table->json('travelers');
            $table->string('special_occasion')->default('None');
            $table->json('contact_info');
            $table->string('status')->default('confirmed'); // confirmed | partially_paid
            $table->timestamps();
        });

        Schema::create('payment_followups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_booking_id')->constrained('proposal_bookings')->cascadeOnDelete();
            $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->decimal('remaining_amount', 12, 2)->default(0);
            $table->string('status')->default('pending'); // pending | paid
            $table->timestamp('paid_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_followups');
        Schema::dropIfExists('proposal_bookings');
        Schema::dropIfExists('payment_settings');

        Schema::table('proposals', function (Blueprint $table) {
            $table->dropColumn([
                'customer_name',
                'customer_type',
                'estimated_booking_date',
                'flights_booked',
                'markup_type',
                'markup_value',
                'net_price',
                'gross_price',
            ]);
        });
    }
};
