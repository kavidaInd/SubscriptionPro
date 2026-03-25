/**
 * Subscriber dashboard — sidebar-navigation layout.
 *
 * Structural changes from tab-bar to sidebar:
 *   - Tab buttons are now .sp-nav-item[data-tab] in a sidebar.
 *   - Panels are .sp-dash__panel[data-panel] with a .sp-dash__panel-body[data-panel-body] body.
 *   - Everything else (AJAX actions, forms, toasts) is unchanged.
 */
(function ($) {
    'use strict';

    const config = window.subscriptionproSubscriberDashboard || {};

    /* ── Skeleton markup ──────────────────────────────────────────────────── */
    function getSkeletonMarkup() {
        return [
            '<div class="subscriptionpro-subscriber-dashboard__skeleton-grid" aria-hidden="true">',
            '  <div class="subscriptionpro-subscriber-dashboard__skeleton-card"><span class="subscriptionpro-subscriber-dashboard__skeleton-line subscriptionpro-subscriber-dashboard__skeleton-line--wide"></span><span class="subscriptionpro-subscriber-dashboard__skeleton-line"></span><span class="subscriptionpro-subscriber-dashboard__skeleton-line subscriptionpro-subscriber-dashboard__skeleton-line--short"></span></div>',
            '  <div class="subscriptionpro-subscriber-dashboard__skeleton-card"><span class="subscriptionpro-subscriber-dashboard__skeleton-line subscriptionpro-subscriber-dashboard__skeleton-line--wide"></span><span class="subscriptionpro-subscriber-dashboard__skeleton-line"></span><span class="subscriptionpro-subscriber-dashboard__skeleton-line subscriptionpro-subscriber-dashboard__skeleton-line--short"></span></div>',
            '  <div class="subscriptionpro-subscriber-dashboard__skeleton-card"><span class="subscriptionpro-subscriber-dashboard__skeleton-line subscriptionpro-subscriber-dashboard__skeleton-line--wide"></span><span class="subscriptionpro-subscriber-dashboard__skeleton-line"></span><span class="subscriptionpro-subscriber-dashboard__skeleton-line subscriptionpro-subscriber-dashboard__skeleton-line--short"></span></div>',
            '</div>',
        ].join('');
    }

    /* ── Toast ────────────────────────────────────────────────────────────── */
    function showToast($dashboard, message, type) {
        const $stack = $dashboard.find('[data-toast-stack]');
        if (!$stack.length || !message) { return; }

        const $toast = $('<div/>', {
            class: 'subscriptionpro-subscriber-dashboard__toast subscriptionpro-subscriber-dashboard__toast--' + (type || 'success'),
            text: message,
        });

        $stack.append($toast);

        window.setTimeout(function () {
            $toast.addClass('is-hiding');
            window.setTimeout(function () { $toast.remove(); }, 300);
        }, 4000);
    }

    /* ── Confirm ──────────────────────────────────────────────────────────── */
    function confirmAction(message) {
        return Promise.resolve(window.confirm(message));
    }

    function getErrorMessage(error, fallback) {
        return error && error.message ? error.message : fallback;
    }

    function setElementBusy($element, isBusy, busyText) {
        if (!$element || !$element.length) { return; }

        if (isBusy) {
            if (typeof $element.data('original-html') === 'undefined') {
                $element.data('original-html', $element.html());
            }

            $element.prop('disabled', true).addClass('is-busy').attr('aria-busy', 'true');

            if (busyText) {
                $element.html('<span>' + $('<div/>').text(busyText).html() + '</span>');
            }

            return;
        }

        const originalHtml = $element.data('original-html');
        $element.prop('disabled', false).removeClass('is-busy').removeAttr('aria-busy');

        if (typeof originalHtml !== 'undefined') {
            $element.html(originalHtml);
            $element.removeData('original-html');
        }
    }

    function setFormBusy($form, isBusy) {
        if (!$form || !$form.length) { return; }

        $form.toggleClass('is-busy', !!isBusy);
        $form.find('input, select, textarea, button').prop('disabled', !!isBusy);
    }

    function getTabFromHash($dashboard) {
        const hash = String(window.location.hash || '').replace(/^#/, '');
        if (!hash) { return ''; }

        if (hash.indexOf('subscriptionpro-tab=') === 0) {
            return hash.replace('subscriptionpro-tab=', '');
        }

        if ($dashboard.find('[data-tab="' + hash + '"]').length) {
            return hash;
        }

        return '';
    }

    function setTabHash(tabName) {
        if (!tabName) { return; }

        if (window.history && window.history.replaceState) {
            window.history.replaceState(null, document.title, window.location.pathname + window.location.search + '#subscriptionpro-tab=' + tabName);
            return;
        }

        window.location.hash = 'subscriptionpro-tab=' + tabName;
    }

    /* ── AJAX request ─────────────────────────────────────────────────────── */
    function request(action, data, options) {
        const requestOptions = options || {};

        return new Promise(function (resolve, reject) {
            $.ajax({
                url: config.ajaxUrl,
                method: 'POST',
                dataType: 'json',
                data: $.extend({ action: action, nonce: requestOptions.nonce || config.nonce }, data || {}),
            })
            .done(function (response) {
                if (response && response.success) {
                    resolve(response.data || {});
                } else {
                    reject((response && response.data) || {});
                }
            })
            .fail(function (xhr) {
                reject({
                    message: xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
                        ? xhr.responseJSON.data.message
                        : (config.strings && config.strings.loadFailed) || 'Request failed.',
                });
            });
        });
    }

    function resolveGatewayCheckoutAction(gateway) {
        return config.gatewayActions && config.gatewayActions[gateway]
            ? config.gatewayActions[gateway]
            : null;
    }

    function resolveCheckoutRedirect(gateway, data) {
        if (!data) { return ''; }

        if (gateway === 'stripe') {
            return String(data.url || '');
        }

        if (gateway === 'paypal') {
            return String(data.approveUrl || '');
        }

        if (gateway === 'paddle') {
            return String(data.checkoutUrl || '');
        }

        if (gateway === 'razorpay') {
            return String(data.shortUrl || '');
        }

        return '';
    }

    function startGatewayCheckout($dashboard, gateway, planId) {
        const gatewayConfig = resolveGatewayCheckoutAction(gateway);

        if (!gatewayConfig || !gatewayConfig.action || !gatewayConfig.nonce) {
            showToast($dashboard, (config.strings && config.strings.checkoutUnavailable) || 'This payment option is not available right now.', 'error');
            return;
        }

        request(gatewayConfig.action, { plan_id: planId }, { nonce: gatewayConfig.nonce })
            .then(function (data) {
                const redirectUrl = resolveCheckoutRedirect(gateway, data);

                if (!redirectUrl) {
                    throw new Error((config.strings && config.strings.checkoutUnavailable) || 'This payment option is not available right now.');
                }

                showToast($dashboard, (config.strings && config.strings.openingCheckout) || 'Opening secure checkout…', 'success');
                window.location.href = redirectUrl;
            })
            .catch(function (error) {
                showToast($dashboard, getErrorMessage(error, 'Unable to start checkout.'), 'error');
            });
    }

    /* ── Load tab panel content ───────────────────────────────────────────── */
    function loadTab($dashboard, tabName, force) {
        const $panel = $dashboard.find('[data-panel="' + tabName + '"]');
        const $body  = $panel.find('[data-panel-body="' + tabName + '"]');
        const action = $panel.data('ajax-action');

        if (!action || !$body.length) { return Promise.resolve(); }
        if ($panel.data('loaded') && !force) { return Promise.resolve(); }

        $body.html(getSkeletonMarkup());
        $panel.addClass('is-loading');

        return request(action, {})
            .then(function (data) {
                $body.html(
                    data.html ||
                    '<div class="subscriptionpro-dashboard-empty">' +
                    ((config.strings && config.strings.emptyState) || 'Nothing to show.') +
                    '</div>'
                );
                $panel.data('loaded', true);
            })
            .catch(function (error) {
                const message = getErrorMessage(error, (config.strings && config.strings.loadFailed) || 'Unable to load.');
                $body.html(
                    '<div class="subscriptionpro-dashboard-empty subscriptionpro-dashboard-empty--error">' +
                    $('<div/>').text(message).html() +
                    '</div>'
                );
                showToast($dashboard, message, 'error');
            })
            .finally(function () {
                $panel.removeClass('is-loading');
            });
    }

    /* ── Activate sidebar nav item + panel ────────────────────────────────── */
    function activateTab($dashboard, tabName) {
        if (!$dashboard.find('[data-tab="' + tabName + '"]').length) {
            tabName = String($dashboard.data('default-tab') || 'overview');
        }

        // Sidebar nav items (.sp-nav-item[data-tab]) — sidebar layout
        $dashboard.find('[data-tab]').removeClass('is-active').attr('aria-pressed', 'false');
        $dashboard.find('[data-tab="' + tabName + '"]').addClass('is-active').attr('aria-pressed', 'true');

        // Panels (.sp-dash__panel[data-panel])
        $dashboard.find('[data-panel]').removeClass('is-active').attr('hidden', true);
        $dashboard.find('[data-panel="' + tabName + '"]').addClass('is-active').removeAttr('hidden');
        setTabHash(tabName);

        return loadTab($dashboard, tabName, false);
    }

    /* ── Preferences payload ──────────────────────────────────────────────── */
    function buildPreferencesPayload(form) {
        const payload = { product_updates: 0, billing_alerts: 0, marketing: 0 };

        $(form).serializeArray().forEach(function (field) {
            const key = String(field.name || '').replace(/^prefs\[|\]$/g, '');
            if (key) { payload[key] = field.value; }
        });

        return payload;
    }

    /* ── Init ─────────────────────────────────────────────────────────────── */
    function initDashboard(element) {
        const $dashboard = $(element);
        const hashTab    = getTabFromHash($dashboard);
        const defaultTab = hashTab || String($dashboard.data('default-tab') || 'overview');

        activateTab($dashboard, defaultTab);

        /* Sidebar nav click */
        $dashboard.on('click', '[data-tab]', function () {
            activateTab($dashboard, String($(this).data('tab') || 'overview'));
        });

        /* Refresh button */
        $dashboard.on('click', '[data-refresh-tab]', function () {
            const $button = $(this);
            const tabName = String($button.data('refresh-tab') || 'overview');

            setElementBusy($button, true);
            loadTab($dashboard, tabName, true).finally(function () {
                setElementBusy($button, false);
            });
        });

        /* Hero billing portal shortcut */
        $dashboard.on('click', '[data-portal-action="manage_billing"]', function () {
            if ($dashboard.find('[data-tab="billing_portal"]').length) {
                activateTab($dashboard, 'billing_portal');
                return;
            }

            activateTab($dashboard, 'profile');
        });

        /* ── Subscription actions ───────────────────────────────────────── */
        $dashboard.on('click', '[data-action="cancel-subscription"]', function () {
            const $button = $(this);
            const id = Number($button.data('subscription-id') || 0);
            if (!id) { return; }

            confirmAction((config.strings && config.strings.confirmCancel) || 'Cancel this subscription?')
                .then(function (ok) {
                    if (!ok) { return; }
                    setElementBusy($button, true);
                    request('subscriptionpro_dash_cancel_subscription', { subscription_id: id })
                        .then(function (data) {
                            showToast($dashboard, data.message || 'Subscription updated.', 'success');
                            loadTab($dashboard, 'subscriptions', true);
                            loadTab($dashboard, 'overview', true);
                        })
                        .catch(function (e) { showToast($dashboard, getErrorMessage(e, 'Unable to cancel.'), 'error'); })
                        .finally(function () { setElementBusy($button, false); });
                });
        });

        $dashboard.on('click', '[data-action="pause-subscription"]', function () {
            const $button = $(this);
            const id = Number($button.data('subscription-id') || 0);
            if (!id) { return; }

            confirmAction((config.strings && config.strings.confirmPause) || 'Pause this subscription?')
                .then(function (ok) {
                    if (!ok) { return; }
                    setElementBusy($button, true);
                    request('subscriptionpro_dash_pause_subscription', { subscription_id: id })
                        .then(function (data) {
                            showToast($dashboard, data.message || 'Subscription paused.', 'success');
                            loadTab($dashboard, 'subscriptions', true);
                            loadTab($dashboard, 'overview', true);
                        })
                        .catch(function (e) { showToast($dashboard, getErrorMessage(e, 'Unable to pause.'), 'error'); })
                        .finally(function () { setElementBusy($button, false); });
                });
        });

        $dashboard.on('click', '[data-action="resume-subscription"]', function () {
            const $button = $(this);
            const id = Number($button.data('subscription-id') || 0);
            if (!id) { return; }

            confirmAction((config.strings && config.strings.confirmResume) || 'Resume this subscription now?')
                .then(function (ok) {
                    if (!ok) { return; }
                    setElementBusy($button, true);
                    request('subscriptionpro_dash_resume_subscription', { subscription_id: id })
                        .then(function (data) {
                            showToast($dashboard, data.message || (config.strings && config.strings.resumeSuccess) || 'Subscription resumed.', 'success');
                            loadTab($dashboard, 'subscriptions', true);
                            loadTab($dashboard, 'overview', true);
                        })
                        .catch(function (e) { showToast($dashboard, getErrorMessage(e, 'Unable to resume.'), 'error'); })
                        .finally(function () { setElementBusy($button, false); });
                });
        });

        $dashboard.on('click', '[data-action="change-plan"]', function () {
            const $button     = $(this);
            const id          = Number($button.data('subscription-id') || 0);
            const planId      = Number($dashboard.find('[data-plan-select="' + id + '"]').val() || 0);
            const proration   = String($dashboard.find('[data-proration-mode="' + id + '"]').val() || 'next_period');

            if (!id) { return; }
            if (!planId) {
                showToast($dashboard, (config.strings && config.strings.selectPlan) || 'Choose a plan first.', 'error');
                return;
            }

            setElementBusy($button, true);
            request('subscriptionpro_dash_change_plan', { subscription_id: id, plan_id: planId, proration_mode: proration })
                .then(function (data) {
                    showToast($dashboard, data.message || 'Plan updated.', 'success');
                    loadTab($dashboard, 'subscriptions', true);
                    loadTab($dashboard, 'overview', true);
                })
                .catch(function (e) { showToast($dashboard, getErrorMessage(e, 'Unable to change plan.'), 'error'); })
                .finally(function () { setElementBusy($button, false); });
        });

        $dashboard.on('click', '[data-action="cancel-with-offer"]', function () {
            const $button = $(this);
            const id     = Number($button.data('subscription-id') || 0);
            const offer  = String($button.data('offer') || 'cancel');
            const planId = Number($dashboard.find('[data-retention-plan="' + id + '"]').val() || 0);
            let msg      = (config.strings && config.strings.confirmCancel) || 'Cancel this subscription?';

            if (!id) { return; }

            if (offer === 'pause') {
                msg = (config.strings && config.strings.confirmPause) || 'Pause this subscription?';
            } else if (offer === 'downgrade') {
                if (!planId) {
                    showToast($dashboard, (config.strings && config.strings.selectRetentionPlan) || 'Choose a lower plan.', 'error');
                    return;
                }
                msg = (config.strings && config.strings.confirmDowngrade) || 'Switch to the selected plan at next renewal?';
            }

            confirmAction(msg).then(function (ok) {
                if (!ok) { return; }
                setElementBusy($button, true);
                request('subscriptionpro_dash_cancel_with_offer', { subscription_id: id, offer: offer, target_plan_id: planId })
                    .then(function (data) {
                        showToast($dashboard, data.message || 'Subscription updated.', 'success');
                        loadTab($dashboard, 'subscriptions', true);
                        loadTab($dashboard, 'overview', true);
                    })
                    .catch(function (e) { showToast($dashboard, getErrorMessage(e, 'Unable to apply.'), 'error'); })
                    .finally(function () { setElementBusy($button, false); });
            });
        });

        $dashboard.on('click', '[data-action="start-checkout"]', function () {
            const $button = $(this);
            const planId  = Number($button.data('plan-id') || 0);
            const gateway = String($button.data('gateway') || '');

            if (!planId || !gateway) { return; }

            setElementBusy($button, true, (config.strings && config.strings.openingCheckout) || 'Opening secure checkout…');
            startGatewayCheckout($dashboard, gateway, planId);
            window.setTimeout(function () {
                setElementBusy($button, false);
            }, 1500);
        });

        $dashboard.on('click', '[data-action="toggle-manual-payment"]', function () {
            const planId = Number($(this).data('plan-id') || 0);
            const $form  = $dashboard.find('.subscriptionpro-dashboard-manual-payment-form[data-plan-id="' + planId + '"]');

            if (!$form.length) { return; }

            $form.prop('hidden', !$form.prop('hidden'));

            if (!$form.prop('hidden')) {
                const $reference = $form.find('input[name="payment_reference"]');
                if ($reference.length) {
                    $reference.trigger('focus');
                }
            }
        });

        $dashboard.on('submit', '.subscriptionpro-dashboard-manual-payment-form', function (event) {
            event.preventDefault();

            const $form     = $(this);
            const planId    = Number($form.data('plan-id') || 0);
            const reference = String($form.find('input[name="payment_reference"]').val() || '').trim();

            if (!planId) { return; }

            if (!reference) {
                showToast($dashboard, (config.strings && config.strings.missingReference) || 'Please enter your payment reference before submitting a manual payment request.', 'error');
                return;
            }

            setFormBusy($form, true);
            request('subscriptionpro_dash_create_manual_subscription', {
                plan_id: planId,
                payment_reference: reference,
                account_name: String($form.find('input[name="account_name"]').val() || '').trim(),
                payment_note: String($form.find('textarea[name="payment_note"]').val() || '').trim(),
            })
                .then(function (data) {
                    showToast($dashboard, data.message || (config.strings && config.strings.manualSubmitted) || 'Manual payment request submitted.', 'success');

                    if (data.instructions_html) {
                        const $note = $form.find('.subscriptionpro-dashboard-note--rich');
                        if ($note.length) {
                            $note.html(data.instructions_html);
                        }
                    }

                    loadTab($dashboard, 'subscriptions', true);
                    loadTab($dashboard, 'overview', true);
                })
                .catch(function (e) {
                    showToast($dashboard, getErrorMessage(e, 'Unable to submit the manual payment request.'), 'error');
                })
                .finally(function () {
                    setFormBusy($form, false);
                });
        });

        /* ── Licence keys ───────────────────────────────────────────────── */
        $dashboard.on('click', '[data-action="revoke-activation"]', function () {
            const $button = $(this);
            const id = Number($button.data('activation-id') || 0);
            if (!id) { return; }

            setElementBusy($button, true);
            request('subscriptionpro_dash_revoke_activation', { activation_id: id })
                .then(function (data) {
                    showToast($dashboard, data.message || 'Activation revoked.', 'success');
                    loadTab($dashboard, 'license_keys', true);
                    loadTab($dashboard, 'overview', true);
                })
                .catch(function (e) { showToast($dashboard, getErrorMessage(e, 'Unable to revoke.'), 'error'); })
                .finally(function () { setElementBusy($button, false); });
        });

        $dashboard.on('click', '[data-license-toggle]', function () {
            const $btn      = $(this);
            const $key      = $btn.find('.subscriptionpro-dashboard-license-key');
            const $label    = $btn.find('.subscriptionpro-dashboard-license-toggle__label');
            const full      = String($btn.data('full-key') || '');
            const masked    = String($btn.data('masked-key') || '');
            const revealed  = $btn.attr('data-state') === 'revealed';

            $btn.attr('data-state', revealed ? 'masked' : 'revealed');
            $key.text(revealed ? masked : full);
            if ($label.length) { $label.text(revealed ? 'Reveal' : 'Hide'); }
        });

        /* ── Payment methods ────────────────────────────────────────────── */
        $dashboard.on('click', '[data-action="delete-payment-method"]', function () {
            const $button = $(this);
            const id = Number($button.data('method-id') || 0);
            if (!id) { return; }

            confirmAction((config.strings && config.strings.confirmDelete) || 'Remove this payment method?')
                .then(function (ok) {
                    if (!ok) { return; }
                    setElementBusy($button, true);
                    request('subscriptionpro_dash_delete_payment_method', { payment_method_id: id })
                        .then(function (data) {
                            showToast($dashboard, data.message || 'Payment method removed.', 'success');
                            loadTab($dashboard, 'payment_methods', true);
                            loadTab($dashboard, 'overview', true);
                        })
                        .catch(function (e) { showToast($dashboard, getErrorMessage(e, 'Unable to remove.'), 'error'); })
                        .finally(function () { setElementBusy($button, false); });
                });
        });

        $dashboard.on('click', '[data-action="set-default-payment-method"]', function () {
            const $button = $(this);
            const id = Number($button.data('method-id') || 0);
            if (!id) { return; }

            setElementBusy($button, true);
            request('subscriptionpro_dash_set_default_payment_method', { payment_method_id: id })
                .then(function (data) {
                    showToast($dashboard, data.message || 'Default payment method updated.', 'success');
                    loadTab($dashboard, 'payment_methods', true);
                    loadTab($dashboard, 'overview', true);
                })
                .catch(function (e) { showToast($dashboard, getErrorMessage(e, 'Unable to update.'), 'error'); })
                .finally(function () { setElementBusy($button, false); });
        });

        /* ── Profile forms ──────────────────────────────────────────────── */
        $dashboard.on('submit', '.subscriptionpro-dashboard-preferences-form', function (event) {
            event.preventDefault();
            const $form = $(this);
            setFormBusy($form, true);
            request('subscriptionpro_dash_save_preferences', buildPreferencesPayload(this))
                .then(function (data) {
                    showToast($dashboard, data.message || (config.strings && config.strings.saved) || 'Preferences saved.', 'success');
                })
                .catch(function (e) { showToast($dashboard, getErrorMessage(e, 'Unable to save.'), 'error'); })
                .finally(function () { setFormBusy($form, false); });
        });

        $dashboard.on('submit', '.subscriptionpro-dashboard-billing-profile-form', function (event) {
            event.preventDefault();
            const $form = $(this);
            const payload = {};
            $(this).serializeArray().forEach(function (f) { payload[f.name] = f.value; });
            setFormBusy($form, true);
            request('subscriptionpro_dash_save_billing_profile', payload)
                .then(function (data) {
                    showToast($dashboard, data.message || 'Billing profile saved.', 'success');
                    loadTab($dashboard, 'billing_portal', true);
                })
                .catch(function (e) { showToast($dashboard, getErrorMessage(e, 'Unable to save.'), 'error'); })
                .finally(function () { setFormBusy($form, false); });
        });
    }

    $(function () {
        $('.subscriptionpro-subscriber-dashboard').each(function () {
            initDashboard(this);
        });
    });

})(jQuery);
