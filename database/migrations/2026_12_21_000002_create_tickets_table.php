<?php

use App\Enums\Priority;
use App\Enums\TicketStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('status', array_column(TicketStatus::cases(), 'value'))->default(TicketStatus::Draft->value);
            $table->enum('priority', array_column(Priority::cases(), 'value'))->default(Priority::Normal->value);
            $table->foreignId('sprint_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('due_at')->nullable();
            $table->string('status_page_token_hash', 64)->nullable()->unique();
            $table->timestamps();

            $table->index('status');
            $table->index('priority');
            $table->index('due_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
