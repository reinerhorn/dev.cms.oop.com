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
            item.addEventListener('dragstart', function () {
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
             * Für Ordner gibt es keine Seite.
             * Deshalb wird dort nichts geöffnet.
             *
             * Bei klickbaren Navigationseinträgen wird die
             * vorhandene URL geöffnet.
             * ---------------------------------------------------------
             */
            item.addEventListener('dblclick', function (event) {

                /*
                 * Wenn direkt auf einen Link doppelt geklickt wurde,
                 * übernimmt der Link das normale Verhalten.
                 */
                if (event.target.closest('a')) {
                    return;
                }

                const link = item.querySelector(
                    ':scope > a[href]'
                );

                /*
                 * Ordner ohne URL:
                 * nicht klickbar, aber Drag-&-Drop-Ziel.
                 */
                if (!link) {
                    return;
                }

                const url = link.getAttribute('href');

                if (url) {
                    window.location.href = url;
                }
            });
        });
    });
});
