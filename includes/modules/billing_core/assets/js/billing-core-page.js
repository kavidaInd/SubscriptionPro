/**
 * Billing core admin interactions.
 *
 * @fileoverview Handles plan drag ordering for the billing_core module.
 */
(function ($) {
    'use strict';

    function applyResponse(response, sourceElement) {
        if (
            response &&
            window.SubscriptionProInstance &&
            window.SubscriptionProInstance.responseHandler &&
            typeof window.SubscriptionProInstance.responseHandler.handle === 'function'
        ) {
            window.SubscriptionProInstance.responseHandler.handle(response, {
                sourceElement: $(sourceElement || document.body),
                sourceType: 'billing-core-admin'
            });
        }
    }

    /**
     * Initialize drag-to-reorder behavior for plans.
     *
     * @returns {void}
     */
    function initPlanReorder() {
        var $sortable = $('#subscriptionpro-plan-sortable');

        if (!$sortable.length || typeof $sortable.sortable !== 'function' || !window.subscriptionproBillingCore) {
            return;
        }

        $sortable.sortable({
            handle: '.subscriptionpro-plan-drag',
            update: function () {
                var order = $sortable.children('tr').map(function () {
                    return $(this).data('plan-id');
                }).get();

                $.post(window.subscriptionproBillingCore.ajaxUrl, {
                    action: 'subscriptionpro_reorder_plans',
                    nonce: window.subscriptionproBillingCore.nonce,
                    order: order
                }).done(function (response) {
                    applyResponse(response, $sortable);
                });
            }
        });
    }

    $(initPlanReorder);
})(jQuery);
