<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The notifications under the bell in the header (App\Support\Bell): replies and comments, likes, a post or product
 * published or sent back by the team, new messages. Things that happen to the same post (or conversation) while
 * the member hasn't looked are one notice: "Mai and 2 others replied…", "3 people liked…".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            // The original entry's id, or a conversation's id for messages.
            $table->string('subject');
            // The latest one who did it (nobody for the team's reviews); their name is looked up when shown.
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('count')->default(1);
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'kind', 'subject']);
            $table->index(['user_id', 'read_at']);
            $table->index(['user_id', 'updated_at']);
            $table->index('subject');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notices');
    }
};
