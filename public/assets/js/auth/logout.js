document.addEventListener('submit', async (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    if (form.dataset.auth !== 'logout') {
        return;
    }

    event.preventDefault();
    event.stopPropagation();

    if (form.dataset.submitting === 'true') {
        return;
    }

    form.dataset.submitting = 'true';

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json'
            }
        });

        if (
            response.redirected ||
            !response.headers.get('content-type')?.includes('application/json')
        ) {
            const target = response.url &&
                new URL(response.url).origin === window.location.origin
                ? response.url
                : '/de/login';

            window.location.assign(target);
            return;
        }

        const result = await response.json();

        if (response.ok && result.success && result.redirect) {
            window.location.assign(result.redirect);
            return;
        }

        alert(result.message || 'Logout fehlgeschlagen.');
    } catch (error) {
        console.error('Logout-Fehler:', error);
        alert('Verbindung zum Server fehlgeschlagen.');
    } finally {
        delete form.dataset.submitting;
    }
}, true);


// =============================================

// AUTOMATISCHE ABMELDUNG MIT WARNUNG NACH 14 MINUTEN
// ================================================

(() => {
    const IDLE_TIMEOUT = 15 * 60 * 1000;
    const WARNING_BEFORE_LOGOUT = 60 * 1000;
    const ACTIVITY_INTERVAL = 60 * 1000;

    let lastActivity = Date.now();
    let lastServerUpdate = 0;

    let warningTimer = null;
    let logoutTimer = null;
    let countdownInterval = null;

    let requestRunning = false;
    let loggingOut = false;
    let warningVisible = false;

    let warningOverlay = null;
    let countdownDisplay = null;
    let continueButton = null;
    let warningMessage = null;

    function getLogoutForm() {
        return document.querySelector(
            'form[data-auth="logout"]'
        );
    }

    async function updateServerActivity() {
        if (requestRunning || loggingOut) {
            return false;
        }

        const form = getLogoutForm();

        if (!form) {
            console.error('Logout-Formular wurde nicht gefunden.');
            return false;
        }

        const csrf = form.querySelector(
            'input[name="_csrf"]'
        )?.value;

        if (!csrf) {
            console.error('CSRF-Token für Aktivität fehlt.');
            return false;
        }

        requestRunning = true;

        try {
            const response = await fetch('/auth/activity', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'Accept': 'application/json'
                },
                body: new URLSearchParams({
                    _csrf: csrf
                })
            });

            if (
                response.redirected ||
                !response.headers.get('content-type')?.includes('application/json')
            ) {
                const target = response.url &&
                    new URL(response.url).origin === window.location.origin
                    ? response.url
                    : '/de/login';

                loggingOut = true;
                window.location.assign(target);
                return false;
            }

            const result = await response.json();

            if (!response.ok || !result.success) {
                loggingOut = true;
                window.location.assign('/de/login');
                return false;
            }

            lastServerUpdate = Date.now();
            return true;

        } catch (error) {
            console.error(
                'Aktivitätsmeldung fehlgeschlagen:',
                error
            );
            return false;

        } finally {
            requestRunning = false;
        }
    }

    function createWarning() {
        if (warningOverlay) {
            return;
        }

        const style = document.createElement('style');
        style.id = 'session-warning-styles';
        style.textContent = `
            #session-warning-overlay {
                position: fixed;
                inset: 0;
                z-index: 999999;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
                background: rgba(0, 0, 0, 0.65);
            }

            #session-warning-box {
                width: 100%;
                max-width: 440px;
                padding: 30px;
                border-radius: 10px;
                background: #fff;
                color: #222;
                text-align: center;
                box-shadow: 0 12px 40px rgba(0, 0, 0, 0.3);
                font-family: Arial, sans-serif;
            }

            #session-warning-box h2 {
                margin: 0 0 15px;
                font-size: 23px;
            }

            #session-warning-box p {
                margin: 10px 0;
                line-height: 1.5;
            }

            #session-warning-countdown {
                margin: 20px 0;
                font-size: 42px;
                font-weight: bold;
                color: #b42318;
                font-variant-numeric: tabular-nums;
            }

            #session-continue-button {
                min-height: 46px;
                padding: 12px 24px;
                border: 0;
                border-radius: 6px;
                background: #176b3a;
                color: #fff;
                font-size: 16px;
                font-weight: bold;
                cursor: pointer;
            }

            #session-continue-button:disabled {
                opacity: 0.6;
                cursor: wait;
            }

            #session-warning-message {
                min-height: 20px;
                margin-top: 12px;
                font-size: 14px;
                color: #b42318;
            }
        `;

        document.head.appendChild(style);

        warningOverlay = document.createElement('div');
        warningOverlay.id = 'session-warning-overlay';
        warningOverlay.setAttribute('role', 'presentation');

        warningOverlay.innerHTML = `
            <section
                id="session-warning-box"
                role="dialog"
                aria-modal="true"
                aria-labelledby="session-warning-title"
                aria-describedby="session-warning-description"
            >
                <h2 id="session-warning-title">
                    Sitzung läuft bald ab
                </h2>

                <p id="session-warning-description">
                    Wegen Inaktivität wirst du in einer Minute automatisch abgemeldet.
                </p>

                <div
                    id="session-warning-countdown"
                    aria-live="off"
                >01:00</div>

                <button
                    type="button"
                    id="session-continue-button"
                >
                    Weiterarbeiten
                </button>

                <div
                    id="session-warning-message"
                    aria-live="polite"
                ></div>
            </section>
        `;

        document.body.appendChild(warningOverlay);

        countdownDisplay = warningOverlay.querySelector(
            '#session-warning-countdown'
        );

        continueButton = warningOverlay.querySelector(
            '#session-continue-button'
        );

        warningMessage = warningOverlay.querySelector(
            '#session-warning-message'
        );

        continueButton.addEventListener('click', continueWorking);
    }

    function showWarning() {
        if (loggingOut || warningVisible) {
            return;
        }

        warningVisible = true;
        createWarning();

        warningOverlay.style.display = 'flex';
        warningMessage.textContent = '';
        continueButton.disabled = false;
        continueButton.focus();

        updateCountdown();
        countdownInterval = setInterval(updateCountdown, 250);
    }

    function hideWarning() {
        warningVisible = false;

        if (countdownInterval !== null) {
            clearInterval(countdownInterval);
            countdownInterval = null;
        }

        if (warningOverlay) {
            warningOverlay.style.display = 'none';
        }
    }

    function updateCountdown() {
        if (!warningVisible || loggingOut) {
            return;
        }

        const expiresAt = lastActivity + IDLE_TIMEOUT;
        const remaining = Math.max(0, expiresAt - Date.now());

        const totalSeconds = Math.ceil(remaining / 1000);
        const minutes = Math.floor(totalSeconds / 60);
        const seconds = totalSeconds % 60;

        countdownDisplay.textContent =
            String(minutes).padStart(2, '0') + ':' +
            String(seconds).padStart(2, '0');

        if (remaining <= 0) {
            hideWarning();
            automaticLogout();
        }
    }

    async function continueWorking() {
        if (loggingOut || !warningVisible || continueButton.disabled) {
            return;
        }

        continueButton.disabled = true;
        warningMessage.textContent = 'Sitzung wird verlängert ...';

        const success = await updateServerActivity();

        if (!success) {
            if (!loggingOut) {
                continueButton.disabled = false;
                warningMessage.textContent =
                    'Die Sitzung konnte nicht verlängert werden. Bitte erneut versuchen.';
            }
            return;
        }

        lastActivity = Date.now();
        lastServerUpdate = lastActivity;

        hideWarning();
        resetTimers();
    }

    function automaticLogout() {
        console.log('[Logout] automaticLogout() wurde aufgerufen');

        if (loggingOut) {
            return;
        }

        loggingOut = true;
        hideWarning();

        const form = getLogoutForm();

        if (form) {
            console.log('[Logout] requestSubmit() wird ausgeführt');
            form.requestSubmit();
            return;
        }

        window.location.assign('/de/login');
    }

    function resetTimers() {
        clearTimeout(warningTimer);
        clearTimeout(logoutTimer);

        const elapsed = Date.now() - lastActivity;
        const remaining = Math.max(0, IDLE_TIMEOUT - elapsed);
        const warningDelay = Math.max(
            0,
            remaining - WARNING_BEFORE_LOGOUT
        );

        warningTimer = setTimeout(showWarning, warningDelay);
        logoutTimer = setTimeout(automaticLogout, remaining);
    }

    function registerActivity() {
        if (loggingOut || warningVisible) {
            return;
        }

        lastActivity = Date.now();

        resetTimers();

        if (
            Date.now() - lastServerUpdate >= ACTIVITY_INTERVAL
        ) {
            updateServerActivity();
        }
    }

    const activityEvents = [
        'pointerdown',
        'keydown',
        'scroll',
        'touchstart',
        'mousemove'
    ];

    activityEvents.forEach((eventName) => {
        document.addEventListener(
            eventName,
            registerActivity,
            { passive: true }
        );
    });

    // Initiale Timer starten
    resetTimers();

})();
