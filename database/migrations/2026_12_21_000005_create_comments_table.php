<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->morphs('commentable');
            $table->foreignId('author_id')->constrained('users');
            $table->text('body');
            $table->timestamps();

            $table->index('author_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
