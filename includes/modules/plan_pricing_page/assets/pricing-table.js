/**
 * SubscriptionPro pricing table interactions.
 */
(function () {
    'use strict';

    function updateCard(card, period) {
        const raw = card.getAttribute('data-prices');

        if (!raw) {
            return;
        }

        let prices = {};

        try {
            prices = JSON.parse(raw);
        } catch (error) {
            return;
        }

        if (!prices[period]) {
            return;
        }

        const data = prices[period];
        const priceNode = card.querySelector('[data-price]');
        const intervalNode = card.querySelector('[data-interval]');
        const button = card.querySelector('[data-checkout-button]');
        const buttonText = card.querySelector('[data-button-text]');

        if (priceNode) {
            priceNode.textContent = data.displayPrice || '';
        }

        if (intervalNode) {
            intervalNode.textContent = data.intervalText || '';
        }

        if (button) {
            button.setAttribute('data-plan-slug', data.planSlug || '');
            button.setAttribute('data-checkout-url', data.checkoutUrl || '');
            button.setAttribute('data-checkout-mode', data.checkoutMode || 'modal');
        }

        if (buttonText) {
            buttonText.textContent = data.buttonText || 'Get Started';
        }
    }

    function activatePeriod(root, period) {
        root.setAttribute('data-active-period', period);

        root.querySelectorAll('[data-period-toggle]').forEach(function (button) {
            const active = button.getAttribute('data-period-toggle') === period;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        root.querySelectorAll('[data-plan-card]').forEach(function (card) {
            updateCard(card, period);
        });
    }

    function handleCheckout(button) {
        const checkoutUrl = button.getAttribute('data-checkout-url') || '';
        const checkoutMode = button.getAttribute('data-checkout-mode') || 'modal';
        const planSlug = button.getAttribute('data-plan-slug') || '';

        if (checkoutUrl && checkoutMode === 'url') {
            window.location.href = checkoutUrl;
            return;
        }

        const detail = { planSlug: planSlug };
        window.dispatchEvent(new window.CustomEvent('subscriptionpro:open-checkout', { detail: detail }));
        window.dispatchEvent(new window.CustomEvent('plugin:open-checkout', { detail: detail }));
    }

    document.querySelectorAll('.subscriptionpro-pricing-table').forEach(function (root) {
        const defaultPeriod = root.getAttribute('data-default-period') || 'month';

        activatePeriod(root, defaultPeriod);

        root.querySelectorAll('[data-period-toggle]').forEach(function (button) {
            button.addEventListener('click', function () {
                activatePeriod(root, button.getAttribute('data-period-toggle') || defaultPeriod);
            });
        });

        root.querySelectorAll('[data-checkout-button]').forEach(function (button) {
            button.addEventListener('click', function () {
                handleCheckout(button);
            });
        });
    });
}());
