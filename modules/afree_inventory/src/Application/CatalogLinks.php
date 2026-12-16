<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Inventory\Security\InventoryGate;
use Illuminate\Support\Facades\Route;

/**
 * Liens vers les écrans du module Catalogue (groupe Catalogue).
 *
 * Stocks ne lit jamais les tables du Catalogue : il réutilise seulement ses
 * routes publiques (image, fiche, création) et sa permission catalog.product.create.
 * Si le Catalogue n'expose pas une route, le lien est simplement masqué.
 */
final class CatalogLinks
{
    public function __construct(private readonly InventoryGate $gate) {}

    public function imageUrl(string $productId): ?string
    {
        return Route::has('catalog.products.image') ? route('catalog.products.image', $productId) : null;
    }

    public function productUrl(string $productId): ?string
    {
        return Route::has('catalog.products.show') ? route('catalog.products.show', $productId) : null;
    }

    /** Lien « Créer l'article dans le Catalogue », seulement si l'utilisateur en a le droit. */
    public function createUrl(?int $userId, ?string $organizationId): ?string
    {
        if ($userId === null || !is_string($organizationId) || !Route::has('catalog.products.create')) {
            return null;
        }

        return $this->canCreateProducts($userId, $organizationId) ? route('catalog.products.create') : null;
    }

    public function canCreateProducts(int $userId, string $organizationId): bool
    {
        return $this->gate->allows($userId, $organizationId, 'catalog.product.create');
    }
}
