document.addEventListener('DOMContentLoaded', () => {

    const editor = document.querySelector('[data-css-editor-source]');
    const filenameSelect = document.querySelector('select[name="filename"]');

    const layout = document.querySelector('[data-css-preview-urls]');
    const previewFrame = layout?.querySelector('[data-css-preview-frame]');

    const status = document.getElementById('css-editor-status');

    // Editor-Stylesheet als CSS laden, nicht als JavaScript.
    const editorScript = Array.from(document.scripts).find(
        item => item.src.includes('/css-editor.js')
    );

    if (editorScript) {
        const stylesheetUrl = new URL(
            '../css/css-editor.css',
            editorScript.src
        ).href;

        const alreadyLoaded = Array.from(
            document.querySelectorAll('link[rel="stylesheet"]')
        ).some(link => link.href === stylesheetUrl);

        if (!alreadyLoaded) {
            const stylesheet = document.createElement('link');
            stylesheet.rel = 'stylesheet';
            stylesheet.href = stylesheetUrl;
            document.head.appendChild(stylesheet);
        }
    }

    // Der CSS-Editor muss auch ohne Vorschaufenster funktionieren.
    if (!editor || !filenameSelect) {
        console.error('CSS Editor: Select oder Textarea nicht gefunden.');
        return;
    }

    let previewUrls = {};

    try {
        previewUrls = JSON.parse(
            layout?.dataset.cssPreviewUrls || '{}'
        );
    } catch (error) {
        console.error('CSS Editor: Vorschauzuordnung ungültig.', error);
    }

    let currentPreviewUrl = '';
    let cssRequestNumber = 0;

    function setStatus(message) {
        if (status) {
            status.textContent = message;
        }
    }

    // CSS-Basispfad aus einem bereits eingebundenen Stylesheet ableiten.
    function getCssBaseUrl() {
        const stylesheets = Array.from(
            document.querySelectorAll('link[rel="stylesheet"][href]')
        );

        for (const link of stylesheets) {
            const url = new URL(link.href, document.baseURI);

            const marker = '/assets/css/';
            const position = url.pathname.lastIndexOf(marker);

            if (position !== -1) {
                return new URL(
                    url.pathname.substring(0, position + marker.length),
                    url.origin
                );
            }
        }

        return new URL('/assets/css/', window.location.origin);
    }

    function getSelectedPreviewUrl() {
        return previewUrls[filenameSelect.value] || '';
    }

    function applyCssToPreview() {
        if (!previewFrame) {
            return;
        }

        try {
            const previewDocument = previewFrame.contentDocument;

            if (!previewDocument || !previewDocument.head) {
                return;
            }

            let previewStyle = previewDocument.getElementById(
                'css-editor-preview-override'
            );

            if (!previewStyle) {
                previewStyle = previewDocument.createElement('style');
                previewStyle.id = 'css-editor-preview-override';
                previewDocument.head.appendChild(previewStyle);
            }

            previewStyle.textContent = editor.value;

        } catch (error) {
            console.error(
                'CSS Editor: Vorschau konnte nicht aktualisiert werden.',
                error
            );
        }
    }

    function loadPreview() {
        if (!previewFrame) {
            return;
        }

        const previewUrl = getSelectedPreviewUrl();

        if (!previewUrl) {
            currentPreviewUrl = '';
            previewFrame.removeAttribute('src');

            console.error(
                'CSS-Vorschau: Keine Vorschauseite für diese CSS-Datei gefunden.',
                {
                    filename: filenameSelect.value,
                    availableMappings: previewUrls
                }
            );

            setStatus(
                'Keine Vorschauseite für die ausgewählte CSS-Datei zugeordnet.'
            );
            return;
        }

        if (previewUrl === currentPreviewUrl) {
            applyCssToPreview();
            return;
        }

        currentPreviewUrl = previewUrl;

        previewFrame.onload = () => {
            console.log(
                'CSS-Vorschau geladen:',
                previewFrame.src
            );

            applyCssToPreview();
            setStatus('Vorschauseite geladen. CSS-Änderungen werden live angezeigt.');
        };

        console.log('CSS-Vorschau wird aufgerufen:', {
            filename: filenameSelect.value,
            url: previewUrl
        });

        previewFrame.src = previewUrl;
        setStatus('Vorschauseite wird geladen ...');
    }

    async function loadCssFile() {
        const filename = filenameSelect.value;

        if (
            !filename ||
            filename !== filename.split('/').pop() ||
            filename.includes('\\')
        ) {
            setStatus('Ungültiger CSS-Dateiname.');
            return false;
        }

        const requestId = ++cssRequestNumber;

        setStatus('CSS-Datei wird geladen ...');

        try {
            const cssUrl = new URL(
                encodeURIComponent(filename),
                getCssBaseUrl()
            );

            const response = await fetch(cssUrl.href, {
                method: 'GET',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                cache: 'no-store'
            });

            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            const cssContent = await response.text();

            if (requestId !== cssRequestNumber) {
                return false;
            }

            editor.value = cssContent;

            applyCssToPreview();

            setStatus('CSS-Datei geladen. Änderungen werden live angezeigt.');

            return true;

        } catch (error) {
            if (requestId !== cssRequestNumber) {
                return false;
            }

            console.error(
                'CSS Editor: Externe Datei konnte nicht geladen werden.',
                error
            );

            setStatus('CSS-Datei konnte nicht geladen werden: ' + error.message);

            return false;
        }
    }

    // CSS-Eingaben aktualisieren nur das iframe.
    // Keine Netzwerkabfrage bei Tastatureingaben.
    editor.addEventListener('input', () => {
        applyCssToPreview();
    });

    // Neue Datei auswählen.
    filenameSelect.addEventListener('change', async () => {
        await loadCssFile();
        loadPreview();
    });

    // Der initiale CSS-Inhalt wird bereits von PluginUI
    // serverseitig in das Textarea eingesetzt.
    // Deshalb hier kein erneuter GET-Aufruf.
    loadPreview();

});
