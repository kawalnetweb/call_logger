{{--
    "Call" button for a lead: rings the logged-in user's phone through the Call
    Tracker app, and links the call to this lead. Renders nothing when the user
    may not call this lead.
    @includeIf('call-logger::partials.call-button', ['lead' => $enquiry])
--}}
@php
    $clcUser = auth()->guard(config('call-logger.connect_page.guard'))->user();
    $clcCanCall = Route::has('call-logger.leads.call') && \Lefroy\CallLogger\App\Services\ClickToCall::canCall($clcUser, $lead);
@endphp
@if($clcCanCall)
    <span class="clc-call-wrap">
        <button type="button" class="btn btn-success btn-sm clc-call-btn"
                data-url="{{ route('call-logger.leads.call', $lead->getKey()) }}">
            <i class="fa-solid fa-phone"></i> Call
        </button>
        <span class="clc-call-msg small ms-1" role="status" aria-live="polite"></span>
    </span>

    @once
        <script>
            document.addEventListener('click', function (e) {
                var btn = e.target.closest('.clc-call-btn');
                if (!btn || btn.disabled) return;
                var msg = btn.parentElement.querySelector('.clc-call-msg');
                btn.disabled = true;
                msg.className = 'clc-call-msg small ms-1 text-muted';
                msg.textContent = 'Sending to your phone…';
                fetch(btn.dataset.url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    credentials: 'same-origin'
                })
                    .then(function (r) { return r.json().catch(function () { return {ok: false, message: 'Could not reach the CRM (' + r.status + ').'}; }); })
                    .then(function (d) {
                        msg.className = 'clc-call-msg small ms-1 ' + (d.ok ? 'text-success' : 'text-danger');
                        msg.textContent = d.message || (d.ok ? 'Sent.' : 'Could not start the call.');
                    })
                    .catch(function () {
                        msg.className = 'clc-call-msg small ms-1 text-danger';
                        msg.textContent = 'Network error. Try again.';
                    })
                    .finally(function () { setTimeout(function () { btn.disabled = false; }, 3000); });
            });
        </script>
    @endonce
@endif
