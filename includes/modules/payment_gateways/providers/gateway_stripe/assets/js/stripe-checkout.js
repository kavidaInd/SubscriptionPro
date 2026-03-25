/**
 * Stripe checkout shortcode handler.
 *
 * @package SubscriptionPro
 */

( function () {
    'use strict';

    function showNotice( container, message, type ) {
        const notice = container.querySelector( '.subscriptionpro-stripe-checkout__notice' );

        if ( ! notice ) {
            return;
        }

        notice.textContent = message || '';
        notice.classList.remove( 'is-error', 'is-success', 'is-loading' );

        if ( type ) {
            notice.classList.add( 'is-' + type );
        }
    }

    async function createSession( container ) {
        const formData = new window.FormData();
        const nameField = container.querySelector( '[name="subscriptionpro_checkout_name"]' );
        const emailField = container.querySelector( '[name="subscriptionpro_checkout_email"]' );
        const email = emailField ? emailField.value.trim() : '';
        const planId = container.getAttribute( 'data-plan-id' ) || '';

        if ( ! planId ) {
            showNotice( container, subscriptionproStripeCheckout.messages.missingPlan, 'error' );
            return;
        }

        if ( emailField && ! emailField.disabled && ! email ) {
            showNotice( container, subscriptionproStripeCheckout.messages.missingEmail, 'error' );
            return;
        }

        formData.append( 'action', container.getAttribute( 'data-action' ) || 'subscriptionpro_stripe_create_session' );
        formData.append( 'nonce', subscriptionproStripeCheckout.nonce );
        formData.append( 'plan_id', planId );
        formData.append( 'email', email );
        formData.append( 'name', nameField ? nameField.value.trim() : '' );

        showNotice( container, 'Preparing secure checkout…', 'loading' );

        const response = await window.fetch( subscriptionproStripeCheckout.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: formData,
        } );

        const payload = await response.json();

        if ( ! payload || ! payload.success || ! payload.data ) {
            const message = payload && payload.data && payload.data.message
                ? payload.data.message
                : subscriptionproStripeCheckout.messages.requestFailed;

            showNotice( container, message, 'error' );
            return;
        }

        const checkoutUrl = payload.data.url || '';
        const sessionId = payload.data.sessionId || '';

        if ( checkoutUrl ) {
            window.location.href = checkoutUrl;
            return;
        }

        if ( window.Stripe && subscriptionproStripeCheckout.publishableKey && sessionId ) {
            const stripe = window.Stripe( subscriptionproStripeCheckout.publishableKey );
            const result = await stripe.redirectToCheckout( { sessionId: sessionId } );

            if ( result && result.error ) {
                showNotice( container, result.error.message || subscriptionproStripeCheckout.messages.redirectFailed, 'error' );
            }

            return;
        }

        showNotice( container, subscriptionproStripeCheckout.messages.redirectFailed, 'error' );
    }

    document.addEventListener( 'click', function ( event ) {
        const button = event.target.closest( '.subscriptionpro-stripe-checkout__button' );

        if ( ! button ) {
            return;
        }

        event.preventDefault();

        const container = button.closest( '.subscriptionpro-stripe-checkout' );

        if ( ! container ) {
            return;
        }

        createSession( container ).catch( function () {
            showNotice( container, subscriptionproStripeCheckout.messages.requestFailed, 'error' );
        } );
    } );
}() );
