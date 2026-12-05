<?php

namespace App\Tags;

use App\Support\Invites;
use Illuminate\Support\Facades\Auth;
use Statamic\Tags\Tags;

/**
 * {{ invited_by }}…{{ /invited_by }} on the Join page: shown to a visitor who came with a member's invite link
 * (App\Support\Invites), with inviter_name; nothing for anyone else or once signed in.
 */
class InvitedBy extends Tags
{
    public function index()
    {
        $inviter = Auth::check() ? null : Invites::inviter();

        return $inviter ? $this->parse(['inviter_name' => e($inviter->name ?: __('site.comments.member'))]) : '';
    }
}
