(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.subscriptionpro-hosted-gateway-checkout--amazon-pay').forEach(function (element) {
            element.setAttribute('data-gateway-provider', 'amazon_pay');
        });
    });
}());
