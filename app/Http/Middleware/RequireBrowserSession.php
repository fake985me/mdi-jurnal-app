<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireBrowserSession
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->hasSession(), 419, 'Initialize the browser session before signing in.');
        return $next($request);
    }
}
