<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each driver's account with the platform: charges (subscription,
     * commission) are positive, payments and credits negative, in agorot.
     * The sum is what the driver owes.
     */
    public function up(): void
    {
        Schema::create('driver_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->index(); // subscription, commission, payment, adjustment
            $table->integer('amount');
            $table->foreignId('ride_id')->nullable()->constrained()->nullOnDelete();
            $table->string('period', 7)->nullable(); // "2026-12" for a monthly subscription
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['driver_id', 'type', 'period']);
            $table->unique(['ride_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_charges');
    }
};
