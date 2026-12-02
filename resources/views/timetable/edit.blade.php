@extends('layouts.app')

@section('content')
@php
    $dayShort   = [1=>'Mon',2=>'Tue',3=>'Wed',4=>'Thu',5=>'Fri'];
    $selected   = $class_id && $section_id;
    $classLabel = $current ? trim($current->class_name . ' ' . $current->section_name) : '';
@endphp
<div class="container">
    <div class="row justify-content-start">
        @include('layouts.left-menu')
        <div class="col-xs-11 col-sm-11 col-md-11 col-lg-10 col-xl-10 col-xxl-10">
            <div class="row pt-2">
                <div class="col ps-4">

                    <h5 class="mb-1"><i class="bi bi-calendar4-week me-1"></i> Timetable</h5>
                    <p class="text-muted small mb-3">
                        Each class has its own periods and timings. Pick a class, set up its periods, then assign subjects to each day.
                    </p>

                    @include('session-messages')

                    {{-- ── CLASS LIST ─────────────────────────────────────────── --}}
                    @if($overview->count() > 1 || !$selected)
                    <div class="card border-0 shadow-sm mb-3" style="max-width:860px;">
                        <div class="card-header bg-white py-2 small fw-semibold">
                            <i class="bi bi-list-ul me-1"></i> {{ $isAdmin ? 'All class timetables' : 'Your class timetables' }}
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0" style="font-size:0.85rem;">
                                <thead class="table-light">
                                    <tr>
                                        <th>Class</th>
                                        <th>Class Teacher</th>
                                        <th style="width:220px;">Subjects filled</th>
                                        <th class="text-end" style="width:170px;"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($overview as $row)
                                    @php
                                        $isCurrent = $selected && (int)$row->class_id === (int)$class_id && (int)$row->section_id === (int)$section_id;
                                        $pct = $row->total > 0 ? min(100, round($row->filled / $row->total * 100)) : 0;
                                        $barClass = $row->filled === 0 ? 'bg-secondary' : ($pct >= 100 ? 'bg-success' : 'bg-warning');
                                    @endphp
                                    <tr class="{{ $isCurrent ? 'table-primary' : '' }}">
                                        <td class="fw-semibold">{{ $row->class_name }} {{ $row->section_name }}</td>
                                        <td class="text-muted">{{ $row->teachers ?: '—' }}</td>
                                        <td>
                                            @if($row->filled === 0)
                                                <span class="badge bg-light text-dark border">Not started</span>
                                            @else
                                                <div class="d-flex align-items-center gap-2">
                                                    <div class="progress flex-grow-1" style="height:6px;">
                                                        <div class="progress-bar {{ $barClass }}" style="width:{{ $pct }}%"></div>
                                                    </div>
                                                    <span class="small text-muted text-nowrap">{{ $row->filled }} / {{ $row->total }}</span>
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="{{ route('timetable.edit', ['class_id' => $row->class_id, 'section_id' => $row->section_id]) }}"
                                               class="btn btn-sm {{ $isCurrent ? 'btn-primary' : 'btn-outline-primary' }} py-0">
                                                <i class="bi bi-pencil me-1"></i>{{ $row->filled === 0 ? 'Create' : 'Edit' }}
                                            </a>
                                            <a href="{{ route('timetable.show', ['class_id' => $row->class_id, 'section_id' => $row->section_id]) }}"
                                               class="btn btn-sm btn-outline-secondary py-0" title="Full week view / print">
                                                <i class="bi bi-table"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    @empty
                                    <tr><td colspan="4" class="text-muted p-3">No classes found for the current session.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @endif

                    @if($selected)

                    <div class="d-flex align-items-center mb-2 gap-2 flex-wrap">
                        <h6 class="mb-0"><i class="bi bi-pencil-square me-1"></i> Editing: <span class="text-primary">{{ $classLabel }}</span></h6>
                        <a href="{{ route('timetable.show', ['class_id' => $class_id, 'section_id' => $section_id]) }}"
                           class="btn btn-sm btn-outline-secondary ms-auto">
                            <i class="bi bi-table me-1"></i> Full Week View
                        </a>
                    </div>

                    {{-- ── STEP 1: THIS CLASS'S PERIODS ───────────────────────── --}}
                    <div class="card border-0 shadow-sm mb-3" style="max-width:860px;">
                        <div class="card-header bg-white py-2 d-flex align-items-center">
                            <span class="small fw-semibold">
                                <span class="badge bg-primary me-1">1</span> Periods &amp; timings for {{ $classLabel }}
                            </span>
                            <span class="small text-muted ms-2 d-none d-md-inline">
                                — {{ $classPeriods->where('is_break', false)->count() }} periods,
                                {{ optional($classPeriods->first())->start_time }}–{{ optional($classPeriods->last())->end_time }}
                            </span>
                            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto py-0 px-2"
                                    data-bs-toggle="collapse" data-bs-target="#classPeriodPanel" style="font-size:0.75rem;">
                                <i class="bi bi-pencil me-1"></i> Edit periods
                            </button>
                        </div>
                        <div class="collapse {{ $open_periods ? 'show' : '' }}" id="classPeriodPanel">
                            <div class="card-body">
                                <div class="alert alert-info py-2 small mb-2">
                                    <i class="bi bi-info-circle me-1"></i>
                                    These periods apply <strong>only to {{ $classLabel }}</strong> — changing them does not affect any other class.
                                    They are used every day unless you customise a day below. Changes save automatically.
                                </div>
                                <div style="max-width:620px;">
                                    @include('timetable._period-table', ['periods' => $classPeriods, 'tableId' => 'period-setup-class'])
                                    <button type="button" class="btn btn-sm btn-outline-secondary mt-1" onclick="addPeriod(0, true)">
                                        <i class="bi bi-plus me-1"></i> Add Period
                                    </button>
                                </div>

                                <hr class="my-3">
                                <form method="POST" action="{{ route('timetable.period.copy-from') }}" class="d-flex flex-wrap gap-2 align-items-end"
                                      onsubmit="return confirm('Replace the periods of {{ $classLabel }} with the selected schedule? Subjects already entered are kept wherever the same period position exists; any in removed periods are cleared.');">
                                    @csrf
                                    <input type="hidden" name="class_id" value="{{ $class_id }}">
                                    <input type="hidden" name="section_id" value="{{ $section_id }}">
                                    <div>
                                        <label class="form-label small mb-1">Same timings as another class? Copy its periods:</label>
                                        <select name="source" class="form-select form-select-sm" required style="min-width:220px;">
                                            <option value="" selected disabled>Choose…</option>
                                            <option value="school">School default schedule</option>
                                            @foreach($copySources as $src)
                                                <option value="{{ $src->id }}">{{ optional($src->schoolClass)->class_name }} {{ $src->section_name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-files me-1"></i> Copy periods</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- ── STEP 2: SUBJECTS PER DAY ───────────────────────────── --}}
                    <div class="small fw-semibold mb-1"><span class="badge bg-primary me-1">2</span> Subjects for each day</div>

                    @if($classSubjects->isEmpty())
                        <div class="alert alert-warning py-2 small" style="max-width:860px;">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            No subjects are set up for {{ optional($current)->class_name }} yet — add them under Academic Settings first, then come back to fill the timetable.
                        </div>
                    @endif

                    <ul class="nav nav-tabs mb-0" id="dayTabs" role="tablist" style="max-width:860px;">
                        @foreach($days as $dayNum => $dayName)
                        <li class="nav-item" role="presentation">
                            <button class="nav-link {{ $dayNum == $active_day ? 'active' : '' }}"
                                id="tab-{{ $dayNum }}" data-bs-toggle="tab" data-bs-target="#day-{{ $dayNum }}"
                                type="button" role="tab">
                                {{ $dayShort[$dayNum] }}
                                @if(in_array($dayNum, $customDays))
                                    <span class="badge bg-primary ms-1" style="font-size:0.6rem;" title="This day has its own timings">✦</span>
                                @endif
                                @php
                                    $filledToday = collect($grid[$dayNum] ?? [])->filter()->count();
                                    $teachingToday = ($periodsByDay[$dayNum] ?? collect())->where('is_break', false)->count();
                                @endphp
                                <span class="small text-muted ms-1">{{ $filledToday }}/{{ $teachingToday }}</span>
                            </button>
                        </li>
                        @endforeach
                    </ul>

                    <div class="tab-content border border-top-0 bg-white p-3 shadow-sm mb-3" style="max-width:860px;">
                        @foreach($days as $dayNum => $dayName)
                        @php
                            $dayPeriods = $periodsByDay[$dayNum] ?? collect();
                            $isCustomDay = in_array($dayNum, $customDays);
                            $dayGrid = $grid[$dayNum] ?? [];
                        @endphp
                        <div class="tab-pane fade {{ $dayNum == $active_day ? 'show active' : '' }}" id="day-{{ $dayNum }}" role="tabpanel">

                            <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                                <span class="small fw-semibold text-muted">{{ $dayName }} timings:</span>
                                @if(!$isCustomDay)
                                    <span class="badge bg-secondary" style="font-size:0.7rem;">Same as every day</span>
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:0.75rem;"
                                        onclick="customiseDay({{ $dayNum }})">
                                        <i class="bi bi-pencil me-1"></i>Different timings on {{ $dayName }}
                                    </button>
                                @else
                                    <span class="badge bg-primary" style="font-size:0.7rem;">Own timings for {{ $dayName }}</span>
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:0.75rem;"
                                        data-bs-toggle="collapse" data-bs-target="#period-setup-{{ $dayNum }}">
                                        <i class="bi bi-clock me-1"></i>Edit {{ $dayName }} periods
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" style="font-size:0.75rem;"
                                        onclick="resetDay({{ $dayNum }})">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i>Use every-day timings
                                    </button>
                                @endif
                            </div>

                            @if($isCustomDay)
                            <div id="period-setup-{{ $dayNum }}" class="collapse mb-3" style="max-width:620px;">
                                @include('timetable._period-table', ['periods' => $dayPeriods, 'tableId' => 'period-setup-day-' . $dayNum])
                                <button type="button" class="btn btn-sm btn-outline-secondary mt-1" onclick="addPeriod({{ $dayNum }}, true)">
                                    <i class="bi bi-plus me-1"></i> Add Period
                                </button>
                            </div>
                            @endif

                            <form method="POST" action="{{ route('timetable.save') }}" data-submit-once>
                                @csrf
                                <input type="hidden" name="class_id" value="{{ $class_id }}">
                                <input type="hidden" name="section_id" value="{{ $section_id }}">
                                <input type="hidden" name="session_id" value="{{ $session_id }}">
                                <input type="hidden" name="weekday" value="{{ $dayNum }}">

                                <table class="table table-sm align-middle mb-2" style="max-width:440px;">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width:160px;">Period</th>
                                            <th>Subject</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($dayPeriods as $period)
                                        <tr class="{{ $period->is_break ? 'table-light' : '' }}">
                                            <td class="small text-nowrap">
                                                <span class="fw-semibold">{{ $period->label }}</span>
                                                <span class="text-muted d-block" style="font-size:0.72rem;">{{ $period->start_time }}–{{ $period->end_time }}</span>
                                            </td>
                                            <td>
                                                @if($period->is_break)
                                                    <span class="text-muted small fst-italic">Break</span>
                                                @else
                                                    <select name="slots[{{ $period->id }}]" class="form-select form-select-sm" style="font-size:0.82rem;">
                                                        <option value="">— free —</option>
                                                        @foreach($classSubjects as $cs)
                                                            <option value="{{ $cs->id }}" {{ isset($dayGrid[$period->id]) && $dayGrid[$period->id] == $cs->id ? 'selected' : '' }}>
                                                                {{ optional($cs->subject)->name }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @endif
                                            </td>
                                        </tr>
                                        @empty
                                        <tr><td colspan="2" class="text-muted small">No periods yet — add them in step 1 above.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>

                                <button type="submit" class="btn btn-sm btn-primary">
                                    <i class="bi bi-check2 me-1"></i> Save {{ $dayName }}
                                </button>
                            </form>
                        </div>
                        @endforeach
                    </div>

                    @elseif($overview->isNotEmpty())
                    <div class="alert alert-light border mt-2" style="max-width:520px;">
                        <i class="bi bi-arrow-up-circle me-1 text-muted"></i>
                        Click <strong>Create</strong> or <strong>Edit</strong> next to a class above.
                    </div>
                    @endif

                    {{-- ── SCHOOL DEFAULT (Admin) ─────────────────────────────── --}}
                    @if($isAdmin)
                    <div class="card border-0 shadow-sm mb-4 mt-4" style="max-width:860px;">
                        <div class="card-header bg-white py-2 d-flex align-items-center">
                            <span class="small fw-semibold"><i class="bi bi-building me-1"></i> School default period schedule</span>
                            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto py-0 px-2"
                                    data-bs-toggle="collapse" data-bs-target="#schoolPeriodPanel" style="font-size:0.75rem;">
                                <i class="bi bi-pencil me-1"></i> Edit
                            </button>
                        </div>
                        <div class="collapse" id="schoolPeriodPanel">
                            <div class="card-body">
                                <div class="alert alert-light border py-2 small mb-2">
                                    A class that hasn't set up its periods yet starts from this schedule.
                                    Changing it does <strong>not</strong> change classes that already have their own periods
                                    (use “Copy periods” inside a class for that).
                                </div>
                                <div style="max-width:620px;">
                                    @include('timetable._period-table', ['periods' => $schoolPeriods, 'tableId' => 'period-setup-school'])
                                    <button type="button" class="btn btn-sm btn-outline-secondary mt-1" onclick="addPeriod(0, false)">
                                        <i class="bi bi-plus me-1"></i> Add Period
                                    </button>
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
@push('scripts')
<script>
    var CSRF = '{{ csrf_token() }}';
    var CLASS_SCOPE = @json($selected ? ['class_id' => (int) $class_id, 'section_id' => (int) $section_id] : null);

    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json'},
            body: JSON.stringify(body)
        }).then(function (r) {
            return r.json().catch(function () { return {ok: false, error: r.status === 403 ? 'You are not allowed to change this.' : 'Server error (' + r.status + ')'}; });
        });
    }

    function reloadWith(params) {
        var url = new URL(window.location.href);
        Object.keys(params).forEach(function (k) { url.searchParams.set(k, params[k]); });
        window.location.href = url.toString();
    }

    var saveTimers = {};
    function updatePeriod(id, field, value, input) {
        clearTimeout(saveTimers[id + field]);
        saveTimers[id + field] = setTimeout(function () {
            post('{{ route("timetable.period.update") }}', {id: id, field: field, value: value}).then(function (d) {
                if (!d.ok) { alert('Not saved: ' + (d.error || 'unknown error')); return; }
                if (input) { input.classList.add('is-valid'); setTimeout(function () { input.classList.remove('is-valid'); }, 1200); }
            });
        }, 500);
    }

    function deletePeriod(id) {
        if (!confirm('Delete this period? Subjects entered in it (for this class only) will also be removed.')) return;
        post('{{ route("timetable.period.delete") }}', {id: id}).then(function (d) {
            if (d.ok) reloadWith({periods: 1});
            else alert('Delete failed: ' + (d.error || 'unknown'));
        });
    }

    function addPeriod(weekday, forClass) {
        var body = {weekday: weekday};
        if (forClass && CLASS_SCOPE) { body.class_id = CLASS_SCOPE.class_id; body.section_id = CLASS_SCOPE.section_id; }
        post('{{ route("timetable.period.add") }}', body).then(function (d) {
            if (!d.ok) { alert('Add failed: ' + (d.error || 'unknown')); return; }
            reloadWith(weekday === 0 ? {periods: 1} : {active_day: weekday});
        });
    }

    function resetDay(weekday) {
        var dayNames = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
        if (!confirm('Use the every-day timings for ' + dayNames[weekday] + ' again? Subjects stay in the same period positions where possible.')) return;
        post('{{ route("timetable.period.reset-day") }}', Object.assign({weekday: weekday}, CLASS_SCOPE)).then(function (d) {
            if (d.ok) reloadWith({active_day: weekday});
            else alert('Error: ' + (d.error || 'unknown'));
        });
    }

    function customiseDay(weekday) {
        var dayNames = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
        if (!confirm('Give ' + dayNames[weekday] + ' its own timings for this class? It starts as a copy of the every-day periods, and subjects already entered stay in place.')) return;
        post('{{ route("timetable.period.copy-defaults") }}', Object.assign({weekday: weekday}, CLASS_SCOPE)).then(function (d) {
            if (d.ok) reloadWith({active_day: weekday});
            else alert('Error: ' + (d.error || 'unknown'));
        });
    }
</script>
@endpush
@endsection
