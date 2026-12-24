(() => {
    'use strict';

    const preview = document.querySelector('[data-form-css-generator-preview]');
    const pageForm = preview?.closest('form');

    if (!preview || !pageForm) {
        return;
    }

    if (!document.querySelector('link[data-form-css-generator-style]')) {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = '/assets/css/form-css-generator.css?v=20261221-5';
        link.dataset.formCssGeneratorStyle = '1';
        document.head.appendChild(link);
    }

    const field = name => pageForm.querySelector(`[name="${name}"]`);
    const checkbox = name => Boolean(
        pageForm.querySelector(`input[type="checkbox"][name="${name}"]`)?.checked
    );
    const surface = preview.querySelector('.form-css-preview-surface');
    const frame = preview.querySelector('[data-form-css-preview-frame]');
    const status = preview.querySelector('[data-form-css-preview-status]');
    const filename = preview.querySelector('[data-form-css-filename]');
    const tableField = field('table');
    const formHandlerField = field('form_handler');
    const listField = pageForm.querySelector(
        'input[type="checkbox"][name="input_output_list"]'
    );

    if (!surface || !frame || !tableField) {
        return;
    }

    const cssOptions = [
        'css_input_transparent', 'css_input_background', 'css_input_text_color',
        'css_input_border_color', 'css_input_radius', 'css_select_background',
        'css_select_text_color', 'css_select_border_color', 'css_select_radius',
        'css_button_background', 'css_button_text_color', 'css_button_radius',
        'css_list_border_color', 'css_list_header_background',
        'css_list_header_text_color',
    ];
    let request = null;
    let lastRequestKey = '';

    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[character]);

    function titleFor(table) {
        return table.replace(/[_-]+/g, ' ').replace(/\b\w/g, char => char.toUpperCase());
    }

    function fieldMarkup(item, index) {
        const name = String(item.name || `field_${index + 1}`);
        const label = typeof item.label === 'string'
            ? item.label
            : (item.label?.text || name);
        const type = String(item.ui?.type || 'text').toLowerCase();
        const id = `preview-${index}`;
        const safeName = escapeHtml(name);
        const safeLabel = escapeHtml(label);
        const placeholder = escapeHtml(item.ui?.placeholder || '');
        let control;

        if (type === 'select') {
            const options = Array.isArray(item.ui?.options) ? item.ui.options : [];
            const renderedOptions = [
                `<option value="">Bitte wählen</option>`,
                ...options.map(option => `<option value="${escapeHtml(option.value)}">${escapeHtml(option.label ?? option.value)}</option>`),
            ];
            if (options.length === 0) renderedOptions.push('<option value="preview">Beispielwert</option>');
            control = `<select id="${id}" name="${safeName}">${renderedOptions.join('')}</select>`;
        } else if (type === 'textarea') {
            control = `<textarea id="${id}" name="${safeName}" placeholder="${placeholder}"></textarea>`;
        } else if (type === 'checkbox') {
            return `<div class="form-group checkbox-group" data-form-field-index="${index}"><label><input type="checkbox" name="${safeName}"> ${safeLabel}</label></div>`;
        } else {
            const inputType = ['number', 'date', 'email', 'tel', 'url', 'time', 'datetime-local'].includes(type) ? type : 'text';
            control = `<input type="${inputType}" id="${id}" name="${safeName}" placeholder="${placeholder || ' '}">`;
        }

        return `<div class="form-group" data-form-field-index="${index}"><label for="${id}">${safeLabel}</label>${control}</div>`;
    }

    function formMarkup(result, table, showList) {
        const formClass = escapeHtml(result.config?.ui?.form_class || `form-${table}`);
        const fields = Array.isArray(result.fields) ? result.fields : [];
        const heading = escapeHtml(titleFor(table));

        if (showList) {
            const columns = Array.isArray(result.columns) ? result.columns : [];
            const fieldMap = new Map(fields.map(item => [String(item.name), item.label?.text || item.label || item.name]));
            const loadField = fields.find(item => String(item.name).endsWith('_load_id'));
            const filter = loadField
                ? `<div class="form-group"><label for="record-filter">${escapeHtml(loadField.label?.text || 'Eintrag auswählen')}</label><select id="record-filter"><option>Alle Einträge</option><option>Beispielwert</option></select></div>`
                : '';
            const header = columns.map(column => `<th>${escapeHtml(fieldMap.get(column) || column)}</th>`).join('');
            const cells = columns.map(() => '<td>Beispielwert</td>').join('');
            return `<form class="${formClass}"><h1>${heading}</h1><section class="visitor-record-list"><div class="visitor-record-controls">${filter}<output>1 Eintrag</output></div><div class="visitor-record-table-wrapper"><table class="visitor-record-table"><thead><tr>${header}</tr></thead><tbody><tr>${cells}</tr></tbody></table></div></section></form>`;
        }

        const fieldsHtml = fields.map(fieldMarkup).join('');
        return `<form class="${formClass}"><h1>${heading}</h1>${fieldsHtml}<div class="form-actions"><button type="submit">Speichern</button><button type="button" class="preview-delete">Löschen</button><button type="reset" class="preview-cancel">Abbrechen</button></div></form>`;
    }

    function render(result, table, showList) {
        const style = String(result.css || '').replace(/<\/style/gi, '<\\/style');
        const html = `<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="${escapeHtml(window.location.origin)}/assets/css/style.css"><style>
            * { box-sizing: border-box; }
            body { margin: 0; padding: 24px; color: #202124; font: 16px/1.45 system-ui, sans-serif; background: #fff; }
            form { max-width: 900px; margin: 0 auto; }
            h1 { font-size: 2rem; }
            .form-group input:not([type=checkbox]), .form-group select, .form-group textarea { min-height: 42px; padding: 8px 11px; font: inherit; }
            textarea { min-height: 90px; }
            .form-actions button { min-height: 42px; padding: 9px 20px; border: 0; font: inherit; cursor: pointer; }
            .form-actions .preview-delete { background: #dc3545; color: #fff; }
            .form-actions .preview-cancel { background: #d8dbe2; color: #222; }
            ${style}
        </style></head><body>${formMarkup(result, table, showList)}</body></html>`;
        frame.srcdoc = html;
        frame.onload = () => {
            const height = frame.contentDocument?.documentElement?.scrollHeight;
            if (height) frame.style.height = `${Math.max(420, height + 8)}px`;
        };
    }

    function updateFilename(table) {
        if (filename) filename.textContent = table ? `${table}.css` : 'Tabelle.css';
    }

    async function loadPreview() {
        const table = tableField.value.trim();
        const showList = Boolean(listField?.checked);
        const formHandler = showList ? 'entry' : (formHandlerField?.value || 'entry');
        const styleState = cssOptions.map(name => {
            const control = field(name);
            return `${name}=${control?.type === 'checkbox' ? Number(control.checked) : (control?.value ?? '')}`;
        }).join('&');
        const requestKey = `${table}:${showList ? 'list' : 'form'}:${formHandler}:${styleState}`;
        updateFilename(table);

        pageForm.querySelectorAll('[data-form-css-list-setting]').forEach(element => {
            element.hidden = !showList;
        });

        if (!table) {
            lastRequestKey = '';
            request?.abort();
            frame.srcdoc = '';
            if (status) {
                status.hidden = false;
                status.textContent = 'Bitte zuerst eine Tabelle auswählen.';
            }
            return;
        }
        if (requestKey === lastRequestKey) return;
        lastRequestKey = requestKey;
        request?.abort();
        request = new AbortController();
        if (status) {
            status.hidden = false;
            status.textContent = 'Formularvorschau wird geladen …';
        }

        const url = new URL('/form-css-preview-fields.php', window.location.origin);
        url.searchParams.set('table', table);
        url.searchParams.set('input_output_list', showList ? '1' : '0');
        url.searchParams.set('form_handler', formHandler);
        cssOptions.forEach(name => {
            const control = field(name);
            if (control) url.searchParams.set(name, control.type === 'checkbox' ? (control.checked ? '1' : '0') : control.value);
        });

        try {
            const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', signal: request.signal });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Vorschau konnte nicht geladen werden.');
            render(result, table, showList);
            if (status) status.hidden = true;
        } catch (error) {
            if (error.name === 'AbortError') return;
            lastRequestKey = '';
            if (status) {
                status.hidden = false;
                status.textContent = error.message;
            }
        }
    }

    let timer = null;
    const schedulePreview = () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(loadPreview, 120);
    };
    pageForm.addEventListener('input', schedulePreview);
    pageForm.addEventListener('change', schedulePreview);
    loadPreview();
})();
