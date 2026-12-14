<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->string('type', 30)->change();
        });

        DB::table('incidents')->where('type', 'permiso')->update(['type' => 'permiso_con_goce']);
        DB::table('incidents')->where('type', 'incapacidad')->update(['type' => 'incapacidad_general']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('incidents')->where('type', 'permiso_con_goce')->update(['type' => 'permiso']);
        DB::table('incidents')->where('type', 'permiso_sin_goce')->update(['type' => 'permiso']);
        DB::table('incidents')->where('type', 'incapacidad_laboral')->update(['type' => 'incapacidad']);
        DB::table('incidents')->where('type', 'incapacidad_general')->update(['type' => 'incapacidad']);

        Schema::table('incidents', function (Blueprint $table) {
            $table->string('type', 20)->change();
        });
    }
};
