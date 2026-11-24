// Produktsuche
import('./forms/field-filler.js')

    .catch(error => {

        console.error(

            'Field-Filler konnte nicht geladen werden:',

            error

        );

    });


document.querySelectorAll('.shop-search-form').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        const formData = new FormData(form);
        formData.set('action', 'search_products');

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

            if (!data.success) {
                console.error(
                    'Produktsuche:',
                    data.message || 'Suche fehlgeschlagen.'
                );
                return;
            }

            // Formularfelder mit dem ersten Treffer füllen.
            const values = data.form_values || {};

            Object.entries(values).forEach(([name, value]) => {
                const field = form.closest('.page-shop')
                    ?.querySelector(`[name="${name}"]`);

                if (field) {
                    field.value = value ?? '';
                }
            });

            // Treffer für die weitere Verarbeitung verfügbar machen.
            form.dispatchEvent(new CustomEvent('shop:search-results', {
                bubbles: true,
                detail: {
                    products: data.products || [],
                    count: data.count || 0
                }
            }));

        } catch (error) {
            console.error('Shop-Produktsuche:', error);
        }
    });
});


// Vorhandene Warenkorb-Funktion
document.querySelectorAll('.shop-cart-form').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        console.log('SHOP-SUCHE: Submit ausgelöst');
        const button = event.submitter;

        if (!button || button.value !== 'add_to_cart') {
            return;
        }

        event.preventDefault();

        const formData = new FormData(form);
        formData.set('action', button.value);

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
                document.querySelectorAll('.shop-cart-count')
                    .forEach((element) => {
                        element.textContent = data.cart_count;
                    });
            }

            if (data.success === false) {
                console.error('Warenkorb:', data.message);
            }

        } catch (error) {
            console.error('Shop add_to_cart:', error);
            form.submit();
        }
    });
});