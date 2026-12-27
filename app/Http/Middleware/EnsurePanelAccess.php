<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePanelAccess
{
    /**
     * Restrict the admin panel to Admin NOC and Admin PSB.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! ($request->user()?->canAccessPanel() ?? false)) {
            abort(403, 'Akses ditolak. Halaman ini khusus untuk Administrator / NOC dan Admin PSB.');
        }

        return $next($request);
    }
}
