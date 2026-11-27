{{-- "Connect phone" content, shared by the in-layout and standalone pages. --}}
<div class="call-logger-connect">
    <div class="clc-card">
        <div class="clc-qr-wrap">
            <div id="clc-qr" class="clc-qr" role="img" aria-label="Setup QR code for {{ $organisation }}"></div>
        </div>
        <div class="clc-steps">
            <h4>Connect a counsellor's phone</h4>
            <p class="clc-muted">Connecting to <strong>{{ $organisation }}</strong> · <span class="clc-mono">{{ $server }}</span></p>
            <ol>
                <li>Install the Call Tracker app on the phone (APK from your manager).</li>
                <li>Open the app and tap <strong>Scan QR code</strong>.</li>
                <li>Point the camera at this code.</li>
                <li>Log in with the counsellor's own CRM email and password, then finish the setup checklist.</li>
            </ol>
            <p class="clc-muted">No camera? Send this link to the phone (e.g. on WhatsApp) and tap it there:</p>
            <div class="clc-link">
                <input type="text" id="clc-link" value="{{ $link }}" readonly aria-label="Setup link">
                <button type="button" class="btn btn-primary btn-sm" id="clc-copy">Copy</button>
            </div>
            <p class="clc-muted clc-small">The code only tells the app which CRM to use. It does not log anyone in.</p>
        </div>
    </div>
</div>

<style>
    .call-logger-connect { padding: 16px 0; }
    .call-logger-connect .clc-card { display: flex; flex-wrap: wrap; gap: 32px; align-items: flex-start; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 24px; max-width: 900px; }
    .call-logger-connect .clc-qr-wrap { background: #fff; padding: 12px; border: 1px solid #e5e7eb; border-radius: 8px; }
    .call-logger-connect .clc-qr { width: 240px; height: 240px; }
    .call-logger-connect .clc-qr img, .call-logger-connect .clc-qr canvas { width: 240px !important; height: 240px !important; }
    .call-logger-connect .clc-steps { flex: 1 1 320px; min-width: 0; }
    .call-logger-connect .clc-steps ol { padding-left: 20px; margin: 12px 0 16px; }
    .call-logger-connect .clc-steps li { margin-bottom: 6px; }
    .call-logger-connect .clc-muted { color: #6b7280; }
    .call-logger-connect .clc-small { font-size: 12px; margin-top: 12px; }
    .call-logger-connect .clc-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; }
    .call-logger-connect .clc-link { display: flex; gap: 8px; }
    .call-logger-connect .clc-link input { flex: 1; min-width: 0; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; padding: 6px 8px; border: 1px solid #d1d5db; border-radius: 6px; }
</style>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    (function () {
        var link = @json($link);
        var target = document.getElementById('clc-qr');
        if (window.QRCode) {
            new QRCode(target, { text: link, width: 240, height: 240, correctLevel: QRCode.CorrectLevel.M });
        } else {
            target.textContent = 'QR code could not load. Use the link below instead.';
        }
        document.getElementById('clc-copy').addEventListener('click', function () {
            var input = document.getElementById('clc-link');
            input.select();
            (navigator.clipboard ? navigator.clipboard.writeText(link) : Promise.reject()).catch(function () {
                document.execCommand('copy');
            });
            this.textContent = 'Copied';
        });
    })();
</script>
