/* global subscriptionproTaxAdmin */
(function ($) {
    'use strict';

    const config = window.subscriptionproTaxAdmin || {};

    function applyResponse(response, sourceElement) {
        if (
            response &&
            window.SubscriptionProInstance &&
            window.SubscriptionProInstance.responseHandler &&
            typeof window.SubscriptionProInstance.responseHandler.handle === 'function'
        ) {
            window.SubscriptionProInstance.responseHandler.handle(response, {
                sourceElement: $(sourceElement || document.body),
                sourceType: 'tax-admin'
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
        $(document).on('click', '.subscriptionpro-tax-toggle', function () {
            const button = $(this);
            const taxRateId = Number($(this).data('tax-rate-id') || 0);

            if (!taxRateId) {
                return;
            }

            request('subscriptionpro_toggle_tax_rate', { tax_rate_id: taxRateId }).done(function (response) {
                applyResponse(response, button);
            });
        });

        $(document).on('click', '.subscriptionpro-tax-import-eu', function () {
            const button = $(this);

            button.prop('disabled', true).text((config.strings && config.strings.importing) || 'Importing...');

            request('subscriptionpro_import_eu_vat_rates').done(function (response) {
                applyResponse(response, button);
            }).always(function () {
                button.prop('disabled', false);
            });
        });
    });
})(jQuery);
