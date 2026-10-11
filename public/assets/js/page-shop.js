document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.shop-cart-form').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            const button = event.submitter;

            if (!button || button.value !== 'add_to_cart') {
                return;
            }

            event.preventDefault();

            const formData = new FormData(form);
            formData.append('action', button.value);
            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }

                const data = await response.json();

                if (typeof data.cart_count !== 'undefined') {
                    document.querySelectorAll('.shop-cart-count').forEach((element) => {
                        element.textContent = data.cart_count;
                    });
                }
            } catch (error) {
                console.error('Shop add_to_cart:', error);

                // Bei Fehler normal absenden.
                form.submit();
            }
        });
    });
});
