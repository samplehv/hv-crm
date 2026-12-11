Hello {{ $name }},

Sales for {{ $month->format('F Y') }}:
- New projects: {{ $summary['new'] }} ({{ App\Support\Money::short($summary['new_value']) }})
- Won: {{ $summary['won'] }} ({{ App\Support\Money::short($summary['won_value']) }})
- Lost: {{ $summary['lost'] }} ({{ App\Support\Money::short($summary['lost_value']) }})
- Win rate: {{ $summary['win_rate'] !== null ? $summary['win_rate'].'%' : 'n/a' }}
- Open pipeline now: {{ App\Support\Money::short($summary['open_value']) }}

Full report with targets, wins, losses and EMD/PBG due (print or save as PDF):
{{ route('reports.monthly', ['month' => $month->format('Y-m')]) }}
