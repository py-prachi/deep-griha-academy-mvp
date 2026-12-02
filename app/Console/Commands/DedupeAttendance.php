<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-off cleanup for duplicate attendance rows created before the
 * "re-submit updates instead of inserting" fix: the same student could end up
 * with two (or more) records for the same day, double-counting that day.
 *
 * For each student + class + section + session + date with more than one
 * row, the most recently updated row is kept (it reflects the latest
 * correction) and the rest are deleted.
 *
 * Dry run by default — pass --force to actually delete.
 */
class DedupeAttendance extends Command
{
    protected $signature   = 'attendance:dedupe {--force : Actually delete the duplicate rows (default is a dry run)}';
    protected $description = 'Collapse duplicate attendance rows (same student, class, section, session and date) to one';

    public function handle()
    {
        $groups = Attendance::select(
                'student_id', 'class_id', 'section_id', 'session_id',
                DB::raw('DATE(created_at) as att_date'),
                DB::raw('COUNT(*) as cnt')
            )
            ->groupBy('student_id', 'class_id', 'section_id', 'session_id', DB::raw('DATE(created_at)'))
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($groups->isEmpty()) {
            $this->info('No duplicate attendance records found.');
            return 0;
        }

        $toDelete = [];
        $conflicts = 0;

        foreach ($groups as $g) {
            $rows = Attendance::where('student_id', $g->student_id)
                ->where('class_id', $g->class_id)
                ->where('section_id', $g->section_id)
                ->where('session_id', $g->session_id)
                ->whereDate('created_at', $g->att_date)
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get();

            if ($rows->pluck('status')->unique()->count() > 1) {
                $conflicts++;
            }

            $toDelete = array_merge($toDelete, $rows->slice(1)->pluck('id')->all());
        }

        $this->line(sprintf(
            '%d student-day(s) have duplicates; %d extra row(s) to remove (%d with differing Present/Absent — the most recently updated value is kept).',
            $groups->count(), count($toDelete), $conflicts
        ));

        $byDate = $groups->groupBy('att_date')->map->count()->sortKeys();
        $this->table(['Date', 'Students affected'], $byDate->map(fn ($c, $d) => [Carbon::parse($d)->format('d M Y'), $c])->values()->all());

        if (!$this->option('force')) {
            $this->warn('Dry run — nothing deleted. Re-run with --force to remove the duplicates.');
            return 0;
        }

        DB::transaction(function () use ($toDelete) {
            foreach (array_chunk($toDelete, 500) as $chunk) {
                Attendance::whereIn('id', $chunk)->delete();
            }
        });

        $this->info('Removed ' . count($toDelete) . ' duplicate attendance row(s).');
        return 0;
    }
}
