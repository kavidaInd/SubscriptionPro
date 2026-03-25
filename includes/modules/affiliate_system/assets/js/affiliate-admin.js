/* global subscriptionproAffiliateAdmin */
(function ($) {
    'use strict';

    const config = window.subscriptionproAffiliateAdmin || {};

    function applyResponse(response, sourceElement) {
        if (
            response &&
            window.SubscriptionProInstance &&
            window.SubscriptionProInstance.responseHandler &&
            typeof window.SubscriptionProInstance.responseHandler.handle === 'function'
        ) {
            window.SubscriptionProInstance.responseHandler.handle(response, {
                sourceElement: $(sourceElement || document.body),
                sourceType: 'affiliate-admin'
            });
        }
    }

    function request(action, data) {
        return $.ajax({
            url: config.ajaxUrl,
            method: 'POST',
            dataType: 'json',
            data: $.extend(
                {
                    action: action,
                    nonce: config.nonce,
                },
                data || {}
            ),
        });
    }

    $(function () {
        $(document).on('click', '.subscriptionpro-affiliate-status-toggle', function () {
            const button = $(this);
            const affiliateId = Number($(this).data('affiliate-id') || 0);

            if (!affiliateId) {
                return;
            }

            request('subscriptionpro_toggle_affiliate_status', { affiliate_id: affiliateId }).done(function (response) {
                applyResponse(response, button);
            });
        });

        $(document).on('click', '.subscriptionpro-affiliate-referral-approve', function () {
            const button = $(this);
            const referralId = Number($(this).data('referral-id') || 0);

            if (!referralId) {
                return;
            }

            request('subscriptionpro_approve_affiliate_referral', { referral_id: referralId }).done(function (response) {
                applyResponse(response, button);
            });
        });
    });
})(jQuery);
