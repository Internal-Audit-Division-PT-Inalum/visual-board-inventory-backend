<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            // Widen polymorphic ID columns from char(26) (ULID-only) to varchar(36)
            // so 26-char ULID models, 36-char UUID models (FiveREvaluation, QuickLink),
            // and integer-keyed models (Spatie Role) all log cleanly without truncation.
            $table->string('subject_id', 36)->nullable()->change();
            $table->string('causer_id', 36)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->char('subject_id', 26)->nullable()->change();
            $table->char('causer_id', 26)->nullable()->change();
        });
    }
};
