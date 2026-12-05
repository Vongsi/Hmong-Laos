<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Polls on news posts (App\Livewire\Poll): one vote per member, kept for the original post (the same poll on each of
 * its language pages). choice is the answer's place in the list (0 for the first), the same in every language.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('poll_votes', function (Blueprint $table) {
            $table->id();
            $table->string('entry_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('choice');
            $table->timestamps();
            $table->unique(['entry_id', 'user_id']);
            $table->index(['entry_id', 'choice']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poll_votes');
    }
};
