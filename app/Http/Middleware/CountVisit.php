<?php

namespace App\Http\Middleware;

use App\Support\Visits;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Counts the pages people open, for the Visits widget in the control panel (App\Support\Visits). */
class CountVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            if (Visits::shouldCount($request, $response)) {
                Visits::record($request);
            }
        } catch (Throwable $e) {
            // A count that fails never stops the page.
            report($e);
        }

        return $response;
    }
}
