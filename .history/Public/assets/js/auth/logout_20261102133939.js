document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('form[data-auth="logout"]');

    if (!form) return;

    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        try {
            const response = await fetch('/auth/logout', {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    'Accept': 'application/json'
                }
            });

            const result = await response.json();

            if (response.ok && result.success && result.redirect) {
                window.location.href = result.redirect;
                return;
            }

            alert(result.message || 'Logout fehlgeschlagen');

        } catch (error) {
            console.error('Logout-Fehler:', error);
            alert('Verbindung zum Server fehlgeschlagen.');
        }
    });
});