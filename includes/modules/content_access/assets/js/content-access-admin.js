/* global subscriptionproContentAccess */
(function ($) {
    'use strict';

    const config = window.subscriptionproContentAccess || {};

    function applyResponse(response, sourceElement) {
        if (
            response &&
            window.SubscriptionProInstance &&
            window.SubscriptionProInstance.responseHandler &&
            typeof window.SubscriptionProInstance.responseHandler.handle === 'function'
        ) {
            window.SubscriptionProInstance.responseHandler.handle(response, {
                sourceElement: $(sourceElement || document.body),
                sourceType: 'content-access-admin'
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

    function getRuleForm() {
        return $('#subscriptionpro-access-rules-form');
    }

    function getMessageForm() {
        return $('#subscriptionpro-access-messages-form');
    }

    $(document).on('click', '[data-content-access-search-button]', function () {
        const $wrapper = $(this).closest('.subscriptionpro-content-search-helper');
        const search = String($wrapper.find('[data-content-access-search-input]').val() || '');
        const contentType = String(getRuleForm().find('[name="content_type"]').val() || 'any');

        request('subscriptionpro_search_access_content', {
            search: search,
            content_type: contentType,
        }).done(function (response) {
            applyResponse(response, $wrapper);
            const items = response && response.success && response.data && Array.isArray(response.data.items)
                ? response.data.items
                : [];
            const $results = $wrapper.find('[data-content-access-search-results]');

            if (!items.length) {
                $results.html('<div class="subscriptionpro-content-access-search-empty">No matching content found.</div>');
                return;
            }

            const html = items.map(function (item) {
                return '<button type="button" class="subscriptionpro-content-access-search-result" data-content-id="' + item.id + '">' +
                    '<strong>#' + item.id + '</strong> ' + $('<div/>').text(item.title).html() +
                    '<span>' + $('<div/>').text(item.type).html() + '</span>' +
                '</button>';
            }).join('');

            $results.html(html);
        });
    });

    $(document).on('click', '.subscriptionpro-content-access-search-result', function () {
        const contentId = String($(this).data('content-id') || '');
        const $field = getRuleForm().find('[name="content_ids"]');
        const existing = String($field.val() || '').split(',').map(function (value) {
            return value.trim();
        }).filter(Boolean);

        if (contentId && existing.indexOf(contentId) === -1) {
            existing.push(contentId);
            $field.val(existing.join(','));
        }
    });

    $(document).on('click', '.subscriptionpro-content-access-toggle', function () {
        const button = $(this);
        const ruleId = Number($(this).data('rule-id') || 0);

        if (!ruleId) {
            return;
        }

        request('subscriptionpro_toggle_access_rule', { rule_id: ruleId }).done(function (response) {
            applyResponse(response, button);
        });
    });

    $(document).on('click', '[data-content-access-preview-button]', function () {
        const $form = getMessageForm();
        const bodyHtml = String($form.find('[name="body_html"]').val() || '');
        const $frame = $('[data-content-access-preview-frame]');

        request('subscriptionpro_preview_access_message', { body_html: bodyHtml }).done(function (response) {
            applyResponse(response, $frame);
            const html = response && response.success && response.data ? response.data.html : '';
            $frame.html(html);
        });
    });
})(jQuery);
