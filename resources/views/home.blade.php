@extends('layouts.app')

@push('styles')
<style>.border-dashed { border: 2px dashed #dee2e6 !important; }</style>
@endpush

@section('content')
<div class="container">
    <div class="row justify-content-start">
        @include('layouts.left-menu')
        <div class="col-xs-11 col-sm-11 col-md-11 col-lg-10 col-xl-10 col-xxl-10">
            <div class="row pt-3">
                <div class="col ps-4">

                {{-- Help & User Guide — for every role --}}
                <a href="{{ route('help') }}" class="btn btn-sm btn-outline-primary float-end ms-2" title="How to use every feature, by role">
                    <i class="bi bi-question-circle me-1"></i> Help
                </a>

                @if(!empty($isStudent))
                {{-- ── STUDENT DASHBOARD ── --}}
                <h5 class="mb-1">
                    Hello, {{ auth()->user()->first_name }}!
                    @if($promotion)
                        <span class="text-muted fw-normal fs-6 ms-2">
                            {{ $promotion->section->schoolClass->class_name ?? '' }}
                            @if($promotion->section) — {{ $promotion->section->section_name }} @endif
                            @if($promotion->roll_number) &nbsp;| Roll No. {{ $promotion->roll_number }} @endif
                        </span>
                    @endif
                </h5>
                <hr class="mt-2 mb-3">

                {{-- Row 1: Attendance + Timetable + Syllabus --}}
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="card h-100">
                            <div class="card-header py-2 small fw-semibold">
                                <i class="bi bi-calendar2-check me-1"></i> Attendance
                            </div>
                            <div class="card-body text-center py-4">
                                <div class="display-6 fw-bold text-success">{{ $present }}</div>
                                <div class="text-muted small">days present out of {{ $total_days }} recorded</div>
                                <a href="{{ route('student.attendance.show', ['id' => auth()->user()->id]) }}"
                                    class="btn btn-sm btn-outline-secondary mt-3">View full attendance</a>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card h-100">
                            <div class="card-header py-2 small fw-semibold d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-calendar4-week me-1"></i> Today's Timetable</span>
                                <a href="{{ route('timetable.student') }}" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:0.75rem;">Full Week</a>
                            </div>
                            <div class="card-body p-0">
                                @if($todayWeekday > 6)
                                <div class="text-center text-muted small p-4">No school on Sunday.</div>
                                @elseif($todayPeriods->isEmpty() || $todayRoutines->isEmpty())
                                <div class="text-center text-muted small p-4">
                                    <i class="bi bi-clock" style="font-size:1.5rem;"></i>
                                    <div class="mt-1">Timetable not set up yet.</div>
                                </div>
                                @else
                                <table class="table table-sm mb-0" style="font-size:0.82rem;">
                                    @foreach($todayPeriods as $period)
                                        @if($period->is_break)
                                        <tr class="table-light">
                                            <td class="text-muted py-1 ps-3" colspan="2">
                                                <em>{{ $period->label }}</em>
                                                <span class="text-muted" style="font-size:0.75rem;"> {{ $period->start_time }}–{{ $period->end_time }}</span>
                                            </td>
                                        </tr>
                                        @else
                                        @php $slot = isset($todayRoutines[$period->id]) ? $todayRoutines[$period->id] : null; @endphp
                                        <tr>
                                            <td class="text-muted ps-3 py-1" style="width:85px;">{{ $period->start_time }}</td>
                                            <td class="py-1 fw-semibold">
                                                {{ $slot ? optional(optional($slot->course)->subject)->name : '—' }}
                                            </td>
                                        </tr>
                                        @endif
                                    @endforeach
                                </table>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card h-100">
                            <div class="card-header py-2 small fw-semibold">
                                <i class="bi bi-file-earmark-text me-1"></i> Syllabus &amp; Assignments
                            </div>
                            <div class="card-body text-center py-4 text-muted">
                                <i class="bi bi-journal-bookmark" style="font-size:2rem;"></i>
                                <div class="small mt-2">Syllabus and assignments will be available here soon.</div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Row 2: Events + Notices --}}
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header py-2 small fw-semibold">
                                <i class="bi bi-calendar-event me-1"></i> Events
                            </div>
                            <div class="card-body text-dark">
                                @include('components.events.event-calendar', ['editable' => 'false', 'selectable' => 'false'])
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header py-2 small fw-semibold d-flex justify-content-between">
                                <span><i class="bi bi-megaphone me-1"></i> Notices</span>
                                {{ $notices->links() }}
                            </div>
                            <div class="card-body p-0">
                                @if(count($notices) < 1)
                                    <p class="text-muted small p-3 mb-0">No notices.</p>
                                @else
                                <div class="accordion accordion-flush" id="noticeAccordion">
                                    @foreach ($notices as $notice)
                                    <div class="accordion-item">
                                        <h2 class="accordion-header">
                                            <button class="accordion-button collapsed py-2 small" type="button"
                                                data-bs-toggle="collapse" data-bs-target="#notice-{{ $notice->id }}">
                                                {{ \Carbon\Carbon::parse($notice->created_at)->format('d M Y') }}
                                            </button>
                                        </h2>
                                        <div id="notice-{{ $notice->id }}" class="accordion-collapse collapse {{ $loop->first ? 'show' : '' }}">
                                            <div class="accordion-body small">{!! \Purify::clean($notice->notice) !!}</div>
                                        </div>
                                    </div>
                                    @endforeach
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                @elseif(!empty($isTeacher))
                {{-- ── TEACHER DASHBOARD ── --}}
                @php
                    $tHour = (int)\Carbon\Carbon::now()->format('G');
                    $tGreeting = $tHour < 12 ? 'morning' : ($tHour < 17 ? 'afternoon' : 'evening');
                @endphp
                <h5 class="mb-0 fw-bold fw-bold" style="color:#1B3A6B;">Good {{ $tGreeting }}, {{ auth()->user()->first_name }}!</h5>
                @if($ctAssignments->isNotEmpty())
                <p class="text-muted small mb-2">
                    Class Teacher &mdash;
                    @foreach($ctAssignments as $i => $ctHeaderRow)
                        <strong>{{ $ctHeaderRow->schoolClass->class_name ?? '' }}</strong>
                        @if($ctHeaderRow->section) &mdash; {{ $ctHeaderRow->section->section_name }} @endif
                        {{ !$loop->last ? ', ' : '' }}
                    @endforeach
                    &nbsp;|&nbsp; {{ \Carbon\Carbon::today()->format('l, d M Y') }}
                </p>
                @else
                <p class="text-muted small mb-2">{{ \Carbon\Carbon::today()->format('l, d M Y') }} &nbsp;|&nbsp; Subject Teacher</p>
                @endif

                {{-- Row 1b: My Classes & Subjects + Today's Timetable — shown for any
                     teacher with subject-teacher assignments, whether or not they're also
                     a CT. The cards above only cover CT class(es); without this, a teacher
                     who isn't CT of anything got a blank dashboard, and a CT who also
                     subject-teaches elsewhere had no visibility into that other work. --}}
                @if($subjectAssignments->isNotEmpty())
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="card h-100">
                            <div class="card-header py-2 small fw-semibold">
                                <i class="bi bi-journal-text me-1"></i> My Classes &amp; Subjects
                            </div>
                            <div class="card-body p-0" style="max-height:260px; overflow-y:auto;">
                                <ul class="list-group list-group-flush small">
                                    @foreach($subjectAssignments as $sa)
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <div>
                                            <span class="fw-semibold">{{ $sa->subject->name }}</span>
                                            <span class="text-muted"> &mdash; {{ $sa->schoolClass->class_name }} {{ optional($sa->section)->section_name }}</span>
                                        </div>
                                        <a href="{{ route('marks.review', ['class_id' => $sa->class_id, 'section_id' => $sa->section_id]) }}"
                                            class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:0.75rem;">
                                            Status
                                        </a>
                                    </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card h-100">
                            <div class="card-header py-2 small fw-semibold d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-calendar4-week me-1"></i> Today's Timetable</span>
                                <a href="{{ route('timetable.teacher') }}" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:0.75rem;">Full Week</a>
                            </div>
                            <div class="card-body p-0">
                                @if($todayWeekdayForTeacher > 6)
                                <div class="text-center text-muted small p-4">No school on Sunday.</div>
                                @elseif($todayTeacherPeriods->isEmpty() || $todayTeacherRoutines->isEmpty())
                                <div class="text-center text-muted small p-4">
                                    <i class="bi bi-clock" style="font-size:1.5rem;"></i>
                                    <div class="mt-1">No periods scheduled for you today.</div>
                                </div>
                                @else
                                <table class="table table-sm mb-0" style="font-size:0.82rem;">
                                    @foreach($todayTeacherPeriods as $period)
                                        @if($period->is_break)
                                        <tr class="table-light">
                                            <td class="text-muted py-1 ps-3" colspan="2">
                                                <em>{{ $period->label }}</em>
                                                <span class="text-muted" style="font-size:0.75rem;"> {{ $period->start_time }}&ndash;{{ $period->end_time }}</span>
                                            </td>
                                        </tr>
                                        @else
                                        @php $slot = $todayTeacherRoutines[$period->id] ?? null; @endphp
                                        <tr>
                                            <td class="text-muted ps-3 py-1" style="width:85px;">{{ $period->start_time }}</td>
                                            <td class="py-1">
                                                @if($slot)
                                                    <span class="fw-semibold">{{ optional(optional($slot->course)->subject)->name }}</span>
                                                    <span class="text-muted"> &mdash; {{ optional($slot->schoolClass)->class_name }} {{ optional($slot->section)->section_name }}</span>
                                                @else
                                                    <span class="text-muted">&mdash;</span>
                                                @endif
                                            </td>
                                        </tr>
                                        @endif
                                    @endforeach
                                </table>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
                @endif


                @if($ctAssignments->isNotEmpty())
                {{-- Row 1: Quick action cards — one set per class teacher assignment --}}
                @foreach($ctAssignments as $ct)
                @php
                    $ppType          = $ppTypes[$ct->id] ?? null;
                    $students        = $studentsByCt[$ct->id] ?? collect();
                    $attendanceToday = $attendanceByCt[$ct->id] ?? collect();
                    $marksStatus     = $marksStatusByCt[$ct->id] ?? null;
                    $subjectTeachers = $subjectTeachersByCt[$ct->id] ?? collect();
                    $activeTerm      = $activeTermByCt[$ct->id] ?? null;
                @endphp
                @if($ctAssignments->count() > 1)
                <h6 class="text-muted small fw-semibold mb-2 mt-1">
                    {{ $ct->schoolClass->class_name ?? '' }} {{ optional($ct->section)->section_name }}
                </h6>
                @endif
                @php $tt = $timetableByCt[$ct->id] ?? null; @endphp
                @if($tt && !$tt->complete)
                <div class="alert {{ $tt->filled === 0 ? 'alert-danger' : 'alert-warning' }} d-flex align-items-center flex-wrap gap-2 py-2 mb-3" data-testid="timetable-flag">
                    <i class="bi bi-calendar4-week fs-5"></i>
                    <div class="flex-grow-1 small">
                        @if($tt->filled === 0)
                            <strong>Timetable not filled</strong> — {{ $tt->label }} has no timetable yet.
                        @else
                            <strong>Timetable incomplete</strong> — {{ $tt->label }}: {{ $tt->filled }} of {{ $tt->total }} periods have a subject.
                        @endif
                    </div>
                    <a href="{{ route('timetable.edit', ['class_id' => $tt->class_id, 'section_id' => $tt->section_id]) }}"
                       class="btn btn-sm {{ $tt->filled === 0 ? 'btn-danger' : 'btn-warning' }}">
                        <i class="bi bi-pencil me-1"></i>{{ $tt->filled === 0 ? 'Fill timetable' : 'Complete timetable' }}
                    </a>
                </div>
                @endif
                <div class="row g-3 mb-4">

                    {{-- Attendance card --}}
                    @php
                        $presentToday  = $attendanceToday->where('status', 'on')->count();
                        $absentToday   = $attendanceToday->where('status', 'off')->count();
                        $lateToday     = $attendanceToday->where('status', 'late')->count();
                        $markedToday   = $attendanceToday->count();
                        $totalStudents = $students->count();
                    @endphp
                    <div class="col-md-4">
                        <div class="card h-100">
                            <div class="card-header py-2 small fw-semibold d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-calendar2-check me-1"></i> Attendance — Today</span>
                                @if($markedToday === 0 && !($todayIsWorkingDay ?? true))
                                    <span class="badge bg-secondary">No school today</span>
                                @elseif($markedToday === 0)
                                    <span class="badge bg-danger">Not marked</span>
                                @else
                                    <span class="badge bg-success">Marked</span>
                                @endif
                            </div>
                            <div class="card-body py-3">
                                @if($markedToday > 0)
                                <div class="d-flex justify-content-around text-center mb-3">
                                    <div><div class="fs-4 fw-bold text-success">{{ $presentToday }}</div><div class="small text-muted">Present</div></div>
                                    <div><div class="fs-4 fw-bold text-danger">{{ $absentToday }}</div><div class="small text-muted">Absent</div></div>
                                    @if($lateToday > 0)
                                    <div><div class="fs-4 fw-bold text-warning">{{ $lateToday }}</div><div class="small text-muted">Late</div></div>
                                    @endif
                                </div>
                                @else
                                <p class="text-muted small mb-3">{{ ($todayIsWorkingDay ?? true) ? 'Attendance not taken yet for today.' : 'Today is not a school working day.' }}</p>
                                @endif
                                @php $unmarkedDays = $unmarkedDaysByCt[$ct->id] ?? collect(); @endphp
                                @if($unmarkedDays->isNotEmpty())
                                <div class="alert alert-warning py-1 px-2 small mb-2">
                                    <i class="bi bi-exclamation-triangle me-1"></i>
                                    Not marked:
                                    @foreach($unmarkedDays as $ud)
                                        <a href="{{ route('attendance.create.show', ['class_id' => $ct->class_id, 'section_id' => $ct->section_id, 'date' => $ud->toDateString()]) }}"
                                           class="alert-link">{{ $ud->format('D d M') }}</a>@if(!$loop->last), @endif
                                    @endforeach
                                </div>
                                @endif
                                <a href="{{ route('attendance.create.show', ['class_id' => $ct->class_id, 'section_id' => $ct->section_id]) }}"
                                    class="btn btn-sm btn-outline-primary w-100">
                                    <i class="bi bi-pencil me-1"></i>
                                    {{ $markedToday > 0 ? 'Edit Attendance' : 'Take / Edit Attendance' }}
                                </a>
                                <div class="small text-muted text-center mt-1">You can correct the last {{ \App\Http\Controllers\HomeController::$teacherEditWorkingDays }} working days</div>
                            </div>
                        </div>
                    </div>

                    {{-- Marks / Assessment card --}}
                    <div class="col-md-4">
                        <div class="card h-100">
                            <div class="card-header py-2 small fw-semibold">
                                <i class="bi bi-pencil-square me-1"></i>
                                {{ $ppType ? 'Skill Assessment' : 'Marks Entry' }}
                            </div>
                            <div class="card-body py-3">
                                @if($ppType)
                                <p class="small text-muted mb-3">Pre-primary skill grading for Term 1 &amp; Term 2.</p>
                                <div class="d-flex flex-column gap-2">
                                    <a href="{{ route('preprimary.entry', ['class_id' => $ct->class_id, 'section_id' => $ct->section_id, 'term' => 1]) }}"
                                        class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-check2-square me-1"></i> Term 1 Skills
                                    </a>
                                    <a href="{{ route('preprimary.entry', ['class_id' => $ct->class_id, 'section_id' => $ct->section_id, 'term' => 2]) }}"
                                        class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-check2-square me-1"></i> Term 2 Skills
                                    </a>
                                    <a href="{{ route('preprimary.narratives', ['class_id' => $ct->class_id, 'section_id' => $ct->section_id, 'term' => 1]) }}"
                                        class="btn btn-sm btn-outline-info">
                                        <i class="bi bi-chat-left-text me-1"></i> Remarks
                                    </a>
                                </div>
                                @else
                                @foreach([1, 2] as $term)
                                @php $ms = $marksStatus[$term] ?? null; @endphp
                                @if($ms)
                                <div class="mb-2">
                                    <div class="d-flex justify-content-between small mb-1">
                                        <span>Term {{ $term }}</span>
                                        <span class="text-muted">{{ $ms['entered'] }}/{{ $ms['total'] }} students</span>
                                    </div>
                                    <div class="progress" style="height:6px;">
                                        <div class="progress-bar bg-success" style="width:{{ $ms['total'] > 0 ? round($ms['entered']/$ms['total']*100) : 0 }}%"></div>
                                    </div>
                                </div>
                                @endif
                                @endforeach
                                <a href="{{ route('marks.index') }}" class="btn btn-sm btn-outline-primary w-100 mt-2">
                                    <i class="bi bi-pencil me-1"></i> Enter Marks
                                </a>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Quick links card --}}
                    <div class="col-md-4">
                        <div class="card h-100">
                            <div class="card-header py-2 small fw-semibold">
                                <i class="bi bi-grid me-1"></i> Quick Links
                            </div>
                            <div class="card-body py-3">
                                <div class="d-flex flex-column gap-2">
                                    @if($ppType)
                                    <a href="{{ route('preprimary.printClass', ['class_id' => $ct->class_id, 'section_id' => $ct->section_id]) }}"
                                        class="btn btn-sm btn-outline-success" target="_blank">
                                        <i class="bi bi-printer me-1"></i> Print All Report Cards
                                    </a>
                                    @else
                                    <a href="{{ route('marks.review', ['class_id' => $ct->class_id, 'section_id' => $ct->section_id]) }}"
                                        class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-grid-3x3-gap me-1"></i> Marks Review
                                    </a>
                                    <a href="{{ route('marks.printClass', ['class_id' => $ct->class_id, 'section_id' => $ct->section_id]) }}"
                                        class="btn btn-sm btn-outline-success" target="_blank">
                                        <i class="bi bi-printer me-1"></i> Print Report Cards
                                    </a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Subject Teachers card — who teaches what in this class, and how
                         far along each subject's marks entry is for the open term, so a
                         lagging subject can be followed up with the teacher by name. --}}
                    @if(!$ppType)
                    <div class="col-md-4">
                        <div class="card h-100">
                            <div class="card-header py-2 small fw-semibold">
                                <i class="bi bi-people me-1"></i> Subject Teachers
                            </div>
                            <div class="card-body py-2" style="max-height:220px; overflow-y:auto;">
                                @if($subjectTeachers->isEmpty())
                                <p class="text-muted small mb-0">No subjects set up for this class yet.</p>
                                @else
                                <ul class="list-group list-group-flush small">
                                    @foreach($subjectTeachers as $st)
                                    <li class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center">
                                        <div>
                                            <div class="fw-semibold">{{ $st->subject_name }}</div>
                                            @if($st->teacher_name)
                                                <div class="text-muted">{{ $st->teacher_name }}</div>
                                            @else
                                                <div class="text-muted fst-italic">Not assigned</div>
                                            @endif
                                        </div>
                                        @if($activeTerm && $st->teacher_name)
                                            <span class="badge {{ $st->entered >= $st->total && $st->total > 0 ? 'bg-success' : ($st->entered > 0 ? 'bg-warning text-dark' : 'bg-secondary') }}">
                                                {{ $st->entered }}/{{ $st->total }}
                                            </span>
                                        @elseif($st->teacher_name)
                                            <span class="badge bg-success">Published</span>
                                        @endif
                                    </li>
                                    @endforeach
                                </ul>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif
                </div>
                @endforeach

                {{-- Row 2: Notices --}}
                <div class="row g-3 mb-4">
                    {{-- Notices --}}
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header py-2 small fw-semibold">
                                <i class="bi bi-megaphone me-1"></i> Notices
                            </div>
                            <div class="card-body p-0">
                                @if($notices->isEmpty())
                                <p class="text-muted small p-3 mb-0">No notices.</p>
                                @else
                                <div class="accordion accordion-flush" id="noticeAccordion">
                                    @foreach($notices->take(5) as $notice)
                                    <div class="accordion-item">
                                        <h2 class="accordion-header">
                                            <button class="accordion-button collapsed py-2 small" type="button"
                                                data-bs-toggle="collapse" data-bs-target="#notice-{{ $notice->id }}">
                                                {{ \Carbon\Carbon::parse($notice->created_at)->format('d M Y') }}
                                            </button>
                                        </h2>
                                        <div id="notice-{{ $notice->id }}" class="accordion-collapse collapse {{ $loop->first ? 'show' : '' }}">
                                            <div class="accordion-body small">{!! \Purify::clean($notice->notice) !!}</div>
                                        </div>
                                    </div>
                                    @endforeach
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Row 3: Log & View Activities --}}
                <div class="card mb-4">
                    <div class="card-header py-2 small fw-semibold d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-calendar-event me-1"></i> Log Activity</span>
                        <a href="{{ route('events.report', ['created_by' => auth()->id()]) }}" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:0.75rem;">
                            <i class="bi bi-list-ul me-1"></i> My Activities
                        </a>
                    </div>
                    <div class="card-body text-dark">
                        @include('components.events.event-calendar', ['editable' => 'false', 'selectable' => 'true'])
                    </div>
                </div>

                @else
                {{-- No CT assignment --}}
                <div class="alert alert-warning mt-3" style="max-width:560px;">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    You are not assigned as a Class Teacher for this session.
                    Your subject assignments (if any) are accessible from the Marks menu.
                </div>
                <div class="row g-3 mt-2">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header py-2 small fw-semibold"><i class="bi bi-megaphone me-1"></i> Notices</div>
                            <div class="card-body p-0">
                                @if($notices->isEmpty())
                                <p class="text-muted small p-3 mb-0">No notices.</p>
                                @else
                                <div class="accordion accordion-flush" id="noticeAccordion2">
                                    @foreach($notices->take(5) as $notice)
                                    <div class="accordion-item">
                                        <h2 class="accordion-header">
                                            <button class="accordion-button collapsed py-2 small" type="button"
                                                data-bs-toggle="collapse" data-bs-target="#notice2-{{ $notice->id }}">
                                                {{ \Carbon\Carbon::parse($notice->created_at)->format('d M Y') }}
                                            </button>
                                        </h2>
                                        <div id="notice2-{{ $notice->id }}" class="accordion-collapse collapse {{ $loop->first ? 'show' : '' }}">
                                            <div class="accordion-body small">{!! \Purify::clean($notice->notice) !!}</div>
                                        </div>
                                    </div>
                                    @endforeach
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header py-2 small fw-semibold d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-calendar-event me-1"></i> Log Activity</span>
                                <a href="{{ route('events.report', ['created_by' => auth()->id()]) }}" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:0.75rem;">
                                    <i class="bi bi-list-ul me-1"></i> My Activities
                                </a>
                            </div>
                            <div class="card-body text-dark">
                                @include('components.events.event-calendar', ['editable' => 'false', 'selectable' => 'true'])
                            </div>
                        </div>
                    </div>
                </div>
                @endif

                @else
                {{-- ── ADMIN DASHBOARD ── --}}
                @php
                    $femaleCount = $studentCount - $maleStudentsBySession;
                    $boysPct     = $studentCount > 0 ? round($maleStudentsBySession / $studentCount * 100) : 50;
                    $girlsPct    = 100 - $boysPct;
                    $hour        = (int)\Carbon\Carbon::now()->format('G');
                    $greeting    = $hour < 12 ? 'morning' : ($hour < 17 ? 'afternoon' : 'evening');
                @endphp

                {{-- Header --}}
                <div class="mb-3">
                    <h5 class="mb-0 fw-bold fw-bold" style="color:#1B3A6B;">Good {{ $greeting }}, {{ auth()->user()->first_name }}!</h5>
                    <div class="text-muted small">{{ \Carbon\Carbon::today()->format('l, d F Y') }}</div>
                </div>

                {{-- Stat cards --}}
                <div class="row g-3 mb-2">
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm h-100" style="border-left:4px solid #1B3A6B;">
                            <div class="card-body d-flex align-items-center gap-3 py-3">
                                <div style="width:48px;height:48px;border-radius:50%;background-color:#1B3A6B;display:flex;align-items:center;justify-content:center;flex-shrink:0;color:#fff;">
                                    <i class="bi bi-people-fill fs-5"></i>
                                </div>
                                <div>
                                    <div class="fs-3 fw-bold lh-1 fw-bold" style="color:#1B3A6B;">{{ $studentCount }}</div>
                                    <div class="text-muted small">Students</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm h-100" style="border-left:4px solid #F2C067;">
                            <div class="card-body d-flex align-items-center gap-3 py-3">
                                <div style="width:48px;height:48px;border-radius:50%;background-color:#F2C067;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                    <i class="bi bi-person-video3 fs-5" style="color:#1B3A6B;"></i>
                                </div>
                                <div>
                                    <div class="fs-3 fw-bold lh-1 fw-bold" style="color:#1B3A6B;">{{ $teacherCount }}</div>
                                    <div class="text-muted small">Teachers</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm h-100" style="border-left:4px solid #6c757d;">
                            <div class="card-body d-flex align-items-center gap-3 py-3">
                                <div style="width:48px;height:48px;border-radius:50%;background-color:#6c757d;display:flex;align-items:center;justify-content:center;flex-shrink:0;color:#fff;">
                                    <i class="bi bi-diagram-3-fill fs-5"></i>
                                </div>
                                <div>
                                    <div class="fs-3 fw-bold lh-1 fw-bold" style="color:#1B3A6B;">{{ $classCount }}</div>
                                    <div class="text-muted small">Classes</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Boys / Girls bar --}}
                @if($studentCount > 0)
                <div class="mb-4 px-1">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="fw-semibold" style="color:#1B3A6B;"><i class="bi bi-person-fill me-1"></i>Boys — {{ $maleStudentsBySession }}</span>
                        <span class="fw-semibold" style="color:#c0973a;"><i class="bi bi-person-fill me-1"></i>Girls — {{ $femaleCount }}</span>
                    </div>
                    <div class="progress" style="height: 8px; border-radius: 4px; background-color:#e9ecef;">
                        <div class="progress-bar" style="width:{{ $boysPct }}%; background-color:#1B3A6B;" title="Boys {{ $boysPct }}%"></div>
                        <div class="progress-bar" style="width:{{ $girlsPct }}%; background-color:#F2C067;" title="Girls {{ $girlsPct }}%"></div>
                    </div>
                </div>
                @endif

                {{-- Timetable status --}}
                @if(($incompleteTimetables ?? collect())->isNotEmpty() || ($customTimingClasses ?? collect())->isNotEmpty())
                <div class="row g-3 mb-4" data-testid="admin-timetable-flags">
                    @if($incompleteTimetables->isNotEmpty())
                    <div class="col-lg-{{ $customTimingClasses->isNotEmpty() ? '7' : '12' }}">
                        <div class="card h-100 border-warning">
                            <div class="card-header py-2 small fw-semibold bg-warning bg-opacity-10 d-flex align-items-center">
                                <i class="bi bi-calendar4-week me-1"></i> Timetables not complete
                                <span class="badge bg-warning text-dark ms-2">{{ $incompleteTimetables->count() }} of {{ $timetableClassCount }} classes</span>
                                <a href="{{ route('timetable.edit') }}" class="ms-auto small">All timetables</a>
                            </div>
                            <div class="card-body p-0">
                                <table class="table table-sm mb-0 align-middle" style="font-size:0.82rem;">
                                    <tbody>
                                    @foreach($incompleteTimetables as $row)
                                        <tr>
                                            <td class="ps-3 fw-semibold text-nowrap">{{ $row->label }}</td>
                                            <td class="text-muted">{{ $row->teachers ?: 'No Class Teacher' }}</td>
                                            <td class="text-nowrap" style="width:150px;">
                                                @if($row->filled === 0)
                                                    <span class="badge bg-danger">Not started</span>
                                                @else
                                                    <div class="d-flex align-items-center gap-1">
                                                        <div class="progress flex-grow-1" style="height:5px;"><div class="progress-bar bg-warning" style="width:{{ $row->total ? round($row->filled / $row->total * 100) : 0 }}%"></div></div>
                                                        <span class="small text-muted">{{ $row->filled }}/{{ $row->total }}</span>
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="text-end pe-3"><a href="{{ route('timetable.edit', ['class_id' => $row->class_id, 'section_id' => $row->section_id]) }}" class="small">Open</a></td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    @endif
                    @if($customTimingClasses->isNotEmpty())
                    <div class="col-lg-{{ $incompleteTimetables->isNotEmpty() ? '5' : '12' }}">
                        <div class="card h-100 border-info">
                            <div class="card-header py-2 small fw-semibold bg-info bg-opacity-10">
                                <i class="bi bi-clock-history me-1"></i> Classes 1–8 with custom timings
                            </div>
                            <ul class="list-group list-group-flush" style="font-size:0.82rem;">
                                @foreach($customTimingClasses as $row)
                                <li class="list-group-item">
                                    <div class="d-flex">
                                        <span class="fw-semibold">{{ $row->label }}</span>
                                        <a href="{{ route('timetable.edit', ['class_id' => $row->class_id, 'section_id' => $row->section_id, 'periods' => 1]) }}" class="ms-auto small">Review</a>
                                    </div>
                                    <div class="text-muted">“{{ $row->timing_reason ?: 'No reason given' }}”</div>
                                    @if($row->timing_set_at)<div class="text-muted" style="font-size:0.72rem;">changed {{ $row->timing_set_at->format('d M Y') }}</div>@endif
                                </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                    @endif
                </div>
                @endif

                {{-- Main: Calendar (left) + Quick Actions + Notices (right) --}}
                <div class="row g-3">
                    {{-- Calendar --}}
                    <div class="col-lg-8">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header py-2 border-0 d-flex justify-content-between align-items-center" style="background-color:#1B3A6B; color:#fff;">
                                <span class="fw-semibold small"><i class="bi bi-calendar3 me-1" style="color:#F2C067;"></i> Events Calendar</span>
                                <span class="fst-italic" style="font-size:0.72rem; color:rgba(255,255,255,0.6);">Click a date or event for details</span>
                            </div>
                            <div class="card-body text-dark p-2">
                                @include('components.events.event-calendar', ['editable' => 'false', 'selectable' => 'false'])
                            </div>
                        </div>
                    </div>

                    {{-- Right panel: Quick Actions + Notices --}}
                    <div class="col-lg-4 d-flex flex-column gap-3">

                        {{-- Quick Actions --}}
                        <div class="card border-0 shadow-sm">
                            <div class="card-header py-2 border-0" style="background-color:#1B3A6B; color:#fff;">
                                <span class="fw-semibold small"><i class="bi bi-grid-3x3-gap me-1" style="color:#F2C067;"></i> Quick Links</span>
                            </div>
                            <div class="card-body py-2 px-3">
                                <div class="d-flex flex-column gap-2">
                                    <a href="{{ route('admissions.index') }}"        class="btn btn-sm btn-outline-primary text-start"><i class="bi bi-people me-2"></i> All Students</a>
                                    <a href="{{ route('fee-structures.overview') }}" class="btn btn-sm btn-outline-primary text-start"><i class="bi bi-cash-stack me-2"></i> Fee Overview</a>
                                    <a href="{{ route('fees.collect') }}"            class="btn btn-sm btn-outline-primary text-start"><i class="bi bi-receipt me-2"></i> Collect Fee</a>
                                    <a href="{{ route('events.show') }}"             class="btn btn-sm btn-outline-primary text-start"><i class="bi bi-calendar-event me-2"></i> Events</a>
                                    <a href="{{ route('lesson-plans.index') }}"      class="btn btn-sm btn-outline-primary text-start"><i class="bi bi-journal-text me-2"></i> Learning Standard</a>
                                    <a href="{{ route('teacher.list.show') }}"       class="btn btn-sm btn-outline-primary text-start"><i class="bi bi-person-video3 me-2"></i> Teachers</a>
                                </div>
                            </div>
                        </div>

                        {{-- Notices --}}
                        <div class="card border-0 shadow-sm flex-grow-1">
                            <div class="card-header py-2 border-0 d-flex justify-content-between align-items-center" style="background-color:#1B3A6B; color:#fff;">
                                <span class="fw-semibold small"><i class="bi bi-megaphone me-1" style="color:#F2C067;"></i> Notices</span>
                                <span style="color:rgba(255,255,255,0.7);">{{ $notices->links() }}</span>
                            </div>
                            <div class="card-body p-0 text-dark">
                                <div class="accordion accordion-flush" id="noticeAccordion">
                                    @foreach ($notices as $notice)
                                    <div class="accordion-item">
                                        <h2 class="accordion-header">
                                            <button class="accordion-button collapsed py-2 small" type="button"
                                                data-bs-toggle="collapse" data-bs-target="#flush-collapse{{$notice->id}}">
                                                {{ \Carbon\Carbon::parse($notice->created_at)->format('d M Y') }}
                                            </button>
                                        </h2>
                                        <div id="flush-collapse{{$notice->id}}" class="accordion-collapse collapse {{ $loop->first ? 'show' : '' }}">
                                            <div class="accordion-body small overflow-auto">{!! Purify::clean($notice->notice) !!}</div>
                                        </div>
                                    </div>
                                    @endforeach
                                    @if(count($notices) < 1)
                                    <div class="p-3 text-muted small">No notices yet.</div>
                                    @endif
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                @endif

                </div>
            </div>
            @include('layouts.footer')
        </div>
    </div>
</div>
@endsection
