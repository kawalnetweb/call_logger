@extends($layout)
@section('title', 'Sync settings')
@php
    $breadcrumb = config('call-logger.connect_page.breadcrumb_component');
    $phone = trim(ucfirst((string) $device->brand) . ' ' . $device->model);
    $simModes = (array) $settings['sims'];
@endphp
@section($section)
@if($breadcrumb)
    <x-dynamic-component :component="$breadcrumb" title="Sync settings"
        :links="[['name' => 'Call Tracking'], ['name' => 'Devices', 'url' => route('call-logger.devices')], ['name' => 'Sync settings']]" />
@endif
<div class="{{ config('call-logger.connect_page.content_class') }} call-logger-calls">
    <div class="card clc-card" style="max-width: 720px">
        <div class="card-header bg-white">
            <strong>{{ $device->employee?->name ?? '—' }}</strong>
            <span class="text-muted">· {{ $phone }}</span>
        </div>
        <form method="post" action="{{ route('call-logger.devices.sync.update', $device->id) }}" class="card-body">
            @csrf
            @method('PUT')
            @if(isset($errors) && $errors->any())
                <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
            @endif

            <div class="mb-4">
                <label class="form-label fw-semibold d-block">Which calls</label>
                @foreach($callModes as $value => $label)
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="calls" id="calls-{{ $value }}" value="{{ $value }}" @checked($settings['calls'] === $value)>
                        <label class="form-check-label" for="calls-{{ $value }}">
                            {{ $label }}
                            @if($value === 'enquiry')
                                <span class="text-muted small d-block">
                                    Only calls with a number that is an enquiry here are kept. Others (personal calls, another
                                    company's students on a shared phone) are not saved. A new caller who is not an enquiry yet is not saved either.
                                </span>
                            @endif
                        </label>
                    </div>
                @endforeach
            </div>

            <div class="mb-4">
                <label class="form-label fw-semibold d-block">Call recordings</label>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="upload_recordings" id="rec-on" value="1" @checked($settings['upload_recordings'])>
                    <label class="form-check-label" for="rec-on">Send recordings with each call</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="upload_recordings" id="rec-off" value="0" @checked(!$settings['upload_recordings'])>
                    <label class="form-check-label" for="rec-off">Don't send recordings (calls show as "No recording")</label>
                </div>
            </div>

            <label class="form-label fw-semibold d-block">SIM cards</label>
            @forelse($sims as $sim)
                <div class="row g-2 align-items-center mb-2">
                    <div class="col-sm-5">{{ $sim['name'] ?? 'SIM ' . ($sim['slot'] ?? '?') }}</div>
                    <div class="col-sm-7">
                        <select name="sims[{{ $sim['id'] }}]" class="form-select form-select-sm">
                            @foreach($modes as $value => $label)
                                <option value="{{ $value }}" @selected(($simModes[$sim['id']] ?? 'all') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @empty
                <p class="text-muted small mb-0">
                    The phone has not reported its SIM cards yet. Open the Call Tracker app on it once
                    (with phone permission allowed), then reload this page.
                </p>
            @endforelse
            <p class="text-muted small mt-2">
                "Not synced": calls on that SIM are not sent at all. A call whose SIM the phone cannot tell is sent.
            </p>

            <div class="d-flex gap-2 mt-4">
                <button type="submit" class="btn btn-primary">Save</button>
                <a href="{{ route('call-logger.devices') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
            @if(!empty($device->sync_settings['updated_at']))
                <div class="text-muted small mt-3">Last changed {{ \Illuminate\Support\Carbon::parse($device->sync_settings['updated_at'])->diffForHumans() }}</div>
            @endif
        </form>
    </div>
</div>
<style>
    .call-logger-calls .clc-card { border: 1px solid #e9edf3; border-radius: 10px; box-shadow: 0 1px 2px rgba(16, 24, 40, .04); }
</style>
@endsection
