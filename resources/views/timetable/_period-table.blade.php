<table class="table table-sm mb-1" id="{{ $tableId ?? '' }}">
    <thead class="table-light">
        <tr>
            <th style="width:28px;">#</th>
            <th>Label</th>
            <th style="width:110px;">Start</th>
            <th style="width:110px;">End</th>
            <th style="width:90px;" title="Tick for Break, Assembly, Wind-up … — periods that don't get a subject">No subject?</th>
            <th style="width:38px;"></th>
        </tr>
    </thead>
    <tbody>
        @forelse($periods as $i => $period)
        <tr>
            <td class="text-muted small align-middle">{{ $loop->iteration }}</td>
            <td>
                <input type="text" class="form-control form-control-sm" value="{{ $period->label }}" maxlength="50"
                    onchange="updatePeriod({{ $period->id }}, 'label', this.value, this)">
            </td>
            <td>
                <input type="time" class="form-control form-control-sm" value="{{ $period->start_time }}"
                    onchange="updatePeriod({{ $period->id }}, 'start_time', this.value, this)">
            </td>
            <td>
                <input type="time" class="form-control form-control-sm" value="{{ $period->end_time }}"
                    onchange="updatePeriod({{ $period->id }}, 'end_time', this.value, this)">
            </td>
            <td class="text-center align-middle">
                <input type="checkbox" class="form-check-input" {{ $period->is_break ? 'checked' : '' }}
                    onchange="updatePeriod({{ $period->id }}, 'is_break', this.checked ? 1 : 0, this)">
            </td>
            <td class="text-center align-middle">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1"
                    onclick="deletePeriod({{ $period->id }}, {{ !empty($isSchool) ? 'true' : 'false' }})" title="Delete">
                    <i class="bi bi-trash" style="font-size:0.8rem;"></i>
                </button>
            </td>
        </tr>
        @empty
        <tr><td colspan="6" class="text-muted small">No periods yet — click “Add Period”.</td></tr>
        @endforelse
    </tbody>
</table>
