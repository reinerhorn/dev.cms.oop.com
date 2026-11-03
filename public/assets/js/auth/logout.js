document.addEventListener('submit', async (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    if (form.dataset.auth !== 'logout') {
        return;
    }

    // Normales Absenden des Formulars verhindern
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
