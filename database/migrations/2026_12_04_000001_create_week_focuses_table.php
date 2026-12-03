<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The weekly talent point: which energy a week leans on, one row per person
 * per week (App\Fitness\WeekFocus). Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('week_focuses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('week_of');
            $table->string('energy', 8);
            $table->timestamps();
            $table->unique(['user_id', 'week_of']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('week_focuses');
    }
};
