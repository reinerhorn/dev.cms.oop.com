function initDropdowns() {

    const navs = document.querySelectorAll('nav.main-nav');

    navs.forEach(function (nav) {

        nav.querySelectorAll('.nav-dropdown-toggle').forEach(function (button) {

            const item = button.closest('.nav-item');

            if (!item) {
                return;
            }

            button.textContent = item.classList.contains('open')
                ? (button.dataset.symbolOpen || '')
                : (button.dataset.symbolClosed || '');

            button.addEventListener('click', function (event) {

                event.preventDefault();
                event.stopPropagation();

                item.classList.toggle('open');

                button.textContent = item.classList.contains('open')
                    ? (button.dataset.symbolOpen || '')
                    : (button.dataset.symbolClosed || '');

            });

        });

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

}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDropdowns, { once: true });
} else {
    initDropdowns();
}
