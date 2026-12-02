<?php

namespace App\Console\Commands;

use App\Support\Health\SetupChecker;
use Illuminate\Console\Command;

/**
 * Production readiness check: configuration, database, email, queue,
 * scheduler and the Meta (WhatsApp) app + webhook.
 */
class CheckSetupCommand extends Command
{
    protected $signature = 'watnexus:check
        {--offline : Skip checks that call Meta or the public website}
        {--mail= : Also send a test email to this address}';

    protected $description = 'Check that WatNexus is configured and running correctly';

    public function handle(SetupChecker $checker): int
    {
        $results = $checker->run((bool) $this->option('offline'), $this->option('mail'));

        $this->newLine();
        $this->line('<options=bold>WatNexus setup check</>');

        $section = null;
        foreach ($results as $result) {
            if ($result['section'] !== $section) {
                $section = $result['section'];
                $this->newLine();
                $this->line("<options=bold>{$section}</>");
            }

            [$icon, $colour] = match ($result['status']) {
                'ok' => ['✔', 'green'],
                'warning' => ['!', 'yellow'],
                default => ['✘', 'red'],
            };

            $this->line("  <fg={$colour}>{$icon}</> {$result['label']}");

            if ($result['fix']) {
                $this->line("    <fg=gray>→ {$result['fix']}</>");
            }
        }

        $failures = collect($results)->where('status', 'failed')->count();
        $warnings = collect($results)->where('status', 'warning')->count();

        $this->newLine();

        if ($failures > 0) {
            $this->line("<fg=red;options=bold>{$failures} problem(s)</> and {$warnings} warning(s). Fix the ✘ items above.");

            return self::FAILURE;
        }

        $this->line($warnings > 0
            ? "<fg=green;options=bold>Ready</> with {$warnings} warning(s)."
            : '<fg=green;options=bold>Everything looks good.</>');

        return self::SUCCESS;
    }
}
