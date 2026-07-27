<?php

declare(strict_types=1);

/**
 * Purpose: Applies the versioned inclusive calendar-day convention for Quadro RW.
 * Boundaries:
 * - Performs calendar arithmetic only and contains no valuation or tax decisions.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DateTimeImmutable;
use DichiaroDaMe\Domain\Error\InvalidDomainValue;

final class RwDayCountConvention
{
    public const ID = 'inclusive_calendar_days_v1';

    public function days(string $start, string $end, string $taxYear): int
    {
        $first = $this->date($start, 'periodStart');
        $last = $this->date($end, 'periodEnd');
        if (
            $first > $last
            || $first->format('Y') !== $taxYear
            || $last->format('Y') !== $taxYear
        ) {
            throw new InvalidDomainValue('holdingPeriod', 'ordered dates inside tax year');
        }
        return (int) $first->diff($last)->format('%a') + 1;
    }

    public function yearDays(string $taxYear): int
    {
        $first = $this->date($taxYear . '-01-01', 'taxYear');
        $last = $this->date($taxYear . '-12-31', 'taxYear');
        return (int) $first->diff($last)->format('%a') + 1;
    }

    private function date(string $value, string $field): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            throw new InvalidDomainValue($field, 'valid ISO calendar date');
        }
        return $date;
    }
}
