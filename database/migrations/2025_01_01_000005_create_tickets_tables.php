<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('title');
            $table->longText('description');
            $table->json('context')->nullable();
            $table->foreignId('team_id')->constrained('teams')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->string('priority', 20)->index();
            $table->string('status', 40)->default('open')->index();
            $table->boolean('needs_tech')->default(false);
            $table->dateTime('due_date')->nullable()->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('customer', 150)->nullable()->index();
            $table->string('share_token', 64)->nullable()->unique();
            $table->char('share_token_hash', 64)->nullable()->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('share_token_hint', 6)->nullable();
            $table->timestamp('share_expires_at')->nullable();
            $table->string('share_locale', 5)->nullable();
            $table->string('resolution_result', 20)->nullable();
            $table->text('resolution_summary')->nullable();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['team_id', 'status']);
            $table->index('created_at');
        });

        Schema::create('ticket_assignee', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['ticket_id', 'user_id']);
        });

        Schema::create('ticket_follower', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['ticket_id', 'user_id']);
        });

        Schema::create('ticket_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->string('owner', 20)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['ticket_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_status_histories');
        Schema::dropIfExists('ticket_follower');
        Schema::dropIfExists('ticket_assignee');
        Schema::dropIfExists('tickets');
    }
};
