<?php

namespace App\Traits;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Single source of truth for "who may take / correct attendance for which date".
 *
 *  - Admin: any past or present date (no future dates).
 *  - Class Teacher: only the last N school working days, counting today if
 *    today is a working day. Weekends and holidays are skipped (they don't
 *    use up the window); Special School Days count as working days.
 *
 * Every page that writes attendance (Take Attendance, Attendance History,
 * per-student attendance page) and every write endpoint goes through these
 * helpers, so the UI and the server can never disagree.
 */
trait AttendanceEditWindow
{
    use WorkingDays;

    public static int $teacherEditWorkingDays = 5;

    /**
     * The working dates a Class Teacher may still edit, newest first.
     * Looks back far enough to cover long holiday stretches (e.g. Diwali break).
     */
    public function teacherEditableDates($sessionId): Collection
    {
        $today = Carbon::today();

        return $this->getWorkingDays($today->copy()->subDays(60), $today, $sessionId)
            ->sortByDesc(fn ($d) => $d->timestamp)
            ->take(static::$teacherEditWorkingDays)
            ->values();
    }

    /** Earliest date a Class Teacher may still edit (null if no working days found). */
    public function teacherEditWindowStart($sessionId): ?Carbon
    {
        return $this->teacherEditableDates($sessionId)->last();
    }

    /**
     * Can this user write attendance for this date?
     * (Class-teacher-of-this-class is checked separately by the caller.)
     */
    public function canEditAttendanceOn($user, $date, $sessionId): bool
    {
        $date = Carbon::parse($date)->startOfDay();

        if ($date->gt(Carbon::today())) {
            return false;
        }

        if ($user->role === 'admin') {
            return true;
        }

        return $this->teacherEditableDates($sessionId)
            ->contains(fn ($d) => $d->isSameDay($date));
    }

    public function attendanceLockedMessage(): string
    {
        return 'Class Teachers can edit attendance only for the last '
            . static::$teacherEditWorkingDays
            . ' working days. Please contact Admin to correct older attendance.';
    }
}
