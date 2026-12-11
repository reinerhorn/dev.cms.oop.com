(() => {
    'use strict';

    const script = document.currentScript;

    if (script && script.src) {
        const stylesheetUrl = new URL('css-editor.css', script.src).href;

        if (!document.querySelector('link[data-css-editor-stylesheet]')) {
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = stylesheetUrl;
            link.dataset.cssEditorStylesheet = '1';
            document.head.appendChild(link);
        }
    }

    const editor = document.querySelector('[data-css-editor-source]');
    const filenameSelect = document.querySelector('select[name="filename"]');
    const layout = document.querySelector('[data-css-preview-pages]');
    const iframe = document.querySelector('[data-css-preview-frame]');
    const pageSelect = document.querySelector('[data-css-preview-page-select]');
    const status = document.querySelector('#css-editor-status');

    if (!editor || !filenameSelect || !layout || !iframe || !pageSelect) {
        return;
    }

    let previewPages = {};

    try {
        previewPages = JSON.parse(layout.dataset.cssPreviewPages || '{}');
    } catch (error) {
        console.error(
            'CSS-Vorschau: Seitenzuordnung ist kein gültiges JSON.',
            error
        );
        previewPages = {};
    }

    // Globale style.css erhält die Startseite als Vorschauseite.
    if (
        !Array.isArray(previewPages['style.css']) ||
        previewPages['style.css'].length === 0
    ) {
        previewPages['style.css'] = [
            {
                page_uuid: '73a6be54-7bf6-11f0-be30-c26cf33f6ee6',
                label: 'Startseite'
            }
        ];
    }

    const previewEndpoint =
        layout.dataset.cssPreviewEndpoint || '/css-preview.php';

    let activePageUuid = '';
    let cssRequest = null;

    function setStatus(message, isError = false) {
        if (!status) {
            return;
        }

        status.textContent = message;
        status.classList.toggle('is-error', isError);
        status.classList.toggle('is-success', !isError);
    }

    function getPagesForSelectedFile() {
        const filename = filenameSelect.value.trim();

        if (!filename) {
            return [];
        }

        const pages = previewPages[filename];

        if (!Array.isArray(pages)) {
            return [];
        }

        return pages.filter(page =>
            page &&
            typeof page.page_uuid === 'string' &&
            page.page_uuid.trim() !== ''
        );
    }

    function renderPageOptions() {
        const pages = getPagesForSelectedFile();
        const previousUuid = pageSelect.value;

        pageSelect.replaceChildren();

        if (pages.length === 0) {
            const option = document.createElement('option');
            option.value = '';
            option.textContent = 'Keine Vorschauseite zugeordnet';
            pageSelect.appendChild(option);
            pageSelect.disabled = true;
            return;
        }

        pages.forEach(page => {
            const option = document.createElement('option');
            option.value = page.page_uuid;
            option.textContent = page.label || page.page_uuid;
            pageSelect.appendChild(option);
        });

        pageSelect.disabled = false;

        // Bei erneutem Rendern die bisherige Auswahl beibehalten,
        // sofern sie weiterhin zu dieser CSS-Datei gehört.
        if (pages.some(page => page.page_uuid === previousUuid)) {
            pageSelect.value = previousUuid;
        } else {
            pageSelect.selectedIndex = 0;
        }
    }

    function getSelectedPageUuid() {
        return pageSelect.value.trim();
    }

    function applyCssToPreview() {
        try {
            const previewDocument =
                iframe.contentDocument || iframe.contentWindow.document;

            if (!previewDocument || !previewDocument.head) {
                return;
            }

            let style = previewDocument.getElementById(
                'css-editor-preview-override'
            );

            if (!style) {
                style = previewDocument.createElement('style');
                style.id = 'css-editor-preview-override';
                previewDocument.head.appendChild(style);
            }

            style.textContent = editor.value;

            setStatus(
                'CSS-Änderungen werden direkt in der Vorschau angezeigt.'
            );
        } catch (error) {
            console.error(
                'CSS-Vorschau konnte nicht aktualisiert werden.',
                error
            );
            setStatus(
                'Die Vorschau konnte nicht aktualisiert werden.',
                true
            );
        }
    }

    function loadPreview() {
        const pageUuid = getSelectedPageUuid();

        if (!pageUuid) {
            activePageUuid = '';
            iframe.removeAttribute('src');

            setStatus(
                'Für diese CSS-Datei ist keine Vorschauseite zugeordnet.',
                true
            );
            return;
        }

        if (activePageUuid === pageUuid && iframe.src) {
            applyCssToPreview();
            return;
        }

        activePageUuid = pageUuid;

        const url = new URL(
            previewEndpoint,
            window.location.origin
        );

        url.searchParams.set('page_uuid', pageUuid);

        setStatus('Vorschauseite wird geladen …');
        iframe.src = url.toString();
    }

    async function loadCssFile() {
        const filename = filenameSelect.value.trim();

        if (!filename) {
            return;
        }

        if (cssRequest) {
            cssRequest.abort();
        }

        cssRequest = new AbortController();

        const safeFilename = filename.split('/').pop();

        if (!/^[a-zA-Z0-9_-][a-zA-Z0-9._-]*\.css$/.test(safeFilename)) {
            setStatus('Ungültiger CSS-Dateiname.', true);
            return;
        }

        try {
            const response = await fetch(
                '/assets/css/' + encodeURIComponent(safeFilename),
                {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    signal: cssRequest.signal
                }
            );

            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            editor.value = await response.text();

            setStatus('CSS-Datei geladen.');
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            console.error(
                'CSS-Datei konnte nicht geladen werden.',
                error
            );

            setStatus('CSS-Datei konnte nicht geladen werden.', true);
        }
    }


    // =========================================================
    // CSS-Farbwerkzeuge
    // =========================================================

    const colorTools = document.querySelector('[data-css-color-tools]');

    if (colorTools) {
        const colorPicker = colorTools.querySelector('[data-css-color-picker]');
        const hexInput = colorTools.querySelector('[data-css-color-hex]');
        const alphaInput = colorTools.querySelector('[data-css-color-alpha]');
        const alphaValue = colorTools.querySelector('[data-css-color-alpha-value]');
        const rgbOutput = colorTools.querySelector('[data-css-color-rgb]');
        const hslOutput = colorTools.querySelector('[data-css-color-hsl]');
        const rgbaOutput = colorTools.querySelector('[data-css-color-rgba]');
        const insertButton = colorTools.querySelector('[data-css-color-insert]');
        const saveButton = colorTools.querySelector('[data-css-color-save]');
        const palette = colorTools.querySelector('[data-css-color-palette]');
        const variableName = colorTools.querySelector('[data-css-variable-name]');
        const variableInsertButton = colorTools.querySelector('[data-css-variable-insert]');
        const variableCreateButton = colorTools.querySelector('[data-css-variable-create]');

        let selectedColor = '#336699';

        let savedColors = [
            '#336699',
            '#000000',
            '#ffffff',
            '#cc3333',
            '#339966'
        ];

        function normalizeHex(value) {
            let hex = String(value || '').trim();

            if (!hex.startsWith('#')) {
                hex = '#' + hex;
            }

            if (/^#[0-9a-fA-F]{3}$/.test(hex)) {
                hex = '#' + hex[1] + hex[1]
                    + hex[2] + hex[2]
                    + hex[3] + hex[3];
            }

            if (!/^#[0-9a-fA-F]{6}$/.test(hex)) {
                return null;
            }

            return hex.toLowerCase();
        }

        function getRgb(hex) {
            return {
                r: parseInt(hex.slice(1, 3), 16),
                g: parseInt(hex.slice(3, 5), 16),
                b: parseInt(hex.slice(5, 7), 16)
            };
        }

        function getHsl(r, g, b) {
            r /= 255;
            g /= 255;
            b /= 255;

            const max = Math.max(r, g, b);
            const min = Math.min(r, g, b);
            const delta = max - min;

            let h = 0;
            let s = 0;
            const l = (max + min) / 2;

            if (delta !== 0) {
                s = delta / (1 - Math.abs(2 * l - 1));

                switch (max) {
                    case r:
                        h = 60 * (((g - b) / delta) % 6);
                        break;
                    case g:
                        h = 60 * ((b - r) / delta + 2);
                        break;
                    default:
                        h = 60 * ((r - g) / delta + 4);
                }
            }

            if (h < 0) {
                h += 360;
            }

            return {
                h: Math.round(h),
                s: Math.round(s * 100),
                l: Math.round(l * 100)
            };
        }

        function getCssColor() {
            const rgb = getRgb(selectedColor);
            const alpha = Math.max(
                0,
                Math.min(100, Number(alphaInput.value))
            ) / 100;

            if (alpha >= 1) {
                return selectedColor;
            }

            return `rgba(${rgb.r}, ${rgb.g}, ${rgb.b}, ${alpha})`;
        }

        function updateColorInformation() {
            const rgb = getRgb(selectedColor);
            const hsl = getHsl(rgb.r, rgb.g, rgb.b);

            if (rgbOutput) {
                rgbOutput.textContent = `${rgb.r}, ${rgb.g}, ${rgb.b}`;
            }

            if (hslOutput) {
                hslOutput.textContent =
                    `${hsl.h}, ${hsl.s}%, ${hsl.l}%`;
            }

            if (rgbaOutput) {
                const alpha = Math.max(
                    0,
                    Math.min(100, Number(alphaInput.value))
                ) / 100;

                rgbaOutput.textContent =
                    `rgba(${rgb.r}, ${rgb.g}, ${rgb.b}, ${Number(alpha.toFixed(2))})`;
            }

            if (alphaValue) {
                alphaValue.textContent = `${alphaInput.value} %`;
            }
        }

        function selectColor(value) {
            const hex = normalizeHex(value);

            if (!hex) {
                if (hexInput) {
                    hexInput.setAttribute('aria-invalid', 'true');
                }
                return;
            }

            selectedColor = hex;

            if (colorPicker) {
                colorPicker.value = hex;
            }

            if (hexInput) {
                hexInput.value = hex;
                hexInput.removeAttribute('aria-invalid');
            }

            updateColorInformation();
        }

        function insertAtCursor(value) {
            if (!value) {
                return;
            }

            const start = editor.selectionStart ?? editor.value.length;
            const end = editor.selectionEnd ?? start;

            editor.setRangeText(value, start, end, 'end');
            editor.focus();

            editor.dispatchEvent(
                new Event('input', { bubbles: true })
            );
        }

        function renderPalette() {
            if (!palette) {
                return;
            }

            palette.replaceChildren();

            savedColors.forEach(color => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'css-color-swatch';
                button.style.backgroundColor = color;
                button.title = color;
                button.setAttribute('aria-label', `Farbe ${color} auswählen`);

                button.addEventListener('click', () => {
                    selectColor(color);
                });

                palette.appendChild(button);
            });
        }

        function getVariableName() {
            if (!variableName) {
                return null;
            }

            const name = variableName.value
                .trim()
                .replace(/^--/, '');

            if (!/^[a-zA-Z_][a-zA-Z0-9_-]*$/.test(name)) {
                variableName.setAttribute('aria-invalid', 'true');
                return null;
            }

            variableName.removeAttribute('aria-invalid');

            return `--${name}`;
        }

        if (colorPicker) {
            colorPicker.addEventListener('input', () => {
                selectColor(colorPicker.value);
            });
        }

        if (hexInput) {
            hexInput.addEventListener('input', () => {
                const hex = normalizeHex(hexInput.value);

                if (hex) {
                    selectColor(hex);
                } else {
                    hexInput.setAttribute('aria-invalid', 'true');
                }
            });

            hexInput.addEventListener('change', () => {
                if (!normalizeHex(hexInput.value)) {
                    hexInput.value = selectedColor;
                    hexInput.removeAttribute('aria-invalid');
                }
            });
        }

        if (alphaInput) {
            alphaInput.addEventListener('input', updateColorInformation);
        }

        if (insertButton) {
            insertButton.addEventListener('click', () => {
                insertAtCursor(getCssColor());
            });
        }

        if (saveButton) {
            saveButton.addEventListener('click', () => {
                if (!savedColors.includes(selectedColor)) {
                    savedColors.push(selectedColor);
                    renderPalette();
                }
            });
        }

        if (variableInsertButton) {
            variableInsertButton.addEventListener('click', () => {
                const name = getVariableName();

                if (name) {
                    insertAtCursor(`var(${name})`);
                }
            });
        }

        if (variableCreateButton) {
            variableCreateButton.addEventListener('click', () => {
                const name = getVariableName();

                if (!name) {
                    return;
                }

                const definition =
                    `:root {\n    ${name}: ${getCssColor()};\n}\n\n`;

                insertAtCursor(definition);
            });
        }

        selectColor(selectedColor);
        renderPalette();
    }

    editor.addEventListener('input', () => {
        applyCssToPreview();
    });

    filenameSelect.addEventListener('change', async () => {
        renderPageOptions();
        await loadCssFile();
        loadPreview();
    });

    pageSelect.addEventListener('change', () => {
        loadPreview();
    });

    iframe.addEventListener('load', () => {
        applyCssToPreview();
    });

    // Initiale Vorschauseiten und Vorschau laden.
    renderPageOptions();
    loadPreview();
})();
