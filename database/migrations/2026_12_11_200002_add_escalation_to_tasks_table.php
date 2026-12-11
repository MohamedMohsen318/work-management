<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // 0 = not escalated, 1 = overdue warning sent, 2 = overdue for long: priority raised + managers told.
            $table->unsignedTinyInteger('escalation_level')->default(0)->after('due_date');
            $table->timestamp('escalated_at')->nullable()->after('escalation_level');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn(['escalation_level', 'escalated_at']);
        });
    }
};
