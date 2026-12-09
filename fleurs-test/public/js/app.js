(() => {
    const toastContainer = document.getElementById('toast-container');

    if (!toastContainer) {
        return;
    }

    const labels = {
        success: 'Succès',
        error: 'Erreur',
        info: 'Information',
        warning: 'Attention',
    };

    const showToast = (type, message) => {
        const toast = document.createElement('div');
        const toastType = Object.prototype.hasOwnProperty.call(labels, type) ? type : 'info';
        toast.className = `toast toast-${toastType}`;
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

        const heading = document.createElement('strong');
        heading.textContent = labels[type] || labels.info;
        const content = document.createElement('span');
        content.textContent = message;
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'toast-close';
        close.setAttribute('aria-label', 'Fermer la notification');
        close.textContent = '×';
        close.addEventListener('click', () => toast.remove());

        toast.append(heading, content, close);
        toastContainer.append(toast);

        window.setTimeout(() => {
            toast.remove();
        }, 6000);
    };

    const showInitialToast = (root = document) => {
        const initialToast = root.querySelector('[data-initial-toast]');
        if (!initialToast) {
            return;
        }

        showToast(initialToast.dataset.type || 'info', initialToast.dataset.message || '');
        initialToast.remove();
    };

    const refreshPageContent = async (targetUrl = window.location.href) => {
        const currentContent = document.querySelector('.page-content');
        if (!currentContent) {
            return;
        }

        const target = new URL(targetUrl, window.location.href);
        if (target.origin !== window.location.origin) {
            throw new Error('La page de destination est invalide.');
        }

        const response = await fetch(target.href, {
            headers: { Accept: 'text/html' },
            credentials: 'same-origin',
        });
        if (!response.ok) {
            throw new Error('La page mise à jour ne peut pas être rechargée.');
        }

        const html = await response.text();
        const newDocument = new DOMParser().parseFromString(html, 'text/html');
        const updatedContent = newDocument.querySelector('.page-content');
        if (!updatedContent) {
            throw new Error('Le contenu actualisé est indisponible.');
        }

        currentContent.replaceWith(updatedContent);
        const currentSidebar = document.querySelector('.site-sidebar');
        const updatedSidebar = newDocument.querySelector('.site-sidebar');
        if (currentSidebar && updatedSidebar) {
            currentSidebar.replaceWith(updatedSidebar);
        }
        document.title = newDocument.title;
        if (window.location.href !== target.href) {
            window.history.pushState({}, '', target.href);
        }
        showInitialToast(updatedContent);
    };

    showInitialToast();

    document.addEventListener('change', (event) => {
        const input = event.target;
        if (!(input instanceof HTMLInputElement) || !input.matches('.quantity-form input[name="quantite"]')) {
            return;
        }

        const form = input.form;
        if (form instanceof HTMLFormElement && input.validity.valid) {
            form.requestSubmit();
        }
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('.quantity-form')) {
            return;
        }

        event.preventDefault();
        const quantityInput = form.elements.namedItem('quantite');
        if (!(quantityInput instanceof HTMLInputElement) || !quantityInput.validity.valid || form.dataset.saving === 'true') {
            return;
        }

        form.dataset.saving = 'true';
        const formData = new FormData(form);
        quantityInput.disabled = true;
        try {
            const response = await fetch(form.action, {
                method: form.method || 'POST',
                body: formData,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            const result = await response.json();
            if (!response.ok || result.ok !== true) {
                showToast(result.type || 'error', result.message || 'La quantité n’a pas pu être mise à jour.');
                return;
            }

            const currency = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });
            const subtotal = document.querySelector(`[data-cart-subtotal="${result.produit_id}"]`);
            const total = document.querySelector('[data-cart-total]');
            const count = document.querySelector('[data-cart-count]');
            if (subtotal) subtotal.textContent = currency.format(result.sous_total);
            if (total) total.textContent = currency.format(result.total);
            if (count) count.textContent = String(result.cart_count);
        } catch (error) {
            showToast('error', 'Impossible de mettre à jour le panier. Réessayez.');
        } finally {
            quantityInput.disabled = false;
            delete form.dataset.saving;
        }
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-ajax-form]')) {
            return;
        }

        if (event.defaultPrevented) {
            return;
        }

        if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
            event.preventDefault();
            return;
        }

        event.preventDefault();
        const submitButton = event.submitter;
        if (submitButton instanceof HTMLButtonElement) {
            submitButton.disabled = true;
        }

        try {
            const response = await fetch(form.action, {
                method: form.method || 'POST',
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            const result = await response.json();

            if (!response.ok || result.ok !== true) {
                showToast(result.type || 'error', result.message || 'La demande n’a pas pu aboutir.');
                return;
            }

            if (result.refresh === true || typeof result.refreshUrl === 'string') {
                await refreshPageContent(result.refreshUrl || window.location.href);
            }
            showToast(result.type || 'success', result.message || 'Modification enregistrée.');
        } catch (error) {
            showToast('error', 'Impossible de communiquer avec le serveur. Réessayez.');
        } finally {
            if (submitButton instanceof HTMLButtonElement && submitButton.isConnected) {
                submitButton.disabled = false;
            }
        }
    });

    window.addEventListener('popstate', () => {
        refreshPageContent().catch(() => window.location.reload());
    });
})();
