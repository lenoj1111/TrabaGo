<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Jobseeker;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Data Retention Policy:
 * Soft-deletes jobseekers who remain unhired after 1 to 2 years (configurable via --years or env).
 */
class PruneUnhiredJobseekers extends Command
{
    protected $signature = 'jobseekers:prune-unhired
        {--years= : Retention period in years (1 or 2; defaults to config/env TRABAGO_RETENTION_YEARS or 1)}
        {--dry-run : List eligible jobseekers without soft-deleting them}';

    protected $description = 'Soft-delete jobseekers who remain unhired after 1 to 2 years';

    public function handle(): int
    {
        $years = (int) ($this->option('years') ?: env('TRABAGO_RETENTION_YEARS', 1));
        $years = max(1, min(2, $years));
        $cutoff = Carbon::now()->subYears($years);
        $dryRun = (bool) $this->option('dry-run');

        $candidates = Jobseeker::with(['user', 'applications'])
            ->where(function ($q) use ($cutoff) {
                $q->where('created_at', '<=', $cutoff)
                    ->orWhereHas('user', fn ($uq) => $uq->where('created_at', '<=', $cutoff));
            })
            ->get();

        $archivedCount = 0;

        foreach ($candidates as $jobseeker) {
            // Skip jobseekers who are currently employed or have ever been hired
            if ($jobseeker->isEmployed()) {
                continue;
            }

            $everHired = $jobseeker->applications
                ->contains(fn ($app) => strtolower((string) $app->status) === 'hired');

            if ($everHired) {
                continue;
            }

            if ($dryRun) {
                $this->line("[Dry-Run] Would soft-delete Jobseeker #{$jobseeker->jobseeker_id} ({$jobseeker->first_name} {$jobseeker->last_name})");
                $archivedCount++;
                continue;
            }

            $jobseeker->delete();

            if ($jobseeker->user) {
                $jobseeker->user->update(['status' => 'inactive']);
                $jobseeker->user->delete();
            }

            try {
                AuditLog::create([
                    'user_id' => $jobseeker->user_id,
                    'action' => 'jobseeker_soft_deleted_retention',
                    'description' => "Jobseeker #{$jobseeker->jobseeker_id} soft-deleted under {$years}-year unhired retention policy.",
                    'created_at' => now(),
                ]);
            } catch (\Throwable) {
                // Non-fatal if audit_logs schema differs
            }

            $archivedCount++;
        }

        $verb = $dryRun ? 'Eligible for soft-delete' : 'Soft-deleted';
        $this->info("{$verb}: {$archivedCount} unhired jobseeker(s) older than {$years} year(s).");

        return self::SUCCESS;
    }
}
