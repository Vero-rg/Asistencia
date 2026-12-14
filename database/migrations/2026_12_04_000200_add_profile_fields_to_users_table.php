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
        Schema::table('users', function (Blueprint $table) {
            $table->string('employee_number', 30)->nullable()->unique()->after('name');
            $table->string('photo_path')->nullable()->after('employee_number');
            $table->date('hire_date')->nullable()->after('photo_path');
            $table->string('position')->nullable()->after('hire_date');
            $table->foreignId('schedule_id')->nullable()->after('position')->constrained('schedules')->nullOnDelete();
            $table->string('status', 20)->default('active')->after('schedule_id');
            $table->boolean('has_system_access')->default(true)->after('status');
            $table->foreignId('role_id')->nullable()->after('has_system_access')->constrained('roles')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['schedule_id']);
            $table->dropForeign(['role_id']);
            $table->dropUnique(['employee_number']);
            $table->dropColumn([
                'employee_number',
                'photo_path',
                'hire_date',
                'position',
                'schedule_id',
                'status',
                'has_system_access',
                'role_id',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
            $table->string('password')->nullable(false)->change();
        });
    }
};
