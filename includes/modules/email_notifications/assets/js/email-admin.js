/* global subscriptionproEmailAdmin */
(function ($) {
    'use strict';

    const config = window.subscriptionproEmailAdmin || {};

    function applyResponse(response, sourceElement) {
        if (
            response &&
            window.SubscriptionProInstance &&
            window.SubscriptionProInstance.responseHandler &&
            typeof window.SubscriptionProInstance.responseHandler.handle === 'function'
        ) {
            window.SubscriptionProInstance.responseHandler.handle(response, {
                sourceElement: $(sourceElement || document.body),
                sourceType: 'email-admin'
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
        $(document).on('click', '.subscriptionpro-email-test', function () {
            const button = $(this);
            const templateKey = String($(this).data('template-key') || '');

            if (!templateKey) {
                return;
            }

            request('subscriptionpro_send_test_email', { template_key: templateKey }).done(function (response) {
                applyResponse(response, button);
            });
        });

        $(document).on('click', '.subscriptionpro-email-resend', function () {
            const button = $(this);
            const logId = Number($(this).data('log-id') || 0);

            if (!logId) {
                return;
            }

            request('subscriptionpro_resend_email_log', { log_id: logId }).done(function (response) {
                applyResponse(response, button);
            });
        });
    });
})(jQuery);
