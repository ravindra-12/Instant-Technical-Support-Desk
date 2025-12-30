<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_code')->unique();
            $table->foreignId('client_id')->constrained('users');
            $table->foreignId('assigned_engineer_id')->nullable()->constrained('users');
            $table->foreignId('delivery_manager_id')->nullable()->constrained('users');
            $table->string('issue_type');
            $table->string('technology_stack');
            $table->enum('urgency', ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL']);
            $table->dateTime('deadline')->nullable();
            $table->longText('description');
            $table->enum('status', [
                'PAYMENT_PENDING',
                'REVIEW_PENDING',
                'UNDER_REVIEW',
                'PROPOSAL_SENT',
                'AWAITING_FINAL_PAYMENT',
                'IN_PROGRESS',
                'QA_IN_PROGRESS',
                'RESOLVED',
                'CLOSED'
            ])->default('PAYMENT_PENDING');
            $table->boolean('review_fee_paid')->default(false);
            $table->decimal('final_amount', 10, 2)->nullable();
            $table->timestamps();

            $table->index('client_id');
            $table->index('assigned_engineer_id');
            $table->index('delivery_manager_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
