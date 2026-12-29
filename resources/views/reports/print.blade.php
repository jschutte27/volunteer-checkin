@inject('branding', 'App\Support\Branding')
@php
    use App\Http\Controllers\ReportPrintController as P;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Reports · {{ $period->label() }} · {{ $branding->title() }}</title>
    <style>
        :root { {{ $branding->cssVariables() }} }
        * { box-sizing: border-box; }
        body { font: 14px/1.4 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #111; margin: 0; background: #f3f4f6; }
        .sheet { max-width: 960px; margin: 0 auto; padding: 24px 32px 48px; background: #fff; min-height: 100vh; }
        .toolbar { position: sticky; top: 0; z-index: 1; background: #fff; border-bottom: 1px solid #e5e7eb; padding: 12px 32px; display: flex; flex-wrap: wrap; gap: 8px 20px; align-items: center; justify-content: center; }
        .toolbar label { display: inline-flex; gap: 6px; align-items: center; cursor: pointer; white-space: nowrap; }
        .toolbar button { font: inherit; font-weight: 600; padding: 8px 18px; border-radius: 8px; border: 0; cursor: pointer; background: var(--primary, #2563eb); color: var(--primary-ink, #fff); }
        header.report-head { display: flex; gap: 16px; align-items: center; border-bottom: 2px solid #111; padding-bottom: 12px; margin-bottom: 8px; }
        header.report-head img { max-height: 56px; max-width: 160px; }
        header.report-head h1 { font-size: 22px; margin: 0; }
        .meta { color: #374151; margin: 2px 0 0; }
        section { margin-top: 24px; }
        section h2 { font-size: 17px; margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 4px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        th { font-weight: 600; border-bottom: 1.5px solid #111; }
        td.n, th.n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        tfoot td { font-weight: 700; border-top: 1.5px solid #111; border-bottom: 0; }
        .stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; }
        .stat { border: 1px solid #d1d5db; border-radius: 8px; padding: 10px 12px; }
        .stat b { display: block; font-size: 22px; }
        .empty { color: #6b7280; font-style: italic; }
        .printed { color: #6b7280; font-size: 12px; margin-top: 32px; }
        [hidden] { display: none !important; }
        @page { margin: 14mm 12mm; }
        @media print {
            body { background: #fff; font-size: 11pt; }
            .toolbar { display: none; }
            .sheet { max-width: none; padding: 0; min-height: 0; }
            /* Each long report starts a new page, except the first one shown and the one after the totals. */
            section { break-before: page; }
            section.no-break { break-before: auto; }
            h2 { break-after: avoid; }
            thead { display: table-header-group; } /* repeat column headings on each page */
            tr { break-inside: avoid; }
            .stat { border-color: #999; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <span>Include:</span>
    @foreach ($sections as $key => $label)
        <label><input type="checkbox" data-section="{{ $key }}" checked> {{ $label }}</label>
    @endforeach
    <button type="button" onclick="window.print()">Print</button>
</div>

<div class="sheet">
    <header class="report-head">
        @if ($branding->hasLogo())
            <img src="{{ $branding->logoUrl() }}" alt="">
        @endif
        <div>
            <h1>{{ $branding->title() }}: volunteer report</h1>
            <p class="meta">
                {{ $period->label() }}
                · {{ $ministryNames ? 'Ministries: '.implode(', ', $ministryNames) : 'All ministries' }}
                · {{ $period->withHoursOnly ? 'Only volunteers with hours' : 'Including volunteers without hours' }}
            </p>
        </div>
    </header>

    <section class="summary" data-section="summary">
        <h2>{{ $sections['summary'] }}</h2>
        <div class="stats">
            <div class="stat">Hours<b>{{ P::hours($summary['minutes']) }}</b></div>
            <div class="stat">Visits<b>{{ number_format($summary['visits']) }}</b></div>
            <div class="stat">Volunteers<b>{{ number_format($summary['volunteers']) }}</b></div>
            <div class="stat">Days with activity<b>{{ number_format($summary['days']) }}</b></div>
        </div>
    </section>

    <section data-section="volunteers">
        <h2>{{ $sections['volunteers'] }}</h2>
        @if ($volunteers->isEmpty())
            <p class="empty">No volunteers in this period.</p>
        @else
            <table>
                <thead><tr><th>Volunteer</th><th class="n">Hours</th><th class="n">Visits</th><th class="n">Days active</th><th class="n">Last visit</th></tr></thead>
                <tbody>
                @foreach ($volunteers as $v)
                    <tr>
                        <td>{{ $v->last_name }}, {{ $v->first_name }}</td>
                        <td class="n">{{ P::hours((int) $v->period_minutes) }}</td>
                        <td class="n">{{ (int) $v->period_visits }}</td>
                        <td class="n">{{ (int) $v->period_days }}</td>
                        <td class="n">{{ $v->period_last_visit ? \Carbon\Carbon::parse($v->period_last_visit)->format('M j, Y') : '–' }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr>
                    <td>{{ number_format($volunteers->count()) }} volunteers</td>
                    <td class="n">{{ P::hours((int) $volunteers->sum('period_minutes')) }}</td>
                    <td class="n">{{ (int) $volunteers->sum('period_visits') }}</td>
                    <td></td><td></td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    <section data-section="volunteer_ministries">
        <h2>{{ $sections['volunteer_ministries'] }}</h2>
        @if ($volunteerMinistries->isEmpty())
            <p class="empty">No volunteers in this period.</p>
        @else
            <table>
                <thead><tr><th>Volunteer</th><th>Ministry</th><th class="n">Hours</th><th class="n">Visits</th><th class="n">Last visit</th></tr></thead>
                <tbody>
                @foreach ($volunteerMinistries as $r)
                    <tr>
                        <td>{{ $r->last_name }}, {{ $r->first_name }}</td>
                        <td>{{ $r->ministry_name }}</td>
                        <td class="n">{{ P::hours((int) $r->period_minutes) }}</td>
                        <td class="n">{{ (int) $r->period_visits }}</td>
                        <td class="n">{{ \Carbon\Carbon::parse($r->period_last_visit)->format('M j, Y') }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr>
                    <td colspan="2">Total: {{ number_format($volunteerMinistries->unique('volunteer_id')->count()) }} volunteers</td>
                    <td class="n">{{ P::hours((int) $volunteerMinistries->sum('period_minutes')) }}</td>
                    <td class="n">{{ (int) $volunteerMinistries->sum('period_visits') }}</td>
                    <td></td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    <section data-section="ministries">
        <h2>{{ $sections['ministries'] }}</h2>
        @if ($ministries->isEmpty())
            <p class="empty">No visits in this period.</p>
        @else
            <table>
                <thead><tr><th>Ministry</th><th>Category</th><th class="n">Hours</th><th class="n">Visits</th><th class="n">Volunteers</th></tr></thead>
                <tbody>
                @foreach ($ministries as $m)
                    <tr>
                        <td>{{ $m->name }}</td>
                        <td>{{ $m->category }}</td>
                        <td class="n">{{ P::hours((int) $m->period_minutes) }}</td>
                        <td class="n">{{ (int) $m->period_visits }}</td>
                        <td class="n">{{ (int) $m->period_volunteers }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr>
                    <td>Total</td><td></td>
                    <td class="n">{{ P::hours((int) $ministries->sum('period_minutes')) }}</td>
                    <td class="n">{{ (int) $ministries->sum('period_visits') }}</td>
                    <td></td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    <section data-section="daily">
        <h2>{{ $sections['daily'] }}</h2>
        @if (! $daily)
            <p class="empty">No visits in this period.</p>
        @else
            <table>
                <thead><tr><th>Date</th><th class="n">Hours</th><th class="n">Visits</th><th class="n">Volunteers</th></tr></thead>
                <tbody>
                @foreach ($daily as $d)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($d['day'])->format('D, M j, Y') }}</td>
                        <td class="n">{{ P::hours($d['minutes']) }}</td>
                        <td class="n">{{ $d['visits'] }}</td>
                        <td class="n">{{ $d['volunteers'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <p class="printed">Printed {{ now()->format('M j, Y g:i a') }}. Hours count completed visits that passed screening.</p>
</div>

<script>
    // Show or hide each report; the choice is remembered on this browser.
    (function () {
        var key = 'report-print-hidden';
        var hidden = [];

        function pageBreaks() {
            var shown = Array.prototype.filter.call(document.querySelectorAll('section[data-section]'), function (s) { return !s.hidden; });
            shown.forEach(function (s, i) {
                s.classList.toggle('no-break', i === 0 || shown[i - 1].dataset.section === 'summary');
            });
        }
        try { hidden = JSON.parse(localStorage.getItem(key)) || []; } catch (e) {}

        document.querySelectorAll('.toolbar input[data-section]').forEach(function (box) {
            var section = document.querySelector('section[data-section="' + box.dataset.section + '"]');
            var apply = function () { section.hidden = !box.checked; pageBreaks(); };
            box.checked = hidden.indexOf(box.dataset.section) === -1;
            apply();
            box.addEventListener('change', function () {
                apply();
                hidden = Array.prototype.filter.call(document.querySelectorAll('.toolbar input[data-section]'), function (b) { return !b.checked; })
                    .map(function (b) { return b.dataset.section; });
                try { localStorage.setItem(key, JSON.stringify(hidden)); } catch (e) {}
            });
        });
    })();
</script>
</body>
</html>
