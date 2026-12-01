document.addEventListener('DOMContentLoaded', function () {

    const navs = document.querySelectorAll(
        'nav.main-nav#adminNav, nav.main-nav#memberNav'
    );

    navs.forEach(function (nav) {

        const buttons = nav.querySelectorAll('.nav-dropdown-toggle');

        // Initialisierung der Symbole
        buttons.forEach(function (button) {

            const item = button.closest('.nav-item');

            if (!item) {
                return;
            }

            button.textContent = item.classList.contains('open')
                ? (button.dataset.symbolOpen || '')
                : (button.dataset.symbolClosed || '');

            // Dropdown öffnen und schließen
            button.addEventListener('click', function (event) {

                event.preventDefault();
                event.stopPropagation();

                const item = button.closest('.nav-item');

                if (!item) {
                    return;
                }

                item.classList.toggle('open');

                button.textContent = item.classList.contains('open')
                    ? (button.dataset.symbolOpen || '')
                    : (button.dataset.symbolClosed || '');

            });

        });

        // Klick außerhalb schließt alle Dropdowns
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
                    button.textContent = button.dataset.symbolClosed || '';
                }

            });

        });

    });

});