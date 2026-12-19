/* ==========================================================================
 * PAGE-ADMIN.JS
 * Admin-/Member-Navigation, Generator-AJAX und Formular-Hilfsfunktionen
 * ========================================================================== */

/* MODULE LADEN */

import('./auth/logout.js').catch(error => {
    console.error('Logout.js konnte nicht geladen werden:', error);
});

import('./forms/field-filler.js').catch(error => {
    console.error('Field-Filler konnte nicht geladen werden:', error);
});


/* ==========================================================================
 * NAVIGATION
 * ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const navs = document.querySelectorAll(
        'nav.main-nav#adminNav, nav.main-nav#memberNav'
    );

    navs.forEach(function (nav) {

        initDropdowns(nav);
        initDragAndDrop(nav);

    });

});


/* ==========================================================================
 * DROPDOWN
 * ========================================================================== */

function initDropdowns(nav) {

    nav.querySelectorAll('.nav-dropdown-toggle').forEach(function (button) {

        const item = button.closest('.nav-item');

        if (item) {
            updateDropdownSymbol(button, item);
        }

        button.addEventListener('click', function (event) {

            event.preventDefault();
            event.stopPropagation();

            const currentItem = button.closest('.nav-item');

            if (!currentItem) {
                return;
            }

            currentItem.classList.toggle('open');

            updateDropdownSymbol(button, currentItem);

            console.log(
                'DROPDOWN DEBUG',
                'Navigation:', nav.id,
                'Menüpunkt:',
                currentItem.querySelector(':scope > .nav-title')?.textContent,
                'Open:', currentItem.classList.contains('open')
            );

        });

    });


    document.addEventListener('mousedown', function (event) {

        if (nav.contains(event.target)) {
            return;
        }

        nav.querySelectorAll('.nav-item.open').forEach(function (item) {

            item.classList.remove('open');

            const button = item.querySelector(
                ':scope > .nav-dropdown-toggle'
            );

            if (button) {
                updateDropdownSymbol(button, item);
            }

        });

    });

}


function updateDropdownSymbol(button, item) {

    button.textContent = item.classList.contains('open')
        ? (button.dataset.symbolOpen || '')
        : (button.dataset.symbolClosed || '');

}


/* ==========================================================================
 * DRAG & DROP
 * ========================================================================== */

function initDragAndDrop(nav) {

    nav.querySelectorAll('li[data-nav-uuid]').forEach(function (item) {

        item.draggable = true;


        /* DRAG START */

        item.addEventListener('dragstart', function (event) {

            event.stopPropagation();

            item.classList.add('navigation-dragging');

            window.navigationDraggedItem = item;

            console.log(
                'DRAGSTART',
                'item:', item.dataset.navUuid,
                'event.target:', event.target
            );

        });


        /* DRAG END */

        item.addEventListener('dragend', function () {

            item.classList.remove('navigation-dragging');

            window.navigationDraggedItem = null;

        });


        /* DRAG OVER */

        item.addEventListener('dragover', function (event) {

            event.preventDefault();

        });


        /* DROP */

        item.addEventListener('drop', function (event) {

            handleNavigationDrop(event, nav, item);

        });


        /* DOPPELKLICK */

        item.addEventListener('dblclick', function (event) {

            event.preventDefault();
            event.stopPropagation();

            nav.querySelectorAll(
                '.nav-item.drag-handle-visible'
            ).forEach(function (otherItem) {

                otherItem.classList.remove('drag-handle-visible');

            });

            item.classList.add('drag-handle-visible');

        });

    });


    /* DROP AUF HAUPTMENÜ-EBENE */

    nav.querySelectorAll(':scope > ul.nav-group').forEach(function (rootList) {

        rootList.addEventListener('dragover', function (event) {

            event.preventDefault();

            event.dataTransfer.dropEffect = 'move';

        });


        rootList.addEventListener('drop', function (event) {

            handleRootDrop(event, nav, rootList);

        });

    });

}


/* ==========================================================================
 * DROP AUF NAVIGATIONSEINTRAG
 * ========================================================================== */

function handleNavigationDrop(event, nav, targetItem) {

    event.preventDefault();
    event.stopPropagation();

    const dragged = nav.querySelector(
        'li.navigation-dragging'
    );

    if (!dragged || dragged === targetItem) {
        return;
    }


    /* KEIN VERSCHIEBEN UNTER EIGENE KINDER */

    if (dragged.contains(targetItem)) {
        return;
    }


    const navUuid = dragged.dataset.navUuid;

    if (!navUuid) {
        alert('Navigation UUID fehlt.');
        window.location.reload();
        return;
    }


    const rect = targetItem.getBoundingClientRect();

    const relativeY = event.clientY - rect.top;

    const ratio = rect.height > 0
        ? relativeY / rect.height
        : 0.5;


    let targetList;

    let newParentId = null;


    /* VOR DAS ZIEL */

    if (ratio < 0.30) {

        targetList = targetItem.parentNode;

        newParentId = getParentNavigationUuid(targetItem);

        targetList.insertBefore(dragged, targetItem);

    }


    /* AUF DAS ZIEL */

    else if (ratio <= 0.70) {

        newParentId = targetItem.dataset.navUuid;

        targetList = targetItem.querySelector(
            ':scope > ul.dropdown-menu'
        );

        if (!targetList) {

            const level = (
                parseInt(targetItem.dataset.level || '0', 10) || 0
            ) + 1;

            targetList = document.createElement('ul');

            targetList.className = 'dropdown-menu level-' + level;

            targetItem.appendChild(targetList);

        }

        targetList.appendChild(dragged);

    }


    /* NACH DAS ZIEL */

    else {

        targetList = targetItem.parentNode;

        newParentId = getParentNavigationUuid(targetItem);

        targetList.insertBefore(
            dragged,
            targetItem.nextElementSibling
        );

    }


    const items = Array.from(
        targetList.querySelectorAll(
            ':scope > li[data-nav-uuid]'
        )
    );

    const newPosition = items.indexOf(dragged);


    if (newPosition < 0) {

        alert('Neue Navigationposition konnte nicht bestimmt werden.');

        window.location.reload();

        return;

    }


    saveNavigationOrder(
        navUuid,
        newParentId,
        newPosition
    );

}


/* ==========================================================================
 * DROP AUF HAUPTMENÜ-EBENE
 * ========================================================================== */

function handleRootDrop(event, nav, rootList) {

    const dragged = nav.querySelector(
        'li.navigation-dragging'
    );

    if (!dragged) {
        return;
    }


    const targetItem = event.target.closest(
        'li[data-nav-uuid]'
    );


    /*
     * Drop auf einem Menüpunkt wird vom jeweiligen LI behandelt.
     */

    if (targetItem) {
        return;
    }


    if (!rootList.contains(event.target)) {
        return;
    }


    event.preventDefault();
    event.stopPropagation();


    /*
     * Verschachtelten Eintrag auf Hauptebene verschieben.
     */

    rootList.appendChild(dragged);


    const items = Array.from(
        rootList.querySelectorAll(
            ':scope > li[data-nav-uuid]'
        )
    );

    const newPosition = items.indexOf(dragged);


    saveNavigationOrder(
        dragged.dataset.navUuid,
        null,
        newPosition
    );

}


/* ==========================================================================
 * PARENT ERMITTELN
 * ========================================================================== */

function getParentNavigationUuid(item) {

    const parentItem = item.parentElement
        ? item.parentElement.closest('li[data-nav-uuid]')
        : null;

    return parentItem
        ? parentItem.dataset.navUuid
        : null;

}


/* ==========================================================================
 * NAVIGATION SPEICHERN
 * ========================================================================== */

function saveNavigationOrder(navUuid, newParentId, newPosition) {

    if (!navUuid) {

        alert('Navigation UUID fehlt.');

        window.location.reload();

        return;

    }


    if (newPosition < 0) {

        alert('Neue Navigationposition konnte nicht bestimmt werden.');

        window.location.reload();

        return;

    }


    const csrfInput = document.querySelector(
        'input[name="_csrf"]'
    );


    if (!csrfInput || !csrfInput.value) {

        alert('CSRF-Token fehlt.');

        window.location.reload();

        return;

    }


    const data = new URLSearchParams();

    data.append('nav_uuid', navUuid);

    data.append('new_parent_id', newParentId || '');

    data.append('new_position', String(newPosition));

    data.append('_csrf', csrfInput.value);


    fetch('/ajax/navigation/order', {

        method: 'POST',

        credentials: 'same-origin',

        headers: {
            'Content-Type':
                'application/x-www-form-urlencoded; charset=UTF-8'
        },

        body: data.toString()

    })

        .then(function (response) {

            return response.json();

        })

        .then(function (result) {

            if (result.status !== 'ok') {

                throw new Error(
                    result.message ||
                    'Navigation konnte nicht gespeichert werden.'
                );

            }

            window.location.reload();

        })

        .catch(function (error) {

            alert(error.message);

            window.location.reload();

        });

}


/* ==========================================================================
 * ADMIN-FORMULARE: SELECT- UND FELDLOGIK
 * ========================================================================== */

document.addEventListener('change', function (event) {

    const target = event.target;


    /* MULTI-TABLE CHECKBOX */

    if (
        target instanceof HTMLInputElement &&
        target.type === 'checkbox' &&
        target.id === 'multi_table'
    ) {

        const singleSelect = document.getElementById('table_single');

        const multiSelect = document.getElementById('table_multi');


        if (singleSelect && multiSelect) {

            if (target.checked) {

                singleSelect.style.display = 'none';

                multiSelect.style.display = '';

            } else {

                multiSelect.style.display = 'none';

                singleSelect.style.display = '';

            }

        }

        return;

    }


    if (!(target instanceof HTMLSelectElement)) {
        return;
    }


    /* SEITE BEI SELECT-ÄNDERUNG NEU LADEN */

    if (
        target.dataset.redirectOnChange === '1' &&
        !target.name.endsWith('_load_id')
    ) {

        const url = new URL(window.location.href);

        if (target.value === '') {

            url.searchParams.delete(target.name);

        } else {

            url.searchParams.set(
                target.name,
                target.value
            );

        }

        window.location.href = url.toString();

    }

});


/* ==========================================================================
 * GENERATOR AJAX CONFIRMATION
 * ========================================================================== */

document.addEventListener('submit', function (event) {

    const form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }


    /* GENERATORFORM ERKENNEN */

    const isGeneratorForm = form.querySelector(
        '#multi_table, [name="generate_all"]'
    );

    if (!isGeneratorForm) {
        return;
    }


    event.preventDefault();


    if (form.dataset.generatorAjaxBusy === 'true') {
        return;
    }


    const submitter = event.submitter;


    form.__generatorSubmitter = submitter
        ? {
            name: submitter.name || '',
            value: submitter.value || ''
        }
        : null;


    sendGeneratorRequest(form, '');

});


/* ==========================================================================
 * GENERATOR AJAX REQUEST
 * ========================================================================== */

async function sendGeneratorRequest(form, decision) {

    if (form.dataset.generatorAjaxBusy === 'true') {
        return;
    }


    form.dataset.generatorAjaxBusy = 'true';


    const buttons = form.querySelectorAll(
        'button, input[type="submit"]'
    );


    buttons.forEach(function (button) {

        button.disabled = true;

    });


    try {

        const formData = new FormData(form);

        const submitter = form.__generatorSubmitter;


        /* SUBMIT-BUTTON WIEDER AUFNEHMEN */

        if (submitter && submitter.name) {

            formData.set(
                submitter.name,
                submitter.value
            );

        }


        formData.delete('generator_decision');


        if (decision !== '') {

            formData.set(
                'generator_decision',
                decision
            );

        }


        const response = await fetch(

            form.action || window.location.href,

            {

                method: 'POST',

                body: formData,

                credentials: 'same-origin',

                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }

            }

        )

        const responseText = await response.text();
        console.log('ENTRY AJAX RESPONSE:', JSON.stringify(responseText));

        console.log('ENTRY AJAX FIRST CHAR:', responseText.charCodeAt(0));
        console.log('ENTRY AJAX STATUS:', response.status);
        console.log('ENTRY AJAX CONTENT-TYPE:', response.headers.get('content-type'));
        console.log('ENTRY AJAX RESPONSE:', responseText);

        let result;

        try {
            result = JSON.parse(responseText);
        } catch (error) {
            console.error('ENTRY AJAX: Antwort ist kein gültiges JSON:', responseText);
            throw error;
        }





        //   const result = await response.json();

        console.log('GET ENTRY RESPONSE:', result);
        console.log('GET ENTRY DATA:', result.data);
        if (!response.ok) {

            throw new Error(
                result.message ||
                'Generator-Anfrage fehlgeschlagen.'
            );

        }


        renderGeneratorResult(form, result);


    } catch (error) {

        renderGeneratorMessage(
            form,
            error.message || 'Unbekannter Generatorfehler.',
            'form-error'
        );

    } finally {

        form.dataset.generatorAjaxBusy = 'false';

        buttons.forEach(function (button) {

            button.disabled = false;

        });

    }

}


/* ==========================================================================
 * GENERATOR ERGEBNIS DARSTELLEN
 * ========================================================================== */

function renderGeneratorResult(form, result) {

    removeGeneratorResult(form);


    if (result.confirmation === true) {

        const container = document.createElement('div');

        container.className =
            'generator-confirmation generator-ajax-result';


        const message = document.createElement('div');

        message.className = 'form-message form-error';

        message.textContent = result.message || '';


        const buttonContainer = document.createElement('div');

        buttonContainer.className =
            'generator-confirmation-buttons';


        const yesButton = document.createElement('button');

        yesButton.type = 'button';

        yesButton.className = 'btn btn-primary';

        yesButton.textContent = 'Ja';


        const noButton = document.createElement('button');

        noButton.type = 'button';

        noButton.className = 'btn btn-secondary';

        noButton.textContent = 'Nein';


        yesButton.addEventListener('click', function () {

            sendGeneratorRequest(form, 'yes');

        });


        noButton.addEventListener('click', function () {

            sendGeneratorRequest(form, 'no');

        });


        buttonContainer.append(
            yesButton,
            noButton
        );


        container.append(
            message,
            buttonContainer
        );


        form.prepend(container);

        return;

    }


    if (result.success === true) {

        renderGeneratorMessage(
            form,
            result.message || 'Generator erfolgreich ausgeführt.',
            'form-success'
        );

        return;

    }


    renderGeneratorMessage(
        form,
        result.message || 'Generator-Vorgang wurde beendet.',
        result.status === 'cancelled'
            ? 'form-message'
            : 'form-error'
    );

}


/* ==========================================================================
 * GENERATOR MELDUNG
 * ========================================================================== */

function renderGeneratorMessage(form, messageText, messageClass) {

    removeGeneratorResult(form);


    const container = document.createElement('div');

    container.className = 'generator-ajax-result';


    const message = document.createElement('div');

    message.className = 'form-message ' + messageClass;

    message.textContent = messageText;


    container.append(message);

    form.prepend(container);

}


/* ==========================================================================
 * GENERATOR MELDUNG ENTFERNEN
 * ========================================================================== */

function removeGeneratorResult(form) {

    form.querySelectorAll('.generator-ajax-result').forEach(
        function (element) {

            element.remove();

        }
    );

}


/* ==========================================================================
 * FORM RESET
 * ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll(
        'form[data-reset-form="true"]'
    ).forEach(function (form) {


        form.querySelectorAll(
            'input, textarea, select'
        ).forEach(function (field) {


            if (
                field.name === '_csrf' ||
                field.name === 'form_id' ||
                field.type === 'submit' ||
                field.type === 'button'
            ) {

                return;

            }


            if (
                field.type === 'checkbox' ||
                field.type === 'radio'
            ) {

                field.checked = false;

                return;

            }


            if (field.tagName === 'SELECT') {

                field.selectedIndex = 0;

                return;

            }


            field.value = '';

        });


        form.dispatchEvent(new Event('reset', {
            bubbles: true
        }));


        console.log(
            'FORM RESET:',
            form.querySelector(
                'input[name="form_id"]'
            )?.value
        );

    });

});

// =====================================================
// GENERISCHER DATENSATZ-LOADER
// =====================================================

const initEntryRecordLoader = () => {

    console.log('ENTRY LOAD INITIALIZED');

    document.querySelectorAll('select[name$="_load_id"]').forEach(loadSelect => {

        console.log('ENTRY LOAD SELECT:', loadSelect.name);

        const form = loadSelect.closest('form');

        if (!form) {
            return;
        }

        loadSelect.addEventListener('change', async () => {

            const id = loadSelect.value;

            if (!id) {
                return;
            }

            try {

                const url = new URL(window.location.href);

                // Generischer Parametername aus dem Select
                url.searchParams.set(loadSelect.name, id);
                url.searchParams.set('ajax', '1');

                

                const response = await fetch(url.toString(), {
                    method: 'GET',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                });

                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }

                const responseText = await response.text();

                console.log('ENTRY AJAX STATUS:', response.status);
                console.log('ENTRY AJAX CONTENT-TYPE:', response.headers.get('content-type'));
                console.log('ENTRY AJAX RESPONSE:', responseText);

                let result;

                try {
                    result = JSON.parse(responseText);
                } catch (error) {
                    console.error('ENTRY AJAX: Ungültige JSON-Antwort:', responseText);
                    throw error;
                }

                if (!result.success || !result.data) {
                    throw new Error('Keine Datensatzdaten erhalten.');
                }

                Object.entries(result.data).forEach(([name, value]) => {

                    const field = form.elements.namedItem(name);

                    if (!field || field instanceof RadioNodeList) {
                        return;
                    }

                    field.value = value === null ? '' : String(value);

                    field.dispatchEvent(new Event('change', {
                        bubbles: true
                    }));

                });

                console.info('Datensatz geladen:', loadSelect.name, id);

            } catch (error) {

                console.error('Fehler beim Laden des Datensatzes:', error);

            }

        });

    });

};


// Initialisierung
if (document.readyState === 'loading') {

    document.addEventListener('DOMContentLoaded', initEntryRecordLoader);

} else {

    initEntryRecordLoader();

}

