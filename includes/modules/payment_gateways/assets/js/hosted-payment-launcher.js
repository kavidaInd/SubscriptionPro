(function () {
    'use strict';

    function serialize(container) {
        var data = new window.FormData();
        var action = container.getAttribute('data-action') || '';
        var nonce = container.getAttribute('data-nonce') || '';
        var planId = container.getAttribute('data-plan-id') || '';

        if (action) {
            data.append('action', action);
        }

        if (nonce) {
            data.append('nonce', nonce);
        }

        if (planId) {
            data.append('plan_id', planId);
        }

        container.querySelectorAll('[data-gateway-field]').forEach(function (field) {
            var name = field.getAttribute('data-gateway-field');

            if (!name) {
                return;
            }

            data.append(name, field.value || '');
        });

        return data;
    }

    function setBusy(container, busy, message) {
        var button = container.querySelector('[data-gateway-submit]');
        var notice = container.querySelector('[data-gateway-notice]');

        if (!button) {
            return;
        }

        if (busy) {
            if (!button.hasAttribute('data-original-label')) {
                button.setAttribute('data-original-label', button.textContent || '');
            }

            button.disabled = true;
            button.classList.add('is-busy');
            button.textContent = message || 'Opening checkout...';

            if (notice) {
                notice.textContent = '';
            }

            return;
        }

        button.disabled = false;
        button.classList.remove('is-busy');

        if (button.hasAttribute('data-original-label')) {
            button.textContent = button.getAttribute('data-original-label') || '';
        }
    }

    function setNotice(container, message, type) {
        var notice = container.querySelector('[data-gateway-notice]');

        if (!notice) {
            return;
        }

        notice.textContent = message || '';
        notice.classList.remove('is-error', 'is-success');

        if (type === 'error') {
            notice.classList.add('is-error');
        }

        if (type === 'success') {
            notice.classList.add('is-success');
        }
    }

    function resolveRedirect(data) {
        if (!data) {
            return '';
        }

        return String(
            data.url ||
            data.redirectUrl ||
            data.checkoutUrl ||
            data.approveUrl ||
            ''
        );
    }

    function handleClick(event) {
        var button = event.target.closest('[data-gateway-submit]');

        if (!button) {
            return;
        }

        var container = button.closest('.subscriptionpro-hosted-gateway-checkout');

        if (!container) {
            return;
        }

        event.preventDefault();

        var ajaxUrl = container.getAttribute('data-ajax-url') || '';

        if (!ajaxUrl) {
            setNotice(container, 'The payment gateway endpoint is not available.', 'error');
            return;
        }

        setBusy(container, true, button.getAttribute('data-busy-text') || 'Opening checkout...');

        window.fetch(ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: serialize(container)
        })
            .then(function (response) {
                return response.json().catch(function () {
                    return {};
                });
            })
            .then(function (payload) {
                if (!payload || !payload.success) {
                    var message = payload && payload.data && payload.data.message
                        ? payload.data.message
                        : 'Unable to start checkout right now.';

                    throw new Error(message);
                }

                var redirectUrl = resolveRedirect(payload.data || {});

                if (!redirectUrl) {
                    throw new Error('The gateway did not return a redirect URL.');
                }

                setNotice(container, 'Redirecting to secure checkout...', 'success');
                window.location.href = redirectUrl;
            })
            .catch(function (error) {
                setNotice(container, error && error.message ? error.message : 'Unable to start checkout right now.', 'error');
            })
            .finally(function () {
                window.setTimeout(function () {
                    setBusy(container, false);
                }, 300);
            });
    }

    document.addEventListener('click', handleClick);
})();
