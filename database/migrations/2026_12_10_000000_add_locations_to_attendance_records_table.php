<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `locations` guarda la ubicación GPS capturada en el kiosco por cada
     * registro del día, con la forma:
     * { "check_in": { "lat": 19.4, "lng": -103.3, "accuracy": 12, "at": "08:01:33" }, ... }
     */
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->json('locations')->nullable()->after('check_out');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropColumn('locations');
        });
    }
};
