/* global subscriptionproCouponAdmin */
(function ($) {
    'use strict';

    const config = window.subscriptionproCouponAdmin || {};

    function applyResponse(response, sourceElement) {
        if (
            response &&
            window.SubscriptionProInstance &&
            window.SubscriptionProInstance.responseHandler &&
            typeof window.SubscriptionProInstance.responseHandler.handle === 'function'
        ) {
            window.SubscriptionProInstance.responseHandler.handle(response, {
                sourceElement: $(sourceElement || document.body),
                sourceType: 'coupon-admin'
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

    function toggleFieldVisibility() {
        const couponType = String($('[name="coupon_type"]:checked').val() || $('[name="coupon_type"]').val() || '');
        const valueField = $('[name="discount_value"]').closest('.subscriptionpro-form-group, .subscriptionpro-field-wrapper, .subscriptionpro-grid-item');
        const trialField = $('[name="free_trial_days"]').closest('.subscriptionpro-form-group, .subscriptionpro-field-wrapper, .subscriptionpro-grid-item');
        const monthsField = $('[name="free_months"]').closest('.subscriptionpro-form-group, .subscriptionpro-field-wrapper, .subscriptionpro-grid-item');
        const setupField = $('[name="setup_fee_waiver"]').closest('.subscriptionpro-form-group, .subscriptionpro-field-wrapper, .subscriptionpro-grid-item');

        valueField.toggle(couponType === 'percentage' || couponType === 'flat_amount');
        trialField.toggle(couponType === 'free_trial_extension');
        monthsField.toggle(couponType === 'free_months');
        setupField.toggle(couponType === 'setup_fee_waiver');
    }

    $(function () {
        toggleFieldVisibility();

        $(document).on('change', '[name="coupon_type"]', toggleFieldVisibility);

        $(document).on('click', '.subscriptionpro-coupon-toggle', function () {
            const button = $(this);
            const couponId = Number($(this).data('coupon-id') || 0);

            if (!couponId) {
                return;
            }

            request('subscriptionpro_toggle_coupon', { coupon_id: couponId }).done(function (response) {
                applyResponse(response, button);
            });
        });
    });
})(jQuery);
