/* global subscriptionproAffiliatePortal */
(function ($) {
    'use strict';

    const config = window.subscriptionproAffiliatePortal || {};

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

    function showToast($portal, message) {
        const $stack = $portal.find('[data-affiliate-toast-stack]');
        const $toast = $('<div class="subscriptionpro-affiliate-portal__toast" />').text(message || '');
        $stack.append($toast);

        window.setTimeout(function () {
            $toast.fadeOut(250, function () {
                $toast.remove();
            });
        }, 3500);
    }

    function loadTab($portal, tab) {
        const $button = $portal.find('[data-portal-tab="' + tab + '"]');
        const $panel = $portal.find('[data-portal-panel="' + tab + '"]');
        const action = String($button.data('ajax-action') || '');

        if (!action) {
            return;
        }

        request(action, {}).done(function (response) {
            if (response && response.success && response.data) {
                $panel.html(response.data.html || '');
            } else {
                $panel.html('<div class="subscriptionpro-affiliate-portal__empty">' + ((config.strings && config.strings.loadFailed) || 'Unable to load section.') + '</div>');
            }
        }).fail(function () {
            $panel.html('<div class="subscriptionpro-affiliate-portal__empty">' + ((config.strings && config.strings.loadFailed) || 'Unable to load section.') + '</div>');
        });
    }

    function activateTab($portal, tab) {
        $portal.find('[data-portal-tab]').removeClass('is-active');
        $portal.find('[data-portal-panel]').removeClass('is-active').attr('hidden', true);
        $portal.find('[data-portal-tab="' + tab + '"]').addClass('is-active');
        $portal.find('[data-portal-panel="' + tab + '"]').addClass('is-active').removeAttr('hidden');
        loadTab($portal, tab);
    }

    $(function () {
        $('[data-affiliate-portal]').each(function () {
            const $portal = $(this);

            activateTab($portal, 'stats');

            $portal.on('click', '[data-portal-tab]', function () {
                activateTab($portal, String($(this).data('portal-tab') || 'stats'));
            });

            $portal.on('click', '[data-copy-affiliate-link]', function () {
                const input = $portal.find('[data-affiliate-link-input]').get(0);

                if (input) {
                    input.select();
                    document.execCommand('copy');
                    showToast($portal, 'Referral link copied.');
                }
            });

            $portal.on('click', '[data-affiliate-request-payout]', function () {
                request('subscriptionpro_affiliate_request_payout', {}).done(function (response) {
                    if (response && response.success && response.data) {
                        showToast($portal, response.data.message || ((config.strings && config.strings.requestSent) || 'Request submitted.'));
                        loadTab($portal, 'payouts');
                    }
                });
            });
        });
    });
})(jQuery);
