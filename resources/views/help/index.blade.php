@extends('layouts.app')

@push('styles')
<style>
    .help-search { width: 320px; max-width: 100%; }
    .help-tabs .nav-link { color: #495057; white-space: nowrap; }
    .help-tabs .nav-link.active { font-weight: 600; }
    .help-tabs .badge-mine { font-size: .62rem; vertical-align: middle; }
    .help-section-title { font-size: .78rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #6c757d; border-bottom: 1px solid #e9ecef; padding-bottom: .35rem; margin: 1.5rem 0 .9rem; }
    .help-card { height: 100%; border-color: #e5e7eb; }
    .help-card .card-title { font-size: 1rem; font-weight: 600; margin-bottom: .25rem; }
    .help-where { font-size: .8rem; color: #6c757d; margin-bottom: .6rem; }
    .help-card ol, .help-card ul { padding-left: 1.15rem; margin-bottom: .5rem; font-size: .9rem; }
    .help-card li { margin-bottom: .2rem; }
    .help-tips { background: #fff8e6; border-left: 3px solid #f2c067; border-radius: 4px; padding: .5rem .75rem .25rem; font-size: .85rem; }
    .help-tips ul { margin-bottom: .25rem; }
    .help-matrix th, .help-matrix td { font-size: .82rem; vertical-align: middle; }
    .help-matrix td:first-child { font-weight: 500; }
    #helpNoResults { display: none; }
    /* Searching: show every tab's matching cards in one list. */
    .help-searching .help-tabs { display: none; }
    .help-searching .tab-pane { display: block !important; opacity: 1 !important; }
    .help-searching .tab-pane .help-pane-head { display: block !important; margin-top: 1.25rem; }
    .help-searching .tab-pane:first-child .help-pane-head { margin-top: 0; }
    .help-searching .tab-pane.help-hidden { display: none !important; }
    .help-pane-head { display: none; }
    .help-hidden { display: none !important; }
    @media print {
        .dga-sidebar, nav.navbar, .help-toolbar, .help-tabs, #watermark, footer { display: none !important; }
        .tab-pane { display: block !important; opacity: 1 !important; page-break-before: always; }
        .tab-pane:first-of-type { page-break-before: auto; }
        .help-pane-head { display: block !important; }
        .help-card { break-inside: avoid; }
        .help-open { display: none !important; }
        /* Use the full paper width: the sidebar is hidden, so drop the page's column widths. */
        .container { max-width: none !important; width: 100% !important; }
        .row > [class*="col-"] { flex: 0 0 100% !important; max-width: 100% !important; }
        #helpRoot { padding-left: 0 !important; }
        .table-responsive { overflow: visible !important; }
        .help-matrix { break-inside: avoid; }
        .help-section-title { break-after: avoid; }
        .help-card { height: auto !important; }
        [data-help-section] .row { display: block !important; margin: 0 !important; }
        [data-help-section] .row > [data-help-card] { padding: 0 !important; margin-bottom: .75rem; }
        .help-section-title { page-break-after: avoid; }
        .tab-content { padding: 0 !important; border: 0 !important; box-shadow: none !important; }
        .help-matrix { width: 100%; }
        .help-matrix th, .help-matrix td { font-size: .72rem; }
    }
</style>
@endpush

@section('content')
<div class="container">
    <div class="row justify-content-start">
        @include('layouts.left-menu')
        <div class="col-xs-11 col-sm-11 col-md-11 col-lg-10 col-xl-10 col-xxl-10">
            <div class="row pt-2">
                <div class="col ps-4" id="helpRoot">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <h1 class="display-6 mb-0"><i class="bi bi-question-circle me-2"></i>Help &amp; User Guide</h1>
                        <div class="d-flex gap-2 help-toolbar">
                            <input type="search" id="helpSearch" class="form-control form-control-sm help-search"
                                placeholder="Search features — e.g. attendance, report card, fee" aria-label="Search help">
                            <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" onclick="window.print()">
                                <i class="bi bi-printer me-1"></i> Print / Save as PDF
                            </button>
                        </div>
                    </div>
                    <p class="text-muted small mb-3">
                        Everything you can do in Deep Griha Academy, explained by role.
                        @if($role === 'teacher')
                            Tabs marked <span class="badge bg-success badge-mine">You</span> match your assignments this year.
                        @endif
                    </p>

                    <ul class="nav nav-tabs help-tabs flex-nowrap overflow-auto" role="tablist">
                        @foreach($tabs as $key => $tab)
                        <li class="nav-item" role="presentation">
                            <button class="nav-link {{ $key === $active ? 'active' : '' }}" id="tab-{{ $key }}"
                                data-bs-toggle="tab" data-bs-target="#pane-{{ $key }}" type="button" role="tab"
                                aria-controls="pane-{{ $key }}" aria-selected="{{ $key === $active ? 'true' : 'false' }}">
                                <i class="bi {{ $tab['icon'] }} me-1"></i>{{ $tab['label'] }}
                                @if($role === 'teacher' && in_array($key, $mine, true) && $key !== 'teacher')
                                    <span class="badge bg-success badge-mine ms-1">You</span>
                                @endif
                            </button>
                        </li>
                        @endforeach
                    </ul>

                    <div id="helpNoResults" class="alert alert-light border mt-3">
                        No features match your search. Try a shorter word, or check the <a href="#" onclick="clearHelpSearch();return false;">tabs</a>.
                    </div>

                    <div class="tab-content bg-white border border-top-0 p-3 p-md-4 mb-4 shadow-sm">
                        @foreach($tabs as $key => $tab)
                        @php $showLinks = in_array($key, $linkTabs, true); @endphp
                        <div class="tab-pane fade {{ $key === $active ? 'show active' : '' }}" id="pane-{{ $key }}" role="tabpanel" aria-labelledby="tab-{{ $key }}" data-help-pane>
                            <h2 class="h4 help-pane-head mb-1"><i class="bi {{ $tab['icon'] }} me-1"></i>{{ $tab['label'] }}</h2>
                            <p class="text-muted mb-1" data-help-intro>{{ $tab['intro'] }}</p>

                            @if($key === 'start' && !empty($matrix))
                            <div data-help-section>
                                <div class="help-section-title">Who can do what</div>
                                <div class="table-responsive" data-help-card data-help-text="who can do what roles admin class teacher subject teacher student overview">
                                    <table class="table table-sm table-bordered help-matrix mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Feature</th>
                                                <th>Admin</th>
                                                <th>Class Teacher</th>
                                                <th>Subject Teacher</th>
                                                <th>Student</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($matrix as $row)
                                            <tr>
                                                @foreach($row as $i => $cell)
                                                <td class="{{ $i > 0 && $cell === '—' ? 'text-muted text-center' : '' }}">{{ $cell }}</td>
                                                @endforeach
                                            </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            @endif

                            @foreach($tab['sections'] as $section)
                            @if(count($section['features']))
                            <div data-help-section>
                                <div class="help-section-title">{{ $section['title'] }}</div>
                                <div class="row g-3">
                                    @foreach($section['features'] as $f)
                                    @php
                                        $url = $showLinks ? \App\Http\Controllers\HelpController::linkUrl($f['link'] ?? null) : null;
                                        $searchText = strtolower(strip_tags(implode(' ', array_merge(
                                            [$f['title'], $f['where'] ?? '', $f['summary'] ?? '', $tab['label'], $section['title']],
                                            $f['steps'] ?? [], $f['tips'] ?? []
                                        ))));
                                    @endphp
                                    <div class="col-12 col-xl-6" data-help-card data-help-text="{{ $searchText }}">
                                        <div class="card help-card">
                                            <div class="card-body">
                                                <div class="d-flex justify-content-between align-items-start gap-2">
                                                    <h3 class="card-title">{{ $f['title'] }}</h3>
                                                    @if($url)
                                                    <a href="{{ $url }}" class="btn btn-sm btn-outline-primary py-0 text-nowrap help-open">Open <i class="bi bi-arrow-right-short"></i></a>
                                                    @endif
                                                </div>
                                                @if(!empty($f['where']))
                                                <div class="help-where"><i class="bi bi-geo-alt me-1"></i>{{ $f['where'] }}</div>
                                                @endif
                                                @if(!empty($f['summary']))
                                                <p class="mb-2" style="font-size:.9rem;">{{ $f['summary'] }}</p>
                                                @endif
                                                @if(!empty($f['steps']))
                                                <ol>
                                                    @foreach($f['steps'] as $step)<li>{{ $step }}</li>@endforeach
                                                </ol>
                                                @endif
                                                @if(!empty($f['tips']))
                                                <div class="help-tips">
                                                    <ul>
                                                        @foreach($f['tips'] as $tip)<li>{{ $tip }}</li>@endforeach
                                                    </ul>
                                                </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                    @endforeach
                                </div>
                            </div>
                            @endif
                            @endforeach
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
            @include('layouts.footer')
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var root = document.getElementById('helpRoot');
    var input = document.getElementById('helpSearch');
    var none = document.getElementById('helpNoResults');

    // Open the tab named in the address (#ct, #admin …) so links can point at a tab.
    function openTab(key) {
        var btn = document.getElementById('tab-' + key);
        if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
    }
    if (location.hash) openTab(location.hash.slice(1));
    document.querySelectorAll('.help-tabs button').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function () {
            history.replaceState(null, '', '#' + btn.id.replace('tab-', ''));
        });
    });

    function filter() {
        var words = input.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
        var searching = words.length > 0;
        root.classList.toggle('help-searching', searching);
        var total = 0;
        document.querySelectorAll('[data-help-pane]').forEach(function (pane) {
            var paneHits = 0;
            pane.querySelectorAll('[data-help-section]').forEach(function (sec) {
                var secHits = 0;
                sec.querySelectorAll('[data-help-card]').forEach(function (card) {
                    var text = card.getAttribute('data-help-text');
                    var hit = !searching || words.every(function (w) { return text.indexOf(w) !== -1; });
                    card.classList.toggle('help-hidden', !hit);
                    if (hit) secHits++;
                });
                sec.classList.toggle('help-hidden', searching && secHits === 0);
                paneHits += secHits;
            });
            pane.classList.toggle('help-hidden', searching && paneHits === 0);
            var intro = pane.querySelector('[data-help-intro]');
            if (intro) intro.classList.toggle('help-hidden', searching);
            total += paneHits;
        });
        none.style.display = searching && total === 0 ? 'block' : 'none';
    }
    input.addEventListener('input', filter);
    window.clearHelpSearch = function () { input.value = ''; filter(); input.focus(); };
})();
</script>
@endpush
@endsection
