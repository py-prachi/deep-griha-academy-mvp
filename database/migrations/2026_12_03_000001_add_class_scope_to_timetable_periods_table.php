<?php

use App\Support\ClassTimetable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-class period timings.
 *
 * Before: one period schedule shared by every class; a Class Teacher
 * customising / deleting / resetting periods changed or erased every other
 * class's timetable (e.g. "Customise Monday" on 18 Jul 2026 hid Class 5's
 * already-entered Monday slots).
 *
 * After:
 *  - Periods with class_id = NULL are the SCHOOL DEFAULT timings. Every class
 *    follows them unless it has been given custom timings; Admin edits them
 *    and all following classes update together.
 *  - A class with custom timings owns its own period rows (class_id/section_id/
 *    session_id set), and class_timings records the reason and who set it.
 *
 * Existing data: all classes already use the default timings, so they keep
 * following the default. A school-level day copy that is identical to the
 * default (the Monday copy) is folded back into the default, which makes
 * slots it had hidden visible again. Assembly becomes a no-subject period.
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

        Schema::create('class_timings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('class_id');
            $table->unsignedBigInteger('section_id');
            $table->unsignedBigInteger('session_id');
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('set_by')->nullable();
            $table->timestamps();
            $table->unique(['class_id', 'section_id', 'session_id'], 'class_timings_scope');
        });

        ClassTimetable::foldIdenticalSchoolDays();

        ClassTimetable::markUnusedAssemblyAsNoSubject();
    }

    public function down()
    {
        // Put every custom-timing class back on the school default, then drop.
        $scopes = DB::table('timetable_periods')->whereNotNull('class_id')
            ->select('class_id', 'section_id', 'session_id')->distinct()->get();
        foreach ($scopes as $s) {
            ClassTimetable::useSchoolDefault($s->class_id, $s->section_id, $s->session_id);
        }

        Schema::dropIfExists('class_timings');
        Schema::table('timetable_periods', function (Blueprint $table) {
            $table->dropIndex('timetable_periods_class_scope');
            $table->dropColumn(['class_id', 'section_id', 'session_id']);
        });
    }
}
