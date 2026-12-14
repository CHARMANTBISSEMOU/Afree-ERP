<?php

declare(strict_types=1);

namespace Afree\Organisation\Infrastructure;

use Afree\Organisation\Contracts\Dto\OrganizationLogo;
use Afree\Organisation\Contracts\Dto\OrganizationProfile;
use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class DatabaseOrganizationProfileQuery implements OrganizationProfileQuery
{
    public function findByOrganization(string $organizationId): ?OrganizationProfile
    {
        $row = DB::table('org_profils')
            ->where('organization_id', $organizationId)
            ->first([
                'id',
                'organization_id',
                'raison_sociale',
                'numero_identification',
                'adresse',
                'pays',
                'ville',
                'courriel',
                'telephone',
                'devise',
                'latitude',
                'longitude',
                'fichier_logo_id',
                'modifie_le',
            ]);

        if ($row === null) {
            return null;
        }

        return new OrganizationProfile(
            id: (string) $row->id,
            organizationId: (string) $row->organization_id,
            legalName: (string) $row->raison_sociale,
            taxId: $row->numero_identification !== null ? (string) $row->numero_identification : null,
            address: $row->adresse !== null ? (string) $row->adresse : null,
            country: $row->pays !== null ? (string) $row->pays : null,
            city: $row->ville !== null ? (string) $row->ville : null,
            email: $row->courriel !== null ? (string) $row->courriel : null,
            phone: $row->telephone !== null ? (string) $row->telephone : null,
            currency: (string) $row->devise,
            latitude: $row->latitude !== null ? (float) $row->latitude : null,
            longitude: $row->longitude !== null ? (float) $row->longitude : null,
            logoFileId: $row->fichier_logo_id !== null ? (string) $row->fichier_logo_id : null,
            hasLogo: $row->fichier_logo_id !== null,
            updatedAt: $row->modifie_le !== null ? Carbon::parse((string) $row->modifie_le)->toIso8601String() : null,
        );
    }

    public function currencyFor(string $organizationId, string $default = 'XAF'): string
    {
        $currency = DB::table('org_profils')
            ->where('organization_id', $organizationId)
            ->value('devise');

        return is_string($currency) && $currency !== '' ? $currency : $default;
    }

    public function logoFor(string $organizationId): ?OrganizationLogo
    {
        $row = DB::table('org_profils')
            ->where('organization_id', $organizationId)
            ->first(['fichier_logo_id', 'logo_mime', 'logo_encode']);

        if (
            $row === null
            || ! is_string($row->fichier_logo_id)
            || ! is_string($row->logo_mime)
            || ! is_string($row->logo_encode)
            || ! in_array($row->logo_mime, ['image/jpeg', 'image/png'], true)
        ) {
            return null;
        }

        $bytes = base64_decode($row->logo_encode, true);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        return new OrganizationLogo(
            fileId: $row->fichier_logo_id,
            mimeType: $row->logo_mime,
            bytes: $bytes,
        );
    }
}
