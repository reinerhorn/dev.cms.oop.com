/**
 * Besucher-Verarbeitung
 * Automatische Feldbefüllung über besuchertyp
 */

document.addEventListener('change', function (event) {

    const select = event.target;

    if (!(select instanceof HTMLSelectElement)) {
        return;
    }

    const form = select.closest('form');

    if (!form) {
        return;
    }

    // Weitere Verarbeitung folgt ausschließlich
    // für das Besucherfeld besuchertyp.

});