<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Drivers' price offers for a ride; the passenger picks one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ride_bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount'); // agorot
            $table->string('status', 16)->default('pending'); // pending, accepted, rejected
            $table->timestamps();
            $table->unique(['ride_id', 'driver_id']);
        });

        Schema::table('rides', function (Blueprint $table) {
            $table->timestamp('bidding_ends_at')->nullable();
            $table->unsignedInteger('agreed_fare')->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
            // When the chosen driver promised to be at the pickup.
            $table->timestamp('arrive_by')->nullable();
        });

        Schema::table('drivers', function (Blueprint $table) {
            $table->unsignedSmallInteger('warnings_count')->default(0);
            // The driver's own choice: null = platform default, 0 = all rides, else km.
            $table->decimal('ride_radius_km', 6, 1)->nullable();
        });

        Schema::create('admin_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('title');
            $table->text('body')->nullable();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ride_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dropColumn(['bidding_ends_at', 'agreed_fare', 'scheduled_at', 'arrive_by']);
        });
        Schema::dropIfExists('admin_alerts');
        Schema::table('drivers', function (Blueprint $table) {
            $table->dropColumn(['warnings_count', 'ride_radius_km']);
        });
        Schema::dropIfExists('ride_bids');
    }
};
