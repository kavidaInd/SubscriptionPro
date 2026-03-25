(function () {
    'use strict';

    function syncCardState(card) {
        var input = card.querySelector('.subscriptionpro-toggle-input');
        var status = card.querySelector('[data-gateway-status]');
        var isLocked = card.classList.contains('is-locked');

        if (!input) {
            return;
        }

        var isActive = !!input.checked;

        card.classList.toggle('is-active', isActive);
        card.classList.toggle('is-inactive', !isActive);
        card.setAttribute('role', 'switch');
        card.setAttribute('tabindex', '0');
        card.setAttribute('aria-checked', isActive ? 'true' : 'false');
        card.setAttribute('aria-disabled', isLocked ? 'true' : 'false');

        if (status) {
            status.textContent = isLocked ? 'Pro' : (isActive ? 'Active' : 'Inactive');
        }
    }

    function toggleCard(card) {
        var input = card.querySelector('.subscriptionpro-toggle-input');

        if (!input || input.disabled || card.classList.contains('is-locked')) {
            return;
        }

        input.checked = !input.checked;
        input.dispatchEvent(new Event('change', { bubbles: true }));
        syncCardState(card);
    }

    function initGatewayCards(root) {
        root.querySelectorAll('.subscriptionpro-gateway-activation-card').forEach(function (card) {
            if (card.dataset.gatewayCardReady === '1') {
                syncCardState(card);
                return;
            }

            card.dataset.gatewayCardReady = '1';
            syncCardState(card);

            card.addEventListener('click', function (event) {
                if (event.target.closest('a, button, input, select, textarea, label')) {
                    return;
                }

                toggleCard(card);
            });

            card.addEventListener('keydown', function (event) {
                if (event.key === ' ' || event.key === 'Enter') {
                    event.preventDefault();
                    toggleCard(card);
                }
            });

            var input = card.querySelector('.subscriptionpro-toggle-input');
            if (input) {
                input.addEventListener('change', function () {
                    syncCardState(card);
                });
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initGatewayCards(document);
    });
}());
