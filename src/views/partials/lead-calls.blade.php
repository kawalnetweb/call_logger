{{--
    Call history of one lead, for a tab on the host's lead page:
    @include('call-logger::partials.lead-calls', [
        'calls'   => CallVisibility::forLead($user, $lead->id),
        'seesAll' => CallVisibility::seesAll($user),
    ])
--}}
@php
    use Lefroy\CallLogger\App\Services\CallFormat;
    $answered = $calls->where('duration', '>', 0);
@endphp
<div class="call-logger-lead-calls">
    @if($calls->isEmpty())
        <div class="text-center text-muted py-4">
            <i class="fa-solid fa-phone fa-2x mb-2 opacity-50"></i>
            <div>No calls to this lead yet.</div>
            <small>Calls made from a counsellor's phone with the Call Tracker app appear here automatically.</small>
        </div>
    @else
        <div class="d-flex flex-wrap gap-2 mb-3">
            <span class="clc-chip"><i class="fa-solid fa-phone"></i> {{ $calls->count() }} {{ Str::plural('call', $calls->count()) }}</span>
            <span class="clc-chip"><i class="fa-solid fa-phone-volume"></i> {{ $answered->count() }} answered</span>
            <span class="clc-chip"><i class="fa-solid fa-clock"></i> {{ CallFormat::duration($calls->sum('duration')) }} talk time</span>
            <span class="clc-chip"><i class="fa-solid fa-calendar"></i> Last call {{ $calls->first()->started_at->diffForHumans() }}</span>
            @unless($seesAll)<span class="clc-chip text-muted">Showing calls from your phone only</span>@endunless
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 clc-table">
                <thead>
                    <tr>
                        <th>Date &amp; time</th>
                        <th>Counsellor</th>
                        <th>Call</th>
                        <th class="text-end">Duration</th>
                        <th>Recording</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($calls as $call)
                        @php [$icon, $mod] = CallFormat::typeIcon($call->type); @endphp
                        <tr>
                            <td class="text-nowrap">
                                <div class="fw-medium">{{ $call->started_at->format('d M Y') }}</div>
                                <div class="text-muted small">{{ $call->started_at->format('h:i A') }}</div>
                            </td>
                            <td>{{ $call->employee?->name ?? '—' }}</td>
                            <td class="text-nowrap">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="clc-type clc-type-{{ $mod }}" title="{{ ucfirst($call->type) }}"><i class="fa-solid {{ $icon }}"></i></span>
                                    <div>
                                        <div class="fw-medium">{{ ucfirst($call->type) }}</div>
                                        <div class="text-muted small">{{ CallFormat::phone($call->phone, $call->phone_raw) }}</div>
                                    </div>
                                </div>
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
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

@once
    <style>
        .call-logger-lead-calls .clc-chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: #f1f5f9; font-size: 12px; color: #334155; }
        .call-logger-lead-calls .clc-chip i { color: #64748b; font-size: 11px; }
        .call-logger-lead-calls .clc-table thead th { background: #f8fafc; color: #64748b; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; white-space: nowrap; }
        .call-logger-lead-calls .clc-type { width: 30px; height: 30px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; flex-shrink: 0; }
        .call-logger-lead-calls .clc-type-out { background: #eff6ff; color: #2563eb; }
        .call-logger-lead-calls .clc-type-in { background: #ecfdf5; color: #059669; }
        .call-logger-lead-calls .clc-type-missed { background: #fef2f2; color: #dc2626; }
        .clc-type-out, .clc-type-in { transform: rotate(45deg); }
    .clc-badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; line-height: 1.6; white-space: nowrap; }
    .clc-badge-secondary { background: #f1f5f9; color: #64748b; }
    .clc-badge-warning { background: #fef3c7; color: #92400e; }
    .clc-badge-unmatched { background: #fff7ed; color: #c2410c; }
    .clc-type i { display: inline-block; }
    </style>
@endonce
