<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Report;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Filtre de période normalisé partagé entre l'écran, l'API et les exports CSV/PDF.
 * Garantit que l'export applique exactement les mêmes bornes et le même fuseau que l'écran.
 */
final readonly class ReportFilter
{
    public function __construct(
        public string $dateFrom,
        public string $dateTo,
        public string $timezone,
        public string $currency = 'XAF',
    ) {}

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input, ?string $defaultTimezone = null): self
    {
        foreach (['timezone' => 'invalid_timezone', 'currency' => 'invalid_currency', 'date_from' => 'invalid_date', 'date_to' => 'invalid_date'] as $field => $error) {
            if (isset($input[$field]) && ! is_string($input[$field])) {
                throw new ReportRuleViolation('reporting.'.$error, $field, 422);
            }
        }

        $tzName = trim((string) ($input['timezone'] ?? ($defaultTimezone ?? config('reporting.default_timezone', 'Africa/Douala'))));
        if ($tzName === '' || ! in_array($tzName, DateTimeZone::listIdentifiers(), true)) {
            throw new ReportRuleViolation('reporting.invalid_timezone', 'timezone', 422);
        }

        $currency = ReportCurrency::normalize((string) ($input['currency'] ?? config('reporting.default_currency', 'XAF')));
        if (! in_array($currency, ['XAF', 'XOF', 'EUR', 'USD'], true)) {
            throw new ReportRuleViolation('reporting.invalid_currency', 'currency', 422);
        }

        $tz = new DateTimeZone($tzName);
        $now = new DateTimeImmutable('now', $tz);

        $rawFrom = trim((string) ($input['date_from'] ?? ''));
        $rawTo = trim((string) ($input['date_to'] ?? ''));

        $from = $rawFrom !== '' ? self::parseDate($rawFrom, 'date_from', $tz) : $now->modify('first day of this month');
        $to = $rawTo !== '' ? self::parseDate($rawTo, 'date_to', $tz) : $now;

        if ($from->format('Y-m-d') > $to->format('Y-m-d')) {
            throw new ReportRuleViolation('reporting.invalid_period', 'date_to', 422);
        }

        return new self(
            dateFrom: $from->format('Y-m-d'),
            dateTo: $to->format('Y-m-d'),
            timezone: $tzName,
            currency: $currency,
        );
    }

    public function startUtc(): DateTimeImmutable
    {
        $tz = new DateTimeZone($this->timezone);

        return (new DateTimeImmutable($this->dateFrom.' 00:00:00', $tz))->setTimezone(new DateTimeZone('UTC'));
    }

    public function endUtc(): DateTimeImmutable
    {
        $tz = new DateTimeZone($this->timezone);

        return (new DateTimeImmutable($this->dateTo.' 23:59:59', $tz))->setTimezone(new DateTimeZone('UTC'));
    }

    /** @return array{date_from: string, date_to: string, timezone: string, currency: string} */
    public function toArray(): array
    {
        return [
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'timezone' => $this->timezone,
            'currency' => $this->currency,
        ];
    }

    public function periodLabel(): string
    {
        return sprintf('%s → %s (%s)', $this->dateFrom, $this->dateTo, $this->timezone);
    }

    private static function parseDate(string $value, string $field, DateTimeZone $tz): DateTimeImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new ReportRuleViolation('reporting.invalid_date', $field, 422);
        }

        try {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $tz);
        } catch (Exception) {
            $parsed = false;
        }

        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            throw new ReportRuleViolation('reporting.invalid_date', $field, 422);
        }

        return $parsed;
    }
}
