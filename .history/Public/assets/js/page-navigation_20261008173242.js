document.addEventListener('DOMContentLoaded', function () {

    async function navigate(url, push = true) {
        try {
            const response = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            });

            if (!response.ok) {
                window.location.href = url;
                return;
            }

            const data = await response.json();

            if (data.error) {
                window.location.href = url;
                return;
            }

            const nav = document.querySelector('nav.main-nav.page-navigation');
            const content = document.querySelector('main.content');

            if (!nav || !content) {
                window.location.href = url;
                return;
            }

            nav.innerHTML = data.navigation;
            content.innerHTML = data.content;

            if (data.navId) {
                nav.id = data.navId;
            }

            if (push) {
                window.history.pushState({}, '', url);
            }

        } catch (error) {
            console.error('Navigation error:', error);
            window.location.href = url;
        }
    }

    document.addEventListener('click', function (event) {

        const link = event.target.closest(
            'nav.main-nav.page-navigation a[href]'
        );

        if (!link) {
            return;
        }

        if (
            event.ctrlKey ||
            event.metaKey ||
            event.shiftKey ||
            event.altKey
        ) {
            return;
        }

        const url = new URL(link.href, window.location.origin);

        if (url.origin !== window.location.origin) {
            return;
        }

        if (url.hash && url.pathname === window.location.pathname) {
            return;
        }

        event.preventDefault();

        navigate(
            url.pathname + url.search,
            true
        );
    });

    window.addEventListener('popstate', function () {
        navigate(
            window.location.pathname + window.location.search,
            false
        );
    });

});
