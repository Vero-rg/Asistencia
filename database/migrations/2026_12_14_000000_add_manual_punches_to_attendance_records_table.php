<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `manual_punches` marca las marcas del día que se capturaron a mano desde
     * incidencias (no por el reloj del panel ni el kiosco), con la forma:
     * { "check_in": true, "meal_out": true }
     */
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->json('manual_punches')->nullable()->after('locations');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropColumn('manual_punches');
        });
    }
};
