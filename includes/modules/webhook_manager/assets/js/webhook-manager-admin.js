/**
 * Webhook manager admin helpers.
 *
 * @package SubscriptionPro
 */

( function () {
    'use strict';

    /**
     * Marks AJAX buttons as busy for a short time so repeated webhook retries
     * and test sends are less likely to be double-submitted by accident.
     *
     * @param {MouseEvent} event Click event.
     * @returns {void}
     */
    function handleAjaxButtonClick( event ) {
        var button = event.target.closest( '.subscriptionpro-button[data-ajax-action], .subscriptionpro-btn[data-ajax-action]' );

        if ( ! button || button.dataset.webhookBusy === '1' ) {
            return;
        }

        button.dataset.webhookBusy = '1';
        button.classList.add( 'is-busy' );

        window.setTimeout( function () {
            button.dataset.webhookBusy = '0';
            button.classList.remove( 'is-busy' );
        }, 2500 );
    }

    /**
     * Allows quick selection of payload/response blocks so admins can copy the
     * request and response body from the inspector without fighting selection.
     *
     * @param {MouseEvent} event Double click event.
     * @returns {void}
     */
    function selectCodeBlock( event ) {
        var block = event.target.closest( '.subscriptionpro-webhook-code-block' );
        var selection;
        var range;

        if ( ! block ) {
            return;
        }

        selection = window.getSelection();

        if ( ! selection ) {
            return;
        }

        range = document.createRange();
        range.selectNodeContents( block );
        selection.removeAllRanges();
        selection.addRange( range );
    }

    document.addEventListener( 'click', handleAjaxButtonClick );
    document.addEventListener( 'dblclick', selectCodeBlock );
}() );
