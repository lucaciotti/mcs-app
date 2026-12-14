<?php

namespace App\Http\Middleware;

use App\Support\ExportLicense;
use Closure;
use Illuminate\Http\Request;

/**
 * Blocca le route di esportazione quando la licenza non e' attiva per
 * l'anno in corso.
 */
class EnsureExportLicense
{
    public function handle(Request $request, Closure $next)
    {
        if (!ExportLicense::isEnabled()) {
            return redirect()
                ->back(fallback: route('home'))
                ->with('error', ExportLicense::denialMessage());
        }

        return $next($request);
    }
}
