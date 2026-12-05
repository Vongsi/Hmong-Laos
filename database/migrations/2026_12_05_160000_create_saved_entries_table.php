<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Save for later (App\Support\Saved): the posts, events, stories and products each member saved, kept for the
 * original entry (one save for all of its language pages), newest first on My account → Saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('entry_id')->index();
            $table->timestamps();
            $table->unique(['user_id', 'entry_id']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_entries');
    }
};
