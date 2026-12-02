@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/fullcalendar5.9.0.min.css') }}">
<script src="{{ asset('js/fullcalendar5.9.0.main.min.js') }}"></script>
<div class="container">
    <div class="row justify-content-start">
        @include('layouts.left-menu')
        <div class="col-xs-11 col-sm-11 col-md-11 col-lg-10 col-xl-10 col-xxl-10">
            <div class="row pt-2">
                <div class="col ps-4">
                    <div class="d-flex align-items-center justify-content-between">
                        <h1 class="display-6 mb-3">
                            <i class="bi bi-calendar2-week"></i> View Attendance
                        </h1>
                        <a href="{{ route('student.attendance.report', $student->id) }}" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-pie-chart me-1"></i> Attendance Report
                        </a>
                    </div>

                    <h5><i class="bi bi-person"></i> {{ $student->first_name }} {{ $student->last_name }}
                        @if($school_class)
                            <span class="text-muted fw-normal fs-6 ms-2">
                                {{ $school_class->class_name }}
                                @if($school_section) — {{ $school_section->section_name }} @endif
                            </span>
                        @endif
                    </h5>
                    <div class="mt-2">@include('session-messages')</div>
                    @if(in_array(auth()->user()->role, ['admin','teacher']))
                        <p class="small text-muted mb-0">
                            <i class="bi bi-info-circle me-1"></i>
                            Click a date number on the calendar to mark a missing day, or use the buttons in the table below to change a day.
                            @if(auth()->user()->role !== 'admin' && $isCt)
                                Class Teachers can edit the last {{ $editDays }} working days.
                            @endif
                            @if($isCt || auth()->user()->role === 'admin')
                                To correct the whole class at once, use
                                <a href="{{ route('attendance.create.show', ['class_id' => $class_id, 'section_id' => $section_id]) }}">Take / Edit Attendance</a>.
                            @endif
                        </p>
                    @endif
                    <div class="row mt-3">
                        <div class="col bg-white p-3 border shadow-sm">
                            <div id="attendanceCalendar"></div>
                        </div>
                    </div>

                    {{-- Inline attendance marking for a selected date --}}
                    @if($selected_date && !$attendance_for_date && $selectedDateNote && $has_promotion)
                        <div class="alert alert-secondary py-2 mt-3">
                            <i class="bi bi-lock me-1"></i> {{ $selectedDateNote }}
                        </div>
                    @endif

                    @if($selected_date && !$attendance_for_date && ($canMarkSelected || !$has_promotion) && in_array(auth()->user()->role, ['admin','teacher']))
                        <div class="row mt-3">
                            <div class="col bg-white border shadow-sm p-3">

                                @if(!$has_promotion)
                                    {{-- Student exists but has no class assignment yet --}}
                                    <div class="alert alert-warning mb-0">
                                        <i class="bi bi-exclamation-triangle"></i>
                                        This student has not been assigned to a class and section yet.
                                        Please assign them via <a href="{{ route('promotions.create') }}">Promotions</a>
                                        before marking attendance.
                                    </div>

                                @else
                                    <h6 class="mb-2">
                                        Mark attendance for <strong>{{ $selected_date }}</strong>
                                    </h6>
                                    <form method="POST" action="{{ route('attendances.store') }}" data-submit-once>
                                        @csrf
                                        <input type="hidden" name="attendance_date" value="{{ $selected_date }}">
                                        <input type="hidden" name="session_id"      value="{{ $current_school_session_id }}">
                                        <input type="hidden" name="class_id"        value="{{ $class_id }}">
                                        <input type="hidden" name="section_id"      value="{{ $section_id }}">
                                        <input type="hidden" name="course_id"       value="{{ $course_id }}">
                                        <input type="hidden" name="student_ids[]"   value="{{ $student->id }}">
                                        <input type="hidden" name="return_to"       value="student">

                                        <label class="me-3">
                                            <input type="radio" name="status[{{ $student->id }}]" value="on" checked> Present
                                        </label>
                                        <label class="me-3">
                                            <input type="radio" name="status[{{ $student->id }}]" value="off"> Absent
                                        </label>
                                        <button type="submit" class="btn btn-sm btn-primary ms-3">Save</button>
                                    </form>
                                @endif

                            </div>
                        </div>
                    @endif


                    @php
                        $isAdmin    = auth()->user()->role === 'admin';
                        $canManage  = $isAdmin || $isCt;
                    @endphp
                    <div class="row mt-4">
                        <div class="col bg-white border shadow-sm p-3">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th scope="col">Date</th>
                                        <th scope="col">Status</th>
                                        @if($canManage)
                                        <th scope="col">Action</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($attendances as $attendance)
                                        @php
                                            $recordDate = \Carbon\Carbon::parse($attendance->created_at)->startOfDay();
                                            $withinEditWindow = $isAdmin || $editableDates->contains($recordDate->toDateString());
                                        @endphp
                                        <tr>
                                            <td>{{ \Carbon\Carbon::parse($attendance->created_at)->format('d M Y') }}</td>
                                            <td>
                                                @if ($attendance->status == "on")
                                                    <span class="badge bg-success">Present</span>
                                                @else
                                                    <span class="badge bg-danger">Absent</span>
                                                @endif
                                            </td>
                                            @if($canManage)
                                            <td>
                                                @if($withinEditWindow)
                                                <form method="POST" action="{{ route('attendance.update', $attendance->id) }}" class="d-inline" data-submit-once>
                                                    @csrf
                                                    @if($attendance->status == "on")
                                                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Change to Absent">
                                                            <i class="bi bi-x-circle me-1"></i>Mark Absent
                                                        </button>
                                                    @else
                                                        <input type="hidden" name="present" value="1">
                                                        <button type="submit" class="btn btn-sm btn-outline-success py-0 px-2" title="Change to Present">
                                                            <i class="bi bi-check-circle me-1"></i>Mark Present
                                                        </button>
                                                    @endif
                                                </form>
                                                @else
                                                    <span class="text-muted small" title="Class Teachers can edit only the last {{ $editDays }} working days"><i class="bi bi-lock me-1"></i>Contact Admin to edit</span>
                                                @endif
                                            </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            @include('layouts.footer')
        </div>
    </div>
</div>
@php
$events = array();
if(count($attendances) > 0){
    foreach ($attendances as $attendance){
        $dateStr = \Carbon\Carbon::parse($attendance->created_at)->toDateString();
        if($attendance->status == "on"){
            $events[] = ['title'=> "Present", 'start' => $dateStr, 'color'=>'green'];
        } else {
            $events[] = ['title'=> "Absent", 'start' => $dateStr, 'color'=>'red'];
        }
    }
}
@endphp
<style>
/* Make ONLY the date number look clickable */
.fc-daygrid-day-number {
    cursor: pointer;
    font-weight: 600;
}

.fc-daygrid-day-number:hover {
    text-decoration: underline;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var calendarEl = document.getElementById('attendanceCalendar');
    var attEvents = @json($events);

    var calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        height: 350,
        events: attEvents,

        // Attach click ONLY to the date number, not the whole cell
        dayCellDidMount: function(info) {
            const dateNumber = info.el.querySelector('.fc-daygrid-day-number');

            if (dateNumber) {
                dateNumber.addEventListener('click', function(e) {
                    e.stopPropagation(); // prevents full cell click
                    const localDate =
                        info.date.getFullYear() + '-' +
                        String(info.date.getMonth() + 1).padStart(2, '0') + '-' +
                        String(info.date.getDate()).padStart(2, '0');

                    const url = new URL(window.location.href);
                    url.searchParams.set('date', localDate);
                    window.location.href = url.toString();
                });
            }
        }
    });

    calendar.render();
});
</script>

@endsection
