<?php

declare(strict_types=1);

namespace Afree\Partners\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

final class PartnersSchema
{
    public static function canSaveContacts(): bool
    {
        return Schema::hasColumns('partners_partners', ['customer_billing_email', 'supplier_order_email']);
    }

    public static function unavailable(Request $request): Response
    {
        $title = 'Cette action Partenaires n’est pas encore disponible.';
        $detail = 'Une mise à jour de la base de données est nécessaire. Demandez à la personne qui administre Afree-ERP de l’appliquer, puis réessayez.';

        if ($request->expectsJson() || $request->is('api/v1/partners/*')) {
            return response()->json([
                'type' => 'about:blank',
                'title' => $title,
                'status' => 503,
                'detail' => $detail,
            ], 503, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'no-store']);
        }

        return response()->view('partners::indisponible', compact('title', 'detail'), 503)
            ->header('Cache-Control', 'no-store');
    }
}
