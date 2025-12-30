<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('engineer_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->onDelete('cascade');
            $table->foreignId('engineer_id')->constrained('users');
            $table->longText('root_cause');
            $table->longText('fix_plan');
            $table->integer('estimated_hours');
            $table->timestamps();

            $table->index('ticket_id');
            $table->index('engineer_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('engineer_reviews');
    }
};
