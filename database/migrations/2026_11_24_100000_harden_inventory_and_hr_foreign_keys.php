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
        Schema::table('employees', function (Blueprint $table): void {
            $table->unique('user_id', 'employees_user_id_unique');
        });

        $driver = DB::getDriverName();

        if ($driver !== 'sqlite') {
            Schema::table('employees', function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
                $table->foreign('user_id')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            });

            Schema::table('items', function (Blueprint $table): void {
                $table->dropForeign(['location_id']);
                $table->foreign('location_id')
                    ->references('id')
                    ->on('locations')
                    ->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver !== 'sqlite') {
            Schema::table('items', function (Blueprint $table): void {
                $table->dropForeign(['location_id']);
                $table->foreign('location_id')
                    ->references('id')
                    ->on('locations')
                    ->cascadeOnDelete();
            });

            Schema::table('employees', function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
                $table->foreign('user_id')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();
            });
        }

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropUnique('employees_user_id_unique');
        });
    }
};
