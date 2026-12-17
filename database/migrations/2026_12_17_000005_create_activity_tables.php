<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M-5 (architecture paper 2.6.1, 2.6.4): the four activity tables that replace activity_logs and
 * ticket_status_histories. Create only: nothing is filled here (M-6) and nothing is dropped here (M-7).
 *
 * A row is never edited, so none of the four tables carries updated_at. The status pair and the workflow owners of a
 * ticket move are columns, not payload, because the handoff report and the waiting counters read them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 48);
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            $table->string('from_workflow_owner', 20)->nullable();
            $table->string('to_workflow_owner', 20)->nullable();
            $table->foreignId('from_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('to_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            // The cursor-paginated timeline, the per-ticket action filter, the global action feed and the handoff report.
            $table->index(['ticket_id', 'created_at', 'id']);
            $table->index(['ticket_id', 'action']);
            $table->index(['action', 'created_at']);
            $table->index(['to_workflow_owner', 'created_at']);
        });

        Schema::create('task_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 48);
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            // The sprint a move or a carry-over points at, so the sprint feed needs no payload read.
            $table->foreignId('sprint_id')->nullable()->constrained('sprints')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['task_id', 'created_at', 'id']);
            $table->index(['task_id', 'action']);
            $table->index(['action', 'created_at']);
            $table->index(['sprint_id', 'created_at']);
        });

        Schema::create('sprint_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sprint_id')->constrained('sprints')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 48);
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['sprint_id', 'created_at', 'id']);
            $table->index(['action', 'created_at']);
        });

        Schema::create('user_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 48);
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at', 'id']);
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_events');
        Schema::dropIfExists('sprint_activities');
        Schema::dropIfExists('task_activities');
        Schema::dropIfExists('ticket_activities');
    }
};
