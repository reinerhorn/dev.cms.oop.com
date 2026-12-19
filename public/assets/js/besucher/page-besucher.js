/**
 * =========================================================
 * BESUCHER – SELECT- UND FILTERVERARBEITUNG
 * =========================================================
 *
 * Zuständig für:
 * - DB-JSON-Datensätze per ID auswählen
 * - Besucherliste nach Typ filtern
 *
 * Ausschließlich JavaScript.
 * Keine Abhängigkeit von page-admin.js.
 * Kein field-filler.js.
 */

(() => {
    'use strict';

    function setupRecordList(list) {
        const rows = [...list.querySelectorAll('[data-record-row]')];
        const typeFilter = list.querySelector('[data-record-type-filter]');
        const idFilter = list.querySelector('[data-record-id-filter]');
        const countOutput = list.querySelector('[data-record-count]');
        const pageInfo = list.querySelector('[data-record-page-info]');
        const pageSize = Math.max(1, Number.parseInt(list.dataset.pageSize || '20', 10));
        const form = list.closest('form');
        const paginationButtons = [...document.querySelectorAll('button[data-form-action]')]
            .filter((button) =>
                ['pagination_previous', 'pagination_next'].includes(button.dataset.formAction) &&
                ((form && button.form === form) ||
                    (form?.id && button.dataset.formId === form.id))
            );
        let currentPage = 1;

        const normalizeType = (value) => String(value ?? '').trim().toLocaleLowerCase();

        const applyTypeFilter = () => {
            const selectedType = normalizeType(typeFilter?.value);
            const matchingRows = rows.filter((row) => selectedType === '' ||
                normalizeType(row.dataset.recordType) === selectedType);
            const pageCount = Math.max(1, Math.ceil(matchingRows.length / pageSize));
            currentPage = Math.min(Math.max(1, currentPage), pageCount);
            const firstVisible = (currentPage - 1) * pageSize;
            const lastVisible = firstVisible + pageSize;
            const visibleRows = new Set(matchingRows.slice(firstVisible, lastVisible));

            rows.forEach((row) => {
                row.hidden = !visibleRows.has(row);
            });

            if (countOutput) {
                countOutput.value = `${matchingRows.length} Einträge`;
                countOutput.textContent = `${matchingRows.length} Einträge`;
            }

            if (pageInfo) {
                pageInfo.textContent = `Seite ${currentPage} von ${pageCount}`;
            }

            list.dataset.recordPage = String(currentPage);
            list.dataset.recordPages = String(pageCount);

            paginationButtons.forEach((button) => {
                button.disabled =
                    (button.dataset.formAction === 'pagination_previous' && currentPage <= 1) ||
                    (button.dataset.formAction === 'pagination_next' && currentPage >= pageCount);
            });
        };

        list.addEventListener('record-page-change', (event) => {
            currentPage += event.detail === 'pagination_next' ? 1 : -1;
            applyTypeFilter();
        });

        typeFilter?.addEventListener('change', () => {
            currentPage = 1;
            if (idFilter) {
                idFilter.value = '';
            }

            rows.forEach((row) => row.removeAttribute('data-record-selected'));
            applyTypeFilter();
        });

        idFilter?.addEventListener('change', () => {
            const selectedId = idFilter.value;

            rows.forEach((row) => row.removeAttribute('data-record-selected'));

            if (!selectedId) {
                currentPage = 1;
                applyTypeFilter();
                return;
            }

            if (typeFilter) {
                typeFilter.value = '';
            }

            const selectedRow = rows.find(
                (row) => row.dataset.recordId === selectedId
            );

            if (selectedRow) {
                const matchingIndex = rows.indexOf(selectedRow);
                currentPage = Math.floor(matchingIndex / pageSize) + 1;
            } else {
                currentPage = 1;
            }

            applyTypeFilter();

            if (selectedRow) {
                selectedRow.setAttribute('data-record-selected', '1');
                selectedRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });

        applyTypeFilter();

        const initiallySelectedRow = rows.find(
            (row) => row.dataset.recordSelected === '1'
        );

        if (initiallySelectedRow) {
            initiallySelectedRow.scrollIntoView({ block: 'center' });
        }
    }

    document.querySelectorAll('[data-record-list]').forEach(setupRecordList);

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const button = event.target.closest(
            'button[data-form-action][data-form-id]'
        );

        if (!button) {
            return;
        }

        const action = button.dataset.formAction;

        if (action !== 'pagination_next' && action !== 'pagination_previous') {
            return;
        }

        const form = document.getElementById(button.dataset.formId) || button.form;
        const list = form?.querySelector('[data-record-list]');

        if (!list) {
            return;
        }

        event.preventDefault();

        list.dispatchEvent(new CustomEvent('record-page-change', {
            detail: action,
        }));
    });

    document.addEventListener('change', (event) => {

        const select = event.target;

        if (!(select instanceof HTMLSelectElement)) {
            return;
        }

        if (select.matches('[data-record-id-filter], [data-record-type-filter]')) {
            return;
        }

        // Fallback für Einzel-Datensatz-Formulare ohne DB-JSON-Liste.
        if (select.dataset.redirectOnChange === '1') {
            const url = new URL(window.location.href);

            if (select.value === '') {
                url.searchParams.delete(select.name);
            } else {
                url.searchParams.set(select.name, select.value);
            }

            url.searchParams.set('log_type', 'all');
            url.searchParams.set('log_period', 'all');
            url.searchParams.set('log_page', '1');
            window.location.href = url.toString();
            return;
        }

        const fieldName = select.name.replace(/^besucher__/, '');

        if (fieldName !== 'besuchertyp' && select.id !== 'besuchertyp') {
            return;
        }

        // Die Typauswahl filtert die Protokolltabelle auf alle passenden
        // Datensätze.
        const url = new URL(window.location.href);

        if (select.value === '') {
            url.searchParams.delete('besuchertyp');
            url.searchParams.set('log_type', 'all');
        } else {
            url.searchParams.set('besuchertyp', select.value);
            url.searchParams.set('log_type', select.value);
        }

        url.searchParams.delete('besucher_load_id');
        url.searchParams.delete('id');
        url.searchParams.set('log_period', 'all');
        url.searchParams.set('log_page', '1');
        window.location.href = url.toString();

    });

    console.info('Besucher-JavaScript geladen.');

})();
