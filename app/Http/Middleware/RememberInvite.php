<?php

namespace App\Http\Middleware;

use App\Support\Invites;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A visitor who opens a member's invite link (?ref=CODE, on any page) is remembered for 30 days (App\Support\Invites). */
class RememberInvite
{
    public function handle(Request $request, Closure $next): Response
    {
        Invites::remember($request);

        return $next($request);
    }
}
