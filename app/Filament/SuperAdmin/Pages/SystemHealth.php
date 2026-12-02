<?php

namespace App\Filament\SuperAdmin\Pages;

use App\Support\Health\SetupChecker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Runs the same checks as `php artisan watnexus:check` and manages
 * failed queue jobs.
 */
class SystemHealth extends Page
{
    protected string $view = 'filament.super-admin.pages.system-health';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'System health';

    protected static ?int $navigationSort = 1;

    /** @var array<int, array{section: string, status: string, label: string, fix: ?string}> */
    public array $results = [];

    public bool $online = false;

    public static function getNavigationBadge(): ?string
    {
        if (! Schema::hasTable('failed_jobs')) {
            return null;
        }

        $failed = DB::table('failed_jobs')->count();

        return $failed ? (string) $failed : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Failed background jobs';
    }

    public function mount(): void
    {
        $this->runChecks(false);
    }

    public function runChecks(bool $online): void
    {
        $this->online = $online;
        $this->results = app(SetupChecker::class)->run(offline: ! $online);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('runOnline')
                ->label('Run full check (contacts Meta)')
                ->icon('heroicon-o-signal')
                ->action(fn () => $this->runChecks(true)),
            Action::make('retryAll')
                ->label('Retry all failed jobs')
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->visible(fn () => Schema::hasTable('failed_jobs') && DB::table('failed_jobs')->exists())
                ->requiresConfirmation()
                ->action(function () {
                    Artisan::call('queue:retry', ['id' => ['all']]);
                    Notification::make()->title('All failed jobs were pushed back onto the queue')->success()->send();
                }),
        ];
    }

    public function retryJob(string $uuid): void
    {
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        Notification::make()->title('Job queued again')->success()->send();
    }

    public function forgetJob(string $uuid): void
    {
        Artisan::call('queue:forget', ['id' => $uuid]);
        Notification::make()->title('Job removed')->success()->send();
    }

    protected function getViewData(): array
    {
        $failedJobs = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->orderByDesc('failed_at')->limit(50)->get()->map(function ($job) {
                $payload = json_decode($job->payload, true);

                return [
                    'uuid' => $job->uuid,
                    'job' => class_basename($payload['displayName'] ?? 'Unknown job'),
                    'queue' => $job->queue,
                    'failed_at' => $job->failed_at,
                    'error' => Str::limit(strtok((string) $job->exception, "\n"), 220),
                ];
            })
            : collect();

        $pendingJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : null;

        return [
            'sections' => collect($this->results)->groupBy('section'),
            'failedCount' => collect($this->results)->where('status', 'failed')->count(),
            'warningCount' => collect($this->results)->where('status', 'warning')->count(),
            'failedJobs' => $failedJobs,
            'pendingJobs' => $pendingJobs,
        ];
    }
}
