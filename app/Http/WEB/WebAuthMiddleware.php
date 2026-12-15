<?php

namespace App\Http\WEB;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WebAuthMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->session()->has('web_auth_user')) {
            return redirect()->route('web.login');
        }

        return $next($request);
    }
}
