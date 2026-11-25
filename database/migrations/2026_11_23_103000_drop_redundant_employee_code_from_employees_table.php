<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('employees', 'employee_code')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropUnique(['employee_code']);
            $table->dropColumn('employee_code');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'employee_code')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table): void {
            $table->string('employee_code')->nullable()->after('department_id')->comment('Kode unik pegawai');
        });

        DB::table('employees')->update([
            'employee_code' => DB::raw('namecode'),
        ]);

        Schema::table('employees', function (Blueprint $table): void {
            $table->string('employee_code')->nullable(false)->unique()->change();
        });
    }
};
