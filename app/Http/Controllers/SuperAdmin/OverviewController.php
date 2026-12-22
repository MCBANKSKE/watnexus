<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Message;
use App\Models\OtpVerification;
use App\Models\WhatsAppPhoneNumber;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class OverviewController extends Controller
{
    public function __invoke()
    {
        $outbound24h = Message::query()->withoutGlobalScopes()->where('direction', 'outbound')->where('created_at', '>=', now()->subDay());
        $week = Message::query()->withoutGlobalScopes()->where('direction', 'outbound')->where('created_at', '>=', now()->subDays(7))
            ->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        $attempted = (int) $week->only(['sent', 'delivered', 'read', 'failed'])->sum();
        $delivered = (int) $week->only(['delivered', 'read'])->sum();
        $otps = OtpVerification::query()->withoutGlobalScopes()->where('created_at', '>=', now()->subDay());
        $otpTotal = (clone $otps)->count();

        $daily = Message::query()->withoutGlobalScopes()->where('created_at', '>=', now()->subDays(13)->startOfDay())
            ->select(DB::raw('DATE(created_at) as day'), 'direction', DB::raw('count(*) as total'))
            ->groupBy('day', 'direction')->get()->groupBy('day');
        $chart = collect(range(13, 0))->map(function ($ago) use ($daily) {
            $day = now()->subDays($ago)->toDateString();
            $rows = $daily->get($day, collect());

            return ['day' => $day, 'outbound' => (int) $rows->firstWhere('direction', 'outbound')?->total, 'inbound' => (int) $rows->firstWhere('direction', 'inbound')?->total];
        });

        $red = WhatsAppPhoneNumber::query()->withoutGlobalScopes()->where('status', 'connected')->whereRaw('UPPER(quality_rating) = ?', ['RED'])->count();

        return Inertia::render('SuperAdmin/Overview', [
            'stats' => [
                'companies' => Company::query()->count(),
                'active_companies' => Company::query()->where('status', 'active')->count(),
                'new_week' => Company::query()->where('created_at', '>=', now()->subWeek())->count(),
                'numbers' => WhatsAppPhoneNumber::query()->withoutGlobalScopes()->where('status', 'connected')->count(),
                'red_numbers' => $red,
                'sent_24h' => (clone $outbound24h)->whereIn('status', ['sent', 'delivered', 'read'])->count(),
                'failed_24h' => (clone $outbound24h)->where('status', 'failed')->count(),
                'delivery_rate' => $attempted ? round($delivered / $attempted * 100, 1) : null,
                'delivered_week' => $delivered,
                'attempted_week' => $attempted,
                'otp_24h' => $otpTotal,
                'otp_verified_pct' => $otpTotal ? round((clone $otps)->where('status', 'verified')->count() / $otpTotal * 100) : null,
                'running' => Campaign::query()->withoutGlobalScopes()->where('status', 'running')->count(),
                'scheduled' => Campaign::query()->withoutGlobalScopes()->where('status', 'scheduled')->count(),
                'failed_jobs' => \Illuminate\Support\Facades\Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
            ],
            'chart' => $chart,
            'latest' => Company::query()->latest()->limit(8)->withCount('users')->get()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'status' => $c->status, 'users' => $c->users_count, 'created_at' => $c->created_at?->toIso8601String()]),
        ]);
    }
}
