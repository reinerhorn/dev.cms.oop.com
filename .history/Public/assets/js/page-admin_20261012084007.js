// =====================================
// Admin JavaScript
// =====================================
'use strict';

// =====================================================
// page-admin.js
// Admin-Formulare, Dropdown-Navigation und AJAX-Wechsel
// =====================================================

(function () {

    // -------------------------------------------------
    // 1. Formularfelder und Checkboxen
    // -------------------------------------------------

    document.addEventListener('change', function (event) {

        const target = event.target;

        // Checkbox: Einzel- oder Mehrfachauswahl
        if (
            target instanceof HTMLInputElement &&
            target.type === 'checkbox' &&
            target.id === 'multi_table'
        ) {
            const singleSelect = document.getElementById('table_single');
            const multiSelect = document.getElementById('table_multi');

            if (singleSelect && multiSelect) {
                singleSelect.style.display = target.checked ? 'none' : '';
                multiSelect.style.display = target.checked ? '' : 'none';
            }

            return;
        }

        // Die folgenden Funktionen gelten nur für Select-Felder.
        if (!(target instanceof HTMLSelectElement)) {
            return;
        }

        // Ausgewählten Wert in ein anderes Feld übernehmen
        const fillTarget = target.dataset.fillTarget;

        if (fillTarget) {
            const targetField = document.getElementById(fillTarget);

            if (targetField) {
                targetField.value = target.value || '';
            }
        }

        // Seite bei Änderung der Auswahl neu aufrufen
        if (target.dataset.redirectOnChange === '1') {
            const url = new URL(window.location.href);

            if (target.value === '') {
                url.searchParams.delete(target.name);
            } else {
                url.searchParams.set(target.name, target.value);
            }

            window.location.href = url.toString();
        }
    });


    // -------------------------------------------------
    // 2. Navigation: Dropdown öffnen und schließen
    // -------------------------------------------------

    document.addEventListener('click', function (event) {

        if (!(event.target instanceof Element)) {
            return;
        }

        const button = event.target.closest('.nav-dropdown-toggle');

        if (!button) {
            return;
        }

        event.preventDefault();

        const navItem = button.closest('.nav-item');

        if (!navItem) {
            return;
        }

        // Direkt zugehöriges Untermenü suchen
        const submenu = Array.from(navItem.children).find(function (child) {
            return child.matches('ul.dropdown-menu');
        });

        if (!submenu) {
            return;
        }

        // Aktuellen Zustand ermitteln
        const isOpen = button.getAttribute('aria-expanded') === 'true';

        // Untermenü umschalten
        submenu.hidden = isOpen;

        // Zustand und Tooltip aktualisieren
        button.setAttribute('aria-expanded', String(!isOpen));

        button.setAttribute(
            'title',
            isOpen ? 'Untermenü öffnen' : 'Untermenü schließen'
        );

        navItem.classList.toggle('dropdown-open', !isOpen);
    });


    // -------------------------------------------------
    // 3. AJAX-Navigation
    // -------------------------------------------------

    async function navigate(url, pushHistory) {

        try {
            const response = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            });

            // Bei einem Fehler normal laden
            if (!response.ok) {
                window.location.href = url;
                return;
            }

            const data = await response.json();

            if (
                !data ||
                data.error ||
                typeof data.navigation !== 'string' ||
                typeof data.content !== 'string'
            ) {
                window.location.href = url;
                return;
            }

            const nav = document.querySelector(
                'nav.main-nav.page-navigation'
            );

            const content = document.querySelector('main.content');

            // Ohne die benötigten Container normal laden
            if (!nav || !content) {
                window.location.href = url;
                return;
            }

            // Navigation und Seiteninhalt austauschen
            nav.innerHTML = data.navigation;
            content.innerHTML = data.content;

            // Navigations-ID übernehmen, falls vorhanden
            if (data.navId) {
                nav.id = data.navId;
            }

            // Neue Seite in den Browserverlauf aufnehmen
            if (pushHistory) {
                window.history.pushState({}, '', url);
            }

        } catch (error) {
            console.error('AJAX-Navigation fehlgeschlagen:', error);

            // Sicherheitsfallback: normale Navigation
            window.location.href = url;
        }
    }


    // -------------------------------------------------
    // 4. Klicks auf Navigationslinks abfangen
    // -------------------------------------------------

    document.addEventListener('click', function (event) {

        if (!(event.target instanceof Element)) {
            return;
        }

        const link = event.target.closest(
            'nav.main-nav.page-navigation a[href]'
        );

        if (!link) {
            return;
        }

        // Browserfunktionen wie Öffnen in neuem Tab erhalten
        if (
            event.ctrlKey ||
            event.metaKey ||
            event.shiftKey ||
            event.altKey ||
            event.button !== 0 ||
            link.target === '_blank' ||
            link.hasAttribute('download')
        ) {
            return;
        }

        const url = new URL(link.href, window.location.origin);

        // Externe Links nicht abfangen
        if (url.origin !== window.location.origin) {
            return;
        }

        // Reine Sprungmarken normal behandeln
        if (
            url.hash &&
            url.pathname === window.location.pathname &&
            url.search === window.location.search
        ) {
            return;
        }

        event.preventDefault();

        navigate(
            url.pathname + url.search + url.hash,
            true
        );
    });


    // -------------------------------------------------
    // 5. Browser Zurück und Vorwärts
    // -------------------------------------------------

    window.addEventListener('popstate', function () {

        navigate(
            window.location.pathname +
            window.location.search +
            window.location.hash,
            false
        );
    });


    // -------------------------------------------------
    // 6. Formular: Abbrechen setzt Felder zurück
    // -------------------------------------------------

    document.addEventListener('click', function (event) {

        if (!(event.target instanceof Element)) {
            return;
        }

        const button = event.target.closest(
            'button[name="action"][value="cancel"]'
        );

        if (!button) {
            return;
        }

        const form = button.closest('form');

        if (form) {
            form.reset();
        }
    });


    // -------------------------------------------------
    // 7. Page Generator: vorhandenen Slug bestätigen
    // -------------------------------------------------

    document.addEventListener('submit', function (event) {

        const form = event.target;

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const slugMode = form.querySelector('[name="slug_mode"]');
        const slugField = form.querySelector('[name="slug"]');
        const newSlugField = form.querySelector('[name="new_slug"]');

        // Nur Formulare mit allen drei Feldern bearbeiten
        if (!slugMode || !slugField || !newSlugField) {
            return;
        }

        // Nur beim Erzeugen eines neuen Slugs prüfen
        if (slugMode.value !== 'new') {
            return;
        }

        const newSlug = newSlugField.value.trim();

        if (!newSlug) {
            return;
        }

        // Prüfen, ob der Slug bereits vorhanden ist
        const existingSlug = Array.from(
            slugField.options
        ).some(function (option) {
            return option.value === newSlug;
        });

        if (!existingSlug) {
            return;
        }

        const useExisting = window.confirm(
            'Slug "' + newSlug + '" ist bereits vorhanden.\n\n' +
            'Soll dieser Slug trotzdem verwendet werden?'
        );

        if (!useExisting) {
            event.preventDefault();
            return;
        }

        // Bestätigung für den Server setzen
        let confirmationField = form.querySelector(
            '[name="allow_existing_slug"]'
        );

        if (!confirmationField) {
            confirmationField = document.createElement('input');

            confirmationField.type = 'hidden';
            confirmationField.name = 'allow_existing_slug';
            confirmationField.value = '1';

            form.appendChild(confirmationField);
        }
    });

})();
