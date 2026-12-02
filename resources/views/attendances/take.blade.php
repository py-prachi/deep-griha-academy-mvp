@extends('layouts.app')

@section('content')
@php
    $alreadyMarked = $attendance_count > 0;
    $dateStr       = $date->toDateString();
    $isToday       = $date->isToday();
    $baseParams    = ['class_id' => $class_id, 'section_id' => $section_id, 'back_url' => $backUrl];
@endphp
<div class="container">
    <div class="row justify-content-start">
        @include('layouts.left-menu')
        <div class="col-xs-11 col-sm-11 col-md-11 col-lg-10 col-xl-10 col-xxl-10">
            <div class="row pt-2">
                <div class="col ps-4">
                    <div class="d-flex align-items-center mb-2">
                        <a href="{{ $backUrl }}" class="btn btn-sm btn-outline-secondary me-2">
                            <i class="bi bi-arrow-left"></i>
                        </a>
                        <h5 class="mb-0">
                            <i class="bi bi-calendar2-check me-1"></i> Take / Edit Attendance
                            <span class="text-muted fw-normal ms-2">
                                {{ $school_class->class_name ?? '' }}
                                @if($school_section) — {{ $school_section->section_name }} @endif
                            </span>
                        </h5>
                        <a href="{{ route('attendance.history', ['class_id' => $class_id, 'section_id' => $section_id]) }}"
                           class="btn btn-sm btn-outline-secondary ms-auto">
                            <i class="bi bi-calendar-range me-1"></i> View Attendance History
                        </a>
                    </div>

                    @include('session-messages')

                    {{-- ── Date selection ─────────────────────────────────────── --}}
                    <div class="card border-0 shadow-sm mb-3" style="max-width:720px;">
                        <div class="card-body py-2">
                            <div class="small fw-semibold mb-1">
                                <i class="bi bi-calendar-week me-1"></i>
                                {{ $is_admin ? 'Recent working days' : 'Choose a day to take or edit (last ' . $edit_days . ' working days)' }}
                            </div>
                            <div class="d-flex flex-wrap gap-2 align-items-center" data-testid="date-chips">
                                @foreach($date_chips as $chip)
                                    @php $chipStr = $chip['date']->toDateString(); @endphp
                                    <a href="{{ route('attendance.create.show', $baseParams + ['date' => $chipStr]) }}"
                                       class="btn btn-sm {{ $chipStr === $dateStr ? 'btn-primary' : 'btn-outline-secondary' }}"
                                       title="{{ $chip['marked'] ? 'Marked — click to view or edit' : 'Not marked yet — click to take attendance' }}">
                                        {{ $chip['date']->isToday() ? 'Today' : $chip['date']->format('D d M') }}
                                        @if($chip['marked'])
                                            <i class="bi bi-check-circle-fill {{ $chipStr === $dateStr ? 'text-white' : 'text-success' }} ms-1"></i>
                                        @else
                                            <i class="bi bi-exclamation-circle-fill {{ $chipStr === $dateStr ? 'text-white' : 'text-warning' }} ms-1"></i>
                                        @endif
                                    </a>
                                @endforeach

                                @if($is_admin)
                                    <form method="GET" action="{{ route('attendance.create.show') }}" class="d-flex align-items-center gap-1 ms-md-2">
                                        <input type="hidden" name="class_id" value="{{ $class_id }}">
                                        <input type="hidden" name="section_id" value="{{ $section_id }}">
                                        <input type="hidden" name="back_url" value="{{ $backUrl }}">
                                        <label class="small text-muted mb-0">Any date:</label>
                                        <input type="date" name="date" class="form-control form-control-sm"
                                               value="{{ $dateStr }}" max="{{ now()->toDateString() }}"
                                               style="max-width:160px;" onchange="this.form.submit()">
                                    </form>
                                @endif
                            </div>
                            <div class="small text-muted mt-1">
                                <i class="bi bi-check-circle-fill text-success"></i> marked &nbsp;
                                <i class="bi bi-exclamation-circle-fill text-warning"></i> not marked yet
                            </div>
                        </div>
                    </div>

                    {{-- ── State banner for the selected date ─────────────────── --}}
                    <h6 class="mb-2">
                        {{ $date->format('l, d M Y') }}
                        @if($isToday) <span class="badge bg-light text-dark border ms-1">Today</span> @endif
                        @if($alreadyMarked)
                            <span class="badge bg-success ms-1">Marked</span>
                        @elseif($is_working_day && !$is_future)
                            <span class="badge bg-warning text-dark ms-1">Not marked yet</span>
                        @endif
                    </h6>

                    @if($is_future)
                        <div class="alert alert-warning py-2" style="max-width:720px;">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            Attendance cannot be marked for a future date.
                        </div>
                    @elseif(!$is_working_day)
                        <div class="alert alert-warning py-2" style="max-width:720px;">
                            <i class="bi bi-calendar-x me-1"></i>
                            {{ $date->format('d M Y') }} is not a school working day (weekend or holiday).
                            If the school was actually open that day, Admin can mark it as a Special School Day under Settings.
                        </div>
                    @elseif(!$can_edit)
                        <div class="alert alert-secondary py-2" style="max-width:720px;">
                            <i class="bi bi-lock me-1"></i>
                            This day is older than the last {{ $edit_days }} working days, so it is view-only.
                            Please contact Admin to correct it.
                        </div>
                    @elseif($alreadyMarked)
                        <div class="alert alert-info py-2" style="max-width:720px;">
                            <i class="bi bi-pencil-square me-1"></i>
                            Attendance for this day is already saved. To correct it, change the ticks below and click
                            <strong>Update Attendance</strong>.
                        </div>
                    @else
                        <div class="alert alert-light border py-2" style="max-width:720px;">
                            <i class="bi bi-info-circle me-1"></i>
                            Everyone is ticked <strong>Present</strong> by default — untick the students who are absent, then click
                            <strong>Submit Attendance</strong>.
                        </div>
                    @endif

                    @if($is_working_day && !$is_future)
                    <div class="row">
                        <div class="col-md-8 col-lg-6 bg-white border p-3 shadow-sm">
                            <form action="{{ route('attendances.store') }}" method="POST" id="attendanceForm" data-submit-once>
                                @csrf
                                <input type="hidden" name="attendance_date" value="{{ $dateStr }}">
                                <input type="hidden" name="session_id"  value="{{ $current_school_session_id }}">
                                <input type="hidden" name="class_id"    value="{{ $class_id }}">
                                <input type="hidden" name="section_id"  value="{{ $section_id }}">
                                <input type="hidden" name="course_id"   value="0">
                                <input type="hidden" name="back_url"    value="{{ $backUrl }}">

                                @if($can_edit && count($student_list) > 0)
                                <div class="d-flex gap-2 mb-2">
                                    <button type="button" class="btn btn-sm btn-outline-success py-0" onclick="setAll(true)">Mark all present</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger py-0" onclick="setAll(false)">Mark all absent</button>
                                    <span class="small text-muted ms-auto align-self-center">
                                        Present: <strong id="presentCount">0</strong> / {{ count($student_list) }}
                                    </span>
                                </div>
                                @endif

                                <table class="table table-sm">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width:50px;">Roll</th>
                                            <th>Student</th>
                                            <th class="text-center">Present</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($student_list as $student)
                                        @php
                                            $saved   = $existing[$student->student_id] ?? null;
                                            $checked = $saved === null ? true : $saved === 'on';
                                        @endphp
                                        <tr>
                                            <td class="text-muted">{{ $student->roll_number ?? '—' }}</td>
                                            <td>
                                                {{ $student->student->first_name }} {{ $student->student->last_name }}
                                                @if($alreadyMarked && $saved === null)
                                                    <span class="badge bg-warning text-dark ms-1" title="No attendance saved for this student on this day yet">not marked</span>
                                                @endif
                                            </td>
                                            <td class="text-center">
                                                @if($can_edit)
                                                    <input type="hidden" name="student_ids[]" value="{{ $student->student_id }}">
                                                    <input type="hidden" name="status[{{ $student->student_id }}]" value="off">
                                                    <input class="form-check-input att-check" type="checkbox"
                                                        name="status[{{ $student->student_id }}]"
                                                        value="on" {{ $checked ? 'checked' : '' }}>
                                                @elseif($saved === 'on')
                                                    <span class="badge bg-success">Present</span>
                                                @elseif($saved === 'off')
                                                    <span class="badge bg-danger">Absent</span>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>

                                @if($can_edit && count($student_list) > 0)
                                <button type="submit" class="btn btn-primary">
                                    @if($alreadyMarked)
                                        <i class="bi bi-save me-1"></i> Update Attendance
                                    @else
                                        <i class="bi bi-check2 me-1"></i> Submit Attendance
                                    @endif
                                </button>
                                @endif
                            </form>
                        </div>
                    </div>
                    @endif

                </div>
            </div>
            @include('layouts.footer')
        </div>
    </div>
</div>
<script>
    function updatePresentCount() {
        var el = document.getElementById('presentCount');
        if (!el) return;
        el.textContent = document.querySelectorAll('.att-check:checked').length;
    }
    function setAll(present) {
        document.querySelectorAll('.att-check').forEach(function (c) { c.checked = present; });
        updatePresentCount();
    }
    document.addEventListener('change', function (e) {
        if (e.target.classList && e.target.classList.contains('att-check')) updatePresentCount();
    });
    document.addEventListener('DOMContentLoaded', updatePresentCount);
</script>
@endsection
