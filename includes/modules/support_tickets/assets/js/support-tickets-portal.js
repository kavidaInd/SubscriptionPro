/**
 * Support ticket portal — subscriber dashboard tab.
 *
 * Hooks into the subscriber dashboard framework:
 *   - Uses window.subscriptionproSubscriberDashboard for ajaxUrl + nonce.
 *   - Uses $dashboard.on() delegation (matches billing/license/profile tabs).
 *   - Uses showToast via the dashboard's data-toast-stack.
 *   - Uses data-action="view-ticket" pattern (matches data-action="revoke-activation" etc.)
 *   - Uses data-ticket-create-form / data-ticket-reply-form submit handlers.
 */
(function ($) {
    'use strict';

    function getConfig() {
        return window.subscriptionproSubscriberDashboard || {};
    }

    function showToast($dashboard, message, type) {
        const $stack = $dashboard.find('[data-toast-stack]');
        if (!$stack.length || !message) { return; }
        const $toast = $('<div/>', {
            class: 'subscriptionpro-subscriber-dashboard__toast subscriptionpro-subscriber-dashboard__toast--' + (type || 'success'),
            text: message,
        });
        $stack.append($toast);
        setTimeout(function () {
            $toast.addClass('is-hiding');
            setTimeout(function () { $toast.remove(); }, 400);
        }, 4000);
    }

    function request(action, data, formData) {
        const config = getConfig();

        if (formData instanceof window.FormData) {
            formData.append('action', action);
            formData.append('nonce', config.nonce || '');
            return $.ajax({
                url: config.ajaxUrl,
                method: 'POST',
                data: formData,
                dataType: 'json',
                processData: false,
                contentType: false,
            });
        }

        return $.ajax({
            url: config.ajaxUrl,
            method: 'POST',
            dataType: 'json',
            data: $.extend({ action: action, nonce: config.nonce || '' }, data || {}),
        });
    }

    function $dashboard() {
        return $('.subscriptionpro-subscriber-dashboard');
    }

    /* ── View single ticket ─────────────────────────────────────────────── */
    $(document).on('click', '[data-ticket-portal] [data-action="view-ticket"]', function () {
        const ticketId = Number($(this).data('ticket-id') || 0);
        const $panel   = $('[data-ticket-detail-panel]').first();

        if (!ticketId || !$panel.length) { return; }

        $panel.html('<div class="subscriptionpro-dashboard-note">' + (getConfig().strings && getConfig().strings.loading || 'Loading…') + '</div>').removeAttr('hidden');
        $('html, body').animate({ scrollTop: $panel.offset().top - 32 }, 180);

        request('subscriptionpro_ticket_get_detail', { ticket_id: ticketId })
            .done(function (response) {
                if (response && response.success && response.data && response.data.html) {
                    $panel.html(response.data.html);
                } else {
                    $panel.html('<div class="subscriptionpro-dashboard-empty--error">' + ((response.data && response.data.message) || 'Unable to load ticket.') + '</div>');
                }
            })
            .fail(function () {
                $panel.html('<div class="subscriptionpro-dashboard-empty--error">Unable to load ticket detail.</div>');
            });
    });

    /* ── Create ticket form submit ──────────────────────────────────────── */
    $(document).on('submit', '[data-ticket-create-form]', function (event) {
        event.preventDefault();

        const form     = this;
        const $form    = $(form);
        const formData = new window.FormData(form);
        const $btn     = $form.find('[type="submit"]');

        $btn.prop('disabled', true);

        request('subscriptionpro_ticket_create', {}, formData)
            .done(function (response) {
                if (response && response.success) {
                    showToast($dashboard(), (response.data && response.data.message) || 'Ticket created.', 'success');
                    $form[0].reset();
                    $('[data-refresh-tab="support_tickets"]').trigger('click');
                } else {
                    showToast($dashboard(), (response.data && response.data.message) || 'Ticket creation failed.', 'error');
                }
            })
            .fail(function (xhr) {
                const msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
                    ? xhr.responseJSON.data.message : 'Ticket creation failed.';
                showToast($dashboard(), msg, 'error');
            })
            .always(function () { $btn.prop('disabled', false); });
    });

    /* ── Reply form submit ──────────────────────────────────────────────── */
    $(document).on('submit', '[data-ticket-reply-form]', function (event) {
        event.preventDefault();

        const $form    = $(this);
        const ticketId = Number($form.data('ticket-id') || 0);
        const content  = String($form.find('textarea[name="content"]').val() || '');
        const $btn     = $form.find('[type="submit"]');

        if (!ticketId || !content.trim()) { return; }

        $btn.prop('disabled', true);

        request('subscriptionpro_ticket_add_reply', { ticket_id: ticketId, content: content })
            .done(function (response) {
                if (response && response.success) {
                    showToast($dashboard(), (response.data && response.data.message) || 'Reply sent.', 'success');
                    $form.find('textarea[name="content"]').val('');
                    // Reload the detail panel
                    $('[data-action="view-ticket"][data-ticket-id="' + ticketId + '"]').trigger('click');
                } else {
                    showToast($dashboard(), (response.data && response.data.message) || 'Reply failed.', 'error');
                }
            })
            .fail(function (xhr) {
                const msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
                    ? xhr.responseJSON.data.message : 'Reply failed.';
                showToast($dashboard(), msg, 'error');
            })
            .always(function () { $btn.prop('disabled', false); });
    });

}(jQuery));
