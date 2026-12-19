import('./auth/logout.js')

    .catch(error => {

        console.error('Logout.js konnte nicht geladen werden:', error);

    });
import('./forms/field-filler.js')

    .catch(error => {

        console.error(

            'Field-Filler konnte nicht geladen werden:',

            error

        );

    });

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
            const item = button.closest('.nav-item');

            if (item) {
                button.textContent = item.classList.contains('open')
                    ? (button.dataset.symbolOpen || '')
                    : (button.dataset.symbolClosed || '');
            }

            button.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();

                const item = button.closest('.nav-item');
                if (!item) {
                    return;
                }

                item.classList.toggle('open');

                console.log(
                    'Dropdown-Symbole:',
                    button.dataset.symbolClosed,
                    button.dataset.symbolOpen
                );

                button.textContent = item.classList.contains('open')
                    ? (button.dataset.symbolOpen || '')
                    : (button.dataset.symbolClosed || '');
