<?php

use App\Support\ClassTimetable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-class period schedules.
 *
 * Before: one period schedule shared by every class, so one Class Teacher
 * customising / deleting / resetting periods changed or erased every other
 * class's timetable (e.g. "Customise Monday" on 18 Jul 2026 hid Class 5's
 * already-entered Monday slots).
 *
 * After: rows with class_id/section_id/session_id = NULL are the school
 * default template; every class-section that already has a timetable gets
 * its own copy of the schedule it was using, with its subject slots moved
 * onto the copy — nothing visible changes, and hidden slots reappear.
 */
class AddClassScopeToTimetablePeriodsTable extends Migration
{
    public function up()
    {
        Schema::table('timetable_periods', function (Blueprint $table) {
            $table->unsignedBigInteger('class_id')->nullable()->after('weekday');
            $table->unsignedBigInteger('section_id')->nullable()->after('class_id');
            $table->unsignedBigInteger('session_id')->nullable()->after('section_id');
            $table->index(['class_id', 'section_id', 'session_id', 'weekday'], 'timetable_periods_class_scope');
        });

        $scopes = DB::table('routines')
            ->select('class_id', 'section_id', 'session_id')
            ->whereNotNull('period_id')
            ->distinct()
            ->get();

        foreach ($scopes as $s) {
            ClassTimetable::materialize($s->class_id, $s->section_id, $s->session_id);
        }

        // School-level day customisations that are identical to the every-day
        // template (e.g. the Monday copy) and no longer used by any slot are
        // just noise now — remove them.
        $default = DB::table('timetable_periods')->whereNull('class_id')->where('weekday', 0)->orderBy('sort_order')->get();
        $shape = fn ($rows) => $rows->map(fn ($r) => [(string) $r->label, (string) $r->start_time, (string) $r->end_time, (bool) $r->is_break, (int) $r->sort_order])->values()->all();
        foreach (array_keys(ClassTimetable::DAYS) as $d) {
            $daySet = DB::table('timetable_periods')->whereNull('class_id')->where('weekday', $d)->orderBy('sort_order')->get();
            if ($daySet->isEmpty() || $shape($daySet) !== $shape($default)) {
                continue;
            }
            if (DB::table('routines')->whereIn('period_id', $daySet->pluck('id'))->exists()) {
                continue;
            }
            DB::table('timetable_periods')->whereIn('id', $daySet->pluck('id'))->delete();
        }
    }

    public function down()
    {
        // Move every class's slots back onto the school template (by period
        // position), then drop the class copies and the columns.
        $school = DB::table('timetable_periods')->whereNull('class_id')->get();
        $schoolDefault = $school->where('weekday', 0)->pluck('id', 'sort_order');

        $classPeriods = DB::table('timetable_periods')->whereNotNull('class_id')->get()->keyBy('id');
        $routines = DB::table('routines')->whereIn('period_id', $classPeriods->keys())->get();

        $taken = [];
        foreach ($routines as $r) {
            $p = $classPeriods[$r->period_id];
            $daySet = $school->where('weekday', $r->weekday);
            $target = ($daySet->isNotEmpty() ? $daySet->pluck('id', 'sort_order') : $schoolDefault)[$p->sort_order] ?? null;
            $key = $r->class_id . '-' . $r->section_id . '-' . $r->session_id . '-' . $r->weekday . '-' . $target;
            if (!$target || isset($taken[$key])) {
                DB::table('routines')->where('id', $r->id)->delete();
                continue;
            }
            $taken[$key] = true;
            DB::table('routines')->where('id', $r->id)->update(['period_id' => $target]);
        }

        DB::table('timetable_periods')->whereNotNull('class_id')->delete();

        Schema::table('timetable_periods', function (Blueprint $table) {
            $table->dropIndex('timetable_periods_class_scope');
            $table->dropColumn(['class_id', 'section_id', 'session_id']);
        });
    }
}
