document.addEventListener('change', function (e) {

    // =====================================
    // Checkbox: Mehrfachauswahl umschalten
    // =====================================
    if (
        e.target instanceof HTMLInputElement
        && e.target.type === 'checkbox'
        && e.target.id === 'multi_table'
    ) {
        const singleSelect = document.getElementById('table_single');
        const multiSelect  = document.getElementById('table_multi');

        if (singleSelect && multiSelect) {
            if (e.target.checked) {
                singleSelect.style.display = 'none';
                multiSelect.style.display = '';
            } else {
                multiSelect.style.display = 'none';
                singleSelect.style.display = '';
            }
        }

        return;
    }

    const select = e.target;
    if (!(select instanceof HTMLSelectElement)) {
        return;
    }

    // =========================
    // 1️⃣ Feld automatisch füllen
    // =========================
    const fillTarget = select.dataset.fillTarget;
    if (fillTarget) {
        const targetField = document.getElementById(fillTarget);
        if (targetField) {
            targetField.value = select.value || '';
        }
    }

    // =========================
    // 2️⃣ Redirect wenn gewünscht
    // =========================
    if (select.dataset.redirectOnChange === "1") {

        const value = select.value;
        const url = new URL(window.location.href);

        if (value === '') {
            url.searchParams.delete(select.name);
        } else {
            url.searchParams.set(select.name, value);
        }

        window.location.href = url.toString();
    }

});
// =====================================
// Navigation Drag & Drop
// =====================================
console.log('page-admin.js: navigation test');
console.log(document.querySelectorAll('nav.main-nav').length);
// =====================================
// Formular: CANCEL setzt Felder zurück
// =====================================
document.addEventListener('click', function (e) {

    const button = e.target.closest(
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

// =====================================
// Page Generator: vorhandenen Slug bestätigen
// =====================================
document.addEventListener('submit', function (e) {

    const form = e.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const slugMode = form.querySelector('[name="slug_mode"]');
    const slugField = form.querySelector('[name="slug"]');
    const newSlugField = form.querySelector('[name="new_slug"]');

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

    const existingSlug = Array.from(
        slugField.options || []
    ).some(function (option) {
        return option.value === newSlug;
    });

    if (!existingSlug) {
        return;
    }

    const useExisting = window.confirm(
        'Slug "' + newSlug + '" ist bereits vorhanden.\\n\\n' +
        'Soll dieser Slug trotzdem verwendet werden?'
    );

    if (!useExisting) {
        e.preventDefault();
        return;
    }

    let confirmationField =
        form.querySelector('[name="allow_existing_slug"]');

    if (!confirmationField) {
        confirmationField =
            document.createElement('input');

        confirmationField.type = 'hidden';
        confirmationField.name =
            'allow_existing_slug';
        confirmationField.value = '1';

        form.appendChild(
            confirmationField
        );
    }

});

