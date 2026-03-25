( function( window, document, $ ) {
    'use strict';

    function setStatus( wrapper, message, type ) {
        var status = wrapper.querySelector( '[data-razorpay-status]' );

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
        var input = wrapper.querySelector( '[data-razorpay-input="' + field + '"]' );
        return input ? input.value.trim() : '';
    }

    function initButton( wrapper, config ) {
        var button = document.getElementById( config.buttonId );

        if ( ! button ) {
            return;
        }

        button.addEventListener( 'click', function() {
            setStatus( wrapper, '', '' );

            $.post( window.subscriptionproRazorpayCheckout.ajaxUrl, {
                action: 'subscriptionpro_razorpay_create_order',
                nonce: window.subscriptionproRazorpayCheckout.nonce,
                plan_id: config.planId,
                email: getFieldValue( wrapper, 'email' ),
                name: getFieldValue( wrapper, 'name' )
            } ).done( function( response ) {
                var options;

                if ( ! response || ! response.success || ! response.data || ! response.data.checkoutPayload ) {
                    setStatus( wrapper, response && response.data && response.data.message ? response.data.message : window.subscriptionproRazorpayCheckout.messages.requestFailed, 'error' );
                    return;
                }

                options = {
                    key: config.keyId || window.subscriptionproRazorpayCheckout.keyId,
                    subscription_id: response.data.checkoutPayload.subscription_id,
                    name: response.data.checkoutPayload.name,
                    description: response.data.checkoutPayload.description,
                    prefill: response.data.checkoutPayload.prefill || {},
                    notes: response.data.checkoutPayload.notes || {},
                    handler: function( paymentResponse ) {
                        $.post( window.subscriptionproRazorpayCheckout.ajaxUrl, {
                            action: 'subscriptionpro_razorpay_verify_payment',
                            nonce: window.subscriptionproRazorpayCheckout.nonce,
                            subscription_id: response.data.subscriptionId,
                            razorpay_order_id: paymentResponse.razorpay_order_id || '',
                            razorpay_payment_id: paymentResponse.razorpay_payment_id || '',
                            razorpay_signature: paymentResponse.razorpay_signature || ''
                        } ).done( function( verifyResponse ) {
                            if ( verifyResponse && verifyResponse.success ) {
                                setStatus( wrapper, verifyResponse.data.message || 'Payment verified successfully.', 'success' );
                                return;
                            }

                            setStatus( wrapper, verifyResponse && verifyResponse.data && verifyResponse.data.message ? verifyResponse.data.message : 'Payment verification failed.', 'error' );
                        } ).fail( function( xhr ) {
                            var message = 'Payment verification failed.';

                            if ( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) {
                                message = xhr.responseJSON.data.message;
                            }

                            setStatus( wrapper, message, 'error' );
                        } );
                    },
                    modal: {
                        ondismiss: function() {
                            setStatus( wrapper, 'Razorpay checkout was closed.', 'error' );
                        }
                    }
                };

                ( new window.Razorpay( options ) ).open();
            } ).fail( function( xhr ) {
                var message = window.subscriptionproRazorpayCheckout.messages.requestFailed;

                if ( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) {
                    message = xhr.responseJSON.data.message;
                }

                setStatus( wrapper, message, 'error' );
            } );
        } );
    }

    document.addEventListener( 'DOMContentLoaded', function() {
        var wrappers = document.querySelectorAll( '.subscriptionpro-razorpay-checkout' );

        wrappers.forEach( function( wrapper ) {
            var configNode = wrapper.querySelector( '.subscriptionpro-razorpay-button-config' );

            if ( ! configNode || ! window.Razorpay ) {
                return;
            }

            try {
                initButton( wrapper, JSON.parse( configNode.textContent ) );
            } catch ( error ) {
                setStatus( wrapper, error && error.message ? error.message : window.subscriptionproRazorpayCheckout.messages.requestFailed, 'error' );
            }
        } );
    } );
}( window, document, window.jQuery ) );
