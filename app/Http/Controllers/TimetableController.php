<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ClassSubject;
use App\Models\ClassTeacher;
use App\Models\PlanLesson;
use App\Models\PreschoolPlan;
use App\Models\Promotion;
use App\Models\Routine;
use App\Models\SubjectTeacher;
use App\Models\TimetablePeriod;
use App\Models\ClassTiming;
use App\Models\Section;
use App\Models\SchoolClass;
use App\Support\ClassTimetable;
use App\Traits\SchoolSession;
use App\Interfaces\SchoolClassInterface;
use App\Interfaces\SchoolSessionInterface;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TimetableController extends Controller
{
    use SchoolSession;

    protected $schoolSessionRepository;
    protected $schoolClassRepository;

    public function __construct(
        SchoolSessionInterface $schoolSessionRepository,
        SchoolClassInterface $schoolClassRepository
    ) {
        $this->middleware('auth');
        $this->schoolSessionRepository = $schoolSessionRepository;
        $this->schoolClassRepository   = $schoolClassRepository;
    }

    /**
     * Timetable editor.
     *  - Admin: every class-section (overview list + editor), and the school
     *    default period template.
     *  - Class Teacher: only their own class-section(s).
     * Each class-section has its own period schedule; editing it never
     * affects another class.
     */
    public function edit(Request $request)
    {
        $user = auth()->user();
        if (!in_array($user->role, ['admin', 'teacher'])) {
            abort(403);
        }

        $session_id = $this->getSchoolCurrentSession();
        $class_id   = $request->query('class_id');
        $section_id = $request->query('section_id');

        // Which class-sections may this user edit?
        $editable = $this->editableSections($user, $session_id);
        if ($user->role === 'teacher' && $editable->isEmpty()) {
            abort(403, 'Only a Class Teacher can edit the timetable.');
        }

        if ($class_id && $section_id) {
            if (!$this->canEditClass($user, $class_id, $section_id, $session_id)) {
                abort(403, 'You can only edit the timetable for your own class.');
            }
        } elseif ($editable->count() === 1) {
            $class_id   = $editable->first()->class_id;
            $section_id = $editable->first()->id;
        }

        $overview = ClassTimetable::progress($editable, $session_id);

        $days          = ClassTimetable::DAYS;
        $classSubjects = collect();
        $grid          = [];
        $periodsByDay  = [];
        $customDays    = [];
        $classPeriods  = collect();
        $current       = null;
        $copySources   = collect();

        if ($class_id && $section_id) {
            $current = $overview->first(fn ($o) => (int) $o->class_id === (int) $class_id && (int) $o->section_id === (int) $section_id)
                ?? ClassTimetable::progress(Section::with('schoolClass')->where('id', $section_id)->get(), $session_id)->first();

            $classSubjects = ClassSubject::with('subject')
                ->where('class_id', $class_id)
                ->where('session_id', $session_id)
                ->get();

            $routines = Routine::where('class_id', $class_id)
                ->where('section_id', $section_id)
                ->where('session_id', $session_id)
                ->get();
            foreach ($routines as $routine) {
                if ($routine->period_id) {
                    $grid[$routine->weekday][$routine->period_id] = $routine->course_id;
                }
            }

            foreach (array_keys($days) as $weekday) {
                $periodsByDay[$weekday] = ClassTimetable::periodsForDay($class_id, $section_id, $session_id, $weekday);
                if (ClassTimetable::hasCustomDay($class_id, $section_id, $session_id, $weekday)) {
                    $customDays[] = $weekday;
                }
            }
            // Custom timings → the class's own every-day periods; otherwise the school default.
            $classPeriods = $current->custom_timings
                ? ClassTimetable::classSet($class_id, $section_id, $session_id, 0)
                : TimetablePeriod::schoolTemplate()->where('weekday', 0)->orderBy('sort_order')->get();

            // Any other class-section of this session can be a copy source.
            $copySources = Section::with('schoolClass')->where('session_id', $session_id)->get()
                ->reject(fn ($sec) => (int) $sec->id === (int) $section_id)
                ->sortBy(fn ($sec) => sprintf('%05d-%s', $sec->class_id, $sec->section_name))
                ->values();
        }

        return view('timetable.edit', [
            'overview'       => $overview,
            'current'        => $current,
            'class_id'       => $class_id,
            'section_id'     => $section_id,
            'session_id'     => $session_id,
            'classSubjects'  => $classSubjects,
            'grid'           => $grid,
            'periodsByDay'   => $periodsByDay,
            'customDays'     => $customDays,
            'classPeriods'   => $classPeriods,
            'copySources'    => $copySources,
            'schoolPeriods'  => TimetablePeriod::schoolTemplate()->where('weekday', 0)->orderBy('sort_order')->get(),
            'isAdmin'        => $user->role === 'admin',
            'days'           => $days,
            'active_day'     => (int) $request->query('active_day', 1),
            'open_periods'   => (bool) $request->query('periods'),
        ]);
    }

    /**
     * Save one day's subject slots for a class-section.
     * POST: class_id, section_id, session_id, weekday, slots[period_id] = class_subject_id
     */
    public function save(Request $request)
    {
        $user = auth()->user();
        if (!in_array($user->role, ['admin', 'teacher'])) {
            abort(403);
        }

        $request->validate([
            'class_id'   => 'required|integer',
            'section_id' => 'required|integer',
            'weekday'    => 'required|integer|min:1|max:5',
            'slots'      => 'nullable|array',
        ]);

        $class_id   = $request->input('class_id');
        $section_id = $request->input('section_id');
        $session_id = $request->input('session_id') ?: $this->getSchoolCurrentSession();
        $weekday    = (int) $request->input('weekday');

        if (!$this->canEditClass($user, $class_id, $section_id, $session_id)) {
            abort(403, 'You can only edit the timetable for your assigned class.');
        }

        // Only periods of THIS class's schedule on THIS day, and only subjects of THIS class.
        $validPeriodIds = ClassTimetable::periodsForDay($class_id, $section_id, $session_id, $weekday)
            ->reject(fn ($p) => $p->is_break)
            ->pluck('id')->map(fn ($id) => (int) $id)->flip();
        $validSubjectIds = ClassSubject::where('class_id', $class_id)->where('session_id', $session_id)
            ->pluck('id')->map(fn ($id) => (int) $id)->flip();

        DB::transaction(function () use ($request, $class_id, $section_id, $session_id, $weekday, $validPeriodIds, $validSubjectIds) {
            Routine::where('class_id', $class_id)
                ->where('section_id', $section_id)
                ->where('session_id', $session_id)
                ->where('weekday', $weekday)
                ->delete();

            foreach ($request->input('slots', []) as $period_id => $class_subject_id) {
                if (empty($class_subject_id)) continue;
                if (!$validPeriodIds->has((int) $period_id) || !$validSubjectIds->has((int) $class_subject_id)) continue;

                Routine::create([
                    'class_id'   => $class_id,
                    'section_id' => $section_id,
                    'session_id' => $session_id,
                    'weekday'    => $weekday,
                    'period_id'  => $period_id,
                    'course_id'  => $class_subject_id,
                    'start'      => '',
                    'end'        => '',
                ]);
            }
        });

        return redirect()->route('timetable.edit', [
            'class_id'   => $class_id,
            'section_id' => $section_id,
            'active_day' => $weekday,
        ])->with('status', (ClassTimetable::DAYS[$weekday] ?? 'Day') . ' timetable saved.');
    }

    /**
     * Full-week read-only grid for a class-section.
     */
    public function show(Request $request)
    {
        $user = auth()->user();
        if (!in_array($user->role, ['admin', 'teacher'])) abort(403);

        $session_id = $this->getSchoolCurrentSession();
        $class_id   = $request->query('class_id');
        $section_id = $request->query('section_id');

        // For teachers, auto-select their CT class if no params provided —
        // only when unambiguous (a teacher may be CT for more than one class).
        if ($user->role === 'teacher' && (!$class_id || !$section_id)) {
            $ctAssignments = ClassTeacher::where('teacher_id', $user->id)
                ->where('session_id', $session_id)
                ->get();
            if ($ctAssignments->count() === 1) {
                $class_id   = $class_id   ?: $ctAssignments->first()->class_id;
                $section_id = $section_id ?: $ctAssignments->first()->section_id;
            }
        }

        $routines = Routine::with(['period', 'course.subject'])
            ->where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->get();

        $grid = [];
        foreach ($routines as $routine) {
            if ($routine->period_id) {
                $grid[$routine->weekday][$routine->period_id] = $routine;
            }
        }

        $layout = ClassTimetable::weekLayout($class_id, $section_id, $session_id);

        return view('timetable.show', [
            'grid'          => $grid,
            'allPeriods'    => $layout['allPeriods'],
            'periodIdMap'   => $layout['periodIdMap'],
            'periodObjMap'  => $layout['periodObjMap'],
            'customDays'    => $layout['customDays'],
            'classLabel'    => optional(SchoolClass::find($class_id))->class_name,
            'sectionLabel'  => optional(Section::find($section_id))->section_name,
            'class_id'      => $class_id,
            'section_id'    => $section_id,
            'canEdit'       => $class_id && $section_id && $this->canEditClass($user, $class_id, $section_id, $session_id),
        ]);
    }

    /**
     * Teacher: own timetable across all assigned classes — day tabs.
     */
    public function teacherView(Request $request)
    {
        $user = auth()->user();
        if ($user->role !== 'teacher' && $user->role !== 'admin') {
            abort(403);
        }

        // Admin can view any teacher's timetable via ?teacher_id=
        $teacherId = $user->id;
        $viewingTeacher = null;
        if ($user->role === 'admin' && $request->query('teacher_id')) {
            $teacherId = (int) $request->query('teacher_id');
            $viewingTeacher = \App\Models\User::find($teacherId);
        }

        $session_id = $this->getSchoolCurrentSession();

        $assignments = SubjectTeacher::with(['subject', 'schoolClass', 'section'])
            ->where('teacher_id', $teacherId)
            ->where('session_id', $session_id)
            ->get();

        $classSubjectIds = [];
        foreach ($assignments as $assignment) {
            $cs = ClassSubject::where('class_id', $assignment->class_id)
                ->where('subject_id', $assignment->subject_id)
                ->where('session_id', $session_id)
                ->first();
            if ($cs) {
                $classSubjectIds[] = $cs->id;
            }
        }

        $routines = collect();
        if (!empty($classSubjectIds)) {
            $routines = Routine::with(['period', 'course.subject', 'schoolClass', 'section'])
                ->whereIn('course_id', $classSubjectIds)
                ->where('session_id', $session_id)
                ->get();
        }

        $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday'];

        // The teacher's classes may run on different timings, so each day's
        // rows are built by time (see ClassTimetable::teacherDay).
        $grid = [];
        $periodsByDay = [];
        foreach (array_keys($days) as $weekday) {
            [$rows, $dayGrid] = ClassTimetable::teacherDay($routines->where('weekday', $weekday), $weekday);
            $periodsByDay[$weekday] = $rows;
            $grid[$weekday] = $dayGrid;
        }

        // Find the next school day (Mon–Fri), skipping weekends
        $nextSchoolDay = Carbon::today()->addDay();
        while ($nextSchoolDay->isWeekend()) {
            $nextSchoolDay->addDay();
        }
        $nextSchoolDayWeekday = $nextSchoolDay->isoWeekday();

        // Plans pinned to the next school day (scheduled_date matches)
        $nextDayPlans = PlanLesson::where('teacher_id', $teacherId)
            ->where('scheduled_date', $nextSchoolDay->toDateString())
            ->get()
            ->keyBy(function ($p) {
                return $p->class_id . '_' . $p->section_id . '_' . $p->subject_id;
            });

        // Any plan that exists for this teacher this session (for old plans without scheduled_date)
        // Keyed by class_section_subject so we can link directly to the edit form
        $anyPlansExist = PlanLesson::where('teacher_id', $teacherId)
            ->where('session_id', $session_id)
            ->orderByDesc('updated_at')
            ->get()
            ->keyBy(function ($p) {
                return $p->class_id . '_' . $p->section_id . '_' . $p->subject_id;
            });

        // PreSchool CT plan status for the next school day — a teacher may be
        // CT for more than one pre-school class (e.g. one teacher covering
        // both Nursery and Lower KG), so show status for each of them.
        // Actual class names are "Nursery", "Lower KG", "Upper KG" — match by
        // LIKE, not exact "LKG"/"UKG" strings.
        $preschoolCtAssignments = ClassTeacher::with(['schoolClass', 'section'])
            ->where('teacher_id', $teacherId)
            ->where('session_id', $session_id)
            ->whereHas('schoolClass', function ($q) {
                $q->whereRaw('LOWER(class_name) LIKE ?', ['%nursery%'])
                  ->orWhereRaw('LOWER(class_name) LIKE ?', ['%kg%']);
            })
            ->get();

        $preschoolNextDayPlans = [];
        foreach ($preschoolCtAssignments as $assignment) {
            $preschoolNextDayPlans[$assignment->id] = PreschoolPlan::where('teacher_id', $teacherId)
                ->where('class_id', $assignment->class_id)
                ->where('section_id', $assignment->section_id)
                ->where('plan_date', $nextSchoolDay->toDateString())
                ->first();
        }

        return view('timetable.teacher', [
            'days'                   => $days,
            'grid'                   => $grid,
            'periodsByDay'           => $periodsByDay,
            'routines'               => $routines,
            'viewingTeacher'         => $viewingTeacher,
            'nextSchoolDay'          => $nextSchoolDay,
            'nextSchoolDayWeekday'   => $nextSchoolDayWeekday,
            'nextDayPlans'           => $nextDayPlans,
            'anyPlansExist'          => $anyPlansExist,
            'preschoolCtAssignments' => $preschoolCtAssignments,
            'preschoolNextDayPlans'  => $preschoolNextDayPlans,
        ]);
    }

    /**
     * Update one field of a period (AJAX). Class periods: that class's CT or
     * Admin. School template periods: Admin only.
     */
    public function periodUpdate(Request $request)
    {
        $period = TimetablePeriod::find($request->input('id'));
        if (!$period) return response()->json(['ok' => false, 'error' => 'Period not found']);
        $this->authorizePeriodScope($period->class_id, $period->section_id, $period->session_id);

        $field = $request->input('field');
        $value = $request->input('value');
        $rules = [
            'label'      => ['required', 'string', 'max:50'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time'   => ['required', 'date_format:H:i'],
            'is_break'   => ['required', 'in:0,1,true,false'],
            'sort_order' => ['required', 'integer', 'min:0'],
        ];
        if (!isset($rules[$field])) return response()->json(['ok' => false, 'error' => 'Invalid field']);

        $v = Validator::make(['value' => $value], ['value' => $rules[$field]]);
        if ($v->fails()) return response()->json(['ok' => false, 'error' => $v->errors()->first('value')]);

        if ($field === 'is_break') {
            $value = in_array($value, [1, '1', true, 'true'], true);
            // A period turned into a break can't hold a subject.
            if ($value) Routine::where('period_id', $period->id)->delete();
        }

        $period->$field = $value;
        $period->save();
        $this->touchTiming($period->class_id, $period->section_id, $period->session_id);

        return response()->json(['ok' => true]);
    }

    /** Delete a period (AJAX) — and only this class's slots in it. */
    public function periodDelete(Request $request)
    {
        $period = TimetablePeriod::find($request->input('id'));
        if (!$period) return response()->json(['ok' => false, 'error' => 'Not found']);
        $this->authorizePeriodScope($period->class_id, $period->section_id, $period->session_id);

        Routine::where('period_id', $period->id)->delete();
        $period->delete();
        $this->touchTiming($period->class_id, $period->section_id, $period->session_id);

        return response()->json(['ok' => true]);
    }

    /**
     * Add a period (AJAX). With class_id/section_id: to that class's
     * every-day schedule (weekday 0) or a customised day (1–5).
     * Without: to the school default template (Admin only).
     */
    public function periodAdd(Request $request)
    {
        $weekday = (int) $request->input('weekday', 0);
        if ($weekday < 0 || $weekday > 5) return response()->json(['ok' => false, 'error' => 'Invalid day']);

        $scope = $this->periodScopeFromRequest($request);
        $this->authorizePeriodScope($scope['class_id'], $scope['section_id'], $scope['session_id']);

        if ($scope['class_id'] && !ClassTimetable::hasOwnPeriods($scope['class_id'], $scope['section_id'], $scope['session_id'])) {
            return response()->json(['ok' => false, 'error' => 'This class follows the school default timings. Choose "Use different timings for this class" first.']);
        }

        $q = $scope['class_id']
            ? TimetablePeriod::forClass($scope['class_id'], $scope['section_id'], $scope['session_id'])
            : TimetablePeriod::schoolTemplate();
        $existing = (clone $q)->where('weekday', $weekday)->orderBy('sort_order')->get();
        $last = $existing->last();

        $start = $last ? $last->end_time : '09:00';
        $end   = Carbon::createFromFormat('H:i', $start)->addMinutes(35)->format('H:i');

        $period = TimetablePeriod::create($scope + [
            'label'      => 'Period ' . ($existing->where('is_break', false)->count() + 1),
            'start_time' => $start,
            'end_time'   => $end,
            'sort_order' => ($existing->max('sort_order') ?? 0) + 1,
            'is_break'   => false,
            'weekday'    => $weekday,
        ]);
        $this->touchTiming($scope['class_id'], $scope['section_id'], $scope['session_id']);

        return response()->json(['ok' => true, 'id' => $period->id]);
    }

    /** Remove a class's customisation for one day (AJAX); slots move back by position. */
    public function periodResetDay(Request $request)
    {
        $weekday = (int) $request->input('weekday');
        if ($weekday < 1 || $weekday > 5) return response()->json(['ok' => false, 'error' => 'Invalid day']);

        $scope = $this->periodScopeFromRequest($request);
        if (!$scope['class_id']) return response()->json(['ok' => false, 'error' => 'Class is required']);
        $this->authorizePeriodScope($scope['class_id'], $scope['section_id'], $scope['session_id']);

        ClassTimetable::resetDay($scope['class_id'], $scope['section_id'], $scope['session_id'], $weekday);

        return response()->json(['ok' => true]);
    }

    /** Give one day of a class its own schedule, starting from the class's every-day schedule (AJAX). */
    public function periodCopyDefaults(Request $request)
    {
        $weekday = (int) $request->input('weekday');
        if ($weekday < 1 || $weekday > 5) return response()->json(['ok' => false, 'error' => 'Invalid day']);

        $scope = $this->periodScopeFromRequest($request);
        if (!$scope['class_id']) return response()->json(['ok' => false, 'error' => 'Class is required']);
        $this->authorizePeriodScope($scope['class_id'], $scope['section_id'], $scope['session_id']);

        if (!ClassTimetable::hasOwnPeriods($scope['class_id'], $scope['section_id'], $scope['session_id'])) {
            return response()->json(['ok' => false, 'error' => 'This class follows the school default timings. Choose "Use different timings for this class" first.']);
        }
        if (ClassTimetable::hasCustomDay($scope['class_id'], $scope['section_id'], $scope['session_id'], $weekday)) {
            return response()->json(['ok' => false, 'error' => 'This day already has its own schedule']);
        }

        ClassTimetable::customiseDay($scope['class_id'], $scope['section_id'], $scope['session_id'], $weekday);
        $this->touchTiming($scope['class_id'], $scope['section_id'], $scope['session_id']);

        return response()->json(['ok' => true]);
    }

    /**
     * Give a class its own timings (copy of the school default to edit).
     * A reason is required for Class 1–8; optional for Nursery / LKG / UKG.
     * Also used to update the reason of a class that already has custom timings.
     */
    public function classCustom(Request $request)
    {
        [$class_id, $section_id, $session_id] = $this->classFromRequest($request);
        $this->validateReason($request, $class_id);

        $wasCustom = ClassTimetable::hasOwnPeriods($class_id, $section_id, $session_id);
        if (!$wasCustom) {
            ClassTimetable::materialize($class_id, $section_id, $session_id);
        }
        $this->saveTiming($class_id, $section_id, $session_id, $request->input('reason'));

        return redirect()->route('timetable.edit', ['class_id' => $class_id, 'section_id' => $section_id, 'periods' => 1])
            ->with('status', $wasCustom
                ? 'Reason for custom timings updated.'
                : 'This class now has its own timings — edit them below. Admin will see the note on their dashboard.');
    }

    /** Put a class back on the school default timings. */
    public function classDefault(Request $request)
    {
        [$class_id, $section_id, $session_id] = $this->classFromRequest($request);

        ClassTimetable::useSchoolDefault($class_id, $section_id, $session_id);

        return redirect()->route('timetable.edit', ['class_id' => $class_id, 'section_id' => $section_id])
            ->with('status', 'This class now follows the school default timings again. Subjects were kept in the same period positions.');
    }

    /**
     * Use the same timings as another class. If that class follows the
     * school default, this class goes back to the default too.
     */
    public function periodCopyFrom(Request $request)
    {
        $request->validate(['source' => 'required']);
        [$class_id, $section_id, $session_id] = $this->classFromRequest($request);

        $src = Section::with('schoolClass')->where('session_id', $session_id)->find((int) $request->input('source'));
        if (!$src) {
            return back()->withError('Please choose a class to copy from.');
        }
        $srcLabel = trim(optional($src->schoolClass)->class_name . ' ' . $src->section_name);

        if (!ClassTimetable::hasOwnPeriods($src->class_id, $src->id, $session_id)) {
            ClassTimetable::useSchoolDefault($class_id, $section_id, $session_id);
            return redirect()->route('timetable.edit', ['class_id' => $class_id, 'section_id' => $section_id])
                ->with('status', $srcLabel . ' follows the school default timings, so this class now does too.');
        }

        $this->validateReason($request, $class_id);

        ClassTimetable::copySchedule(
            ['class_id' => $class_id, 'section_id' => $section_id, 'session_id' => $session_id],
            ['class_id' => $src->class_id, 'section_id' => $src->id, 'session_id' => $session_id]
        );
        $this->saveTiming($class_id, $section_id, $session_id,
            trim('Same timings as ' . $srcLabel . '. ' . (string) $request->input('reason')));

        return redirect()->route('timetable.edit', ['class_id' => $class_id, 'section_id' => $section_id, 'periods' => 1])
            ->with('status', 'Timings copied from ' . $srcLabel . '. Subjects already entered were kept where the same period exists.');
    }

    /** [class_id, section_id, session_id] from a POST, after checking the user may edit that class. */
    private function classFromRequest(Request $request): array
    {
        $request->validate(['class_id' => 'required|integer', 'section_id' => 'required|integer']);
        $session_id = $this->getSchoolCurrentSession();
        $class_id   = (int) $request->input('class_id');
        $section_id = (int) $request->input('section_id');

        if (!$this->canEditClass(auth()->user(), $class_id, $section_id, $session_id)) {
            abort(403, 'You can only edit the timetable for your own class.');
        }
        return [$class_id, $section_id, $session_id];
    }

    private function validateReason(Request $request, $classId): void
    {
        $preprimary = ClassTimetable::isPrePrimary(optional(SchoolClass::find($classId))->class_name);
        $request->validate(
            ['reason' => $preprimary ? 'nullable|string|max:500' : 'required|string|min:5|max:500'],
            ['reason.required' => 'Please give a reason — classes 1–8 normally follow the school timings, so Admin needs to know why this class is different.',
             'reason.min'      => 'Please give a short reason (at least a few words).']
        );
    }

    private function saveTiming($classId, $sectionId, $sessionId, $reason): void
    {
        ClassTiming::updateOrCreate(
            ['class_id' => $classId, 'section_id' => $sectionId, 'session_id' => $sessionId],
            ['reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null, 'set_by' => auth()->id()]
        );
    }

    /** Record who last changed a class's custom timings (school default: nothing to record). */
    private function touchTiming($classId, $sectionId, $sessionId): void
    {
        if ($classId === null) return;
        $t = ClassTiming::firstOrNew(['class_id' => $classId, 'section_id' => $sectionId, 'session_id' => $sessionId]);
        $t->set_by = auth()->id();
        $t->touch();
        $t->save();
    }

    // ── access helpers ────────────────────────────────────────────────────

    private function canEditClass($user, $classId, $sectionId, $sessionId): bool
    {
        if ($user->role === 'admin') {
            return Section::where('id', $sectionId)->where('class_id', $classId)->exists();
        }
        if ($user->role !== 'teacher') {
            return false;
        }
        return ClassTeacher::where('teacher_id', $user->id)
            ->where('session_id', $sessionId)
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->exists();
    }

    /** Abort unless the user may edit periods in this scope (null class = school template → Admin only). */
    private function authorizePeriodScope($classId, $sectionId, $sessionId): void
    {
        $user = auth()->user();
        if ($classId === null) {
            if ($user->role !== 'admin') {
                abort(403, 'Only Admin can change the school default period schedule.');
            }
            return;
        }
        if (!$this->canEditClass($user, $classId, $sectionId, $sessionId)) {
            abort(403, 'You can only change the periods of your own class.');
        }
    }

    private function periodScopeFromRequest(Request $request): array
    {
        if ($request->filled('class_id') && $request->filled('section_id')) {
            return [
                'class_id'   => (int) $request->input('class_id'),
                'section_id' => (int) $request->input('section_id'),
                'session_id' => $this->getSchoolCurrentSession(),
            ];
        }
        return ['class_id' => null, 'section_id' => null, 'session_id' => null];
    }

    /** Class-sections this user may edit, with class loaded. */
    private function editableSections($user, $sessionId)
    {
        $q = Section::with('schoolClass')->where('session_id', $sessionId);
        if ($user->role !== 'admin') {
            $mine = ClassTeacher::where('teacher_id', $user->id)->where('session_id', $sessionId)->pluck('section_id');
            $q->whereIn('id', $mine);
        }
        return $q->get()->sortBy(fn ($sec) => sprintf('%05d-%s', $sec->class_id, $sec->section_name))->values();
    }

    /**
     * Student: view own class timetable — day tabs.
     */
    public function studentView(Request $request)
    {
        $user = auth()->user();
        if ($user->role !== 'student' && $user->role !== 'admin') {
            abort(403);
        }

        $session_id = $this->getSchoolCurrentSession();

        $promotion = Promotion::with(['section', 'schoolClass'])
            ->where('student_id', $user->id)
            ->where('session_id', $session_id)
            ->first();

        $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday'];

        if (!$promotion) {
            return view('timetable.student', [
                'promotion'    => null,
                'days'         => $days,
                'grid'         => [],
                'periodsByDay' => [],
                'error'        => 'Your class assignment is not set up yet.',
            ]);
        }

        $routines = Routine::with(['period', 'course.subject'])
            ->where('class_id', $promotion->class_id)
            ->where('section_id', $promotion->section_id)
            ->where('session_id', $session_id)
            ->get();

        $grid = [];
        foreach ($routines as $routine) {
            if ($routine->period_id) {
                $grid[$routine->weekday][$routine->period_id] = $routine;
            }
        }

        $layout = ClassTimetable::weekLayout($promotion->class_id, $promotion->section_id, $session_id);
        $allPeriods   = $layout['allPeriods'];
        $periodIdMap  = $layout['periodIdMap'];
        $periodObjMap = $layout['periodObjMap'];

        return view('timetable.student', [
            'promotion'    => $promotion,
            'days'         => $days,
            'grid'         => $grid,
            'allPeriods'   => $allPeriods,
            'periodIdMap'  => $periodIdMap,
            'periodObjMap' => $periodObjMap,
            'error'        => null,
        ]);
    }
}
