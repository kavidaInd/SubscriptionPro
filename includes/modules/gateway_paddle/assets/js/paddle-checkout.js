( function( window, document, $ ) {
    'use strict';

    function setStatus( wrapper, message, type ) {
        var status = wrapper.querySelector( '[data-paddle-status]' );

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
        var input = wrapper.querySelector( '[data-paddle-input="' + field + '"]' );
        return input ? input.value.trim() : '';
    }

    function initPaddle() {
        if ( ! window.Paddle || ! window.subscriptionproPaddleCheckout ) {
            return false;
        }

        window.Paddle.Environment.set( window.subscriptionproPaddleCheckout.environment || 'sandbox' );
        window.Paddle.Initialize( {
            token: window.subscriptionproPaddleCheckout.clientToken
        } );

        return true;
    }

    function initButton( wrapper, config ) {
        var button = document.getElementById( config.buttonId );

        if ( ! button ) {
            return;
        }

        button.addEventListener( 'click', function() {
            setStatus( wrapper, '', '' );

            $.post( window.subscriptionproPaddleCheckout.ajaxUrl, {
                action: 'subscriptionpro_paddle_create_checkout',
                nonce: window.subscriptionproPaddleCheckout.nonce,
                plan_id: config.planId,
                email: getFieldValue( wrapper, 'email' ),
                name: getFieldValue( wrapper, 'name' )
            } ).done( function( response ) {
                if ( ! response || ! response.success || ! response.data || ! response.data.checkoutUrl ) {
                    setStatus( wrapper, response && response.data && response.data.message ? response.data.message : window.subscriptionproPaddleCheckout.messages.requestFailed, 'error' );
                    return;
                }

                if ( window.Paddle && window.Paddle.Checkout && window.Paddle.Checkout.open ) {
                    window.Paddle.Checkout.open( {
                        url: response.data.checkoutUrl
                    } );
                    setStatus( wrapper, 'Opening Paddle checkout...', 'success' );
                    return;
                }

                window.location.href = response.data.checkoutUrl;
            } ).fail( function( xhr ) {
                var message = window.subscriptionproPaddleCheckout.messages.requestFailed;

                if ( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) {
                    message = xhr.responseJSON.data.message;
                }

                setStatus( wrapper, message, 'error' );
            } );
        } );
    }

    document.addEventListener( 'DOMContentLoaded', function() {
        var wrappers;

        if ( ! initPaddle() ) {
            return;
        }

        wrappers = document.querySelectorAll( '.subscriptionpro-paddle-checkout' );

        wrappers.forEach( function( wrapper ) {
            var configNode = wrapper.querySelector( '.subscriptionpro-paddle-button-config' );

            if ( ! configNode ) {
                return;
            }

            try {
                initButton( wrapper, JSON.parse( configNode.textContent ) );
            } catch ( error ) {
                setStatus( wrapper, error && error.message ? error.message : window.subscriptionproPaddleCheckout.messages.requestFailed, 'error' );
            }
        } );
    } );
}( window, document, window.jQuery ) );
