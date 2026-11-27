{{--
    "Call History" tab content for the host's lead page. Pair with lead-tab-nav:
    @includeIf('call-logger::partials.lead-tab-pane', ['lead' => $enquiry])
--}}
@if ($callTracking)
    <div id="call-history-tab" class="tab-pane fade p-2">
        @include('call-logger::partials.lead-calls', ['calls' => $leadCalls, 'seesAll' => $seesAll])
    </div>
@endif
