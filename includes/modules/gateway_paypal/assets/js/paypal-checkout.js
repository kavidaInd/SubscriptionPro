( function( window, document, $ ) {
    'use strict';

    function setStatus( wrapper, message, type ) {
        var status = wrapper.querySelector( '[data-paypal-status]' );

        if ( ! status ) {
            return;
        }

        status.textContent = message || '';
        status.classList.remove( 'is-error', 'is-success' );

        if ( type ) {
            status.classList.add( 'is-' + type );
        }
    }

    function getFieldValue( wrapper, field ) {
        var input = wrapper.querySelector( '[data-paypal-input="' + field + '"]' );
        return input ? input.value.trim() : '';
    }

    function initButton( wrapper, config ) {
        if ( ! window.paypal || ! window.paypal.Buttons ) {
            setStatus( wrapper, window.subscriptionproPayPalCheckout.messages.requestFailed, 'error' );
            return;
        }

        window.paypal.Buttons( {
            style: {
                shape: 'rect',
                layout: 'vertical',
                color: 'gold',
                label: 'subscribe'
            },
            createSubscription: function() {
                setStatus( wrapper, '', '' );

                return $.post( window.subscriptionproPayPalCheckout.ajaxUrl, {
                    action: 'subscriptionpro_paypal_create_subscription',
                    nonce: window.subscriptionproPayPalCheckout.nonce,
                    plan_id: config.planId,
                    email: getFieldValue( wrapper, 'email' ),
                    name: getFieldValue( wrapper, 'name' )
                } ).then( function( response ) {
                    if ( ! response || ! response.success || ! response.data ) {
                        throw new Error( response && response.data && response.data.message ? response.data.message : window.subscriptionproPayPalCheckout.messages.requestFailed );
                    }

                    wrapper.setAttribute( 'data-local-subscription-id', String( response.data.subscriptionId || '' ) );

                    return response.data.gatewayId;
                } ).catch( function( error ) {
                    setStatus( wrapper, error.message || window.subscriptionproPayPalCheckout.messages.requestFailed, 'error' );
                    throw error;
                } );
            },
            onApprove: function( data ) {
                setStatus( wrapper, 'Subscription approved. Finalizing your account...', 'success' );

                if ( data && data.subscriptionID ) {
                    window.location.href = window.location.href + ( window.location.href.indexOf( '?' ) === -1 ? '?' : '&' ) + 'paypal_subscription=' + encodeURIComponent( data.subscriptionID );
                }
            },
            onCancel: function() {
                setStatus( wrapper, 'PayPal checkout was cancelled.', 'error' );
            },
            onError: function( error ) {
                setStatus( wrapper, error && error.message ? error.message : window.subscriptionproPayPalCheckout.messages.requestFailed, 'error' );
            }
        } ).render( '#' + config.containerId );
    }

    document.addEventListener( 'DOMContentLoaded', function() {
        var wrappers = document.querySelectorAll( '.subscriptionpro-paypal-checkout' );

        wrappers.forEach( function( wrapper ) {
            var configNode = wrapper.querySelector( '.subscriptionpro-paypal-button-config' );

            if ( ! configNode ) {
                return;
            }

            try {
                initButton( wrapper, JSON.parse( configNode.textContent ) );
            } catch ( error ) {
                setStatus( wrapper, error && error.message ? error.message : window.subscriptionproPayPalCheckout.messages.requestFailed, 'error' );
            }
        } );
    } );
}( window, document, window.jQuery ) );
