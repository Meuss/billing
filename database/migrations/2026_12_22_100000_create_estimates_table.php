<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('number', 16)->nullable()->unique();
            $table->string('status')->default('draft');
            $table->string('title');
            $table->string('language', 2);
            $table->text('summary')->nullable();
            // Only ever read with their document, so kept as JSON. Amounts are centimes.
            $table->json('sections');
            $table->json('costs');
            $table->json('checklist');
            $table->boolean('show_hours')->default(true);
            $table->date('valid_until')->nullable();
            $table->date('sent_on')->nullable()->index();
            $table->date('decided_on')->nullable();
            $table->string('pdf_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estimates');
    }
};
