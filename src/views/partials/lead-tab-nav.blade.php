{{--
    "Call History" tab link for the host's lead page tab bar. Pair with lead-tab-pane:
    @includeIf('call-logger::partials.lead-tab-nav', ['lead' => $enquiry])
    Tab bars of bare links (no <li>): add 'bare' => true.
    $callTracking and $leadCalls come from the provider's view composer.
--}}
@if ($callTracking)
    @unless($bare ?? false)<li class="nav-item">@endunless
        <a class="nav-link" data-bs-toggle="tab" href="#call-history-tab" role="tab">
            Call History @if($leadCalls->isNotEmpty())<span class="badge rounded-pill bg-primary ms-1">{{ $leadCalls->count() }}</span>@endif
        </a>
    @unless($bare ?? false)</li>@endunless
@endif
