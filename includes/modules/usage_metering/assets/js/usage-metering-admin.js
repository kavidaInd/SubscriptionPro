/**
 * Usage metering admin helpers.
 */
(function ($) {
    'use strict';

    $(document).on('submit', '#subscriptionpro-usage-limit-form', function () {
        const $button = $(this).find('button[type="submit"], .subscriptionpro-submit-button').first();

        if ($button.length) {
            $button.prop('disabled', true);
            window.setTimeout(function () {
                $button.prop('disabled', false);
            }, 1200);
        }
    });
}(jQuery));
