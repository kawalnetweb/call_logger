@extends($layout)
@section('title', 'Devices')
@php
    use Lefroy\CallLogger\App\Services\CallFormat;
    use Lefroy\CallLogger\App\Services\SyncSettings;
    $breadcrumb = config('call-logger.connect_page.breadcrumb_component');
    $stale = now()->subDay();
    $counts = [
        'total'    => $devices->count(),
        'active'   => $devices->filter(fn($d) => $d->is_active && $d->last_seen_at?->gt($stale))->count(),
        'inactive' => $devices->filter(fn($d) => $d->is_active && (!$d->last_seen_at || $d->last_seen_at->lte($stale)))->count(),
        'noRec'    => $devices->filter(fn($d) => CallFormat::phoneCannotRecord($d))->count(),
    ];
    $setupLabels = ['call_log' => 'Call log', 'files' => 'Files', 'battery_exempt' => 'Battery'];
@endphp
@section($section)
@if($breadcrumb)
    <x-dynamic-component :component="$breadcrumb" title="Devices"
        :links="[['name' => 'Call Tracking'], ['name' => 'Devices']]" />
@endif
<div class="{{ config('call-logger.connect_page.content_class') }} call-logger-calls">
    @if(session('status'))
        <div class="alert alert-success py-2">{{ session('status') }}</div>
    @endif

    <div class="row g-3 mb-3">
        @foreach([
            ['Phones', $counts['total'], 'fa-mobile-screen', 'primary', null],
            ['Active (24 h)', $counts['active'], 'fa-signal', 'success', null],
            ['Not seen in 24 h', $counts['inactive'], 'fa-triangle-exclamation', 'danger', 'Check the phone is on and logged in'],
            ["Can't record", $counts['noRec'], 'fa-microphone-slash', 'warning', 'Calls tracked without recordings'],
        ] as [$label, $value, $icon, $tone, $hint])
            <div class="col-6 col-xl-3">
                <div class="card clc-card clc-tile h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <span class="clc-tile-icon text-{{ $tone }} bg-{{ $tone }} bg-opacity-10"><i class="fa-solid {{ $icon }}"></i></span>
                        <div>
                            <div class="clc-tile-value">{{ $value }}</div>
                            <div class="clc-tile-label">{{ $label }}</div>
                            @if($hint)<div class="clc-tile-hint">{{ $hint }}</div>@endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card clc-card">
        <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2">
            <strong>{{ $counts['total'] }} {{ Str::plural('phone', $counts['total']) }}</strong>
            @if(Route::has('call-logger.connect'))
                <a href="{{ route('call-logger.connect') }}" class="btn btn-sm btn-outline-primary ms-auto"><i class="fa-solid fa-qrcode"></i> Connect phone</a>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 clc-table">
                <thead>
                    <tr>
                        <th>Counsellor</th>
                        <th>Phone</th>
                        <th>Last seen</th>
                        <th>Recording</th>
                        <th>Setup</th>
                        <th class="text-end">Calls</th>
                        <th class="text-end">Pending</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($devices as $device)
                        @php
                            [$recLabel, $recTone, $recHelp] = CallFormat::recordingCapability($device);
                            $missing = collect($setupLabels)->filter(fn($l, $k) => ($device->permissions[$k] ?? null) === false);
                            if (($device->permissions['recording_supported'] ?? true) === false) $missing->forget('files');
                            $isStale = !$device->last_seen_at || $device->last_seen_at->lte($stale);
                        @endphp
                        <tr class="{{ $device->is_active ? '' : 'opacity-50' }}">
                            <td class="fw-medium">{{ $device->employee?->name ?? '—' }}</td>
                            <td>
                                <div>{{ ucfirst($device->brand) }} {{ $device->model }}</div>
                                <div class="text-muted small">Android {{ $device->android_version }} · app {{ $device->app_version }}</div>
                            </td>
                            <td class="text-nowrap {{ $isStale && $device->is_active ? 'text-danger' : '' }}">
                                {{ $device->last_seen_at?->diffForHumans() ?? 'Never' }}
                                @if($device->last_call_at)<div class="text-muted small">Last call {{ $device->last_call_at->diffForHumans() }}</div>@endif
                            </td>
                            <td>
                                <span class="clc-badge clc-badge-{{ $recTone }}" title="{{ $recHelp }}">{{ $recLabel }}</span>
                                {{-- Sync settings, set on this page (Sync settings). --}}
                                @php($sync = SyncSettings::forDevice($device))
                                @if($sync['calls'] === 'enquiry')
                                    <div class="text-info small mt-1"><i class="fa-solid fa-filter"></i> Enquiry calls only</div>
                                @endif
                                @if(!$sync['upload_recordings'])
                                    <div class="text-warning small mt-1"><i class="fa-solid fa-microphone-slash"></i> Recordings off</div>
                                @endif
                                @foreach(SyncSettings::reportedSims($device) as $sim)
                                    @php($mode = ((array) $sync['sims'])[$sim['id']] ?? 'all')
                                    @if($mode !== 'all')
                                        <div class="small mt-1 {{ $mode === 'off' ? 'text-danger' : 'text-muted' }}">
                                            {{ $sim['name'] ?? 'SIM '.($sim['slot'] ?? '?') }}: {{ SyncSettings::MODES[$mode] }}
                                        </div>
                                    @endif
                                @endforeach
                            </td>
                            <td>
                                @if(!$device->is_active)
                                    <span class="clc-badge clc-badge-secondary">Blocked</span>
                                @elseif($missing->isEmpty())
                                    <span class="text-success small"><i class="fa-solid fa-check"></i> OK</span>
                                @else
                                    <span class="text-danger small" title="Open the app on this phone → Setup">Missing: {{ $missing->implode(', ') }}</span>
                                @endif
                            </td>
                            <td class="text-end">{{ $device->calls_count }}</td>
                            <td class="text-end {{ $device->pending_count > 0 ? 'text-warning fw-medium' : '' }}">{{ $device->pending_count }}</td>
                            <td class="text-end text-nowrap">
                                @if($canSetSync)
                                    <a href="{{ route('call-logger.devices.sync', $device->id) }}" class="btn btn-sm btn-outline-primary">
                                        <i class="fa-solid fa-sliders"></i> Sync settings
                                    </a>
                                @endif
                                @if($canBlock)
                                <form method="post" class="d-inline" action="{{ route('call-logger.devices.toggle', $device->id) }}"
                                      onsubmit="return confirm('{{ $device->is_active ? 'Block this phone? It will stop syncing until unblocked.' : 'Unblock this phone?' }}')">
                                    @csrf
                                    <button type="submit" class="btn btn-sm {{ $device->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                        {{ $device->is_active ? 'Block' : 'Unblock' }}
                                    </button>
                                </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-5">No phones connected yet. Use <strong>Connect phone</strong> to add one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
    .call-logger-calls .clc-card { border: 1px solid #e9edf3; border-radius: 10px; box-shadow: 0 1px 2px rgba(16, 24, 40, .04); }
    .call-logger-calls .clc-tile-icon { width: 40px; height: 40px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .call-logger-calls .clc-tile-value { font-size: 20px; font-weight: 600; line-height: 1.2; color: #0f172a; }
    .call-logger-calls .clc-tile-label { font-size: 12px; color: #64748b; }
    .call-logger-calls .clc-tile-hint { font-size: 11px; color: #94a3b8; }
    .call-logger-calls .clc-table thead th { background: #f8fafc; color: #64748b; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; white-space: nowrap; }
    .clc-badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; line-height: 1.6; white-space: nowrap; }
    .clc-badge-secondary { background: #f1f5f9; color: #64748b; }
    .clc-badge-success { background: #ecfdf5; color: #047857; }
    .clc-badge-info { background: #eff6ff; color: #1d4ed8; }
    .clc-badge-warning { background: #fef3c7; color: #92400e; }
</style>
@endsection
