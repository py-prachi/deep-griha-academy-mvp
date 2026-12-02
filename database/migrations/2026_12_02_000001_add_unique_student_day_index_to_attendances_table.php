<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One attendance record per student per class-section per day — enforced by
 * the database, so even two identical submissions arriving at the same
 * moment (double-tap on Submit) cannot both be saved.
 *
 * Every attendance row is written with the time fixed at 12:00:00
 * (AttendanceRepository::prepareInput), so created_at identifies the day.
 *
 * Existing duplicates (from before the fix) are removed first, keeping the
 * most recently updated row of each group — same rule as attendance:dedupe.
 */
class AddUniqueStudentDayIndexToAttendancesTable extends Migration
{
    public function up()
    {
        $this->removeDuplicates();

        Schema::table('attendances', function (Blueprint $table) {
            $table->unique(
                ['student_id', 'session_id', 'class_id', 'section_id', 'created_at'],
                'attendances_one_per_student_day'
            );
        });
    }

    public function down()
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropUnique('attendances_one_per_student_day');
        });
    }

    // Query builder only (no Eloquent model) so this migration keeps working
    // even if the Attendance model changes later.
    private function removeDuplicates(): void
    {
        $groups = DB::table('attendances')
            ->select('student_id', 'session_id', 'class_id', 'section_id', 'created_at')
            ->groupBy('student_id', 'session_id', 'class_id', 'section_id', 'created_at')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($groups as $g) {
            $ids = DB::table('attendances')
                ->where('student_id', $g->student_id)
                ->where('session_id', $g->session_id)
                ->where('class_id', $g->class_id)
                ->where('section_id', $g->section_id)
                ->where('created_at', $g->created_at)
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->pluck('id');

            DB::table('attendances')->whereIn('id', $ids->slice(1)->values())->delete();
        }
    }
}
