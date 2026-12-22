<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('running_clocks', function (Blueprint $table) {
            $table->id();
            // Always 1: the unique index allows a single running clock.
            $table->unsignedTinyInteger('slot')->default(1)->unique();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->dateTime('started_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('running_clocks');
    }
};
