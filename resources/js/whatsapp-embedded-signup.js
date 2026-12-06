const root = document.querySelector('[data-whatsapp-embedded-signup]');

if (root instanceof HTMLElement) {
    const form = root.querySelector('[data-whatsapp-signup-form]');
    const pinInput = root.querySelector('[data-whatsapp-signup-pin]');
    const submitButton = root.querySelector('[data-whatsapp-signup-button]');
    const status = root.querySelector('[data-whatsapp-signup-status]');

    if (
        form instanceof HTMLFormElement
        && pinInput instanceof HTMLInputElement
        && submitButton instanceof HTMLButtonElement
        && status instanceof HTMLElement
    ) {
        let sdkPromise = null;
        let sdkInitialized = false;
        let authorizationCode = null;
        let signupData = null;
        let completionStarted = false;

        const setStatus = (message, state = 'info') => {
            status.textContent = message;
            status.dataset.state = state;
            status.classList.toggle('text-rose-700', state === 'error');
            status.classList.toggle('dark:text-rose-300', state === 'error');
            status.classList.toggle('text-emerald-700', state === 'success');
            status.classList.toggle('dark:text-emerald-300', state === 'success');
            status.classList.toggle('text-slate-500', state === 'info');
            status.classList.toggle('dark:text-slate-400', state === 'info');
        };

        const setBusy = (busy) => {
            submitButton.disabled = busy;
            submitButton.setAttribute('aria-busy', busy ? 'true' : 'false');
            pinInput.disabled = busy;
            submitButton.textContent = busy
                ? root.dataset.statusWorking
                : root.dataset.statusButton;
        };

        const initializeFacebookSdk = () => {
            if (!sdkInitialized) {
                window.FB.init({
                    appId: root.dataset.appId,
                    autoLogAppEvents: true,
                    xfbml: false,
                    version: root.dataset.graphVersion,
                });

                sdkInitialized = true;
            }

            return window.FB;
        };

        const loadFacebookSdk = () => {
            if (window.FB) {
                return Promise.resolve(initializeFacebookSdk());
            }

            if (sdkPromise) {
                return sdkPromise;
            }

            sdkPromise = new Promise((resolve, reject) => {
                window.fbAsyncInit = () => {
                    resolve(initializeFacebookSdk());
                };

                const script = document.createElement('script');
                script.src = 'https://connect.facebook.net/en_US/sdk.js';
                script.async = true;
                script.defer = true;
                script.crossOrigin = 'anonymous';
                script.dataset.metaFacebookSdk = 'true';
                script.onerror = () => {
                    sdkPromise = null;
                    reject(new Error(root.dataset.statusSdkError));
                };

                document.head.appendChild(script);
            });

            return sdkPromise;
        };

        const completeSignup = async () => {
            if (!authorizationCode || !signupData || completionStarted) {
                return;
            }

            completionStarted = true;
            setBusy(true);
            setStatus(root.dataset.statusSaving);

            try {
                const response = await fetch(root.dataset.completeUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': root.dataset.csrfToken,
                    },
                    body: JSON.stringify({
                        code: authorizationCode,
                        waba_id: signupData.wabaId,
                        phone_number_id: signupData.phoneNumberId,
                        pin: pinInput.value.trim(),
                        nonce: root.dataset.nonce,
                    }),
                });

                const payload = await response.json();

                if (!response.ok) {
                    if (typeof payload.nonce === 'string' && payload.nonce.length === 64) {
                        root.dataset.nonce = payload.nonce;
                    }

                    throw new Error(payload.message || root.dataset.statusSaveError);
                }

                setStatus(payload.message || root.dataset.statusSuccess, 'success');
                window.location.assign(payload.redirect);
            } catch (error) {
                completionStarted = false;
                setBusy(false);
                setStatus(
                    error instanceof Error && error.message
                        ? error.message
                        : root.dataset.statusSaveError,
                    'error',
                );
            } finally {
                authorizationCode = null;
                signupData = null;
            }
        };

        const handleFacebookMessage = (event) => {
            let hostname = '';

            try {
                hostname = new URL(event.origin).hostname.toLowerCase();
            } catch {
                return;
            }

            if (hostname !== 'facebook.com' && !hostname.endsWith('.facebook.com')) {
                return;
            }

            let message;

            try {
                message = typeof event.data === 'string'
                    ? JSON.parse(event.data)
                    : event.data;
            } catch {
                return;
            }

            if (!message || message.type !== 'WA_EMBEDDED_SIGNUP') {
                return;
            }

            if (message.event === 'CANCEL') {
                authorizationCode = null;
                signupData = null;
                completionStarted = false;
                setBusy(false);
                setStatus(root.dataset.statusCancelled);
                return;
            }

            if (message.event === 'ERROR') {
                authorizationCode = null;
                signupData = null;
                completionStarted = false;
                setBusy(false);
                setStatus(root.dataset.statusFlowError, 'error');
                return;
            }

            if (message.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING') {
                authorizationCode = null;
                signupData = null;
                completionStarted = false;
                setBusy(false);
                setStatus(root.dataset.statusCoexistenceUnsupported, 'error');
                return;
            }

            if (message.event !== 'FINISH') {
                return;
            }

            const data = message.data ?? {};
            const messagingAccountIds = Array.isArray(data.messaging_account_ids)
                ? data.messaging_account_ids.filter((id) => typeof id === 'string' && /^[0-9]+$/.test(id))
                : [];
            const wabaId = messagingAccountIds.length === 1
                ? messagingAccountIds[0]
                : (typeof data.waba_id === 'string' ? data.waba_id : '');

            if (
                data.is_on_biz_app === true
                || !wabaId
                || typeof data.phone_number_id !== 'string'
                || !/^[0-9]+$/.test(data.phone_number_id)
            ) {
                authorizationCode = null;
                signupData = null;
                completionStarted = false;
                setBusy(false);
                setStatus(root.dataset.statusUnsupportedAssets, 'error');
                return;
            }

            signupData = {
                wabaId,
                phoneNumberId: data.phone_number_id,
            };

            setStatus(root.dataset.statusFinishReceived);
            completeSignup();
        };

        window.addEventListener('message', handleFacebookMessage);

        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (!pinInput.reportValidity() || !form.reportValidity() || submitButton.disabled) {
                return;
            }

            authorizationCode = null;
            signupData = null;
            completionStarted = false;
            setBusy(true);
            setStatus(root.dataset.statusLoadingSdk);

            try {
                const facebook = await loadFacebookSdk();

                setStatus(root.dataset.statusOpening);

                facebook.login((response) => {
                    const code = response?.authResponse?.code;

                    if (typeof code !== 'string' || code.length === 0) {
                        setBusy(false);
                        setStatus(root.dataset.statusLoginCancelled);
                        return;
                    }

                    authorizationCode = code;
                    setStatus(root.dataset.statusWaitingForAssets);
                    completeSignup();
                }, {
                    config_id: root.dataset.configId,
                    response_type: 'code',
                    override_default_response_type: true,
                    extras: {
                        version: 'v5',
                        features: [
                            {
                                name: 'whatsapp_business_app_onboarding',
                                enabled: false,
                            },
                        ],
                    },
                });
            } catch (error) {
                setBusy(false);
                setStatus(
                    error instanceof Error && error.message
                        ? error.message
                        : root.dataset.statusSdkError,
                    'error',
                );
            }
        });

        setStatus(root.dataset.statusReady);
    }
}
