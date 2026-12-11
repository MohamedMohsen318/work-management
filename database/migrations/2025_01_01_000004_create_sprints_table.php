<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sprints', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('team_id')->constrained('teams')->restrictOnDelete();
            $table->text('goal');
            $table->string('status', 20)->default('planned');
            $table->date('start_date');
            $table->date('end_date');
            // Equals team_id while the sprint is active, NULL otherwise. The unique index
            // guarantees "only one active sprint per team" at the database level.
            $table->unsignedBigInteger('active_team_id')->nullable()->unique();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['team_id', 'name']);
            $table->index(['status', 'team_id']);
            $table->index(['start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sprints');
    }
};
