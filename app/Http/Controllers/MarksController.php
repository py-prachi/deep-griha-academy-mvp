<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Traits\SchoolSession;
use App\Models\Subject;
use App\Models\ClassSubject;
use App\Models\ClassTeacher;
use App\Models\SubjectTeacher;
use App\Models\StudentTermMark;
use App\Models\MarkExamDate;
use App\Models\ReportCardPublished;
use App\Models\StudentObservation;
use App\Support\RichText;
use App\Repositories\PromotionRepository;
use App\Http\Controllers\PrePrimaryController;
use App\Interfaces\SchoolSessionInterface;
use App\Interfaces\SchoolClassInterface;
use App\Interfaces\SectionInterface;
use Carbon\Carbon;

class MarksController extends Controller
{
    use SchoolSession;

    protected $schoolSessionRepository;
    protected $schoolClassRepository;
    protected $sectionRepository;

    // Default display labels for each component, shared by every class group unless
    // a group overrides one in its own 'labels' key below (see CLASS_GROUP_CONFIG).
    const DEFAULT_COMPONENT_LABELS = [
        'oral_internal'     => 'Oral',
        'activity_internal' => 'Activity',
        'test'              => 'Test',
        'hw'                => 'HW',
        'oral_written'      => 'Oral',
        'activity_written'  => 'Activity',
        'writing'           => 'Writing',
    ];

    // Max marks per component per class group
    // Key: class_group (derived from class_name number)
    // Components: oral_internal, activity_internal, test, hw, oral_written, activity_written, writing
    // An optional 'labels' key overrides DEFAULT_COMPONENT_LABELS for just that group —
    // see componentLabels() below. Omit it entirely to use the defaults unchanged.
    const CLASS_GROUP_CONFIG = [
        // CR (2026-10): Class 1-2 written-side relabeled Oral/Project/Written, internal
        // and written weightings rebalanced 70/30 instead of 50/50. Scoped to this group
        // only — 3-4/5-6/7-8 are untouched.
        '1-2' => [
            'oral_internal'      => 20,
            'activity_internal'  => 15,
            'test'               => 15,
            'hw'                 => 20,
            'internal_max'       => 70,
            'oral_written'       => 5,
            'activity_written'   => 5,
            'writing'            => 20,
            'written_max'        => 30,
            'grand_max'          => 100,
            'labels'             => [
                'activity_written' => 'Project',
                'writing'           => 'Written',
            ],
        ],
        '3-4' => [
            'oral_internal'      => 15,
            'activity_internal'  => 15,
            'test'               => 15,
            'hw'                 => 15,
            'internal_max'       => 60,
            'oral_written'       => 5,
            'activity_written'   => 5,
            'writing'            => 30,
            'written_max'        => 40,
            'grand_max'          => 100,
        ],
        '5-6' => [
            'oral_internal'      => 15,
            'activity_internal'  => 10,
            'test'               => 15,
            'hw'                 => 10,
            'internal_max'       => 50,
            'oral_written'       => 5,
            'activity_written'   => 5,
            'writing'            => 40,
            'written_max'        => 50,
            'grand_max'          => 100,
        ],
        '7-8' => [
            'oral_internal'      => 5,
            'activity_internal'  => 10,
            'test'               => 15,
            'hw'                 => 10,
            'internal_max'       => 40,
            'oral_written'       => 5,
            'activity_written'   => 5,
            'writing'            => 50,
            'written_max'        => 60,
            'grand_max'          => 100,
        ],
    ];

    // Component-breakdown mark types: a fixed set of named marks that sum to a total,
    // with an auto-derived grade and a remark — same breakdown for every class, unlike
    // CLASS_GROUP_CONFIG above. Each field maps onto an existing student_term_marks
    // column so no per-type table is needed (oral_internal/activity_internal/test/hw
    // are otherwise only used by the 'marks' type's internal-assessment columns).
    const COMPONENT_GRADING_TYPES = [
        'oral_practical_project' => [
            'label'     => 'Oral / Practical / Project',
            'abbr'      => 'O/P/P',
            'grand_max' => 100,
            'fields'    => [
                'oral'      => ['label' => 'Oral',      'max' => 30, 'column' => 'oral_internal'],
                'practical' => ['label' => 'Practical', 'max' => 40, 'column' => 'activity_internal'],
                'project'   => ['label' => 'Project',   'max' => 30, 'column' => 'test'],
            ],
        ],
        // Agriculture: Oral/Practical/Overall Observation/Homework, matching the
        // school's existing Agriculture marks register.
        'oral_practical_obs_hw' => [
            'label'     => 'Oral / Practical / Overall Observation / Homework',
            'abbr'      => 'O/P/Ob/HW',
            'grand_max' => 100,
            'fields'    => [
                'oral'                => ['label' => 'Oral',                'max' => 10, 'column' => 'oral_internal'],
                'practical'           => ['label' => 'Practical',           'max' => 50, 'column' => 'activity_internal'],
                'overall_observation' => ['label' => 'Overall Observation', 'max' => 30, 'column' => 'test'],
                'homework'            => ['label' => 'Homework',            'max' => 10, 'column' => 'hw'],
            ],
        ],
    ];

    // Grading scale
    const GRADE_SCALE = [
        ['min' => 91, 'max' => 100, 'grade' => 'A1'],
        ['min' => 81, 'max' => 90,  'grade' => 'A2'],
        ['min' => 71, 'max' => 80,  'grade' => 'B1'],
        ['min' => 61, 'max' => 70,  'grade' => 'B2'],
        ['min' => 51, 'max' => 60,  'grade' => 'C1'],
        ['min' => 41, 'max' => 50,  'grade' => 'C2'],
        ['min' => 33, 'max' => 40,  'grade' => 'D'],
        ['min' => 0,  'max' => 32,  'grade' => 'E'],
    ];

    public function __construct(
        SchoolSessionInterface $schoolSessionRepository,
        SchoolClassInterface $schoolClassRepository,
        SectionInterface $sectionRepository
    ) {
        $this->schoolSessionRepository = $schoolSessionRepository;
        $this->schoolClassRepository   = $schoolClassRepository;
        $this->sectionRepository       = $sectionRepository;

        $this->middleware(function ($request, $next) {
            if (!in_array(auth()->user()->role, ['admin', 'teacher'])) {
                abort(403);
            }
            return $next($request);
        })->except(['reportCard']);
    }

    /**
     * Derive class group key from class name.
     * e.g. "Class 1", "Std 2", "1" → '1-2'
     */
    public static function getClassGroup($class_name)
    {
        preg_match('/(\d+)/', $class_name, $m);
        $n = isset($m[1]) ? (int)$m[1] : 0;
        if ($n >= 1 && $n <= 2) return '1-2';
        if ($n >= 3 && $n <= 4) return '3-4';
        if ($n >= 5 && $n <= 6) return '5-6';
        if ($n >= 7 && $n <= 8) return '7-8';
        return '7-8'; // fallback
    }

    /**
     * Display labels for the 7 "marks"-type components, for a given class group.
     * Starts from DEFAULT_COMPONENT_LABELS and overrides only what that group's
     * CLASS_GROUP_CONFIG['labels'] specifies — so adding/removing a group's override
     * never affects any other group.
     */
    public static function componentLabels($classGroup)
    {
        $overrides = self::CLASS_GROUP_CONFIG[$classGroup]['labels'] ?? [];
        return array_merge(self::DEFAULT_COMPONENT_LABELS, $overrides);
    }

    public static function calcGrade($percentage)
    {
        foreach (self::GRADE_SCALE as $row) {
            if ($percentage >= $row['min'] && $percentage <= $row['max']) {
                return $row['grade'];
            }
        }
        return 'E';
    }

    /**
     * Subject teacher: select subject + class + section + term to enter marks.
     * Admin: can select any combination.
     */
    public function index(Request $request)
    {
        $session_id = $this->getSchoolCurrentSession();
        $user       = auth()->user();

        $ct = null;
        $assignedSubjects = collect();
        $subjectAssignments = collect(); // for subject teachers: subject→class/section map

        if ($user->role === 'teacher') {
            // Check if CT
            $ct = ClassTeacher::with(['schoolClass', 'section'])
                ->where('teacher_id', $user->id)
                ->where('session_id', $session_id)
                ->first();

            // Subject teacher assignments (always load — teacher may be BOTH CT and subject teacher)
            $subjectRows = SubjectTeacher::with(['subject', 'schoolClass', 'section'])
                ->where('teacher_id', $user->id)
                ->where('session_id', $session_id)
                ->get();

            // Build subject assignments map for subject-teacher classes
            foreach ($subjectRows as $row) {
                if (!$subjectAssignments->has($row->subject_id)) {
                    $subjectAssignments->put($row->subject_id, collect());
                }
                $className   = $row->schoolClass ? $row->schoolClass->class_name : 'Class';
                $sectionName = $row->section     ? $row->section->section_name    : '';
                $subjectAssignments->get($row->subject_id)->push([
                    'class_id'   => $row->class_id,
                    'section_id' => $row->section_id,
                    'label'      => $className . ' — ' . $sectionName,
                ]);
            }

            if ($ct) {
                // CT subjects: all subjects for their class
                $ctSubjects = ClassSubject::with('subject')
                    ->where('class_id', $ct->class_id)
                    ->where('session_id', $session_id)
                    ->get()
                    ->pluck('subject')
                    ->filter()
                    ->sortBy('sort_order')
                    ->values();

                // Subject-teacher subjects for OTHER classes (exclude CT class)
                $otherSubjectRows = $subjectRows->filter(function ($r) use ($ct) {
                    return $r->class_id != $ct->class_id;
                });
                $otherSubjects = $otherSubjectRows->pluck('subject')->unique('id')->filter()->sortBy('sort_order')->values();

                $assignedSubjects = $ctSubjects; // primary list for CT panel
            } else {
                // Pure subject teacher
                $assignedSubjects = $subjectRows->pluck('subject')->unique('id')->filter()->sortBy('sort_order')->values();
                $ct = null;
                $otherSubjects = collect();
            }
        } else {
            $assignedSubjects = Subject::where('is_active', true)->orderBy('sort_order')->get();
            $otherSubjects    = collect();
        }

        $allClasses = $this->schoolClassRepository->getAllBySession($session_id);
        // Exclude pre-primary classes from the marks entry selector (they have their own flow)
        $classes = $allClasses->filter(function ($c) {
            return PrePrimaryController::getPrePrimaryType($c->class_name) === null;
        })->values();

        // Subject IDs the CT is also assigned to teach in their own class (can enter, not just view)
        $ctEditableSubjectIds = [];
        if ($ct && isset($subjectRows)) {
            $ctEditableSubjectIds = $subjectRows
                ->filter(fn($r) => $r->class_id == $ct->class_id)
                ->pluck('subject_id')
                ->toArray();
        }

        return view('marks.index', [
            'subjects'              => $assignedSubjects,
            'classes'               => $classes,
            'session_id'            => $session_id,
            'ct'                    => $ct,
            'subjectAssignments'    => $subjectAssignments,
            'otherSubjects'         => $otherSubjects ?? collect(),
            'userRole'              => $user->role,
            'ctEditableSubjectIds'  => $ctEditableSubjectIds,
        ]);
    }

    /**
     * Mark entry form: subject + class + section + term selected.
     */
    public function entry(Request $request)
    {
        $session_id = $this->getSchoolCurrentSession();
        $user       = auth()->user();

        $subject_id = $request->query('subject_id');
        $class_id   = $request->query('class_id');
        $section_id = $request->query('section_id');
        $term       = $request->query('term', 1);

        if (!$subject_id || !$class_id || !$section_id) {
            return redirect()->route('marks.index');
        }

        // Redirect pre-primary classes to their own entry page
        $entryClass = $this->schoolClassRepository->findById($class_id);
        if ($entryClass && PrePrimaryController::getPrePrimaryType($entryClass->class_name)) {
            return redirect()->route('preprimary.entry', [
                'class_id'   => $class_id,
                'section_id' => $section_id,
                'term'       => $request->query('term', 1),
            ]);
        }

        // Only the assigned subject teacher can edit; admin and CT are view-only
        $readOnly = false;
        if ($user->role === 'admin') {
            $readOnly = true;
        } elseif ($user->role === 'teacher') {
            $isSubjectTeacher = SubjectTeacher::where('teacher_id', $user->id)
                ->where('subject_id', $subject_id)
                ->where('class_id', $class_id)
                ->where('section_id', $section_id)
                ->where('session_id', $session_id)
                ->exists();

            if (!$isSubjectTeacher) {
                $isCT = ClassTeacher::where('teacher_id', $user->id)
                    ->where('class_id', $class_id)
                    ->where('section_id', $section_id)
                    ->where('session_id', $session_id)
                    ->exists();
                if (!$isCT) {
                    abort(403, 'You are not assigned to this subject for this class.');
                }
                $readOnly = true; // CT can view but not edit
            }
        }

        $subject    = Subject::findOrFail($subject_id);
        $schoolClass = $this->schoolClassRepository->findById($class_id);
        $section    = $this->sectionRepository->findById($section_id);

        $classGroup = self::getClassGroup($schoolClass->class_name);
        $config     = isset(self::COMPONENT_GRADING_TYPES[$subject->mark_type])
            ? self::COMPONENT_GRADING_TYPES[$subject->mark_type]
            : self::CLASS_GROUP_CONFIG[$classGroup];
        $labels     = self::componentLabels($classGroup);

        // Students in this class/section, sorted by roll number ascending
        $promotionRepository = new PromotionRepository();
        $promotions = $promotionRepository->getAllActive($session_id, $class_id, $section_id)->sortBy('roll_number')->values();

        // Existing marks keyed by student_id
        $existingMarks = StudentTermMark::where('subject_id', $subject_id)
            ->where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->where('term', $term)
            ->get()
            ->keyBy('student_id');

        // Existing exam dates keyed by component
        $existingDates = MarkExamDate::where('subject_id', $subject_id)
            ->where('class_id', $class_id)
            ->where('session_id', $session_id)
            ->where('term', $term)
            ->get()
            ->keyBy('component');

        return view('marks.entry', [
            'subject'       => $subject,
            'schoolClass'   => $schoolClass,
            'section'       => $section,
            'term'          => $term,
            'session_id'    => $session_id,
            'config'        => $config,
            'labels'        => $labels,
            'promotions'    => $promotions,
            'existingMarks' => $existingMarks,
            'existingDates' => $existingDates,
            'readOnly'      => $readOnly,
        ]);
    }

    /**
     * Save marks for a subject + class + section + term.
     */
    public function store(Request $request)
    {
        $session_id = $this->getSchoolCurrentSession();
        $user       = auth()->user();

        $subject_id = $request->input('subject_id');
        $class_id   = $request->input('class_id');
        $section_id = $request->input('section_id');
        $term       = $request->input('term');

        // Only the assigned subject teacher can save marks — admin and CT are view-only
        $isSubjectTeacher = SubjectTeacher::where('teacher_id', $user->id)
            ->where('subject_id', $subject_id)
            ->where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->exists();
        if (!$isSubjectTeacher) {
            abort(403, 'Only the assigned subject teacher can save marks.');
        }

        $subject     = Subject::findOrFail($subject_id);
        $schoolClass = $this->schoolClassRepository->findById($class_id);
        $classGroup  = self::getClassGroup($schoolClass->class_name);
        $config      = isset(self::COMPONENT_GRADING_TYPES[$subject->mark_type])
            ? self::COMPONENT_GRADING_TYPES[$subject->mark_type]
            : self::CLASS_GROUP_CONFIG[$classGroup];

        // Save exam dates (one per component, shared across all students)
        $examDates = $request->input('exam_dates', []);
        $dateComponents = $subject->mark_type === 'marks'
            ? ['oral_internal', 'activity_internal', 'test', 'hw', 'oral_written', 'activity_written', 'writing']
            : ['exam'];

        foreach ($dateComponents as $component) {
            $dateKey = [
                'subject_id' => $subject_id,
                'class_id'   => $class_id,
                'session_id' => $session_id,
                'term'       => $term,
                'component'  => $component,
            ];
            if (!empty($examDates[$component])) {
                MarkExamDate::updateOrCreate($dateKey, ['exam_date' => $examDates[$component]]);
            } elseif (array_key_exists($component, $examDates)) {
                // The date box was sent empty: the teacher cleared it.
                MarkExamDate::where($dateKey)->delete();
            }
        }

        $marks_data = $request->input('marks', []);

        // A row the teacher has emptied completely (no marks, no Absent tick,
        // no grade/remark) means "not entered": remove anything saved before.
        // Without this, unticking a stray Absent or clearing a wrongly entered
        // row was silently ignored and the old marks stayed on the report card.
        // (A row that was never filled in has nothing saved, so this is a no-op.)
        $clearStudent = function ($student_id) use ($subject_id, $session_id, $term, $class_id, $section_id) {
            StudentTermMark::where('student_id', $student_id)
                ->where('subject_id', $subject_id)
                ->where('session_id', $session_id)
                ->where('term', $term)
                ->where('class_id', $class_id)
                ->where('section_id', $section_id)
                ->delete();
        };

        foreach ($marks_data as $student_id => $row) {
            $grade = $row['grade'] ?? null; // for grade_only subjects

            if ($subject->mark_type === 'marks') {
                // Per-component absent flags: marks[student_id][absent][test] = 1
                $absentFlags = isset($row['absent']) && is_array($row['absent']) ? $row['absent'] : [];
                $absentComponents = array_keys(array_filter($absentFlags));

                // For absent components: value = 0. For present: use submitted value.
                $allComponents = ['oral_internal','activity_internal','test','hw','oral_written','activity_written','writing'];
                $vals = [];
                foreach ($allComponents as $comp) {
                    if (in_array($comp, $absentComponents)) {
                        $vals[$comp] = 0;
                    } else {
                        $raw = isset($row[$comp]) && $row[$comp] !== '' ? (float)$row[$comp] : null;
                        // Clamp to the configured max so an out-of-range submission can't
                        // push the percentage past 100% (which would flip calcGrade() to 'E').
                        $vals[$comp] = $raw !== null ? max(0, min($raw, $config[$comp])) : null;
                    }
                }

                // Nothing entered and no absent flags: not marked (clears an emptied row)
                $hasAnyValue = !empty($absentComponents) || count(array_filter($vals, function($v) { return $v !== null; })) > 0;
                if (!$hasAnyValue) {
                    $clearStudent($student_id);
                    continue;
                }

                $internal = ($vals['oral_internal'] ?? 0) + ($vals['activity_internal'] ?? 0)
                          + ($vals['test'] ?? 0) + ($vals['hw'] ?? 0);
                $written  = ($vals['oral_written'] ?? 0) + ($vals['activity_written'] ?? 0)
                          + ($vals['writing'] ?? 0);
                $grand    = $internal + $written;
                $pct      = $config['grand_max'] > 0 ? ($grand / $config['grand_max'] * 100) : 0;

                $data = [
                    'oral_internal'      => $vals['oral_internal'],
                    'activity_internal'  => $vals['activity_internal'],
                    'test'               => $vals['test'],
                    'hw'                 => $vals['hw'],
                    'oral_written'       => $vals['oral_written'],
                    'activity_written'   => $vals['activity_written'],
                    'writing'            => $vals['writing'],
                    'internal_total'     => $internal,
                    'written_total'      => $written,
                    'grand_total'        => $grand,
                    'grade'              => self::calcGrade($pct),
                    'absent_components'  => !empty($absentComponents) ? $absentComponents : null,
                ];
            } elseif (isset(self::COMPONENT_GRADING_TYPES[$subject->mark_type])) {
                // Component-breakdown subjects (PE, Agriculture) — a fixed set of named
                // marks summing to a total, same shape for every class. Field->column
                // mapping comes from COMPONENT_GRADING_TYPES so each subject can define
                // its own components without a parallel table.
                $isAbsent = !empty($row['absent']) && !is_array($row['absent']);
                $remark   = $row['remark'] ?? null;
                $fields   = $config['fields'];

                if ($isAbsent) {
                    $data = ['grade' => 'AB', 'remark' => $remark, 'absent_components' => ['exam']];
                    foreach ($fields as $fieldKey => $fieldCfg) {
                        $data[$fieldCfg['column']] = 0;
                    }
                    $data['internal_total'] = 0;
                    $data['grand_total']    = 0;
                } else {
                    $vals    = [];
                    $anyVal  = false;
                    foreach ($fields as $fieldKey => $fieldCfg) {
                        $raw = isset($row[$fieldKey]) && $row[$fieldKey] !== '' ? (float)$row[$fieldKey] : null;
                        // Clamp to the configured max so an out-of-range submission can't
                        // push the percentage past 100% (which would flip calcGrade() to 'E').
                        if ($raw !== null) {
                            $raw = max(0, min($raw, $fieldCfg['max']));
                            $anyVal = true;
                        }
                        $vals[$fieldKey] = $raw;
                    }

                    // Nothing entered at all: not marked (clears an emptied row)
                    if (!$anyVal && empty($remark)) {
                        $clearStudent($student_id);
                        continue;
                    }

                    if ($anyVal) {
                        $total = array_sum(array_map(fn($v) => $v ?? 0, $vals));
                        $pct   = $config['grand_max'] > 0 ? ($total / $config['grand_max'] * 100) : 0;
                        $data  = ['grade' => self::calcGrade($pct), 'internal_total' => $total, 'grand_total' => $total];
                    } else {
                        // Remark-only save: no marks entered yet, so don't record a grade.
                        $data = ['grade' => null, 'internal_total' => null, 'grand_total' => null];
                    }

                    $data['remark']            = $remark;
                    $data['absent_components'] = null;
                    foreach ($fields as $fieldKey => $fieldCfg) {
                        $data[$fieldCfg['column']] = $vals[$fieldKey];
                    }
                }
            } else {
                // grade_only subject — single absent flag for the whole assessment
                $isAbsent = !empty($row['absent']) && !is_array($row['absent']);
                // No grade and not absent: not marked (clears an emptied row)
                if (!$isAbsent && ($grade === null || $grade === '')) {
                    $clearStudent($student_id);
                    continue;
                }
                $data = [
                    'grade'             => $isAbsent ? 'AB' : ($grade ?? null),
                    'absent_components' => $isAbsent ? ['exam'] : null,
                ];
            }

            $data['entered_by'] = $user->id;
            $data['entered_at'] = Carbon::now();

            StudentTermMark::updateOrCreate(
                [
                    'student_id' => $student_id,
                    'subject_id' => $subject_id,
                    'session_id' => $session_id,
                    'term'       => $term,
                ],
                array_merge($data, [
                    'class_id'   => $class_id,
                    'section_id' => $section_id,
                ])
            );
        }

        return back()->with('status', 'Marks saved successfully!');
    }

    /**
     * CT review dashboard: see all subjects and mark entry status for their class/section.
     */
    public function review(Request $request)
    {
        $session_id = $this->getSchoolCurrentSession();
        $user       = auth()->user();

        // Determine class/section to review
        if ($user->role === 'teacher') {
            // Review access belongs to every teacher assigned to the class — CT or
            // subject teacher — not just the CT. A teacher may also be assigned to
            // more than one class (e.g. CT of one, subject teacher in others), so
            // this is a deduplicated union of both assignment types, not a single
            // class assumption.
            $ctAssignments = ClassTeacher::with(['schoolClass', 'section'])
                ->where('teacher_id', $user->id)
                ->where('session_id', $session_id)
                ->get();

            $subjectAssignments = SubjectTeacher::with(['schoolClass', 'section'])
                ->where('teacher_id', $user->id)
                ->where('session_id', $session_id)
                ->get();

            $allAssignments = $ctAssignments
                ->concat($subjectAssignments)
                ->unique(fn($a) => $a->class_id . '-' . $a->section_id)
                ->values();

            if ($allAssignments->isEmpty()) {
                return view('marks.review', ['error' => 'You are not assigned to any class.']);
            }

            $reqClassId   = $request->query('class_id');
            $reqSectionId = $request->query('section_id');

            if ($reqClassId && $reqSectionId) {
                $assignment = $allAssignments->first(fn($a) => (int)$a->class_id === (int)$reqClassId && (int)$a->section_id === (int)$reqSectionId);
                if (!$assignment) {
                    abort(403, 'You can only review classes you teach.');
                }
            } elseif ($allAssignments->count() === 1) {
                $assignment = $allAssignments->first();
            } else {
                return view('marks.review', [
                    'mine'          => true,
                    'myAssignments' => $allAssignments,
                ]);
            }

            $class_id   = $assignment->class_id;
            $section_id = $assignment->section_id;

            // Still needed below: whether THIS teacher is specifically the CT of
            // this class/section — review access is now broader, but Remarks stays
            // a CT-only action (see saveObservation()'s own server-side guard too).
            $isCT = $ctAssignments->contains(
                fn($a) => (int)$a->class_id === (int)$class_id && (int)$a->section_id === (int)$section_id
            );
        } else {
            $class_id   = $request->query('class_id');
            $section_id = $request->query('section_id');
            if (!$class_id || !$section_id) {
                $allClassesForReview = $this->schoolClassRepository->getAllBySession($session_id);
                $classes = $allClassesForReview->filter(function ($c) {
                    return PrePrimaryController::getPrePrimaryType($c->class_name) === null;
                })->values();
                return view('marks.review', [
                    'classes'    => $classes,
                    'session_id' => $session_id,
                    'pick'       => true,
                ]);
            }
        }

        $schoolClass = $this->schoolClassRepository->findById($class_id);
        $section     = $this->sectionRepository->findById($section_id);

        // Redirect pre-primary classes to their own review/entry page
        if ($schoolClass && PrePrimaryController::getPrePrimaryType($schoolClass->class_name)) {
            return redirect()->route('preprimary.entry', [
                'class_id'   => $class_id,
                'section_id' => $section_id,
            ]);
        }

        // All subjects assigned to this class
        $subjects = ClassSubject::with('subject')
            ->where('class_id', $class_id)
            ->where('session_id', $session_id)
            ->get()
            ->pluck('subject')
            ->filter();

        // Students in this section
        $promotionRepository = new PromotionRepository();
        $promotions = $promotionRepository->getAllActive($session_id, $class_id, $section_id);
        $studentCount = $promotions->count();
        $studentIds = $promotions->pluck('student_id')->toArray();

        // Load all marks for this class/section/session at once
        $allMarks = StudentTermMark::where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->get()
            ->groupBy(function ($m) {
                return $m->subject_id . '-' . $m->term . '-' . $m->student_id;
            });

        $marksComponents = ['oral_internal','activity_internal','test','hw','oral_written','activity_written','writing'];

        // Build status grid: subject_id → term → [complete, partial, total, status]
        // A student is "fully complete" if they have a saved row and every component is
        // either filled (numeric) or marked absent. A student is "partial" if a row exists
        // but some components are still null. No row = not started for that student.
        $statusGrid = [];
        foreach ([1, 2] as $term) {
            foreach ($subjects as $subject) {
                $componentFields = self::COMPONENT_GRADING_TYPES[$subject->mark_type]['fields'] ?? null;
                $isGradeOnly      = $subject->mark_type === 'grade_only';
                $fullCount        = 0;
                $partialCount     = 0;

                foreach ($studentIds as $sid) {
                    $markCollection = $allMarks->get($subject->id . '-' . $term . '-' . $sid);
                    $mark = $markCollection ? $markCollection->first() : null;

                    if (!$mark) {
                        continue; // no row saved — not started for this student
                    }

                    if ($componentFields) {
                        // Component-grading subjects (PE, Agriculture): complete only if
                        // every field is filled, or the whole assessment is marked absent.
                        $isAbsent  = $mark->isComponentAbsent('exam');
                        $allFilled = true;
                        if (!$isAbsent) {
                            foreach ($componentFields as $fieldCfg) {
                                if ($mark->{$fieldCfg['column']} === null) {
                                    $allFilled = false;
                                    break;
                                }
                            }
                        }
                        if ($allFilled) {
                            $fullCount++;
                        } else {
                            $partialCount++;
                        }
                    } elseif ($isGradeOnly) {
                        if ($mark->grade) {
                            $fullCount++;
                        } else {
                            $partialCount++;
                        }
                    } else {
                        $allFilled = true;
                        foreach ($marksComponents as $comp) {
                            $isAbsent = $mark->isComponentAbsent($comp);
                            $val = $mark->{$comp};
                            if (!$isAbsent && $val === null) {
                                $allFilled = false;
                                break;
                            }
                        }
                        if ($allFilled) {
                            $fullCount++;
                        } else {
                            $partialCount++;
                        }
                    }
                }

                $savedCount = $fullCount + $partialCount;

                if ($savedCount === 0) {
                    $status = 'not_started';
                } elseif ($fullCount === $studentCount) {
                    $status = 'complete';
                } else {
                    $status = 'partial';
                }

                $statusGrid[$subject->id][$term] = [
                    'status'  => $status,
                    'full'    => $fullCount,
                    'partial' => $partialCount,
                    'total'   => $studentCount,
                ];
            }
        }

        // Which terms are published for this class/section/session?
        $publishedTerms = ReportCardPublished::where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->pluck('term')
            ->toArray();

        // Subject IDs this user is assigned to teach for this class/section — used to show Enter vs View
        $mySubjectIds = $user->role === 'teacher'
            ? SubjectTeacher::where('teacher_id', $user->id)
                ->where('class_id',   $class_id)
                ->where('section_id', $section_id)
                ->where('session_id', $session_id)
                ->pluck('subject_id')
                ->toArray()
            : [];

        return view('marks.review', [
            'schoolClass'    => $schoolClass,
            'section'        => $section,
            'subjects'       => $subjects,
            'statusGrid'     => $statusGrid,
            'session_id'     => $session_id,
            'class_id'       => $class_id,
            'section_id'     => $section_id,
            'studentCount'   => $studentCount,
            'promotions'     => $promotions,
            'publishedTerms' => $publishedTerms,
            'userRole'       => $user->role,
            'mySubjectIds'   => $mySubjectIds,
            'classes'        => $user->role === 'admin'
                ? $this->schoolClassRepository->getAllBySession($session_id)
                : collect(),
            // "Change class" link: show whenever this teacher has more than one
            // class they can review at all (CT or subject teacher), not just CT.
            'hasMultipleAssignments' => $user->role === 'teacher' && isset($allAssignments) && $allAssignments->count() > 1,
            // Remarks stays CT-only even though review access is now broader.
            'isCT'           => $isCT ?? false,
        ]);
    }

    /**
     * Student's own report card — all subjects, both terms.
     */
    public function reportCard()
    {
        $user       = auth()->user();
        $session_id = $this->getSchoolCurrentSession();

        // Only students (or admin/teacher viewing their own — guard here)
        if ($user->role !== 'student') {
            abort(403);
        }

        $promotionRepo = new PromotionRepository();
        $promotion     = $promotionRepo->getPromotionInfoById($session_id, $user->id);

        if (!$promotion) {
            return view('marks.report-card', ['error' => 'You are not assigned to a class for the current session.']);
        }

        $class_id   = $promotion->class_id;
        $section_id = $promotion->section_id;

        $schoolClass = $this->schoolClassRepository->findById($class_id);
        $classGroup  = self::getClassGroup($schoolClass->class_name);
        $config      = self::CLASS_GROUP_CONFIG[$classGroup];
        $labels      = self::componentLabels($classGroup);

        // All subjects for this class
        $subjects = ClassSubject::with('subject')
            ->where('class_id', $class_id)
            ->where('session_id', $session_id)
            ->get()
            ->pluck('subject')
            ->filter()
            ->sortBy('name');

        // All marks for this student
        $marks = StudentTermMark::where('student_id', $user->id)
            ->where('session_id', $session_id)
            ->get()
            ->groupBy('subject_id');

        // Which terms are published?
        $publishedTerms = ReportCardPublished::where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->pluck('term')
            ->toArray();

        // Observations for this student
        $observations = StudentObservation::where('student_id', $user->id)
            ->where('session_id', $session_id)
            ->get()
            ->keyBy('term');

        return view('marks.report-card', [
            'student'        => $user,
            'promotion'      => $promotion,
            'schoolClass'    => $schoolClass,
            'subjects'       => $subjects,
            'marks'          => $marks,
            'config'         => $config,
            'labels'         => $labels,
            'publishedTerms' => $publishedTerms,
            'observations'   => $observations,
        ]);
    }

    /**
     * Admin: toggle publish for a term.
     */
    public function publishTerm(Request $request)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403);
        }

        $class_id   = $request->input('class_id');
        $section_id = $request->input('section_id');
        $term       = $request->input('term');
        $session_id = $this->getSchoolCurrentSession();

        $existing = ReportCardPublished::where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->where('term', $term)
            ->first();

        if ($existing) {
            $existing->delete();
            $msg = "Term $term report cards unpublished.";
        } else {
            ReportCardPublished::create([
                'class_id'     => $class_id,
                'section_id'   => $section_id,
                'session_id'   => $session_id,
                'term'         => $term,
                'published_at' => \Carbon\Carbon::now(),
                'published_by' => auth()->id(),
            ]);
            $msg = "Term $term report cards published! Students can now view their marks.";
        }

        return redirect()->route('marks.review', [
            'class_id'   => $class_id,
            'section_id' => $section_id,
        ])->with('status', $msg);
    }

    /**
     * CT only: observations entry form (all students for a term).
     */
    public function observationsForm(Request $request)
    {
        $session_id = $this->getSchoolCurrentSession();
        $user       = auth()->user();
        $term       = $request->query('term', 1);

        // Only class teachers may enter remarks, not admin
        if ($user->role !== 'teacher') {
            abort(403, 'Only the Class Teacher can enter remarks.');
        }

        // A teacher may be CT for more than one class (e.g. one teacher
        // covering both Nursery and Lower KG) — honor an explicit class_id/
        // section_id (e.g. from the Marks Review page) instead of always
        // assuming "the" class.
        $ctAssignments = ClassTeacher::where('teacher_id', $user->id)
            ->where('session_id', $session_id)
            ->get();
        if ($ctAssignments->isEmpty()) {
            abort(403, 'You are not assigned as a Class Teacher.');
        }

        $reqClassId   = $request->query('class_id');
        $reqSectionId = $request->query('section_id');

        if ($reqClassId && $reqSectionId) {
            $ct = $ctAssignments->first(fn($a) => (int)$a->class_id === (int)$reqClassId && (int)$a->section_id === (int)$reqSectionId);
            if (!$ct) {
                abort(403, 'You can only enter remarks for your own class.');
            }
        } elseif ($ctAssignments->count() === 1) {
            $ct = $ctAssignments->first();
        } else {
            abort(400, 'Please choose a class from the Marks Review page first.');
        }

        $class_id   = $ct->class_id;
        $section_id = $ct->section_id;

        $schoolClass = $this->schoolClassRepository->findById($class_id);
        $section     = $this->sectionRepository->findById($section_id);

        $promotionRepo = new PromotionRepository();
        $promotions    = $promotionRepo->getAllActive($session_id, $class_id, $section_id);

        $existing = StudentObservation::where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->where('term', $term)
            ->get()
            ->keyBy('student_id');

        return view('marks.observations', [
            'schoolClass' => $schoolClass,
            'section'     => $section,
            'promotions'  => $promotions,
            'existing'    => $existing,
            'term'        => $term,
            'class_id'    => $class_id,
            'section_id'  => $section_id,
            'session_id'  => $session_id,
        ]);
    }

    /**
     * CT/Admin: save observations for all students.
     */
    public function saveObservation(Request $request)
    {
        $session_id = $this->getSchoolCurrentSession();
        $user       = auth()->user();

        if ($user->role !== 'teacher') {
            abort(403, 'Only the Class Teacher can save remarks.');
        }

        $class_id   = $request->input('class_id');
        $section_id = $request->input('section_id');
        $term       = $request->input('term');
        $remarks    = $request->input('remarks', []);

        $isCT = ClassTeacher::where('teacher_id', $user->id)
            ->where('session_id', $session_id)
            ->where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->exists();
        if (!$isCT) {
            abort(403, 'You can only save remarks for your own class.');
        }

        foreach ($remarks as $student_id => $remark) {
            $remark = RichText::sanitize($remark);
            if ($remark === '') {
                continue;
            }
            StudentObservation::updateOrCreate(
                [
                    'student_id' => $student_id,
                    'session_id' => $session_id,
                    'term'       => $term,
                ],
                [
                    'class_id'   => $class_id,
                    'section_id' => $section_id,
                    'remarks'    => $remark,
                    'created_by' => $user->id,
                ]
            );
        }

        return redirect()->route('marks.observations', [
            'class_id'   => $class_id,
            'section_id' => $section_id,
            'term'       => $term,
        ])->with('status', 'Observations saved!');
    }

    /**
     * Admin/CT: printable report card for one student.
     */
    public function printReportCard(Request $request, $student_id)
    {
        $session_id = $this->getSchoolCurrentSession();
        $user       = auth()->user();

        $promotionRepo = new PromotionRepository();
        $promotion     = $promotionRepo->getPromotionInfoById($session_id, $student_id);

        if (!$promotion) {
            // Exited/graduated students have no promotion in the *current* session —
            // fall back to their most recent promotion so the report card for the
            // year they were actually enrolled can still be viewed (read-only).
            $promotion = \App\Models\Promotion::with(['student', 'section'])
                ->where('student_id', $student_id)
                ->orderByDesc('session_id')
                ->first();

            if (!$promotion) {
                abort(404, 'Student not found in current session.');
            }

            $session_id = $promotion->session_id;
        }

        $class_id   = $promotion->class_id;
        $section_id = $promotion->section_id;

        // CT: must be assigned to this class/section
        if ($user->role === 'teacher') {
            $isCT = ClassTeacher::where('teacher_id', $user->id)
                ->where('class_id', $class_id)
                ->where('section_id', $section_id)
                ->where('session_id', $session_id)
                ->exists();
            if (!$isCT) {
                abort(403);
            }
        }

        $student     = \App\Models\User::findOrFail($student_id);
        $schoolClass = $this->schoolClassRepository->findById($class_id);
        $section     = $this->sectionRepository->findById($section_id);
        $classGroup  = self::getClassGroup($schoolClass->class_name);
        $config      = self::CLASS_GROUP_CONFIG[$classGroup];

        $subjects = ClassSubject::with('subject')
            ->where('class_id', $class_id)
            ->where('session_id', $session_id)
            ->get()
            ->pluck('subject')
            ->filter()
            ->sortBy('sort_order')
            ->values();

        $marks = StudentTermMark::where('student_id', $student_id)
            ->where('session_id', $session_id)
            ->get()
            ->groupBy('subject_id');

        $observations = StudentObservation::where('student_id', $student_id)
            ->where('session_id', $session_id)
            ->get()
            ->keyBy('term');

        // Attendance counts
        $attendanceRepo = new \App\Repositories\AttendanceRepository();
        $attendances    = $attendanceRepo->getStudentAttendance($session_id, $student_id);
        $presentCount   = $attendances->where('status', 'on')->count();
        $totalWorkingDays = 220;

        // CT name
        $ctAssignment = ClassTeacher::with('teacher')
            ->where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->first();
        $ctName = $ctAssignment && $ctAssignment->teacher
            ? $ctAssignment->teacher->first_name . ' ' . $ctAssignment->teacher->last_name
            : '';

        $publishedTerms = ReportCardPublished::where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->pluck('term')
            ->toArray();

        return view('marks.print', [
            'student'          => $student,
            'promotion'        => $promotion,
            'schoolClass'      => $schoolClass,
            'section'          => $section,
            'subjects'         => $subjects,
            'marks'            => $marks,
            'config'           => $config,
            'observations'     => $observations,
            'presentCount'     => $presentCount,
            'totalWorkingDays' => $totalWorkingDays,
            'ctName'           => $ctName,
            'session_id'       => $session_id,
            'publishedTerms'   => $publishedTerms,
        ]);
    }

    /**
     * Admin/CT: print report cards for all students in a class/section.
     */
    public function printClass(Request $request)
    {
        $session_id = $this->getSchoolCurrentSession();
        $user       = auth()->user();

        $class_id   = $request->query('class_id');
        $section_id = $request->query('section_id');

        if (!$class_id || !$section_id) {
            abort(400, 'class_id and section_id required.');
        }

        // CT: must be assigned to this class/section
        if ($user->role === 'teacher') {
            $isCT = ClassTeacher::where('teacher_id', $user->id)
                ->where('class_id', $class_id)
                ->where('section_id', $section_id)
                ->where('session_id', $session_id)
                ->exists();
            if (!$isCT) {
                abort(403);
            }
        }

        $schoolClass = $this->schoolClassRepository->findById($class_id);
        $section     = $this->sectionRepository->findById($section_id);
        $classGroup  = self::getClassGroup($schoolClass->class_name);
        $config      = self::CLASS_GROUP_CONFIG[$classGroup];

        $subjects = ClassSubject::with('subject')
            ->where('class_id', $class_id)
            ->where('session_id', $session_id)
            ->get()
            ->pluck('subject')
            ->filter()
            ->sortBy('sort_order')
            ->values();

        $promotionRepo = new PromotionRepository();
        $promotions    = $promotionRepo->getAllActive($session_id, $class_id, $section_id);

        $publishedTerms = ReportCardPublished::where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->pluck('term')
            ->toArray();

        $ctAssignment = ClassTeacher::with('teacher')
            ->where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('session_id', $session_id)
            ->first();
        $ctName = $ctAssignment && $ctAssignment->teacher
            ? $ctAssignment->teacher->first_name . ' ' . $ctAssignment->teacher->last_name
            : '';

        $attendanceRepo  = new \App\Repositories\AttendanceRepository();
        $totalWorkingDays = 220;

        // Build per-student data
        $studentCards = [];
        foreach ($promotions->sortBy('roll_number') as $p) {
            $studentId = $p->student_id;
            $student   = $p->student;

            $marks = StudentTermMark::where('student_id', $studentId)
                ->where('session_id', $session_id)
                ->get()
                ->groupBy('subject_id');

            $observations = StudentObservation::where('student_id', $studentId)
                ->where('session_id', $session_id)
                ->get()
                ->keyBy('term');

            $attendances  = $attendanceRepo->getStudentAttendance($session_id, $studentId);
            $presentCount = $attendances->where('status', 'on')->count();

            $studentCards[] = compact('student', 'p', 'marks', 'observations', 'presentCount');
        }

        return view('marks.print-class', [
            'studentCards'     => $studentCards,
            'schoolClass'      => $schoolClass,
            'section'          => $section,
            'subjects'         => $subjects,
            'config'           => $config,
            'publishedTerms'   => $publishedTerms,
            'ctName'           => $ctName,
            'totalWorkingDays' => $totalWorkingDays,
            'class_id'         => $class_id,
            'section_id'       => $section_id,
        ]);
    }
}
