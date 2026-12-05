<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A post, event, story or product a member saved for later (App\Support\Saved), by its original entry's id. */
class SavedEntry extends Model
{
    protected $fillable = ['user_id', 'entry_id'];
}
