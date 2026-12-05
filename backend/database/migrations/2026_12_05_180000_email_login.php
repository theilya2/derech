<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Login codes can go to an email address as well as a phone. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_codes', function (Blueprint $table) {
            $table->renameColumn('phone', 'destination');
        });
        Schema::table('otp_codes', function (Blueprint $table) {
            $table->string('destination', 150)->change();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('otp_codes', function (Blueprint $table) {
            $table->string('destination', 20)->change();
        });
        Schema::table('otp_codes', function (Blueprint $table) {
            $table->renameColumn('destination', 'phone');
        });
    }
};
