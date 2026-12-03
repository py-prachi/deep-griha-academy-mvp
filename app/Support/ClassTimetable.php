<?php

namespace App\Support;

use App\Models\TimetablePeriod;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Class timetable periods.
 *
 * Every class follows the SCHOOL DEFAULT timings (periods with class_id NULL)
 * unless it has been given CUSTOM TIMINGS — then it owns its own period rows
 * and class_timings holds the reason. A slot (routines row) always points at
 * a period of the schedule its class is using, so changing one class's
 * custom timings never moves, hides or deletes another class's slots.
 *
 * Lookup order for "which periods does Class X use on day D":
 *   class's customised day D  →  class's custom every-day
 *   →  school default day D  →  school default every-day
 *
 * The write helpers use the query builder only (no Eloquent models) because
 * the data migration that introduced per-class timings also uses them.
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

    public static function isPrePrimary(?string $className): bool
    {
        return \App\Http\Controllers\PrePrimaryController::getPrePrimaryType((string) $className) !== null;
    }

    /**
     * Timetable progress per class-section: teaching periods Mon–Fri vs how
     * many have a subject, plus CT names and custom-timing info. Used by the
     * editor's class list and the Admin / CT dashboard flags.
     */
    public static function progress(Collection $sections, $sessionId): Collection
    {
        $sectionIds = $sections->pluck('id');

        // A slot counts as filled only if it holds a subject that still
        // belongs to that class (a removed subject shows as blank).
        $filled = DB::table('routines')
            ->join('class_subjects', function ($j) {
                $j->on('class_subjects.id', '=', 'routines.course_id')
                  ->on('class_subjects.class_id', '=', 'routines.class_id');
            })
            ->where('routines.session_id', $sessionId)->whereIn('routines.section_id', $sectionIds)
            ->whereNotNull('routines.period_id')
            ->selectRaw('routines.section_id as section_id, COUNT(*) as n')->groupBy('routines.section_id')
            ->pluck('n', 'section_id');

        $cts = \App\Models\ClassTeacher::with('teacher')->where('session_id', $sessionId)->whereIn('section_id', $sectionIds)
            ->get()->groupBy('section_id');

        $timings = DB::table('class_timings')->where('session_id', $sessionId)->whereIn('section_id', $sectionIds)
            ->get()->keyBy('section_id');

        $allPeriods = TimetablePeriod::orderBy('sort_order')->get();
        $school = $allPeriods->whereNull('class_id');

        return $sections->map(function ($sec) use ($filled, $cts, $timings, $allPeriods, $school, $sessionId) {
            $own = $allPeriods->where('class_id', $sec->class_id)->where('section_id', $sec->id)->where('session_id', $sessionId);
            $total = 0;
            foreach (array_keys(static::DAYS) as $d) {
                $set = $own->where('weekday', $d);
                if ($set->isEmpty()) $set = $own->where('weekday', 0);
                if ($set->isEmpty()) $set = $school->where('weekday', $d);
                if ($set->isEmpty()) $set = $school->where('weekday', 0);
                $total += $set->where('is_break', false)->count();
            }
            $className = optional($sec->schoolClass)->class_name;
            $timing = $timings[$sec->id] ?? null;
            $f = (int) ($filled[$sec->id] ?? 0);

            return (object) [
                'class_id'       => $sec->class_id,
                'section_id'     => $sec->id,
                'class_name'     => $className,
                'section_name'   => $sec->section_name,
                'label'          => trim($className . ' ' . $sec->section_name),
                'teacher_ids'    => ($cts[$sec->id] ?? collect())->pluck('teacher_id')->all(),
                'teachers'       => ($cts[$sec->id] ?? collect())->map(fn ($ct) => trim(optional($ct->teacher)->first_name . ' ' . optional($ct->teacher)->last_name))->filter()->implode(', '),
                'custom_timings' => $own->isNotEmpty(),
                'timing_reason'  => $timing->reason ?? null,
                'timing_set_at'  => $timing ? \Carbon\Carbon::parse($timing->updated_at) : null,
                'pre_primary'    => static::isPrePrimary($className),
                'filled'         => $f,
                'total'          => $total,
                'complete'       => $total > 0 && $f >= $total,
            ];
        });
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
                throw new \InvalidArgumentException('Source class follows the school default — use useSchoolDefault() instead.');
            }

            $old = DB::table('timetable_periods')->where($targetScope)->get();

            $targets = [];
            $targets[0] = static::copyRows($source->where('weekday', 0)->values(), $targetScope, 0);
            foreach (array_keys(static::DAYS) as $d) {
                $daySet = $source->where('weekday', $d)->values();
                $targets[$d] = $daySet->isNotEmpty() ? static::copyRows($daySet, $targetScope, $d) : $targets[0];
            }

            // The target's slots point at its old custom periods, or at the
            // school default periods if it was following the default.
            $current = $old->merge(DB::table('timetable_periods')->whereNull('class_id')->get())->keyBy('id');

            $routines = DB::table('routines')->where($targetScope)->whereNotNull('period_id')->get();
            foreach ($routines->groupBy('weekday') as $weekday => $dayRoutines) {
                static::moveRoutines($dayRoutines, $current, $targets[$weekday] ?? $targets[0]);
            }

            DB::table('timetable_periods')->whereIn('id', $old->pluck('id'))->delete();
        });
    }

    /**
     * Put a class back on the school default timings: its slots move onto
     * the default periods (same position), its own periods and timing note
     * are removed.
     */
    public static function useSchoolDefault($classId, $sectionId, $sessionId): void
    {
        $scope = ['class_id' => $classId, 'section_id' => $sectionId, 'session_id' => $sessionId];

        DB::transaction(function () use ($scope) {
            $own = DB::table('timetable_periods')->where($scope)->get();
            $school = DB::table('timetable_periods')->whereNull('class_id')->get();
            $schoolDefault = $school->where('weekday', 0)->pluck('id', 'sort_order');

            $routines = DB::table('routines')->where($scope)->whereNotNull('period_id')->get();
            foreach ($routines->groupBy('weekday') as $weekday => $dayRoutines) {
                $daySet = $school->where('weekday', $weekday);
                $target = $daySet->isNotEmpty() ? $daySet->pluck('id', 'sort_order') : $schoolDefault;
                static::moveRoutines($dayRoutines, $own->keyBy('id'), $target);
            }

            DB::table('timetable_periods')->whereIn('id', $own->pluck('id'))->delete();
            if (\Illuminate\Support\Facades\Schema::hasTable('class_timings')) {
                DB::table('class_timings')->where($scope)->delete();
            }
        });
    }

    /**
     * Fold school-level day copies that are identical to the every-day
     * default back into it. Slots saved on either copy end up on the
     * default periods — which also brings back slots a day copy had hidden.
     */
    public static function foldIdenticalSchoolDays(): void
    {
        $school = DB::table('timetable_periods')->whereNull('class_id')->orderBy('sort_order')->get();
        $default = $school->where('weekday', 0)->values();
        $defaultBySort = $default->pluck('id', 'sort_order');

        foreach (array_keys(static::DAYS) as $d) {
            $daySet = $school->where('weekday', $d)->values();
            if ($daySet->isEmpty() || !static::sameShape($daySet, $default)) {
                continue;
            }
            $dayIds = $daySet->pluck('id')->flip();
            $current = $daySet->merge($default)->keyBy('id');

            DB::transaction(function () use ($d, $current, $dayIds, $defaultBySort, $daySet) {
                $routines = DB::table('routines')->where('weekday', $d)->whereIn('period_id', $current->keys())->get();
                foreach ($routines->groupBy(fn ($r) => $r->class_id . '-' . $r->section_id . '-' . $r->session_id) as $classRoutines) {
                    // What the class was seeing (the day copy) wins a clash.
                    $ordered = $classRoutines->sortBy(fn ($r) => $dayIds->has($r->period_id) ? 0 : 1);
                    static::moveRoutines($ordered, $current, $defaultBySort);
                }
                DB::table('timetable_periods')->whereIn('id', $daySet->pluck('id'))->delete();
            });
        }
    }

    /**
     * Assembly is not a teaching period — no class puts a subject in it — but
     * it wasn't flagged as one, so every timetable looked "incomplete".
     * Mark it like Break / Wind-up, only where no slot uses it.
     */
    public static function markUnusedAssemblyAsNoSubject(): void
    {
        $assemblyIds = DB::table('timetable_periods')->where('is_break', false)
            ->whereRaw('LOWER(label) LIKE ?', ['%assembly%'])->pluck('id');
        $used = DB::table('routines')->whereIn('period_id', $assemblyIds)->pluck('period_id')->unique();
        DB::table('timetable_periods')->whereIn('id', $assemblyIds->diff($used)->values())->update(['is_break' => true]);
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
