<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('type', 20)->default('taxi')->index();
            $table->string('status', 20)->default('pending')->index();
            $table->string('id_number', 20)->nullable();
            $table->string('license_number', 30)->nullable();
            $table->date('license_issued_at')->nullable();
            $table->string('taxi_license_number', 30)->nullable();
            $table->string('vehicle_make', 50)->nullable();
            $table->string('vehicle_model', 50)->nullable();
            $table->string('vehicle_color', 30)->nullable();
            $table->unsignedSmallInteger('vehicle_year')->nullable();
            $table->string('plate_number', 15)->nullable();
            $table->date('insurance_expires_at')->nullable();
            $table->boolean('is_online')->default(false)->index();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->unsignedSmallInteger('heading')->nullable();
            $table->timestamp('location_updated_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamps();

            $table->index(['is_online', 'status', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drivers');
    }
};
