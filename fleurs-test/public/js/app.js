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

    const networkStatus = document.getElementById('network-status');
    const networkMessage = (key) => networkStatus?.dataset[key] || '';
    const newRequestId = () => {
        if (window.crypto?.randomUUID) return window.crypto.randomUUID();
        return `${Date.now()}-${Math.random().toString(16).slice(2)}-${Math.random().toString(16).slice(2)}`;
    };
    const ensureRequestId = (form, replace = false) => {
        let input = form.querySelector('input[name="_request_id"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = '_request_id';
            form.append(input);
        }
        if (replace || !input.value) input.value = newRequestId();
        return input;
    };
    const preparePostForms = (root = document) => {
        root.querySelectorAll('form').forEach((form) => {
            if (form instanceof HTMLFormElement && form.method.toUpperCase() === 'POST') ensureRequestId(form);
        });
    };
    const setOnlineStatus = (online) => {
        if (!networkStatus) return;
        networkStatus.textContent = online ? networkMessage('onlineMessage') : networkMessage('offlineMessage');
        networkStatus.hidden = online;
        document.querySelectorAll('.network-retry-button').forEach((button) => {
            button.disabled = !online;
        });
    };
    const clearNetworkFailure = (form) => {
        form._networkRetry = null;
        form.nextElementSibling?.classList.contains('network-form-feedback') && form.nextElementSibling.remove();
    };
    const showNetworkFailure = (form, retry) => {
        form._networkRetry = retry;
        let feedback = form.nextElementSibling;
        if (!(feedback instanceof HTMLElement) || !feedback.classList.contains('network-form-feedback')) {
            feedback = document.createElement('div');
            feedback.className = 'network-form-feedback';
            feedback.setAttribute('role', 'alert');
            form.insertAdjacentElement('afterend', feedback);
        }
        feedback.replaceChildren();
        const message = document.createElement('p');
        message.textContent = navigator.onLine
            ? (networkMessage('failedMessage') || 'Problème réseau. Votre saisie est conservée.')
            : (networkMessage('offlineMessage') || 'Vous êtes hors ligne. Votre saisie est conservée.');
        const retryButton = document.createElement('button');
        retryButton.type = 'button';
        retryButton.className = 'button-link network-retry-button';
        retryButton.textContent = networkStatus?.dataset.retryLabel || 'Réessayer';
        retryButton.disabled = !navigator.onLine;
        retryButton.addEventListener('click', () => {
            retryButton.disabled = true;
            form._networkRetry?.();
        });
        feedback.append(message, retryButton);
    };

    preparePostForms();
    setOnlineStatus(navigator.onLine);
    window.addEventListener('offline', () => setOnlineStatus(false));
    window.addEventListener('online', () => {
        setOnlineStatus(true);
        showToast('success', networkMessage('onlineMessage') || 'Connexion rétablie.');
    });

    const replacePageWithHtml = (html, targetUrl) => {
        const newDocument = new DOMParser().parseFromString(html, 'text/html');
        const currentContent = document.querySelector('.page-content');
        const updatedContent = newDocument.querySelector('.page-content');
        if (!currentContent || !updatedContent) throw new Error('Le contenu de la page est indisponible.');

        currentContent.replaceWith(updatedContent);
        for (const selector of ['.site-sidebar', '.site-footer', '.visitor-banner']) {
            const current = document.querySelector(selector);
            const updated = newDocument.querySelector(selector);
            if (current && updated) current.replaceWith(updated);
            else if (current && !updated) current.remove();
            else if (!current && updated && selector === '.visitor-banner') {
                document.querySelector('.main-content')?.prepend(updated);
            }
        }
        const updatedNetworkStatus = newDocument.querySelector('#network-status');
        if (networkStatus && updatedNetworkStatus) {
            for (const key of ['offlineMessage', 'onlineMessage', 'failedMessage', 'serverError', 'retryLabel']) {
                networkStatus.dataset[key] = updatedNetworkStatus.dataset[key] || '';
            }
        }
        document.title = newDocument.title;
        document.documentElement.lang = newDocument.documentElement.lang || 'fr';
        if (targetUrl && window.location.href !== targetUrl) window.history.pushState({}, '', targetUrl);
        preparePostForms();
        setOnlineStatus(navigator.onLine);
        showInitialToast(updatedContent);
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

        replacePageWithHtml(await response.text(), target.href);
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
        ensureRequestId(form);
        const formData = new FormData(form);
        quantityInput.disabled = true;
        let responseReceived = false;
        try {
            if (!navigator.onLine) {
                showNetworkFailure(form, () => form.requestSubmit());
                return;
            }
            const response = await fetch(form.action, {
                method: form.method || 'POST',
                body: formData,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            responseReceived = true;
            if (response.status < 500 && response.status !== 409) ensureRequestId(form, true);
            clearNetworkFailure(form);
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
            if (!responseReceived) {
                showNetworkFailure(form, () => form.requestSubmit());
            } else {
                showToast('error', 'Impossible de lire la réponse du serveur. Votre saisie est conservée.');
            }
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
        ensureRequestId(form);
        const submitAction = async () => {
            if (form.dataset.saving === 'true') return;
            form.dataset.saving = 'true';
            if (submitButton instanceof HTMLButtonElement) submitButton.disabled = true;
            let responseReceived = false;
            try {
                if (!navigator.onLine) {
                    showNetworkFailure(form, submitAction);
                    return;
                }
                const response = await fetch(form.action, {
                    method: form.method || 'POST',
                    body: new FormData(form),
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
                responseReceived = true;
                if (response.status < 500 && response.status !== 409) ensureRequestId(form, true);
                clearNetworkFailure(form);
                const result = await response.json();

                if (!response.ok || result.ok !== true) {
                    showToast(result.type || 'error', result.message || 'La demande n’a pas abouti.');
                    return;
                }

                if (result.refresh === true || typeof result.refreshUrl === 'string') {
                    await refreshPageContent(result.refreshUrl || window.location.href);
                }
                showToast(result.type || 'success', result.message || 'Modification enregistrée.');
            } catch (error) {
                if (!responseReceived) {
                    showNetworkFailure(form, submitAction);
                } else {
                    showToast('error', 'Le serveur n’a pas renvoyé de réponse exploitable.');
                }
            } finally {
                delete form.dataset.saving;
                if (submitButton instanceof HTMLButtonElement && submitButton.isConnected) {
                    submitButton.disabled = false;
                }
            }
        };
        submitAction();
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.method.toUpperCase() !== 'POST' || event.defaultPrevented) {
            return;
        }

        event.preventDefault();
        ensureRequestId(form);
        const submitButton = event.submitter;
        const submitAction = async () => {
            if (form.dataset.saving === 'true') return;
            if (!navigator.onLine) {
                showNetworkFailure(form, submitAction);
                return;
            }
            form.dataset.saving = 'true';
            if (submitButton instanceof HTMLButtonElement) submitButton.disabled = true;
            let responseReceived = false;
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'text/html' },
                    credentials: 'same-origin',
                });
                responseReceived = true;
                clearNetworkFailure(form);
                if (response.redirected || response.ok) {
                    replacePageWithHtml(await response.text(), response.url || form.action);
                    return;
                }
                if (response.status >= 400 && response.status < 500 && response.status !== 409) {
                    ensureRequestId(form, true);
                }
                showNetworkFailure(form, submitAction);
                const feedback = form.nextElementSibling;
                const text = feedback?.querySelector('p');
                if (text) text.textContent = networkStatus?.dataset.serverError || 'Le serveur n’a pas confirmé la demande.';
            } catch (error) {
                if (!responseReceived) {
                    showNetworkFailure(form, submitAction);
                } else {
                    showToast('error', 'Le serveur n’a pas renvoyé de réponse exploitable.');
                }
            } finally {
                delete form.dataset.saving;
                if (submitButton instanceof HTMLButtonElement && submitButton.isConnected) {
                    submitButton.disabled = false;
                }
            }
        };
        submitAction();
    });

    window.addEventListener('popstate', () => {
        refreshPageContent().catch(() => window.location.reload());
    });
})();
