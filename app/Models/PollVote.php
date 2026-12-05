<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A member's answer to the poll on a news post (App\Support\Polls), by the original post's id. */
class PollVote extends Model
{
    protected $fillable = ['entry_id', 'user_id', 'choice'];

    protected $casts = ['choice' => 'integer'];
}
