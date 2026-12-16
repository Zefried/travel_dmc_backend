<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reference_code')->unique();
            $table->string('title');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('adults')->default(2);
            $table->unsignedInteger('children')->default(0);
            $table->unsignedInteger('total_nights')->default(1);
            $table->decimal('total_price', 12, 2)->default(0);
            $table->decimal('per_adult_price', 12, 2)->default(0);
            $table->json('payload');
            $table->string('status')->default('draft');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposals');
    }
};
