{{--
    Compact recording player: a Play pill that swaps in the browser's audio
    player on first click, so a list of calls does not load every recording.
    @include('call-logger::partials.player', ['call' => $call])
--}}
<button type="button" class="clc-play" data-src="{{ route('call-logger.calls.recording', $call->id) }}"
        title="{{ $call->recording_name }}">
    <i class="fa-solid fa-play"></i>
    <span>Play</span>
    @if($call->recording_duration)
        <span class="clc-play-len">{{ \Netweb\CallLogger\App\Services\CallFormat::duration($call->recording_duration) }}</span>
    @endif
</button>
{{-- Recorded by the app itself (phone's dialer cannot record): the other caller may be quieter. --}}
@if(str_starts_with((string) $call->recording_name, 'calltracker_'))
    <span class="clc-app-rec" title="Recorded by the Call Tracker app on a phone whose dialer cannot record. The other person may sound quieter.">
        <i class="fa-solid fa-mobile-screen"></i> App
    </span>
@endif

@once
    <style>
        .clc-play { display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--theme-color, #1f5fad); color: var(--theme-color, #1f5fad); background: #fff; border-radius: 999px; padding: 3px 12px; font-size: 12px; line-height: 1.6; cursor: pointer; }
        .clc-play:hover { background: var(--theme-color, #1f5fad); color: #fff; }
        .clc-play .fa-play { font-size: 10px; }
        .clc-play-len { opacity: .7; }
        .clc-app-rec { margin-left: 6px; font-size: 11px; color: #64748b; white-space: nowrap; }
        .clc-audio { height: 32px; width: 240px; max-width: 100%; vertical-align: middle; }
    </style>
    <script>
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.clc-play');
            if (!btn) return;
            var audio = document.createElement('audio');
            audio.className = 'clc-audio';
            audio.controls = true;
            audio.autoplay = true;
            audio.src = btn.dataset.src;
            btn.replaceWith(audio);
        });
        // One recording at a time.
        document.addEventListener('play', function (e) {
            document.querySelectorAll('audio.clc-audio').forEach(function (a) { if (a !== e.target) a.pause(); });
        }, true);
    </script>
@endonce
