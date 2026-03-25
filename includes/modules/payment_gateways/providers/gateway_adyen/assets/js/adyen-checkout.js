( function () {
    'use strict';

    document.addEventListener( 'DOMContentLoaded', function () {
        document.querySelectorAll( '.subscriptionpro-hosted-gateway-checkout--adyen' ).forEach( function ( container ) {
            container.setAttribute( 'data-gateway-provider', 'adyen' );
        } );
    } );
}() );
