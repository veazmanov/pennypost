<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('circulars', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::create('circular_user', function (Blueprint $table) {
            $table->foreignId('circular_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Letters delivered after this are unread. Set on joining, so a
            // new member can read the older letters without them all being "new".
            $table->timestamp('last_read_at');
            $table->timestamps();

            $table->primary(['circular_id', 'user_id']);
            $table->index('user_id');
        });

        // A letter goes to one person (recipient_id) or one circular, never both.
        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('circular_id')->nullable()->constrained();
            $table->index(['circular_id', 'delivered_at']);
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['circular_id', 'delivered_at']);
            $table->dropConstrainedForeignId('circular_id');
        });
        Schema::dropIfExists('circular_user');
        Schema::dropIfExists('circulars');
    }
};
