@extends($layout)
@section('title', 'Call Logs')
@php
    use Netweb\CallLogger\App\Services\CallFormat;
    use Netweb\CallLogger\App\Services\CallVisibility;

    $breadcrumb = config('call-logger.connect_page.breadcrumb_component');
    $contentClass = config('call-logger.connect_page.content_class');
    $answeredRate = $summary->total ? round($summary->answered / $summary->total * 100) : 0;
    $tiles = [
        ['Calls', (int) $summary->total, 'fa-phone', 'primary', null],
        ['Answered', (int) $summary->answered, 'fa-phone-volume', 'success', $summary->total ? $answeredRate . '% of calls' : null],
        ['Missed', (int) $summary->missed, 'fa-phone-slash', 'danger', null],
        ['Talk time', CallFormat::duration($summary->talk_time), 'fa-clock', 'info', $summary->answered ? 'avg ' . CallFormat::duration($summary->talk_time / max(1, $summary->answered)) : null],
        ['Matched to leads', (int) $summary->matched, 'fa-user-check', 'primary', $summary->total - $summary->matched > 0 ? ($summary->total - $summary->matched) . ' unmatched' : null],
        ['Recorded', (int) $summary->recorded, 'fa-microphone', 'warning', null],
    ];
    $activeFilters = collect($filters)->except(['from', 'to'])->filter(fn($v) => filled($v))->count();
@endphp
@section($section)
@if($breadcrumb)
    <x-dynamic-component :component="$breadcrumb" title="Call Logs"
        :links="[['name' => 'Call Tracking'], ['name' => 'Call Logs']]" />
@endif
<div class="{{ $contentClass }} call-logger-calls">

    {{-- Filters --}}
    <div class="card clc-card mb-3">
        <div class="card-body">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="from">From</label>
                    <input type="date" id="from" name="from" value="{{ $filters['from'] }}" class="form-control">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="to">To</label>
                    <input type="date" id="to" name="to" value="{{ $filters['to'] }}" class="form-control">
                </div>
                @if($seesAll)
                    <div class="col-6 col-md-3 col-xl-2">
                        <label class="form-label" for="employee">Counsellor</label>
                        <select id="employee" name="employee" class="form-select">
                            <option value="">All counsellors</option>
                            @foreach($employees as $e)
                                <option value="{{ $e->id }}" @selected((string) $filters['employee'] === (string) $e->id)>{{ $e->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="type">Call type</label>
                    <select id="type" name="type" class="form-select">
                        <option value="">All types</option>
                        @foreach(['outgoing' => 'Outgoing', 'incoming' => 'Incoming', 'missed' => 'Missed', 'rejected' => 'Rejected'] as $v => $l)
                            <option value="{{ $v }}" @selected($filters['type'] === $v)>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="matched">Lead</label>
                    <select id="matched" name="matched" class="form-select">
                        <option value="">All</option>
                        <option value="yes" @selected($filters['matched'] === 'yes')>Matched to a lead</option>
                        <option value="no" @selected($filters['matched'] === 'no')>Unmatched</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="recording">Recording</label>
                    <select id="recording" name="recording" class="form-select">
                        <option value="">All</option>
                        <option value="yes" @selected($filters['recording'] === 'yes')>With recording</option>
                        <option value="no" @selected($filters['recording'] === 'no')>Without recording</option>
                    </select>
                </div>
                <div class="col-12 col-md-6 col-xl-4">
                    <label class="form-label" for="phone">Phone number</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span>
                        <input type="search" id="phone" name="phone" value="{{ $filters['phone'] }}" placeholder="Search by number" class="form-control">
                    </div>
                </div>
                <div class="col-12 col-md-6 col-xl-8 d-flex gap-2 justify-content-md-end">
                    <a href="{{ url()->current() }}" class="btn btn-light">Reset</a>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Apply filters</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Summary --}}
    <div class="row g-3 mb-3">
        @foreach($tiles as [$label, $value, $icon, $tone, $hint])
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card clc-card clc-tile h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <span class="clc-tile-icon text-{{ $tone }} bg-{{ $tone }} bg-opacity-10"><i class="fa-solid {{ $icon }}"></i></span>
                        <div class="min-w-0">
                            <div class="clc-tile-value">{{ $value }}</div>
                            <div class="clc-tile-label">{{ $label }}</div>
                            @if($hint)<div class="clc-tile-hint">{{ $hint }}</div>@endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Calls --}}
    <div class="card clc-card">
        <div class="card-header bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <strong>{{ $calls->total() }} {{ Str::plural('call', $calls->total()) }}</strong>
                <span class="text-muted">· {{ \Carbon\Carbon::parse($filters['from'])->format('d M') }} – {{ \Carbon\Carbon::parse($filters['to'])->format('d M Y') }}</span>
                @if($activeFilters)<span class="badge bg-primary bg-opacity-10 text-primary ms-1">{{ $activeFilters }} {{ Str::plural('filter', $activeFilters) }}</span>@endif
            </div>
            @if($seesAll && Route::has('call-logger.connect'))
                <a href="{{ route('call-logger.connect') }}" class="btn btn-sm btn-outline-primary ms-auto"><i class="fa-solid fa-qrcode"></i> Connect phone</a>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 clc-table">
                <thead>
                    <tr>
                        <th>Date &amp; time</th>
                        @if($seesAll)<th>Counsellor</th>@endif
                        <th>Call</th>
                        <th>Lead</th>
                        <th class="text-end">Duration</th>
                        <th>Recording</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($calls as $call)
                        @php [$icon, $mod] = CallFormat::typeIcon($call->type); @endphp
                        <tr>
                            <td class="text-nowrap">
                                <div class="fw-medium">{{ $call->started_at->format('d M Y') }}</div>
                                <div class="text-muted small">{{ $call->started_at->format('h:i A') }}</div>
                            </td>
                            @if($seesAll)<td>{{ $call->employee?->name ?? '—' }}</td>@endif
                            <td class="text-nowrap">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="clc-type clc-type-{{ $mod }}" title="{{ ucfirst($call->type) }}"><i class="fa-solid {{ $icon }}"></i></span>
                                    <div>
                                        <div class="fw-medium">{{ CallFormat::phone($call->phone, $call->phone_raw) }}</div>
                                        <div class="text-muted small">{{ ucfirst($call->type) }}@if($call->sim_slot) · SIM {{ $call->sim_slot }}@endif</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                @if($call->enquiry)
                                    @if($leadUrl = CallVisibility::leadUrl($call->enquiry_id))
                                        <a href="{{ $leadUrl }}" class="fw-medium">{{ ucwords($call->enquiry->{$leadName}) }}</a>
                                    @else
                                        <span class="fw-medium">{{ ucwords($call->enquiry->{$leadName}) }}</span>
                                    @endif
                                @else
                                    <span class="clc-badge clc-badge-unmatched">Unmatched</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">{{ $call->duration > 0 ? CallFormat::duration($call->duration) : '—' }}</td>
                            <td>
                                @if($call->recording_status === 'uploaded' && !$call->recording_path)
                                    <span class="clc-badge clc-badge-secondary" title="Deleted after the retention period">Recording deleted</span>
                                @elseif($call->recording_status === 'uploaded')
                                    @include('call-logger::partials.player', ['call' => $call])
                                @else
                                    @php [$label, $tone] = CallFormat::recordingBadge($call->recording_status, $call); @endphp
                                    @if($tone === 'light')
                                        <span class="text-muted">—</span>
                                    @else
                                        <span class="clc-badge clc-badge-{{ $tone }}">{{ $label }}</span>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $seesAll ? 6 : 5 }}" class="text-center py-5">
                                <i class="fa-solid fa-phone-slash fa-2x text-muted mb-2"></i>
                                <div class="text-muted">No calls in this period.</div>
                                @if($activeFilters)<a href="{{ url()->current() }}" class="small">Clear filters</a>@endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($calls->hasPages())
            <div class="card-footer bg-white">{{ $calls->links() }}</div>
        @endif
    </div>
</div>

<style>
    .call-logger-calls .clc-card { border: 1px solid #e9edf3; border-radius: 10px; box-shadow: 0 1px 2px rgba(16, 24, 40, .04); }
    .call-logger-calls .form-label { font-size: 12px; font-weight: 500; color: #64748b; margin-bottom: 4px; }
    .call-logger-calls .clc-tile-icon { width: 40px; height: 40px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .call-logger-calls .clc-tile-value { font-size: 20px; font-weight: 600; line-height: 1.2; color: #0f172a; }
    .call-logger-calls .clc-tile-label { font-size: 12px; color: #64748b; }
    .call-logger-calls .clc-tile-hint { font-size: 11px; color: #94a3b8; }
    .call-logger-calls .min-w-0 { min-width: 0; }
    .call-logger-calls .clc-table thead th { background: #f8fafc; color: #64748b; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; border-bottom: 1px solid #e9edf3; white-space: nowrap; }
    .call-logger-calls .clc-table td { border-color: #f1f5f9; }
    .call-logger-calls .clc-type { width: 30px; height: 30px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; flex-shrink: 0; }
    .call-logger-calls .clc-type-out { background: #eff6ff; color: #2563eb; }
    .call-logger-calls .clc-type-in { background: #ecfdf5; color: #059669; }
    .call-logger-calls .clc-type-missed { background: #fef2f2; color: #dc2626; }
    .clc-type-out, .clc-type-in { transform: rotate(45deg); }
    .clc-badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; line-height: 1.6; white-space: nowrap; }
    .clc-badge-secondary { background: #f1f5f9; color: #64748b; }
    .clc-badge-warning { background: #fef3c7; color: #92400e; }
    .clc-badge-unmatched { background: #fff7ed; color: #c2410c; }
    .clc-type i { display: inline-block; }
</style>
@endsection
