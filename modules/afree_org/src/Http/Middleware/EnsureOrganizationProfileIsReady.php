<?php

declare(strict_types=1);

namespace Afree\Organisation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

final class EnsureOrganizationProfileIsReady
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Schema::hasTable('org_profils')) {
            return $next($request);
        }

        $title = 'La fiche Organisation n’est pas encore disponible.';
        $detail = 'Une mise à jour de la base de données est nécessaire. Demandez à la personne qui administre Afree-ERP de l’appliquer, puis réessayez.';

        if ($request->expectsJson() || $request->routeIs('org.api.*')) {
            return response()->json([
                'type' => 'about:blank',
                'title' => $title,
                'status' => 503,
                'detail' => $detail,
            ], 503, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'no-store']);
        }

        return response()->view('org::profil-indisponible', compact('title', 'detail'), 503)
            ->header('Cache-Control', 'no-store');
    }
}
