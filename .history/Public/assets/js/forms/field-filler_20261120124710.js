/**
 * -----------------------------------------------------
 * EINFACHE FELDZUWEISUNG
 *
 * Beispiel:
 * <select data-fill-target="customer_id">
 * -----------------------------------------------------
 */

function fillSingleTarget(select) {
    const targetId = select.dataset.fillTarget;

    if (!targetId) {
        return false;
    }

    const target = document.getElementById(targetId);

    if (!target) {
        console.warn(
            'Field-Filler: Zielfeld nicht gefunden:',
            targetId
        );

        return false;
    }

    target.value = select.value || '';

    target.dispatchEvent(new Event('change', {
        bubbles: true
    }));

    return true;
}


/**
 * -----------------------------------------------------
 * MEHRERE FELDER ZURÜCKSETZEN
 * -----------------------------------------------------
 */

function clearFields(form) {
    form.querySelectorAll('[data-fill-field]').forEach(field => {
        if (
            field instanceof HTMLInputElement &&
            ['checkbox', 'radio'].includes(field.type)
        ) {
            field.checked = false;
        } else {
            field.value = '';
        }

        field.dispatchEvent(new Event('change', {
            bubbles: true
        }));
    });
}


/**
 * -----------------------------------------------------
 * DATENSATZ LADEN
 *
 * Konfiguration am Select:
 *
 * data-fill-url="/ajax/address/load"
 * data-fill-form="address-form"
 *
 * Der ausgewählte Wert wird als ID übergeben.
 * -----------------------------------------------------
 */

async function loadRecord(select) {
    const url = select.dataset.fillUrl;

    if (!url) {
        return;
    }

    const formId = select.dataset.fillForm;

    const form = formId
        ? document.getElementById(formId)
        : select.closest('form');

    if (!form) {
        console.error(
            'Field-Filler: Zielformular nicht gefunden.'
        );

        return;
    }

    if (!select.value) {
        clearFields(form);
        return;
    }

    const csrfInput = document.querySelector(
        'input[name="_csrf"]'
    );

    const params = new URLSearchParams();

    params.set('id', select.value);

    if (csrfInput) {
        params.set('_csrf', csrfInput.value);
    }

    select.disabled = true;

    try {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type':
                    'application/x-www-form-urlencoded; charset=UTF-8',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: params.toString()
        });

        if (!response.ok) {
            throw new Error(
                'Datensatz konnte nicht geladen werden. HTTP ' +
                response.status
            );
        }

        const result = await response.json();

        if (result.success !== true) {
            throw new Error(
                result.message ||
                'Datensatz konnte nicht geladen werden.'
            );
        }

        const record = result.data || result.record || {};

        fillFormFields(form, record);

    } catch (error) {
        console.error(
            'Field-Filler:',
            error
        );

    } finally {
        select.disabled = false;
    }
}


/**
 * -----------------------------------------------------
 * FORMULARFELDER BEFÜLLEN
 *
 * Beispiel:
 * <input name="name" data-fill-field="name">
 * -----------------------------------------------------
 */

function fillFormFields(form, record) {
    form.querySelectorAll('[data-fill-field]').forEach(field => {
        const fieldName = field.dataset.fillField;

        if (!Object.prototype.hasOwnProperty.call(
            record,
            fieldName
        )) {
            return;
        }

        const value = record[fieldName] ?? '';

        if (
            field instanceof HTMLInputElement &&
            ['checkbox', 'radio'].includes(field.type)
        ) {
            field.checked = Array.isArray(value)
                ? value.includes(field.value)
                : String(value) === field.value;
        } else {
            field.value = value;
        }

        field.dispatchEvent(new Event('change', {
            bubbles: true
        }));
    });
}


/**
 * -----------------------------------------------------
 * SELECT CHANGE EVENT
 * -----------------------------------------------------
 */

document.addEventListener('change', function (event) {
    const select = event.target;

    if (!(select instanceof HTMLSelectElement)) {
        return;
    }

    if (
        !select.hasAttribute('data-fill-target') &&
        !select.hasAttribute('data-fill-url')
    ) {
        return;
    }

    // Einfache Feldzuweisung
    fillSingleTarget(select);

    // Datensatz laden und mehrere Felder befüllen
    if (select.dataset.fillUrl) {
        loadRecord(select);
    }
});


console.log('Field-Filler geladen.');