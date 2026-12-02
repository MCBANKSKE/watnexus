<?php

namespace App\Filament\SuperAdmin\Widgets;

use App\Models\Message;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MessagesChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Messages — last 14 days';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    protected function getData(): array
    {
        $from = now()->subDays(13)->startOfDay();

        $rows = Message::query()
            ->where('created_at', '>=', $from)
            ->select(
                DB::raw('DATE(created_at) as day'),
                'direction',
                'status',
                DB::raw('count(*) as total')
            )
            ->groupBy('day', 'direction', 'status')
            ->get();

        $days = collect(range(0, 13))->map(fn ($i) => $from->copy()->addDays($i)->toDateString());

        $series = fn (callable $filter) => $days->map(fn ($day) => (int) $rows
            ->filter(fn ($r) => Carbon::parse($r->day)->toDateString() === $day && $filter($r))
            ->sum('total'))->all();

        return [
            'datasets' => [
                [
                    'label' => 'Delivered / read',
                    'data' => $series(fn ($r) => $r->direction === 'outbound' && in_array($r->status, ['delivered', 'read'], true)),
                    'borderColor' => '#16a34a',
                    'backgroundColor' => 'rgba(22, 163, 74, .12)',
                    'fill' => true,
                ],
                [
                    'label' => 'Sent (not yet delivered)',
                    'data' => $series(fn ($r) => $r->direction === 'outbound' && $r->status === 'sent'),
                    'borderColor' => '#2563eb',
                ],
                [
                    'label' => 'Failed',
                    'data' => $series(fn ($r) => $r->direction === 'outbound' && $r->status === 'failed'),
                    'borderColor' => '#dc2626',
                ],
                [
                    'label' => 'Customer replies',
                    'data' => $series(fn ($r) => $r->direction === 'inbound'),
                    'borderColor' => '#a855f7',
                ],
            ],
            'labels' => $days->map(fn ($d) => Carbon::parse($d)->format('M j'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
