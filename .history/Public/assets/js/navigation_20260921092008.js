document.addEventListener('DOMContentLoaded', function () {

    const navs = document.querySelectorAll(
        'nav.main-nav#adminNav, nav.main-nav#memberNav'
    );

    navs.forEach(function (nav) {

        /*
         * ---------------------------------------------------------
         * DROPDOWN ÖFFNEN / SCHLIESSEN
         * Gleiches Prinzip wie LanguageSelector
         * ---------------------------------------------------------
         */
        nav.querySelectorAll('.nav-dropdown-toggle').forEach(function (button) {

            button.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();

                const item = button.closest('.nav-item');

                if (!item) {
                    return;
                }

                item.classList.toggle('open');

                button.textContent =
                    item.classList.contains('open') ? '▾' : '▸';
            });

        });

        /*
         * Klick außerhalb der Navigation schließt alle Dropdowns
         */
        document.addEventListener('mousedown', function (event) {

            if (!nav.contains(event.target)) {

                nav.querySelectorAll('.nav-item.open').forEach(function (item) {
                    item.classList.remove('open');

                    const button = item.querySelector(
                        ':scope > .nav-dropdown-toggle'
                    );

                    if (button) {
                        button.textContent = '▸';
                    }
                });

            }

        });

        nav.querySelectorAll('li[data-nav-uuid]').forEach(function (item) {

            item.draggable = true;

            /*
             * ---------------------------------------------------------
             * DRAG START
             * ---------------------------------------------------------
             */
            item.addEventListener('dragover', function (event) {
                event.preventDefault();

                const rect = item.getBoundingClientRect();
                const parentUl = item.parentElement;
                const parentLi = item.parentElement
                    ? item.parentElement.closest('li[data-nav-uuid]')
                    : null;

                const siblings = parentUl
                    ? Array.from(parentUl.children)
                        .filter(function (child) {
                            return child.matches('li[data-nav-uuid]');
                        })
                    : [];

                const index = siblings.indexOf(item);

                let output =
                    'NAVIGATION DRAG DIAGNOSE\\n' +
                    '==============================\\n\\n' +

                    'ZIEL-LI\\n' +
                    'UUID: ' + (item.dataset.navUuid || '?') + '\\n' +
                    'level: ' + (item.dataset.level || '?') + '\\n' +
                    'sort/index im UL: ' + index + '\\n\\n' +

                    'ZIEL-LI KOORDINATEN\\n' +
                    'left: ' + rect.left.toFixed(1) + '\\n' +
                    'top: ' + rect.top.toFixed(1) + '\\n' +
                    'right: ' + rect.right.toFixed(1) + '\\n' +
                    'bottom: ' + rect.bottom.toFixed(1) + '\\n' +
                    'width: ' + rect.width.toFixed(1) + '\\n' +
                    'height: ' + rect.height.toFixed(1) + '\\n\\n' +

                    'MAUS\\n' +
                    'clientX: ' + event.clientX.toFixed(1) + '\\n' +
                    'clientY: ' + event.clientY.toFixed(1) + '\\n\\n';

                if (parentUl) {
                    const ulRect = parentUl.getBoundingClientRect();

                    output +=
                        'ZIEL-UL\\n' +
                        'tag: ' + parentUl.tagName + '\\n' +
                        'class: ' + parentUl.className + '\\n' +
                        'left: ' + ulRect.left.toFixed(1) + '\\n' +
                        'top: ' + ulRect.top.toFixed(1) + '\\n' +
                        'right: ' + ulRect.right.toFixed(1) + '\\n' +
                        'bottom: ' + ulRect.bottom.toFixed(1) + '\\n\\n';
                }

                output +=
                    'PARENT-LI\\n' +
                    'UUID: ' +
                    (parentLi
                        ? parentLi.dataset.navUuid
                        : 'ROOT') +
                    '\\n\\n' +

                    'GESCHWISTER\\n';

                siblings.forEach(function (sibling, siblingIndex) {
                    const siblingRect =
                        sibling.getBoundingClientRect();

                    output +=
                        '[' + siblingIndex + '] ' +
                        (sibling.dataset.navUuid || '?') +
                        ' | ' +
                        siblingRect.left.toFixed(1) +
                        ' → ' +
                        siblingRect.right.toFixed(1) +
                        '\\n';
                });

                output +=
                    '\\nPOSITION RELATIV ZUM ZIEL-LI\\n' +
                    'Maus X - LI left = ' +
                    (event.clientX - rect.left).toFixed(1) +
                    '\\n' +
                    'LI Mitte = ' +
                    (rect.left + rect.width / 2).toFixed(1) +
                    '\\n' +
                    'Ergebnis: ' +
                    (
                        event.clientX <
                            rect.left + rect.width / 2
                            ? 'VOR DEM ZIEL-LI'
                            : 'NACH DEM ZIEL-LI'
                    );

                let debug = document.getElementById(
                    'navigation-drag-debug'
                );

                if (!debug) {
                    debug = document.createElement('pre');
                    debug.id = 'navigation-drag-debug';

                    Object.assign(debug.style, {
                        position: 'fixed',
                        top: '10px',
                        right: '10px',
                        zIndex: '999999',
                        margin: '0',
                        padding: '12px',
                        background: 'white',
                        color: 'black',
                        border: '2px solid black',
                        font: '12px monospace',
                        maxWidth: '520px',
                        maxHeight: '80vh',
                        overflow: 'auto',
                        pointerEvents: 'none'
                    });

                    document.body.appendChild(debug);
                }

                debug.textContent = output;
            });

            item.addEventListener('dragstart', function (event) {
                const debug = document.getElementById(
                    'navigation-drag-debug'
                );

                if (debug) {
                    debug.textContent =
                        'DRAGSTART\n' +
                        '==============================\n' +
                        'UUID: ' +
                        (item.dataset.navUuid || '?') +
                        '\n' +
                        'level: ' +
                        (item.dataset.level || '?') +
                        '\n' +
                        'draggable: ' +
                        item.draggable;
                }

                item.classList.add('navigation-dragging');
            });

            /*
             * ---------------------------------------------------------
             * DRAG END
             * ---------------------------------------------------------
             */
            item.addEventListener('dragend', function () {
                item.classList.remove('navigation-dragging');
            });

            /*
             * ---------------------------------------------------------
             * DRAG OVER
             * ---------------------------------------------------------
             */
            item.addEventListener('dragover', function (event) {
                event.preventDefault();
            });

            /*
             * ---------------------------------------------------------
             * DROP
             *
             * Oberes Drittel  = davor
             * Mittleres Drittel = als Kind
             * Unteres Drittel = danach
             *
             * Das Ziel kann IMMER als Parent verwendet werden,
             * auch wenn es bisher keine Kinder besitzt.
             * ---------------------------------------------------------
             */
            item.addEventListener('drop', function (event) {
                event.preventDefault();

                const dragged = nav.querySelector(
                    'li.navigation-dragging'
                );

                if (!dragged || dragged === item) {
                    return;
                }

                /*
                 * Ein Element darf niemals unter eines seiner
                 * eigenen Kinder verschoben werden.
                 */
                if (dragged.contains(item)) {
                    return;
                }

                const rect = item.getBoundingClientRect();
                const relativeY = event.clientY - rect.top;
                const ratio = rect.height > 0
                    ? relativeY / rect.height
                    : 0.5;

                const navUuid = dragged.dataset.navUuid;

                if (!navUuid) {
                    alert('Navigation UUID fehlt.');
                    window.location.reload();
                    return;
                }

                let newParentId = null;
                let targetList = null;

                /*
                 * -----------------------------------------------------
                 * 1. VOR DAS ZIEL
                 * -----------------------------------------------------
                 */
                if (ratio < 0.30) {

                    targetList = item.parentNode;

                    newParentId =
                        item.parentElement &&
                            item.parentElement.closest(
                                'li[data-nav-uuid]'
                            )
                            ? item.parentElement
                                .closest('li[data-nav-uuid]')
                                .dataset.navUuid
                            : null;

                    targetList.insertBefore(dragged, item);
                }

                /*
                 * -----------------------------------------------------
                 * 2. AUF DAS ZIEL
                 *
                 * Das Ziel wird IMMER Parent.
                 *
                 * Egal ob es bereits Kinder hat oder nicht.
                 * -----------------------------------------------------
                 */
                else if (ratio <= 0.70) {

                    /*
                     * Ein direktes Hauptmenü-Element bleibt auf
                     * der Hauptebene, wenn ein verschachteltes
                     * Element darauf abgelegt wird.
                     */
                    if (
                        item.parentElement &&
                        item.parentElement.classList.contains('nav-group')
                    ) {
                        newParentId = null;
                        targetList = item.parentElement;
                        targetList.insertBefore(
                            dragged,
                            item.nextElementSibling
                        );
                    } else {
                        newParentId = item.dataset.navUuid;

                        /*
                         * Vorhandene Kinderliste verwenden.
                         */
                        targetList = item.querySelector(
                            ':scope > ul.dropdown-menu'
                        );

                        /*
                         * Falls noch keine Kinder vorhanden sind,
                         * wird jetzt eine Kinderliste erzeugt.
                         */
                        if (!targetList) {

                            targetList = document.createElement('ul');

                            targetList.className =
                                'dropdown-menu level-' +
                                (
                                    (parseInt(
                                        item.dataset.level || '0',
                                        10
                                    ) || 0) + 1
                                );

                            item.appendChild(targetList);
                        }

                        targetList.appendChild(dragged);
                    }
                }

                /*
                 * -----------------------------------------------------
                 * 3. NACH DAS ZIEL
                 * -----------------------------------------------------
                 */
                else {

                    targetList = item.parentNode;

                    newParentId =
                        item.parentElement &&
                            item.parentElement.closest(
                                'li[data-nav-uuid]'
                            )
                            ? item.parentElement
                                .closest('li[data-nav-uuid]')
                                .dataset.navUuid
                            : null;

                    targetList.insertBefore(
                        dragged,
                        item.nextElementSibling
                    );
                }

                /*
                 * -----------------------------------------------------
                 * NEUE POSITION ERMITTELN
                 * -----------------------------------------------------
                 */
                const items = Array.from(
                    targetList.querySelectorAll(
                        ':scope > li[data-nav-uuid]'
                    )
                );

                const newPosition = items.indexOf(dragged);

                if (newPosition < 0) {
                    alert(
                        'Neue Navigationposition konnte nicht bestimmt werden.'
                    );
                    window.location.reload();
                    return;
                }

                /*
                 * -----------------------------------------------------
                 * CSRF
                 * -----------------------------------------------------
                 */
                const csrfInput = document.querySelector(
                    'input[name="_csrf"]'
                );

                if (!csrfInput || !csrfInput.value) {
                    alert('CSRF-Token fehlt.');
                    window.location.reload();
                    return;
                }

                /*
                 * -----------------------------------------------------
                 * SERVER
                 * -----------------------------------------------------
                 */
                const data = new URLSearchParams();

                data.append('nav_uuid', navUuid);

                data.append(
                    'new_parent_id',
                    newParentId || ''
                );

                data.append(
                    'new_position',
                    String(newPosition)
                );

                data.append(
                    '_csrf',
                    csrfInput.value
                );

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

                        /*
                         * Server hat die neue Hierarchie gespeichert.
                         */
                        window.location.reload();
                    })
                    .catch(function (error) {
                        alert(error.message);
                        window.location.reload();
                    });
            });

            /*
             * ---------------------------------------------------------
             * DOPPELKLICK
             *
             * Zeigt den Drag-Handle nur für den ausgewählten
             * Navigationseintrag.
             * ---------------------------------------------------------
             */
            item.addEventListener('dblclick', function (event) {

                event.preventDefault();
                event.stopPropagation();

                nav.querySelectorAll(
                    '.nav-item.drag-handle-visible'
                ).forEach(function (otherItem) {
                    otherItem.classList.remove(
                        'drag-handle-visible'
                    );
                });

                item.classList.add('drag-handle-visible');
            });
        });

        /*
         * ---------------------------------------------------------
         * DROP AUF HAUPTMENÜ-EBENE
         * ---------------------------------------------------------
         */
        nav.querySelectorAll(':scope > ul.nav-group').forEach(function (rootList) {
            rootList.addEventListener('dragover', function (event) {
                event.preventDefault();
            });

            rootList.addEventListener('drop', function (event) {
                const dragged = nav.querySelector(
                    'li.navigation-dragging'
                );

                const targetItem = event.target.closest(
                    'li[data-nav-uuid]'
                );

                /*
                 * Ein verschachteltes Element wird innerhalb
                 * der Hauptnavigation immer auf die Hauptebene
                 * gesetzt.
                 */
                if (
                    dragged &&
                    dragged.parentElement !== rootList &&
                    rootList.contains(event.target)
                ) {
                    event.preventDefault();
                    event.stopPropagation();

                    const items = Array.from(
                        rootList.querySelectorAll(
                            ':scope > li[data-nav-uuid]'
                        )
                    ).filter(function (item) {
                        return item !== dragged;
                    });

                    rootList.appendChild(dragged);

                    const newPosition = items.length;
                    const navUuid = dragged.dataset.navUuid;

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
                    data.append('new_parent_id', '');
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

                    return;
                }

                /*
                 * Verschachteltes Element auf einen Hauptmenüpunkt
                 * ablegen = zurück auf die Hauptebene.
                 *
                 * Capture-Phase verhindert, dass der normale
                 * li-Drop-Handler vorher als Parent-Drop arbeitet.
                 */
                if (
                    dragged &&
                    targetItem &&
                    targetItem.parentElement === rootList &&
                    dragged.parentElement !== rootList
                ) {
                    event.preventDefault();
                    event.stopPropagation();

                    const items = Array.from(
                        rootList.querySelectorAll(
                            ':scope > li[data-nav-uuid]'
                        )
                    );

                    const targetIndex = items.indexOf(targetItem);

                    rootList.insertBefore(
                        dragged,
                        targetIndex >= 0
                            ? items[targetIndex + 1] || null
                            : null
                    );

                    const navUuid = dragged.dataset.navUuid;

                    if (!navUuid) {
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
                    data.append('new_parent_id', '');
                    data.append(
                        'new_position',
                        String(
                            Array.from(
                                rootList.querySelectorAll(
                                    ':scope > li[data-nav-uuid]'
                                )
                            ).indexOf(dragged)
                        )
                    );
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

                    return;
                }

                event.preventDefault();

                if (!dragged || rootList.contains(event.target) === false) {
                    return;
                }

                const items = Array.from(
                    rootList.querySelectorAll(':scope > li[data-nav-uuid]')
                );

                rootList.appendChild(dragged);

                const newPosition = items.filter(function (item) {
                    return item !== dragged;
                }).length;

                const navUuid = dragged.dataset.navUuid;

                if (!navUuid) {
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
                data.append('new_parent_id', '');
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
                    }, true);
            });
        });

    });
});
