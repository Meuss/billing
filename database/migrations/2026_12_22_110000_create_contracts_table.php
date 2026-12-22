<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            // One Contract per Estimate.
            $table->foreignId('estimate_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('number', 16)->nullable()->unique();
            $table->string('status')->default('draft');
            $table->string('title');
            $table->string('language', 2);
            $table->text('summary')->nullable();
            // Copied from the Estimate when created.
            $table->json('sections');
            $table->json('costs');
            $table->json('checklist');
            $table->boolean('show_hours')->default(true);
            $table->json('clauses');
            $table->date('starts_on')->nullable();
            $table->date('delivers_on')->nullable();
            $table->date('sent_on')->nullable()->index();
            $table->date('signed_on')->nullable();
            $table->date('cancelled_on')->nullable();
            $table->string('pdf_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts');
    }
};
