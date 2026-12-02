<?php

namespace App\Filament\SuperAdmin\Widgets;

use App\Filament\SuperAdmin\Resources\Campaigns\CampaignResource;
use App\Filament\SuperAdmin\Resources\Companies\CompanyResource;
use App\Filament\SuperAdmin\Resources\Messages\MessageResource;
use App\Filament\SuperAdmin\Resources\PhoneNumbers\PhoneNumberResource;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Message;
use App\Models\OtpVerification;
use App\Models\WhatsAppPhoneNumber;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class PlatformStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $companies = Company::count();
        $activeCompanies = Company::where('status', 'active')->count();
        $newThisWeek = Company::where('created_at', '>=', now()->subWeek())->count();

        $numbers = WhatsAppPhoneNumber::where('status', 'connected')->count();
        $redNumbers = WhatsAppPhoneNumber::where('status', 'connected')->whereRaw('UPPER(quality_rating) = ?', ['RED'])->count();

        $outbound24h = Message::where('direction', 'outbound')->where('created_at', '>=', now()->subDay());
        $sent24h = (clone $outbound24h)->whereIn('status', ['sent', 'delivered', 'read'])->count();
        $failed24h = (clone $outbound24h)->where('status', 'failed')->count();

        $week = Message::where('direction', 'outbound')->where('created_at', '>=', now()->subDays(7))
            ->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        $attempted = (int) $week->only(['sent', 'delivered', 'read', 'failed'])->sum();
        $delivered = (int) $week->only(['delivered', 'read'])->sum();
        $deliveryRate = $attempted ? round($delivered / $attempted * 100, 1) : null;

        $otps = OtpVerification::where('created_at', '>=', now()->subDay());
        $otpTotal = (clone $otps)->count();
        $otpVerified = (clone $otps)->where('status', 'verified')->count();

        $running = Campaign::where('status', 'running')->count();
        $scheduled = Campaign::where('status', 'scheduled')->count();

        $daily = Message::where('direction', 'outbound')->where('created_at', '>=', now()->subDays(7)->startOfDay())
            ->select(DB::raw('DATE(created_at) as day'), DB::raw('count(*) as total'))
            ->groupBy('day')->orderBy('day')->pluck('total')->all();

        return [
            Stat::make('Companies', number_format($companies))
                ->description("{$activeCompanies} active · {$newThisWeek} new this week")
                ->descriptionIcon('heroicon-m-building-office-2')
                ->url(CompanyResource::getUrl('index')),
            Stat::make('Connected numbers', number_format($numbers))
                ->description($redNumbers ? "{$redNumbers} with RED quality" : 'All numbers healthy')
                ->color($redNumbers ? 'danger' : 'success')
                ->url(PhoneNumberResource::getUrl('index')),
            Stat::make('Messages sent (24h)', number_format($sent24h))
                ->description(number_format($failed24h).' failed')
                ->color($failed24h ? 'warning' : 'success')
                ->chart($daily ?: [0])
                ->url(MessageResource::getUrl('index')),
            Stat::make('Delivery rate (7 days)', $deliveryRate === null ? '—' : $deliveryRate.'%')
                ->description($attempted ? number_format($delivered).' of '.number_format($attempted).' delivered' : 'No messages yet')
                ->color($deliveryRate === null ? 'gray' : ($deliveryRate >= 90 ? 'success' : ($deliveryRate >= 75 ? 'warning' : 'danger'))),
            Stat::make('OTPs (24h)', number_format($otpTotal))
                ->description($otpTotal ? round($otpVerified / $otpTotal * 100).'% verified' : 'None sent'),
            Stat::make('Campaigns', number_format($running).' sending')
                ->description("{$scheduled} scheduled")
                ->url(CampaignResource::getUrl('index')),
        ];
    }
}
