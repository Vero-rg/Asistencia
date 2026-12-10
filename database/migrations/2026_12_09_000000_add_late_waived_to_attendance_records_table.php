<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            // Retardo quitado a mano: el registro conserva su entrada, pero el día ya no
            // cuenta como retardo (ni en ámbar). Se puede volver a marcar cuando se quiera.
            $table->boolean('late_waived')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropColumn('late_waived');
        });
    }
};
