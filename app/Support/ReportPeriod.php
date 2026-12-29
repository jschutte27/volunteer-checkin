<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * A date range picked on the Reports page (preset or custom), plus optional ministries.
 */
final readonly class ReportPeriod
{
    public const PRESETS = [
        'last_7' => 'Last 7 days',
        'last_30' => 'Last 30 days',
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'last_90' => 'Last 90 days',
        'this_year' => 'This year',
        'last_year' => 'Last year',
        'custom' => 'Custom range',
    ];

    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        /** @var list<int> Empty means all ministries. */
        public array $ministryIds = [],
        /** Volunteer reports list only people with hours in the period; off lists every active volunteer. */
        public bool $withHoursOnly = true,
    ) {}

    /** @param  array<string, mixed>|null  $filters  Reports page filter state */
    public static function fromFilters(?array $filters, string $defaultPreset = 'last_30'): self
    {
        $preset = $filters['preset'] ?? $defaultPreset;
        $today = CarbonImmutable::today();

        [$start, $end] = match ($preset) {
            'last_7' => [$today->subDays(6), $today],
            'this_month' => [$today->startOfMonth(), $today],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            'last_90' => [$today->subDays(89), $today],
            'this_year' => [$today->startOfYear(), $today],
            'last_year' => [$today->subYear()->startOfYear(), $today->subYear()->endOfYear()],
            'custom' => [
                self::date($filters['from'] ?? null) ?? $today->subDays(29),
                self::date($filters['until'] ?? null) ?? $today,
            ],
            default => [$today->subDays(29), $today],
        };

        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }

        $ministryIds = array_values(array_unique(array_map('intval', array_filter(
            (array) ($filters['ministry_ids'] ?? []),
            fn ($id) => is_numeric($id),
        ))));

        return new self($start->startOfDay(), $end->endOfDay(), $ministryIds, (bool) ($filters['with_hours_only'] ?? true));
    }

    public function label(): string
    {
        return $this->start->isSameDay($this->end)
            ? $this->start->format('M j, Y')
            : $this->start->format('M j, Y').' – '.$this->end->format('M j, Y');
    }

    public function fileSuffix(): string
    {
        return $this->start->format('Ymd').'-'.$this->end->format('Ymd');
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        try {
            return filled($value) ? CarbonImmutable::parse($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
