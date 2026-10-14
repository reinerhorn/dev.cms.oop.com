document.addEventListener('DOMContentLoaded', function () {

    const navs = document.querySelectorAll(
        'nav.main-nav#adminNav, nav.main-nav#memberNav'
    );

    navs.forEach(function (nav) {

        let draggedItem = null;

        /*
         * DROPDOWN ÖFFNEN / SCHLIESSEN
         */
        nav.querySelectorAll('.nav-dropdown-toggle').forEach(function (button) {

            button.addEventListener('click', function (event) {

                event.preventDefault();
                event.stopPropagation();

                const item = button.closest('.nav-item');

                if (!item) return;

                item.classList.toggle('open');

                button.textContent =
                    item.classList.contains('open') ? '▾' : '▸';

            });

        });


        /*
         * DROPDOWNS BEIM KLICK AUSSERHALB SCHLIESSEN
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


        /*
         * DRAG & DROP
         */
        const items = nav.querySelectorAll('li[data-nav-uuid]');

        items.forEach(function (item) {

            item.draggable = true;


            /*
             * DRAG START
             */
            item.addEventListener('dragstart', function (event) {

                draggedItem = item;

                item.classList.add('navigation-dragging');

                if (event.dataTransfer) {
                    event.dataTransfer.effectAllowed = 'move';
                    event.dataTransfer.setData(
                        'text/plain',
                        item.dataset.navUuid
                    );
                }

            });


            /*
             * DRAG ENDE
             */
            item.addEventListener('dragend', function () {

                item.classList.remove('navigation-dragging');

                nav.querySelectorAll(
                    '.nav-drop-before, .nav-drop-after, .nav-drop-inside'
                ).forEach(function (element) {

                    element.classList.remove(
                        'nav-drop-before',
                        'nav-drop-after',
                        'nav-drop-inside'
                    );

                });

                draggedItem = null;

            });


            /*
             * DROP-POSITION ERKENNEN
             * Horizontale Navigation: clientX
             * Vertikale Dropdowns: clientY
             */
            item.addEventListener('dragover', function (event) {

                if (!draggedItem || draggedItem === item) return;

                if (draggedItem.contains(item)) return;

                event.preventDefault();

                const rect = item.getBoundingClientRect();

                const horizontal =
                    getComputedStyle(item.parentElement).display === 'flex'
                    && getComputedStyle(item.parentElement).flexDirection === 'row';

                const relativePosition = horizontal
                    ? (event.clientX - rect.left) / Math.max(rect.width, 1)
                    : (event.clientY - rect.top) / Math.max(rect.height, 1);

                item.classList.remove(
                    'nav-drop-before',
                    'nav-drop-after',
                    'nav-drop-inside'
                );

                if (relativePosition < 0.25) {

                    item.classList.add('nav-drop-before');

                } else if (relativePosition > 0.75) {

                    item.classList.add('nav-drop-after');

                } else {

                    item.classList.add('nav-drop-inside');

                }

                if (event.dataTransfer) {
                    event.dataTransfer.dropEffect = 'move';
                }

            });


            /*
             * DROP
             */
            item.addEventListener('drop', function (event) {

                event.preventDefault();
                event.stopPropagation();

                if (!draggedItem || draggedItem === item) return;

                if (draggedItem.contains(item)) return;

                const navUuid = draggedItem.dataset.navUuid;

                if (!navUuid) {
                    alert('Navigation UUID fehlt.');
                    return;
                }

                const rect = item.getBoundingClientRect();

                const horizontal =
                    getComputedStyle(item.parentElement).display === 'flex'
                    && getComputedStyle(item.parentElement).flexDirection === 'row';

                const relativePosition = horizontal
                    ? (event.clientX - rect.left) / Math.max(rect.width, 1)
                    : (event.clientY - rect.top) / Math.max(rect.height, 1);

                let newParentId = null;
                let targetList = null;

                /*
                 * VOR DEM ZIELELEMENT
                 */
                if (relativePosition < 0.25) {

                    targetList = item.parentElement;

                    const parentItem = targetList.closest(
                        'li[data-nav-uuid]'
                    );

                    newParentId = parentItem
                        ? parentItem.dataset.navUuid
                        : null;

                    targetList.insertBefore(draggedItem, item);

                }

                /*
                 * ALS UNTERELEMENT
                 */
                else if (relativePosition <= 0.75) {

                    newParentId = item.dataset.navUuid;

                    targetList = item.querySelector(
                        ':scope > ul.dropdown-menu'
                    );

                    if (!targetList) {

                        targetList = document.createElement('ul');

                        targetList.className =
                            'dropdown-menu level-' +
                            ((parseInt(item.dataset.level || '0', 10) || 0) + 1);

                        item.appendChild(targetList);

                    }

                    targetList.appendChild(draggedItem);

                }

                /*
                 * NACH DEM ZIELELEMENT
                 */
                else {

                    targetList = item.parentElement;

                    const parentItem = targetList.closest(
                        'li[data-nav-uuid]'
                    );

                    newParentId = parentItem
                        ? parentItem.dataset.navUuid
                        : null;

                    targetList.insertBefore(
                        draggedItem,
                        item.nextElementSibling
                    );

                }


                /*
                 * NEUE POSITION ERMITTELN
                 */
                const siblings = Array.from(
                    targetList.children
                ).filter(function (element) {

                    return element.matches('li[data-nav-uuid]');

                });

                const newPosition = siblings.indexOf(draggedItem);

                if (newPosition < 0) {

                    alert('Neue Navigationsposition konnte nicht bestimmt werden.');

                    window.location.reload();

                    return;

                }


                /*
                 * CSRF-TOKEN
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
                 * ÄNDERUNG AN DEN SERVER SENDEN
                 */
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

                    if (!response.ok) {
                        throw new Error(
                            'Serverfehler: HTTP ' + response.status
                        );
                    }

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

            });


            /*
             * DOPPELKLICK
             */
            item.addEventListener('dblclick', function (event) {

                if (event.target.closest('a')) return;

                const link = item.querySelector(':scope > a[href]');

                if (link) {

                    const url = link.getAttribute('href');

                    if (url) {
                        window.location.href = url;
                    }

                }

            });

        });

    });

});