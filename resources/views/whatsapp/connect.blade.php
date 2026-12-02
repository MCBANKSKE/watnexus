@extends('layouts.app')

@section('title', 'Connect WhatsApp')

@section('content')
    <div class="wa-connect">
        <div class="wa-connect__header">
            <p class="wa-connect__eyebrow">WHATSAPP CONNECTION</p>
            <h1>Connect your WhatsApp number.</h1>
            <p>Link a WhatsApp Business number to {{ $company?->name ?? 'your company' }} in a few clicks. We securely store the connection, subscribe to delivery updates and sync your phone numbers automatically.</p>
        </div>

        @if (session('oauth_error'))
            <div class="wa-connect__alert wa-connect__alert--error">{{ session('oauth_error') }}</div>
        @endif
        @if (session('oauth_success'))
            <div class="wa-connect__alert wa-connect__alert--success">{{ session('oauth_success') }}</div>
        @endif

        <div id="wa-status" class="wa-connect__alert" hidden role="status" aria-live="polite"></div>

        @unless ($embeddedSignupReady)
            <div class="wa-connect__alert wa-connect__alert--warning">
                Meta sign-up is not configured on this platform yet. The administrator must set
                <code>WHATSAPP_APP_ID</code>, <code>WHATSAPP_APP_SECRET</code> and <code>WHATSAPP_OAUTH_CONFIG_ID</code>
                (the Embedded Signup configuration ID). You can still use the manual setup below.
            </div>
        @endunless

        <div class="wa-connect__options">
            <article class="wa-connect__card wa-connect__card--featured">
                <span class="wa-connect__badge">RECOMMENDED</span>
                <h2>New WhatsApp number</h2>
                <p>Sign in with Facebook, create or pick your WhatsApp Business Account and verify a phone number. It is registered for the WhatsApp Cloud API automatically.</p>
                <button class="wa-connect__button" type="button" data-signup="new" @disabled(! $embeddedSignupReady)>
                    Continue with Facebook <span aria-hidden="true">→</span>
                </button>
            </article>

            <article class="wa-connect__card">
                <span class="wa-connect__badge wa-connect__badge--muted">QR CODE</span>
                <h2>Existing WhatsApp Business app</h2>
                <p>Already chatting with customers in the WhatsApp Business app? Keep using the app and link the same number by scanning a QR code from your phone.</p>
                <button class="wa-connect__button wa-connect__button--secondary" type="button" data-signup="coexistence" @disabled(! $embeddedSignupReady)>
                    Link with QR code
                </button>
            </article>

            <article class="wa-connect__card wa-connect__card--manual">
                <h2>Manual setup</h2>
                <p>Developers with an existing WhatsApp Business Account ID and permanent system-user token can enter them directly.</p>
                <a class="wa-connect__text-link" href="{{ $manualUrl }}">Use manual setup <span aria-hidden="true">→</span></a>
                @if ($appId)
                    <a class="wa-connect__text-link wa-connect__text-link--small" href="{{ route('whatsapp.oauth.authorize') }}">Popup blocked? Use the redirect sign-in</a>
                @endif
            </article>
        </div>

        <p class="wa-connect__footer"><a href="{{ $accountsUrl }}">← Back to WhatsApp accounts</a></p>
    </div>

    <style>
        .wa-connect { max-width: 1080px; margin: 56px auto 80px; padding: 0 24px; color: #172033; }
        .wa-connect__header { max-width: 680px; margin-bottom: 32px; }
        .wa-connect__eyebrow { color: #087f5b; font-size: .75rem; font-weight: 800; letter-spacing: .12em; margin: 0 0 10px; }
        .wa-connect h1 { font-size: clamp(2rem, 5vw, 3.25rem); letter-spacing: -.045em; line-height: 1.08; margin: 0 0 14px; }
        .wa-connect__header > p:last-child { color: #5e6879; font-size: 1.08rem; line-height: 1.6; }
        .wa-connect__options { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; }
        .wa-connect__card { background: #fff; border: 1px solid #e2e7ee; border-radius: 18px; display: flex; flex-direction: column; gap: 4px; min-height: 280px; padding: 27px; box-shadow: 0 8px 24px rgba(20, 33, 55, .05); }
        .wa-connect__card--featured { border: 2px solid #25d366; }
        .wa-connect__badge { align-self: flex-start; background: #e6f9ee; border-radius: 20px; color: #087f5b; font-size: .68rem; font-weight: 800; letter-spacing: .08em; padding: 5px 9px; }
        .wa-connect__badge--muted { background: #eef2f7; color: #44516a; }
        .wa-connect h2 { font-size: 1.25rem; margin: 18px 0 9px; }
        .wa-connect__card p { color: #5e6879; line-height: 1.55; margin: 0 0 18px; }
        .wa-connect__button { align-items: center; background: #087f5b; border: 0; border-radius: 9px; color: #fff; cursor: pointer; display: flex; font: inherit; font-weight: 700; gap: 12px; justify-content: center; margin-top: auto; padding: 12px 16px; text-decoration: none; }
        .wa-connect__button--secondary { background: #eef8f3; color: #087f5b; }
        .wa-connect__button:disabled { cursor: not-allowed; opacity: .55; }
        .wa-connect__text-link { color: #087f5b; font-weight: 700; margin-top: auto; text-decoration: none; }
        .wa-connect__text-link--small { font-size: .85rem; font-weight: 600; margin-top: 10px; }
        .wa-connect__alert { background: #eef2f7; border-radius: 9px; margin: 0 0 20px; padding: 12px 15px; line-height: 1.5; }
        .wa-connect__alert--error { background: #fff1f2; color: #a61b32; }
        .wa-connect__alert--success { background: #ecfdf3; color: #087f5b; }
        .wa-connect__alert--warning { background: #fff8e6; color: #7a4d00; }
        .wa-connect__footer { margin-top: 28px; }
        .wa-connect__footer a { color: #5e6879; text-decoration: none; }
        @media (max-width: 860px) { .wa-connect__options { grid-template-columns: 1fr; } .wa-connect__card { min-height: 0; } }
    </style>

    @if ($embeddedSignupReady)
        <script>
            window.fbAsyncInit = function () {
                FB.init({ appId: @json($appId), autoLogAppEvents: true, xfbml: false, version: @json($graphVersion) });
            };
        </script>
        <script async defer crossorigin="anonymous" src="https://connect.facebook.net/en_US/sdk.js"></script>
        <script>
            (function () {
                const statusBox = document.getElementById('wa-status');
                const buttons = document.querySelectorAll('[data-signup]');
                let session = {};
                let mode = 'new';

                function showStatus(message, kind) {
                    statusBox.hidden = false;
                    statusBox.className = 'wa-connect__alert' + (kind ? ' wa-connect__alert--' + kind : '');
                    statusBox.textContent = message;
                }

                function setBusy(busy) {
                    buttons.forEach((b) => { b.disabled = busy; });
                }

                // Meta posts the selected WABA / phone number IDs from the popup.
                window.addEventListener('message', (event) => {
                    if (!event.origin.endsWith('facebook.com')) return;
                    let data;
                    try { data = JSON.parse(event.data); } catch (e) { return; }
                    if (data.type !== 'WA_EMBEDDED_SIGNUP') return;

                    if (data.event === 'CANCEL') {
                        showStatus('Signup was cancelled' + (data.data?.current_step ? ' at step "' + data.data.current_step + '"' : '') + '.', 'warning');
                        setBusy(false);
                        return;
                    }
                    if (data.event === 'ERROR') {
                        showStatus(data.data?.error_message || 'Meta reported an error during signup.', 'error');
                        setBusy(false);
                        return;
                    }
                    session = data.data || {};
                });

                async function complete(code) {
                    showStatus('Finishing the connection… this can take a few seconds.');
                    // Give Meta's postMessage a moment to arrive if the code came first.
                    if (!session.waba_id) await new Promise((r) => setTimeout(r, 1500));

                    try {
                        const response = await fetch(@json(route('whatsapp.embedded-signup.complete')), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                            body: JSON.stringify({
                                code: code,
                                waba_id: session.waba_id || null,
                                phone_number_id: session.phone_number_id || null,
                                mode: mode,
                            }),
                        });
                        const payload = await response.json();
                        if (!response.ok || !payload.success) throw new Error(payload.message || 'Unable to connect WhatsApp.');

                        let message = payload.message;
                        if (payload.warnings && payload.warnings.length) message += ' Note: ' + payload.warnings.join(' ');
                        showStatus(message + ' Redirecting…', 'success');
                        setTimeout(() => { window.location.href = payload.redirect; }, 2500);
                    } catch (error) {
                        showStatus(error.message, 'error');
                        setBusy(false);
                    }
                }

                buttons.forEach((button) => button.addEventListener('click', () => {
                    if (typeof FB === 'undefined') {
                        showStatus('The Facebook SDK has not loaded yet. Check your ad-blocker and try again.', 'error');
                        return;
                    }
                    mode = button.dataset.signup;
                    session = {};
                    setBusy(true);
                    showStatus('Complete the steps in the Facebook window…');

                    const extras = { setup: {}, sessionInfoVersion: '3' };
                    extras.featureType = mode === 'coexistence' ? 'whatsapp_business_app_onboarding' : '';

                    FB.login((response) => {
                        if (response.authResponse && response.authResponse.code) {
                            complete(response.authResponse.code);
                        } else {
                            showStatus('The Facebook window was closed before finishing.', 'warning');
                            setBusy(false);
                        }
                    }, {
                        config_id: @json($configId),
                        response_type: 'code',
                        override_default_response_type: true,
                        extras: extras,
                    });
                }));
            })();
        </script>
    @endif
@endsection
