( function( window, document, $ ) {
    'use strict';

    function applyResponse( response, sourceElement ) {
        if (
            response &&
            window.SubscriptionProInstance &&
            window.SubscriptionProInstance.responseHandler &&
            typeof window.SubscriptionProInstance.responseHandler.handle === 'function'
        ) {
            window.SubscriptionProInstance.responseHandler.handle( response, {
                sourceElement: $( sourceElement || document.body ),
                sourceType: 'manual-gateway-admin'
            } );
        }
    }

    function notify( message, type ) {
        if ( window.SubscriptionProManagers && window.SubscriptionProManagers.Notifications ) {
            window.SubscriptionProManagers.Notifications.show( message, type || 'info' );
            return;
        }

        window.alert( message );
    }

    function postAction( action, data ) {
        return $.post( window.subscriptionproManualAdmin.ajaxUrl, $.extend( {
            action: action,
            nonce: window.subscriptionproManualAdmin.nonce
        }, data ) );
    }

    document.addEventListener( 'click', function( event ) {
        var approveButton = event.target.closest( '[data-manual-approve]' );
        var rejectButton = event.target.closest( '[data-manual-reject]' );
        var subscriptionId;
        var row;
        var amountCell;
        var amount = 0;
        var currency = 'USD';

        if ( approveButton ) {
            subscriptionId = approveButton.getAttribute( 'data-manual-approve' );
            row = approveButton.closest( 'tr' );
            amountCell = row ? row.children[2] : null;

            if ( amountCell ) {
                var parts = amountCell.textContent.trim().split( /\s+/ );
                currency = parts[0] || 'USD';
                amount = parseFloat( parts[1] || '0' );
            }

            postAction( 'subscriptionpro_manual_approve_payment', {
                subscription_id: subscriptionId,
                amount: amount,
                currency: currency
            } ).done( function( response ) {
                applyResponse( response, approveButton );
                notify( response.data && response.data.message ? response.data.message : 'Approved.', 'success' );
                if ( row ) {
                    row.remove();
                }
            } ).fail( function( xhr ) {
                notify( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : 'Approval failed.', 'error' );
            } );

            return;
        }

        if ( rejectButton ) {
            subscriptionId = rejectButton.getAttribute( 'data-manual-reject' );
            row = rejectButton.closest( 'tr' );
            var reason = window.prompt( window.subscriptionproManualAdmin.messages.rejectPrompt || 'Please enter a rejection reason.' );

            if ( null === reason ) {
                return;
            }

            postAction( 'subscriptionpro_manual_reject_payment', {
                subscription_id: subscriptionId,
                reason: reason
            } ).done( function( response ) {
                applyResponse( response, rejectButton );
                notify( response.data && response.data.message ? response.data.message : 'Rejected.', 'success' );
                if ( row ) {
                    row.remove();
                }
            } ).fail( function( xhr ) {
                notify( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : 'Rejection failed.', 'error' );
            } );
        }
    } );
}( window, document, window.jQuery ) );
