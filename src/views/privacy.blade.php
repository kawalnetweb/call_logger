<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Privacy Policy | {{ $appName }}</title>
    <style>
        body { margin: 0; background: #f8fafc; color: #1e293b; font: 16px/1.65 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width: 760px; margin: 0 auto; padding: 32px 20px 64px; }
        h1 { font-size: 28px; margin: 0 0 4px; }
        h2 { font-size: 19px; margin: 32px 0 8px; }
        .muted { color: #64748b; font-size: 14px; }
        li { margin-bottom: 6px; }
        table { border-collapse: collapse; width: 100%; font-size: 15px; }
        th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        th { background: #f1f5f9; }
    </style>
</head>
<body>
<main>
    <h1>{{ $appName }}: Privacy Policy</h1>
    <p class="muted">Last updated {{ now()->format('j F Y') }}</p>

    <p>{{ $appName }} is a business app for counsellors who call leads on behalf of their organisation.
    It sends the calls made and received on a work phone to that organisation's CRM, so the organisation can
    see which leads were contacted. It is used only after the organisation gives the counsellor a login.</p>

    <h2>What the app collects</h2>
    <table>
        <tr><th>Data</th><th>Why</th></tr>
        <tr><td><strong>Call log</strong>: phone number, call type (incoming, outgoing, missed), date, time, duration and SIM slot of calls made after login</td><td>To record which leads were called and for how long, and to link each call to the right lead in the CRM.</td></tr>
        <tr><td><strong>Call recordings</strong> saved by the phone's own dialer</td><td>Uploaded with the call when the phone's dialer records calls, so the organisation can review conversations. The app does not record calls itself in this version.</td></tr>
        <tr><td><strong>Device details</strong>: brand, model, Android and app version, setup status</td><td>To support the counsellor and show which phones are working.</td></tr>
        <tr><td><strong>Login details</strong>: work email address</td><td>To sign the counsellor in to their organisation's CRM.</td></tr>
    </table>
    <p>Calls made before login are not read. The app does not collect contacts, messages, location, photos or
    any other files.</p>

    <h2>How it is used and shared</h2>
    <ul>
        <li>Data is sent only to the CRM of the organisation the counsellor works for, over an encrypted (HTTPS) connection.</li>
        <li>It is used only to manage the organisation's leads and calls. It is never sold, used for advertising or shared with anyone else.</li>
        <li>Within the organisation, counsellors see their own calls; administrators see the calls of their team.</li>
        <li>Recordings are stored privately and can only be played by authorised users of the CRM.</li>
    </ul>

    <h2>Background collection</h2>
    <p>While the counsellor is logged in, the app checks for new calls in the background, including when it is
    closed, so that no call is missed. The app shows what it collects before asking for any permission.</p>

    <h2>Retention and deletion</h2>
    <ul>
        @if($retentionMonths > 0)
            <li>Call recordings are deleted automatically {{ $retentionMonths }} months after the call.</li>
        @endif
        <li>Call details are kept as part of the organisation's lead records for as long as the organisation needs them.</li>
        <li>Logging out of the app stops all collection and deletes unsent data from the phone. Uninstalling the app removes all its data from the phone.</li>
        <li>To ask for your data to be corrected or deleted, contact your organisation{{ $contact ? ' or ' . $contact : '' }}.</li>
    </ul>

    <h2>Recording notice</h2>
    <p>Organisations using this app are responsible for telling the people they call that calls may be recorded,
    as required by applicable law, including India's Digital Personal Data Protection Act, 2023.</p>

    <h2>Contact</h2>
    <p>Questions about this policy: {{ $contact ?: 'contact the organisation that gave you access to the app' }}.</p>
</main>
</body>
</html>
