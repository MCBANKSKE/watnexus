<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Support\Health\SetupChecker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Same checks as `php artisan watnexus:check`, plus failed queue jobs. */
class HealthController extends Controller
{
    public function index(Request $request, SetupChecker $checker)
    {
        $online = $request->boolean('online');
        $results = $checker->run(offline: ! $online);

        return Inertia::render('SuperAdmin/Health', [
            'online' => $online,
            'sections' => collect($results)->groupBy('section')->map(fn ($items, $section) => ['title' => $section, 'items' => $items->values()])->values(),
            'failedCount' => collect($results)->where('status', 'failed')->count(),
            'warningCount' => collect($results)->where('status', 'warning')->count(),
            'failedJobs' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->orderByDesc('failed_at')->limit(50)->get()->map(function ($job) {
                $payload = json_decode($job->payload, true);

                return ['uuid' => $job->uuid, 'job' => class_basename($payload['displayName'] ?? 'Unknown job'), 'queue' => $job->queue, 'failed_at' => $job->failed_at, 'error' => Str::limit(strtok((string) $job->exception, "\n"), 220)];
            }) : [],
            'pendingJobs' => Schema::hasTable('jobs') ? DB::table('jobs')->count() : null,
            'realtime' => config('broadcasting.default'),
            'queue' => config('queue.default'),
        ]);
    }

    public function retry(?string $uuid = null)
    {
        Artisan::call('queue:retry', ['id' => [$uuid ?? 'all']]);

        return back()->with('success', $uuid ? 'Job queued again' : 'All failed jobs were pushed back onto the queue');
    }

    public function forget(string $uuid)
    {
        Artisan::call('queue:forget', ['id' => $uuid]);

        return back()->with('success', 'Job removed');
    }
}
