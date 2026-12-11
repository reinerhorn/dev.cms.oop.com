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
    const status = document.querySelector('#css-editor-status');

    if (!editor || !filenameSelect || !layout || !iframe) {
        return;
    }

    let previewPages = {};

    try {
        previewPages = JSON.parse(layout.dataset.cssPreviewPages || '{}');
    } catch (error) {
        console.error('CSS-Vorschau: Seitenzuordnung ist kein gültiges JSON.', error);
        previewPages = {};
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

    function getSelectedPageUuid() {
        const filename = filenameSelect.value.trim();

        if (!filename) {
            return '';
        }

        const pageUuid = previewPages[filename];

        return typeof pageUuid === 'string' ? pageUuid.trim() : '';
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
            setStatus('CSS-Änderungen werden direkt in der Vorschau angezeigt.');
        } catch (error) {
            console.error('CSS-Vorschau konnte nicht aktualisiert werden.', error);
            setStatus('Die Vorschau konnte nicht aktualisiert werden.', true);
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

        iframe.onload = () => {
            applyCssToPreview();
        };

        const url = new URL(previewEndpoint, window.location.origin);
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
            applyCssToPreview();
            setStatus('CSS-Datei geladen.');
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            console.error('CSS-Datei konnte nicht geladen werden.', error);
            setStatus('CSS-Datei konnte nicht geladen werden.', true);
        }
    }

    editor.addEventListener('input', () => {
        applyCssToPreview();
    });

    filenameSelect.addEventListener('change', async () => {
        await loadCssFile();
        loadPreview();
    });

    iframe.addEventListener('load', () => {
        applyCssToPreview();
    });

    // Die von PluginUI bereits geladene CSS-Datei direkt verwenden.
    loadPreview();
    applyCssToPreview();
})();
