<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rest of a log message, typed by the reader (App\Interpretation\Aside):
 * history, a reason, an intention with its day, a feeling, a question.
 * Null when the message was sets only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->jsonb('aside')->nullable()->after('questions');
        });
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->dropColumn('aside');
        });
    }
};
