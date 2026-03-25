/**
 * Stripe admin page helpers.
 *
 * @package SubscriptionPro
 */

( function () {
    'use strict';

    function getCopyText( targetSelector ) {
        const target = document.querySelector( targetSelector );

        if ( ! target ) {
            return '';
        }

        return target.textContent ? target.textContent.trim() : '';
    }

    async function copyText( text ) {
        if ( ! text ) {
            throw new Error( 'empty_copy_text' );
        }

        if ( navigator.clipboard && navigator.clipboard.writeText ) {
            await navigator.clipboard.writeText( text );
            return;
        }

        const field = document.createElement( 'textarea' );
        field.value = text;
        field.setAttribute( 'readonly', 'readonly' );
        field.style.position = 'absolute';
        field.style.left = '-9999px';
        document.body.appendChild( field );
        field.select();
        document.execCommand( 'copy' );
        document.body.removeChild( field );
    }

    document.addEventListener( 'click', function ( event ) {
        const button = event.target.closest( '[data-copy-target]' );

        if ( ! button ) {
            return;
        }

        event.preventDefault();

        copyText( getCopyText( button.getAttribute( 'data-copy-target' ) ) )
            .then( function () {
                window.alert( subscriptionproStripeAdmin.copied );
            } )
            .catch( function () {
                window.alert( subscriptionproStripeAdmin.copyFailed );
            } );
    } );
}() );
