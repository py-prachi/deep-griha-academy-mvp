<?php

namespace App\Repositories;

use Carbon\Carbon;
use App\Models\Attendance;
use App\Interfaces\AttendanceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class AttendanceRepository implements AttendanceInterface {
    /**
     * Save attendance for one date. If a student already has a record for
     * that date (same session), it is UPDATED in place rather than a second
     * row being inserted — re-submitting a day is how corrections are made,
     * and duplicate rows would double-count the day in totals/reports.
     * Any pre-existing duplicates for that student+date are collapsed to one.
     */
    public function saveAttendance($request) {
        try {
            $input = $this->prepareInput($request);

            // The DB has a unique index (one row per student per class-section
            // per day). If an identical submission is being saved at the very
            // same moment (double-tap on Submit), our insert hits that index —
            // the whole batch is rolled back and retried once, and the retry
            // finds the other request's rows and updates them instead.
            try {
                $this->saveRows($input);
            } catch (QueryException $e) {
                if (!$this->isUniqueViolation($e)) {
                    throw $e;
                }
                $this->saveRows($input);
            }
        } catch (\Exception $e) {
            throw new \Exception('Failed to save attendance. '.$e->getMessage());
        }
    }

    private function saveRows(array $input): void
    {
        DB::transaction(function () use ($input) {
            foreach ($input as $row) {
                $existing = $this->findExistingForDay($row);

                if ($existing->isEmpty()) {
                    $row['updated_at'] = Carbon::now()->toDateTimeString();
                    Attendance::insert($row);
                    continue;
                }

                $keep = $existing->shift();
                if ($keep->status !== $row['status']) {
                    $keep->status = $row['status'];
                    $keep->save();
                }
                if ($existing->isNotEmpty()) {
                    Attendance::whereIn('id', $existing->pluck('id'))->delete();
                }
            }
        });
    }

    // Existing row(s) for this student on this day, oldest first.
    protected function findExistingForDay(array $row)
    {
        return Attendance::where('student_id', $row['student_id'])
            ->where('session_id', $row['session_id'])
            ->where('class_id', $row['class_id'])
            ->where('section_id', $row['section_id'])
            ->whereDate('created_at', Carbon::parse($row['created_at'])->toDateString())
            ->orderBy('id')
            ->get();
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        // SQLSTATE 23000 (MySQL) / 23505 (Postgres); SQLite reports 23000 too.
        return in_array((string) $e->getCode(), ['23000', '23505'], true)
            || stripos($e->getMessage(), 'UNIQUE constraint failed') !== false
            || stripos($e->getMessage(), 'Duplicate entry') !== false;
    }

   public function updateAttendance($attendance_id, $status)
{
    try {
        $attendance = Attendance::findOrFail($attendance_id);
        $attendance->status = $status;   // ✅ correct column
        $attendance->save();
    } catch (\Exception $e) {
        throw new \Exception('Failed to update attendance. '.$e->getMessage());
    }
}


    public function prepareInput($request)
{
    $input = [];

    // ✅ Use selected date if provided (admin), else today (teacher)
    $date = isset($request['attendance_date'])
    ? Carbon::parse($request['attendance_date'])->setTime(12, 0, 0)->toDateTimeString()
    : Carbon::now()->setTime(12, 0, 0)->toDateTimeString();

    for ($i = 0; $i < sizeof($request['student_ids']); $i++) {
        $student_id = $request['student_ids'][$i];

        $input[] = [
            'status'        => isset($request['status'][$student_id]) ? $request['status'][$student_id] : 'off',
            'class_id'      => $request['class_id'],
            'student_id'    => $student_id,
            'section_id'    => $request['section_id'],
            'course_id'     => $request['course_id'],
            'session_id'    => $request['session_id'],
            'created_at'    => $date,
            'updated_at'    => $date,
        ];
    }

    return $input;
}



    public function getSectionAttendance($class_id, $section_id, $session_id, $date = null)
{
    try {
        return Attendance::with('student')
            ->where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->when($date, function ($q) use ($date) {
                $q->whereDate('created_at', $date);
            }, function ($q) {
                $q->whereDate('created_at', Carbon::today());
            })
            ->get();
    } catch (\Exception $e) {
        throw new \Exception('Failed to get attendances. ' . $e->getMessage());
    }
}


    
    public function getCourseAttendance($class_id, $course_id, $session_id, $date = null)
{
    try {
        return Attendance::with('student')
            ->where('class_id', $class_id)
            ->where('course_id', $course_id)
            ->where('session_id', $session_id)
            ->when($date, function ($q) use ($date) {
                $q->whereDate('created_at', $date);
            }, function ($q) {
                $q->whereDate('created_at', Carbon::today());
            })
            ->get();
    } catch (\Exception $e) {
        throw new \Exception('Failed to get attendances. ' . $e->getMessage());
    }
}


    public function getSectionAttendanceRange($class_id, $section_id, $session_id, $from, $to)
    {
        try {
            return Attendance::where('class_id', $class_id)
                ->where('section_id', $section_id)
                ->where('session_id', $session_id)
                ->whereDate('created_at', '>=', $from)
                ->whereDate('created_at', '<=', $to)
                ->get();
        } catch (\Exception $e) {
            throw new \Exception('Failed to get attendance range. ' . $e->getMessage());
        }
    }

    // Every attendance record for a class/section this session — used for
    // the session-wide attendance % summary (not bounded to a date range).
    public function getSectionAttendanceAll($class_id, $section_id, $session_id)
    {
        try {
            return Attendance::where('class_id', $class_id)
                ->where('section_id', $section_id)
                ->where('session_id', $session_id)
                ->get();
        } catch (\Exception $e) {
            throw new \Exception('Failed to get attendance. ' . $e->getMessage());
        }
    }

    public function getStudentAttendance($session_id, $student_id) {
        try {
            return Attendance::with(['section','course'])
                            ->where('student_id', $student_id)
                            ->where('session_id', $session_id)
                            ->orderBy('created_at', 'desc')
                            ->get();
        } catch (\Exception $e) {
            throw new \Exception('Failed to get attendances. '.$e->getMessage());
        }
    }

    public function getStudentAttendanceByDate($session_id, $student_id, $date)
    {
    return Attendance::with(['section', 'course'])
        ->where('student_id', $student_id)
        ->where('session_id', $session_id)
        ->whereDate('created_at', $date)
        ->get();
    }

}