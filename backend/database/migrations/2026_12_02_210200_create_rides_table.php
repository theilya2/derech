<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('passenger_id')->constrained('users');
            $table->foreignId('driver_id')->nullable()->constrained('drivers');
            $table->string('status', 20)->default('searching')->index();

            $table->decimal('pickup_lat', 10, 7);
            $table->decimal('pickup_lng', 10, 7);
            $table->string('pickup_address')->nullable();
            $table->decimal('dropoff_lat', 10, 7);
            $table->decimal('dropoff_lng', 10, 7);
            $table->string('dropoff_address')->nullable();

            // Money is stored in agorot (1 ILS = 100 agorot).
            $table->unsignedInteger('estimated_distance_m');
            $table->unsignedInteger('estimated_duration_s');
            $table->unsignedInteger('estimated_fare');
            $table->unsignedInteger('final_fare')->nullable();
            $table->string('currency', 3)->default('ILS');
            $table->string('payment_method', 10)->default('cash');
            $table->string('payment_status', 20)->default('pending');

            // Dispatch: the driver currently being offered the ride.
            $table->foreignId('offered_driver_id')->nullable()->constrained('drivers');
            $table->timestamp('offer_expires_at')->nullable();
            $table->json('declined_driver_ids')->nullable();

            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by', 20)->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('ride_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rater_id')->constrained('users');
            $table->foreignId('ratee_id')->constrained('users');
            $table->unsignedTinyInteger('stars');
            $table->string('comment', 500)->nullable();
            $table->timestamps();

            $table->unique(['ride_id', 'rater_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_ratings');
        Schema::dropIfExists('rides');
    }
};
