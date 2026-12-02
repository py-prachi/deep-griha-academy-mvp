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
                                        <th>Timings</th>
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
                                            @if($row->custom_timings)
                                                <span class="badge bg-warning text-dark" title="{{ $row->timing_reason ?: 'No reason given' }}">
                                                    <i class="bi bi-clock-history me-1"></i>Custom
                                                </span>
                                            @else
                                                <span class="badge bg-light text-muted border">School default</span>
                                            @endif
                                        </td>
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
                                    <tr><td colspan="5" class="text-muted p-3">No classes found for the current session.</td></tr>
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

                    {{-- ── STEP 1: TIMINGS ───────────────────────────────────── --}}
                    @php
                        $isCustom   = $current->custom_timings;
                        $needReason = !$current->pre_primary;
                    @endphp
                    <div class="card border-0 shadow-sm mb-3" style="max-width:860px;">
                        <div class="card-header bg-white py-2 d-flex align-items-center flex-wrap gap-1">
                            <span class="small fw-semibold">
                                <span class="badge bg-primary me-1">1</span> Timings for {{ $classLabel }}
                            </span>
                            @if($isCustom)
                                <span class="badge bg-warning text-dark ms-2"><i class="bi bi-clock-history me-1"></i>Custom timings</span>
                            @else
                                <span class="badge bg-light text-muted border ms-2">School default timings</span>
                            @endif
                            <span class="small text-muted ms-2 d-none d-md-inline">
                                {{ $classPeriods->where('is_break', false)->count() }} periods,
                                {{ optional($classPeriods->first())->start_time }}–{{ optional($classPeriods->last())->end_time }}
                            </span>
                            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto py-0 px-2"
                                    data-bs-toggle="collapse" data-bs-target="#classPeriodPanel" style="font-size:0.75rem;">
                                <i class="bi bi-chevron-down me-1"></i> {{ $isCustom ? 'Edit timings' : 'Show timings' }}
                            </button>
                        </div>
                        <div class="collapse {{ $open_periods || $errors->any() ? 'show' : '' }}" id="classPeriodPanel">
                            <div class="card-body">

                            @if(!$isCustom)
                                <div class="alert alert-light border py-2 small mb-2">
                                    <i class="bi bi-building me-1"></i>
                                    {{ $classLabel }} follows the <strong>school default timings</strong>. If Admin changes them, this class updates automatically.
                                </div>
                                <table class="table table-sm mb-3" style="max-width:420px; font-size:0.85rem;">
                                    <tbody>
                                    @foreach($classPeriods as $p)
                                        <tr class="{{ $p->is_break ? 'table-light' : '' }}">
                                            <td class="fw-semibold">{{ $p->label }}</td>
                                            <td class="text-muted">{{ $p->start_time }}–{{ $p->end_time }}</td>
                                            <td class="text-muted small">{{ $p->is_break ? 'no subject' : '' }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>

                                <form method="POST" action="{{ route('timetable.class.custom') }}" style="max-width:620px;">
                                    @csrf
                                    <input type="hidden" name="class_id" value="{{ $class_id }}">
                                    <input type="hidden" name="section_id" value="{{ $section_id }}">
                                    <label class="form-label small fw-semibold mb-1">Does this class need different timings?</label>
                                    <textarea name="reason" rows="2" class="form-control form-control-sm mb-1 @error('reason') is-invalid @enderror"
                                        placeholder="{{ $needReason ? 'Reason (required) — e.g. class ends at 2:30 because …' : 'Reason (optional) — e.g. Nursery runs 9:30–12:30' }}"
                                        {{ $needReason ? 'required minlength=5' : '' }}>{{ old('reason') }}</textarea>
                                    @error('reason')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                    <div class="small text-muted mb-2">
                                        @if($needReason)
                                            Classes 1–8 normally follow the school timings, so the reason is shown to Admin on their dashboard.
                                        @else
                                            Pre-primary classes can set their own timings freely.
                                        @endif
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-pencil me-1"></i> Use different timings for this class
                                    </button>
                                </form>
                            @else
                                <div class="alert alert-warning py-2 small mb-2">
                                    <i class="bi bi-clock-history me-1"></i>
                                    {{ $classLabel }} uses <strong>its own timings</strong>, different from the school default — changes here affect only this class and save automatically.
                                    <div class="mt-1">
                                        <strong>Reason:</strong> {{ $current->timing_reason ?: '— none given —' }}
                                        @if($current->timing_set_at)
                                            <span class="text-muted">(last changed {{ $current->timing_set_at->format('d M Y') }})</span>
                                        @endif
                                        <a href="#" class="ms-1" data-bs-toggle="collapse" data-bs-target="#reasonEdit">edit reason</a>
                                    </div>
                                    <form method="POST" action="{{ route('timetable.class.custom') }}" class="collapse mt-2 {{ $errors->has('reason') ? 'show' : '' }}" id="reasonEdit">
                                        @csrf
                                        <input type="hidden" name="class_id" value="{{ $class_id }}">
                                        <input type="hidden" name="section_id" value="{{ $section_id }}">
                                        <div class="d-flex gap-2">
                                            <input type="text" name="reason" class="form-control form-control-sm @error('reason') is-invalid @enderror" maxlength="500"
                                                   value="{{ old('reason', $current->timing_reason) }}" {{ $needReason ? 'required minlength=5' : '' }}>
                                            <button class="btn btn-sm btn-primary">Save</button>
                                        </div>
                                        @error('reason')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                    </form>
                                </div>
                                <div style="max-width:620px;">
                                    @include('timetable._period-table', ['periods' => $classPeriods, 'tableId' => 'period-setup-class'])
                                    <button type="button" class="btn btn-sm btn-outline-secondary mt-1" onclick="addPeriod(0, true)">
                                        <i class="bi bi-plus me-1"></i> Add Period
                                    </button>
                                </div>
                                <form method="POST" action="{{ route('timetable.class.default') }}" class="mt-3"
                                      onsubmit="return confirm('Go back to the school default timings for {{ $classLabel }}? Subjects stay in the same period positions; any in periods the default doesn\'t have are cleared.');">
                                    @csrf
                                    <input type="hidden" name="class_id" value="{{ $class_id }}">
                                    <input type="hidden" name="section_id" value="{{ $section_id }}">
                                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-arrow-counterclockwise me-1"></i> Go back to school default timings</button>
                                </form>
                            @endif

                                <hr class="my-3">
                                <form method="POST" action="{{ route('timetable.period.copy-from') }}" class="d-flex flex-wrap gap-2 align-items-end"
                                      onsubmit="return confirm('Use the same timings as the selected class for {{ $classLabel }}? Subjects already entered are kept wherever the same period position exists.');">
                                    @csrf
                                    <input type="hidden" name="class_id" value="{{ $class_id }}">
                                    <input type="hidden" name="section_id" value="{{ $section_id }}">
                                    <div>
                                        <label class="form-label small mb-1">Same timings as another class?</label>
                                        <select name="source" class="form-select form-select-sm" required style="min-width:200px;">
                                            <option value="" selected disabled>Choose class…</option>
                                            @foreach($copySources as $src)
                                                <option value="{{ $src->id }}">{{ optional($src->schoolClass)->class_name }} {{ $src->section_name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="flex-grow-1" style="min-width:200px;">
                                        <label class="form-label small mb-1">Reason {{ $needReason ? '(needed if that class has custom timings)' : '(optional)' }}</label>
                                        <input type="text" name="reason" class="form-control form-control-sm" maxlength="500">
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-files me-1"></i> Copy timings</button>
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
                                @if(!$isCustom)
                                    <span class="badge bg-light text-muted border" style="font-size:0.7rem;">School default</span>
                                @elseif(!$isCustomDay)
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
                                                    <span class="text-muted small fst-italic">{{ $period->label }} — no subject</span>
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
                                        <tr><td colspan="2" class="text-muted small">No periods set up — see step 1 above.</td></tr>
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
                            <span class="small fw-semibold"><i class="bi bi-building me-1"></i> School default timings</span>
                            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto py-0 px-2"
                                    data-bs-toggle="collapse" data-bs-target="#schoolPeriodPanel" style="font-size:0.75rem;">
                                <i class="bi bi-pencil me-1"></i> Edit
                            </button>
                        </div>
                        <div class="collapse" id="schoolPeriodPanel">
                            <div class="card-body">
                                @php $followers = $overview->where('custom_timings', false); @endphp
                                <div class="alert alert-warning py-2 small mb-2">
                                    <i class="bi bi-exclamation-triangle me-1"></i>
                                    Changes here apply immediately to <strong>every class on the school default timings</strong>
                                    ({{ $followers->count() }} of {{ $overview->count() }}: {{ $followers->pluck('label')->implode(', ') ?: 'none' }}).
                                    Classes with custom timings are not affected. Deleting a period also clears the subjects entered in it for those classes.
                                </div>
                                <div style="max-width:620px;">
                                    @include('timetable._period-table', ['periods' => $schoolPeriods, 'tableId' => 'period-setup-school', 'isSchool' => true])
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

    function deletePeriod(id, isSchool) {
        var msg = isSchool
            ? 'Delete this period from the SCHOOL DEFAULT timings? Every class on the default timings loses this period, and subjects entered in it are removed.'
            : 'Delete this period? Subjects entered in it (for this class only) will also be removed.';
        if (!confirm(msg)) return;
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
