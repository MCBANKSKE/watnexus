@extends('layouts.site')

@section('title', 'Connect WhatsApp — WatNexus')
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="page-hero">
        <div class="wrap">
            <span class="kicker">WhatsApp connection</span>
            <h1>Connect your WhatsApp number</h1>
            <p>Link a WhatsApp Business number to {{ $company?->name ?? 'your company' }} in a few clicks. We store the connection securely, subscribe to delivery updates and sync your phone numbers automatically.</p>
        </div>
    </section>

    <div class="wrap page-body">
        @if (session('oauth_error'))
            <div class="alert alert--error">{{ session('oauth_error') }}</div>
        @endif
        @if (session('oauth_success'))
            <div class="alert alert--success">{{ session('oauth_success') }}</div>
        @endif

        <div id="wa-status" class="alert" hidden role="status" aria-live="polite"></div>

        @unless ($embeddedSignupReady)
            <div class="alert alert--warning">
                <span>Meta sign-up is not configured on this platform yet. The administrator must set
                <code>WHATSAPP_APP_ID</code>, <code>WHATSAPP_APP_SECRET</code> and <code>WHATSAPP_OAUTH_CONFIG_ID</code>
                (the Embedded Signup configuration ID). You can still use the manual setup below.</span>
            </div>
        @endunless

        <div class="connect-grid">
            <article class="panel connect-card connect-card--featured">
                <span class="badge">RECOMMENDED</span>
                <h2>New WhatsApp number</h2>
                <p>Sign in with Facebook, create or pick your WhatsApp Business Account and verify a phone number. It is registered for the WhatsApp Cloud API automatically.</p>
                <button class="btn btn--primary btn--block" type="button" data-signup="new" @disabled(! $embeddedSignupReady)>
                    Continue with Facebook →
                </button>
            </article>

            <article class="panel connect-card">
                <span class="badge badge--muted">QR CODE</span>
                <h2>Existing WhatsApp Business app</h2>
                <p>Already chatting with customers in the WhatsApp Business app? Keep using the app and link the same number by scanning a QR code from your phone.</p>
                <button class="btn btn--ghost btn--block" type="button" data-signup="coexistence" @disabled(! $embeddedSignupReady)>
                    Link with QR code
                </button>
            </article>

            <article class="panel connect-card">
                <span class="badge badge--muted">ADVANCED</span>
                <h2>Manual setup</h2>
                <p>Developers with an existing WhatsApp Business Account ID and permanent system-user token can enter them directly.</p>
                <a class="text-link" href="{{ $manualUrl }}">Use manual setup →</a>
                @if ($appId)
                    <a class="text-link" style="font-weight:500;font-size:.88rem;margin-top:4px" href="{{ route('whatsapp.oauth.authorize') }}">Popup blocked? Use the redirect sign-in</a>
                @endif
            </article>
        </div>

        <p style="margin-top:20px;color:var(--text-muted);font-size:.92rem">Not sure which to pick? Read the <a class="text-link" href="{{ route('docs.show', 'connect-whatsapp') }}">connection guide</a>.</p>
        <a class="back-link" href="{{ $accountsUrl }}">← Back to WhatsApp accounts</a>
    </div>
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
                    statusBox.className = 'alert' + (kind ? ' alert--' + kind : ' alert--warning');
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
