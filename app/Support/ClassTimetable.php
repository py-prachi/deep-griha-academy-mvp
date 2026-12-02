<?php

namespace App\Support;

use App\Models\TimetablePeriod;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Per-class timetable periods.
 *
 * Every class-section owns its own period schedule (label / time / break),
 * copied from the school default template the first time the class is set up.
 * A timetable slot (routines row) always points at a period owned by the same
 * class-section, so editing one class's periods can never move, hide or
 * delete another class's slots.
 *
 * Lookup order for "which periods does Class X use on day D":
 *   class's customised day D  →  class's every-day schedule
 *   →  school template day D  →  school template every-day
 *
 * The write helpers use the query builder only (no Eloquent models) because
 * the data migration that introduced per-class periods also uses them.
 */
class ClassTimetable
{
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday'];

    // ── Reads ─────────────────────────────────────────────────────────────

    /** School template periods for a day (falls back to the every-day template). */
    public static function schoolPeriods(int $weekday): Collection
    {
        return TimetablePeriod::getForDay($weekday);
    }

    /** Exactly the class's own set for this weekday (0 = every day) — no fallback. */
    public static function classSet($classId, $sectionId, $sessionId, int $weekday): Collection
    {
        return TimetablePeriod::forClass($classId, $sectionId, $sessionId)
            ->where('weekday', $weekday)
            ->orderBy('sort_order')
            ->get();
    }

    public static function hasOwnPeriods($classId, $sectionId, $sessionId): bool
    {
        return TimetablePeriod::forClass($classId, $sectionId, $sessionId)->exists();
    }

    public static function hasCustomDay($classId, $sectionId, $sessionId, int $weekday): bool
    {
        return TimetablePeriod::forClass($classId, $sectionId, $sessionId)->where('weekday', $weekday)->exists();
    }

    /** Periods in effect for this class on this weekday. */
    public static function periodsForDay($classId, $sectionId, $sessionId, int $weekday): Collection
    {
        $day = static::classSet($classId, $sectionId, $sessionId, $weekday);
        if ($day->isNotEmpty()) {
            return $day;
        }
        $every = static::classSet($classId, $sectionId, $sessionId, 0);
        if ($every->isNotEmpty()) {
            return $every;
        }
        return static::schoolPeriods($weekday);
    }

    /**
     * Data for the full-week grid (admin view + student view): rows aligned
     * by sort_order across days, using each day's own period where it differs.
     */
    public static function weekLayout($classId, $sectionId, $sessionId): array
    {
        $periodsByDay = [];
        $periodIdMap  = [];
        $periodObjMap = [];
        $customDays   = [];

        $ownPeriods = static::hasOwnPeriods($classId, $sectionId, $sessionId);

        foreach (array_keys(static::DAYS) as $weekday) {
            $dayPeriods = static::periodsForDay($classId, $sectionId, $sessionId, $weekday);
            $periodsByDay[$weekday] = $dayPeriods;
            if ($dayPeriods->first() && (int) $dayPeriods->first()->weekday !== 0) {
                $customDays[] = $weekday;
            }
            foreach ($dayPeriods as $p) {
                $periodIdMap[$weekday][$p->sort_order]  = $p->id;
                $periodObjMap[$weekday][$p->sort_order] = $p;
            }
        }

        $everyDay = $ownPeriods
            ? static::classSet($classId, $sectionId, $sessionId, 0)
            : TimetablePeriod::schoolTemplate()->where('weekday', 0)->orderBy('sort_order')->get();
        $everyDayBySort = $everyDay->keyBy('sort_order');

        $allSortOrders = collect($periodsByDay)->flatMap(fn ($ps) => $ps->pluck('sort_order'))
            ->unique()->sort()->values();

        $allPeriods = $allSortOrders->map(function ($sort) use ($everyDayBySort, $periodsByDay) {
            if (isset($everyDayBySort[$sort])) {
                return $everyDayBySort[$sort];
            }
            foreach ($periodsByDay as $ps) {
                $hit = $ps->firstWhere('sort_order', $sort);
                if ($hit) {
                    return $hit;
                }
            }
            return null;
        })->filter()->values();

        return compact('periodsByDay', 'periodIdMap', 'periodObjMap', 'customDays', 'allPeriods');
    }

    /**
     * A teacher teaches several classes, which may now run on different
     * timings. Build one list of rows for the day: the school template's
     * periods, with each of the teacher's slots placed on the row with the
     * same start/end time; a slot at a time the template doesn't have gets
     * its own row. Returns [rows, grid] where grid[row->id] = routine.
     */
    public static function teacherDay(Collection $dayRoutines, int $weekday): array
    {
        $rows = static::schoolPeriods($weekday)->values()->all();
        $grid = [];

        foreach ($dayRoutines as $routine) {
            $p = $routine->period;
            if (!$p) {
                continue;
            }
            $match = null;
            foreach ($rows as $row) {
                if (!$row->is_break && $row->start_time === $p->start_time && $row->end_time === $p->end_time) {
                    $match = $row;
                    break;
                }
            }
            if (!$match) {
                $rows[] = $p;
                $match = $p;
            }
            $grid[$match->id] = $routine;
        }

        $rows = collect($rows)->sortBy(fn ($r) => sprintf('%s|%03d', $r->start_time, $r->sort_order))->values();

        return [$rows, $grid];
    }

    // ── Writes ────────────────────────────────────────────────────────────

    /**
     * Give a class-section its own copy of the school schedule (if it doesn't
     * have one yet) and move its existing slots onto the copies, matched by
     * period position. Returns true if a copy was created.
     *
     * Also repairs slots that had become invisible: when a school day was
     * "customised" under the old shared model, slots saved earlier still
     * pointed at the every-day periods and stopped showing. Those are moved
     * onto the matching period of the day they belong to (if that position
     * is free).
     */
    public static function materialize($classId, $sectionId, $sessionId): bool
    {
        $scope = ['class_id' => $classId, 'section_id' => $sectionId, 'session_id' => $sessionId];

        if (DB::table('timetable_periods')->where($scope)->exists()) {
            return false;
        }

        $school = DB::table('timetable_periods')->whereNull('class_id')->orderBy('sort_order')->get();
        $schoolById = $school->keyBy('id');
        $schoolDefault = $school->where('weekday', 0)->values();

        DB::transaction(function () use ($scope, $school, $schoolById, $schoolDefault) {
            $targetDefault = static::copyRows($schoolDefault, $scope, 0);

            // School days that were customised AND actually differ from the
            // every-day schedule get their own class copy; identical ones don't.
            $targets = [];
            $visibleSchoolIds = [];
            foreach (array_keys(static::DAYS) as $d) {
                $daySet = $school->where('weekday', $d)->values();
                $visibleSchoolIds[$d] = ($daySet->isNotEmpty() ? $daySet : $schoolDefault)->pluck('id')->flip();
                $targets[$d] = ($daySet->isNotEmpty() && !static::sameShape($daySet, $schoolDefault))
                    ? static::copyRows($daySet, $scope, $d)
                    : $targetDefault;
            }

            $routines = DB::table('routines')->where($scope)->whereNotNull('period_id')->get();
            foreach ($routines->groupBy('weekday') as $weekday => $dayRoutines) {
                $target  = $targets[$weekday] ?? $targetDefault;
                $visible = $visibleSchoolIds[$weekday] ?? collect();
                // Slots that were visible first, so a hidden leftover never
                // displaces what the class was actually seeing.
                $ordered = $dayRoutines->sortBy(fn ($r) => $visible->has($r->period_id) ? 0 : 1);
                static::moveRoutines($ordered, $schoolById, $target);
            }
        });

        return true;
    }

    /** Copy a class's every-day schedule into one weekday so it can differ. */
    public static function customiseDay($classId, $sectionId, $sessionId, int $weekday): void
    {
        $scope = ['class_id' => $classId, 'section_id' => $sectionId, 'session_id' => $sessionId];

        DB::transaction(function () use ($scope, $weekday) {
            $every = DB::table('timetable_periods')->where($scope)->where('weekday', 0)->orderBy('sort_order')->get();
            $target = static::copyRows($every, $scope, $weekday);

            $dayRoutines = DB::table('routines')->where($scope)->where('weekday', $weekday)->whereNotNull('period_id')->get();
            static::moveRoutines($dayRoutines, $every->keyBy('id'), $target);
        });
    }

    /** Drop a weekday's customisation; its slots move back onto the every-day schedule. */
    public static function resetDay($classId, $sectionId, $sessionId, int $weekday): void
    {
        $scope = ['class_id' => $classId, 'section_id' => $sectionId, 'session_id' => $sessionId];

        DB::transaction(function () use ($scope, $weekday) {
            $daySet = DB::table('timetable_periods')->where($scope)->where('weekday', $weekday)->get();
            $target = DB::table('timetable_periods')->where($scope)->where('weekday', 0)->pluck('id', 'sort_order');

            $dayRoutines = DB::table('routines')->where($scope)->where('weekday', $weekday)->whereNotNull('period_id')->get();
            static::moveRoutines($dayRoutines, $daySet->keyBy('id'), $target);

            DB::table('timetable_periods')->whereIn('id', $daySet->pluck('id'))->delete();
        });
    }

    /**
     * Replace the target class's period schedule with a copy of the source
     * class's (or the school template if the source has none). Existing
     * subject slots are kept wherever the same period position exists.
     */
    public static function copySchedule(array $targetScope, array $sourceScope): void
    {
        DB::transaction(function () use ($targetScope, $sourceScope) {
            $source = DB::table('timetable_periods')->where($sourceScope)->orderBy('sort_order')->get();
            if ($source->isEmpty()) {
                $source = DB::table('timetable_periods')->whereNull('class_id')->orderBy('sort_order')->get();
            }

            $old = DB::table('timetable_periods')->where($targetScope)->get();

            $targets = [];
            $targets[0] = static::copyRows($source->where('weekday', 0)->values(), $targetScope, 0);
            foreach (array_keys(static::DAYS) as $d) {
                $daySet = $source->where('weekday', $d)->values();
                $targets[$d] = $daySet->isNotEmpty() ? static::copyRows($daySet, $targetScope, $d) : $targets[0];
            }

            $routines = DB::table('routines')->where($targetScope)->whereNotNull('period_id')->get();
            foreach ($routines->groupBy('weekday') as $weekday => $dayRoutines) {
                static::moveRoutines($dayRoutines, $old->keyBy('id'), $targets[$weekday] ?? $targets[0]);
            }

            DB::table('timetable_periods')->whereIn('id', $old->pluck('id'))->delete();
        });
    }

    /** Insert copies of $rows under $scope/$weekday; returns [sort_order => new id]. */
    private static function copyRows(Collection $rows, array $scope, int $weekday): Collection
    {
        $now = Carbon::now()->toDateTimeString();
        $map = collect();
        foreach ($rows as $r) {
            $id = DB::table('timetable_periods')->insertGetId($scope + [
                'label'      => $r->label,
                'start_time' => $r->start_time,
                'end_time'   => $r->end_time,
                'sort_order' => $r->sort_order,
                'is_break'   => $r->is_break,
                'weekday'    => $weekday,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $map[$r->sort_order] = $id;
        }
        return $map;
    }

    /**
     * Point each routine at the target period with the same position
     * (sort_order) as its current period. A routine whose position doesn't
     * exist in the target, or whose position is already taken by an earlier
     * routine in the list, is removed (it could never be displayed).
     */
    private static function moveRoutines(Collection $routines, Collection $currentPeriodsById, Collection $targetBySort): void
    {
        $taken = [];
        foreach ($routines as $r) {
            $current = $currentPeriodsById[$r->period_id] ?? null;
            if (!$current) {
                continue; // not one of the periods being replaced — leave it alone
            }
            $targetId = $targetBySort[$current->sort_order] ?? null;
            if (!$targetId || isset($taken[$targetId])) {
                DB::table('routines')->where('id', $r->id)->delete();
                continue;
            }
            $taken[$targetId] = true;
            if ((int) $r->period_id !== (int) $targetId) {
                DB::table('routines')->where('id', $r->id)->update(['period_id' => $targetId]);
            }
        }
    }

    private static function sameShape(Collection $a, Collection $b): bool
    {
        $shape = fn ($rows) => $rows->map(fn ($r) => [
            (string) $r->label, (string) $r->start_time, (string) $r->end_time, (bool) $r->is_break, (int) $r->sort_order,
        ])->values()->all();
        return $shape($a) === $shape($b);
    }
}
