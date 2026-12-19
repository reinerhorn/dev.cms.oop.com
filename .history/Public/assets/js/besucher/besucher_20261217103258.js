/**
 * =========================================================
 * BESUCHER – SELECT- UND FELDVERARBEITUNG
 * =========================================================
 *
 * Zuständig für:
 * - besuchertyp
 * - automatische Feldbefüllung
 *
 * Ausschließlich JavaScript.
 * Keine Abhängigkeit von page-admin.js.
 * Kein field-filler.js.
 */

(() => {
    'use strict';

    document.addEventListener('change', (event) => {

        const select = event.target;

        if (!(select instanceof HTMLSelectElement)) {
            return;
        }

        if (select.name !== 'besuchertyp' &&
            select.id !== 'besuchertyp') {
            return;
        }

        const form = select.closest('form');

        if (!form) {
            console.warn('Besucher: Formular nicht gefunden.');
            return;
        }

        const selectedType = select.value;

        console.log('Besucher – ausgewählter Typ:', selectedType);

        // Hier werden die bereits im Formular vorhandenen
        // Besucher-Datensätze ausgewertet.

        const fields = {
            besuchertyp: selectedType
        };

        Object.entries(fields).forEach(([name, value]) => {

            const field = form.elements.namedItem(name);

            if (!field || field === select) {
                return;
            }

            field.value = value;

            field.dispatchEvent(new Event('input', {
                bubbles: true
            }));

            field.dispatchEvent(new Event('change', {
                bubbles: true
            }));
        });

    });

    console.info('Besucher-JavaScript geladen.');

})();