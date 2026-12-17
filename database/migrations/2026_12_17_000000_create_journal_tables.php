<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->date('journal_date')->nullable();
            $table->index(['sender_id', 'journal_date']);
        });

        Schema::create('journal_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('friend_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['friend_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_marks');
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['sender_id', 'journal_date']);
            $table->dropColumn('journal_date');
        });
    }
};
