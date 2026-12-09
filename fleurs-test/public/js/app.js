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

    const showFieldErrors = (form, errors) => {
        form.querySelectorAll('.field-error').forEach((item) => item.remove());
        form.querySelectorAll('[aria-invalid="true"]').forEach((item) => {
            item.removeAttribute('aria-invalid');
            const describedBy = (item.getAttribute('aria-describedby') || '')
                .split(/\s+/)
                .filter((id) => !id.startsWith('field-error-'));
            if (describedBy.length > 0) {
                item.setAttribute('aria-describedby', describedBy.join(' '));
            } else {
                item.removeAttribute('aria-describedby');
            }
        });

        if (!errors || typeof errors !== 'object') {
            return;
        }
        Object.entries(errors).forEach(([name, message]) => {
            if (typeof message !== 'string') {
                return;
            }
            const field = Array.from(form.elements).find((element) => element.name === name);
            if (!field) {
                return;
            }

            const error = document.createElement('small');
            error.className = 'field-error';
            error.id = `field-error-${name.replace(/[^a-zA-Z0-9_-]/g, '-')}`;
            error.textContent = message;
            field.insertAdjacentElement('afterend', error);
            field.setAttribute('aria-invalid', 'true');
            field.setAttribute('aria-describedby', error.id);
        });
    };

    const showInitialToast = (root = document) => {
        const initialToast = root.querySelector('[data-initial-toast]');
        if (!initialToast) {
            return;
        }

        let errors = {};
        try {
            errors = JSON.parse(initialToast.dataset.fieldErrors || '{}');
        } catch {
            errors = {};
        }
        let form = null;
        if (initialToast.dataset.errorForm === 'add') {
            form = root.querySelector('.admin-product-form');
        } else if (initialToast.dataset.errorForm === 'edit' && initialToast.dataset.errorId) {
            const card = Array.from(root.querySelectorAll('[data-product-card]'))
                .find((item) => item.dataset.productCard === initialToast.dataset.errorId);
            form = card ? card.querySelector('.admin-edit-form') : null;
        }
        form = form || root.querySelector('.stacked-form');
        if (form) {
            showFieldErrors(form, errors);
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

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-ajax-form]')) {
            return;
        }

        if (event.defaultPrevented || form.dataset.submitting === 'true') {
            return;
        }

        if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
            event.preventDefault();
            return;
        }

        event.preventDefault();
        form.dataset.submitting = 'true';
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
                showFieldErrors(form, result.errors);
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
            delete form.dataset.submitting;
            if (submitButton instanceof HTMLButtonElement && submitButton.isConnected) {
                submitButton.disabled = false;
            }
        }
    });

    const filterTimers = new WeakMap();
    const submitFilter = (form) => {
        if (filterTimers.has(form)) {
            window.clearTimeout(filterTimers.get(form));
            filterTimers.delete(form);
        }
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    };

    document.addEventListener('input', (event) => {
        const input = event.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'search') {
            return;
        }
        const form = input.form;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-live-filter]')) {
            return;
        }
        const timer = window.setTimeout(() => submitFilter(form), 350);
        filterTimers.set(form, timer);
    });

    document.addEventListener('change', (event) => {
        const control = event.target;
        if (!(control instanceof HTMLSelectElement)) {
            return;
        }
        const form = control.form;
        if (form instanceof HTMLFormElement && form.matches('[data-live-filter]')) {
            submitFilter(form);
        }
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (
            !(form instanceof HTMLFormElement)
            || form.method.toLowerCase() !== 'post'
            || form.matches('[data-ajax-form]')
            || form.dataset.submitting === 'true'
        ) {
            return;
        }
        form.dataset.submitting = 'true';
        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((button) => {
            button.disabled = true;
        });
    });

    window.addEventListener('popstate', () => {
        refreshPageContent().catch(() => window.location.reload());
    });
})();
