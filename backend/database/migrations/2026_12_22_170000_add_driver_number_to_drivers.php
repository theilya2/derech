<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            // Permanent number a private driver identifies with when contacting us.
            $table->string('driver_number', 6)->nullable()->unique();
        });

        // Private drivers who signed up before this feature get one too.
        foreach (DB::table('drivers')->where('type', 'private')->orderBy('id')->pluck('id') as $id) {
            do {
                $number = (string) random_int(100000, 999999);
            } while (DB::table('drivers')->where('driver_number', $number)->exists());
            DB::table('drivers')->where('id', $id)->update(['driver_number' => $number]);
        }
    }

    public function down(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->dropUnique(['driver_number']);
            $table->dropColumn('driver_number');
        });
    }
};
