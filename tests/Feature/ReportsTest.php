<?php

namespace Tests\Feature;

use App\Models\Ministry;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Services\ReportService;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private ReportService $reports;

    private Ministry $pantry;

    private Ministry $office;

    private Volunteer $jane;

    private Volunteer $john;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00'));
        $this->reports = app(ReportService::class);

        $this->pantry = Ministry::factory()->create(['name' => 'Pantry']);
        $this->office = Ministry::factory()->create(['name' => 'Office']);
        $this->jane = Volunteer::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe']);
        $this->john = Volunteer::factory()->create(['first_name' => 'John', 'last_name' => 'Smith']);

        $this->visit($this->jane, $this->pantry, '2026-12-10 09:00', 120);
        $this->visit($this->jane, $this->pantry, '2026-12-11 09:00', 60);
        $this->visit($this->jane, $this->office, '2026-12-11 13:00', 30);
        $this->visit($this->john, $this->pantry, '2026-12-11 09:00', 90);
        // Not counted: still open, failed screening, outside the period.
        Visit::create(['volunteer_id' => $this->john->id, 'ministry_id' => $this->pantry->id, 'checked_in_at' => '2026-12-15 08:00']);
        $this->visit($this->john, $this->pantry, '2026-12-12 09:00', 0, passed: false);
        $this->visit($this->john, $this->pantry, '2026-10-01 09:00', 600);
    }

    private function visit(Volunteer $v, Ministry $m, string $in, int $minutes, bool $passed = true): Visit
    {
        $start = CarbonImmutable::parse($in);

        return Visit::create([
            'volunteer_id' => $v->id, 'ministry_id' => $m->id, 'checked_in_at' => $start,
            'checked_out_at' => $start->addMinutes($minutes), 'passed_screening' => $passed,
        ]);
    }

    private function period(array $filters = []): ReportPeriod
    {
        return ReportPeriod::fromFilters(['preset' => 'custom', 'from' => '2026-12-01', 'until' => '2026-12-31', ...$filters]);
    }

    public function test_presets_resolve_to_date_ranges(): void
    {
        $p = ReportPeriod::fromFilters(['preset' => 'last_month']);
        $this->assertSame('2026-11-01 00:00:00', $p->start->toDateTimeString());
        $this->assertSame('2026-11-30 23:59:59', $p->end->toDateTimeString());

        $p = ReportPeriod::fromFilters(null);
        $this->assertSame('2026-11-16', $p->start->toDateString());
        $this->assertSame('2026-12-15', $p->end->toDateString());
    }

    public function test_summary_counts_only_completed_visits_that_passed_screening(): void
    {
        $this->assertSame(
            ['visits' => 4, 'volunteers' => 2, 'minutes' => 300, 'days' => 2],
            $this->reports->summary($this->period()),
        );
    }

    public function test_area_filter(): void
    {
        $s = $this->reports->summary($this->period(['ministry_ids' => [$this->office->id]]));
        $this->assertSame(1, $s['visits']);
        $this->assertSame(30, $s['minutes']);

        $s = $this->reports->summary($this->period(['ministry_ids' => [(string) $this->office->id, $this->pantry->id]]));
        $this->assertSame(4, $s['visits']);

        $ministries = $this->reports->ministryTotals($this->period(['ministry_ids' => [$this->office->id]]))->pluck('name')->all();
        $this->assertSame(['Office'], $ministries);
    }

    public function test_volunteer_totals(): void
    {
        $rows = $this->reports->volunteerTotals($this->period())->orderBy('last_name')->get();

        $this->assertSame(['Doe', 'Smith'], $rows->pluck('last_name')->all());
        $this->assertSame(210, (int) $rows[0]->period_minutes);
        $this->assertSame(3, (int) $rows[0]->period_visits);
        $this->assertSame(2, (int) $rows[0]->period_days);
        $this->assertSame(90, (int) $rows[1]->period_minutes);
    }

    public function test_area_totals(): void
    {
        $rows = $this->reports->ministryTotals($this->period())->orderBy('name')->get()->keyBy('name');

        $this->assertSame(270, (int) $rows['Pantry']->period_minutes);
        $this->assertSame(2, (int) $rows['Pantry']->period_volunteers);
        $this->assertSame(30, (int) $rows['Office']->period_minutes);
    }

    public function test_daily_rows_and_zero_filled_series(): void
    {
        $daily = $this->reports->daily($this->period());
        $this->assertSame(['2026-12-11', '2026-12-10'], array_keys($daily));
        $this->assertSame(['day' => '2026-12-11', 'visits' => 3, 'volunteers' => 2, 'minutes' => 180], $daily['2026-12-11']);

        $series = $this->reports->dailySeries(ReportPeriod::fromFilters(['preset' => 'custom', 'from' => '2026-12-09', 'until' => '2026-12-12']));
        $this->assertSame(['Dec 9', 'Dec 10', 'Dec 11', 'Dec 12'], $series['labels']);
        $this->assertSame([0, 1, 3, 0], $series['visits']);
        $this->assertSame([0.0, 2.0, 3.0, 0.0], $series['hours']);
    }

    public function test_visits_csv_includes_all_visits_and_neutralises_formulas(): void
    {
        $this->jane->update(['first_name' => '=HYPERLINK("x")']);

        $csv = $this->reports->visitsCsv($this->period())->getCallback();
        ob_start();
        $csv();
        $body = ob_get_clean();

        $lines = array_values(array_filter(explode("\n", trim($body))));
        $this->assertStringContainsString('Visit ID', $lines[0]);
        $this->assertCount(1 + 6, $lines); // header + every visit in December, including open/failed
        $this->assertStringContainsString("'=HYPERLINK", $body);
    }
}
