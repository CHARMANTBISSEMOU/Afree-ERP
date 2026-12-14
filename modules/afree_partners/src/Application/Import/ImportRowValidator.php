<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

use Afree\Partners\Application\Partner\PartnerInput;
use Afree\Partners\Domain\Partner\PartnerKind;

/**
 * Tâche D3 : contrôle d'une ligne du fichier avec les mêmes règles que le formulaire de fiche (PartnerRequest).
 * PHP pur, sans base de données : toutes les erreurs de la ligne sont rassemblées d'un coup.
 *
 * Concepts POO / PHP utilisés :
 * - Constantes de classe : valeurs acceptées pour « oui » et « non », écrites une fois.
 * - Types de retour nullables (?bool) : null signifie « valeur incompréhensible », distinct de false.
 * - filter_var : fonction standard de PHP qui valide une adresse e-mail ou une URL.
 * - Tableau d'erreurs accumulées : on ne s'arrête pas à la première erreur, pour que l'utilisateur corrige sa ligne en une seule fois.
 */
final class ImportRowValidator
{
    private const YES = ['oui', 'o', 'yes', 'y', 'true', 'vrai', '1', 'x'];

    private const NO = ['non', 'n', 'no', 'false', 'faux', '0', ''];

    public function validate(CsvRow $row): RowValidation
    {
        if ($row->problem !== null) {
            return RowValidation::invalid([new RowError('row', 'column_count')]);
        }

        $errors = [];
        $name = trim($row->get('name'));
        if ($name === '') {
            $errors[] = new RowError('name', 'required');
        } elseif (mb_strlen($name) > 190) {
            $errors[] = new RowError('name', 'too_long');
        }

        $kind = mb_strtolower($row->get('kind'));
        $kind = $kind === '' ? PartnerKind::Company->value : $kind;
        if (PartnerKind::tryFrom($kind) === null) {
            $errors[] = new RowError('kind', 'invalid');
        }

        $isCustomer = self::toBool($row->get('is_customer'));
        $isSupplier = self::toBool($row->get('is_supplier'));
        if ($isCustomer === null) {
            $errors[] = new RowError('is_customer', 'invalid_boolean');
        }
        if ($isSupplier === null) {
            $errors[] = new RowError('is_supplier', 'invalid_boolean');
        }
        if ($isCustomer === false && $isSupplier === false) {
            $errors[] = new RowError('roles', 'required');
        }

        $this->maxLength($errors, 'trade_name', $row->get('trade_name'), 190);
        $this->maxLength($errors, 'tax_id', $row->get('tax_id'), 50);
        $this->maxLength($errors, 'notes', $row->get('notes'), 5000);

        $email = $row->get('email');
        if ($email !== '' && (mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            $errors[] = new RowError('email', 'invalid');
        }
        $phone = $row->get('phone');
        if ($phone !== '' && preg_match('/^[0-9+().\s-]{6,40}$/', $phone) !== 1) {
            $errors[] = new RowError('phone', 'invalid');
        }
        $website = $row->get('website');
        if ($website !== '' && ! self::isHttpUrl($website)) {
            $errors[] = new RowError('website', 'invalid');
        }

        if ($errors !== []) {
            return RowValidation::invalid($errors);
        }

        return RowValidation::valid(PartnerInput::fromArray([
            'kind' => $kind,
            'name' => $name,
            'is_customer' => $isCustomer,
            'is_supplier' => $isSupplier,
            'trade_name' => $row->get('trade_name'),
            'tax_id' => $row->get('tax_id'),
            'email' => $email,
            'phone' => $phone,
            'website' => $website,
            'notes' => $row->get('notes'),
        ]));
    }

    /** @param list<RowError> $errors */
    private function maxLength(array &$errors, string $field, string $value, int $max): void
    {
        if (mb_strlen($value) > $max) {
            $errors[] = new RowError($field, 'too_long');
        }
    }

    private static function toBool(string $value): ?bool
    {
        $value = mb_strtolower(trim($value));
        if (in_array($value, self::YES, true)) {
            return true;
        }

        return in_array($value, self::NO, true) ? false : null;
    }

    private static function isHttpUrl(string $value): bool
    {
        if (mb_strlen($value) > 190 || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        return in_array(parse_url($value, PHP_URL_SCHEME), ['http', 'https'], true);
    }
}
