<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePsbFormAccess
{
    /**
     * Block roles that do not use the PSB form, including its submit and scan endpoints.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! ($request->user()?->canOpenPsbForm() ?? false)) {
            abort(403, 'Akses ditolak. Role Anda tidak menggunakan Form PSB.');
        }

        return $next($request);
    }
}
