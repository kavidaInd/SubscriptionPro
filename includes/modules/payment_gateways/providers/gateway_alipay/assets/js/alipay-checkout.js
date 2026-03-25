( function () {
    'use strict';

    document.addEventListener( 'DOMContentLoaded', function () {
        document.querySelectorAll( '.subscriptionpro-hosted-gateway-checkout--alipay' ).forEach( function ( container ) {
            container.setAttribute( 'data-gateway-provider', 'alipay' );
        } );
    } );
}() );
