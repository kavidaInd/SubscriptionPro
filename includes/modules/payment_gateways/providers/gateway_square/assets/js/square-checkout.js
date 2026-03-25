( function () {
    'use strict';

    document.addEventListener( 'DOMContentLoaded', function () {
        document.querySelectorAll( '.subscriptionpro-hosted-gateway-checkout--square' ).forEach( function ( container ) {
            container.setAttribute( 'data-gateway-provider', 'square' );
        } );
    } );
}() );
