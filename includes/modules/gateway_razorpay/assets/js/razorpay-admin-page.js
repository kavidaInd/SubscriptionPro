( function( window, document ) {
    'use strict';

    function copyText( text ) {
        if ( navigator.clipboard && navigator.clipboard.writeText ) {
            return navigator.clipboard.writeText( text );
        }

        return new Promise( function( resolve, reject ) {
            var textarea = document.createElement( 'textarea' );
            textarea.value = text;
            textarea.setAttribute( 'readonly', 'readonly' );
            textarea.style.position = 'absolute';
            textarea.style.left = '-9999px';
            document.body.appendChild( textarea );
            textarea.select();

            try {
                document.execCommand( 'copy' );
                resolve();
            } catch ( error ) {
                reject( error );
            } finally {
                document.body.removeChild( textarea );
            }
        } );
    }

    function notify( message, type ) {
        if ( window.SubscriptionProManagers && window.SubscriptionProManagers.Notifications ) {
            window.SubscriptionProManagers.Notifications.show( message, type || 'info' );
            return;
        }

        window.alert( message );
    }

    document.addEventListener( 'click', function( event ) {
        var trigger = event.target.closest( '[data-copy-target]' );

        if ( ! trigger ) {
            return;
        }

        event.preventDefault();

        var selector = trigger.getAttribute( 'data-copy-target' );
        var target = selector ? document.querySelector( selector ) : null;
        var text = target ? target.textContent.trim() : '';

        if ( ! text ) {
            notify( window.subscriptionproRazorpayAdmin ? window.subscriptionproRazorpayAdmin.copyFailed : 'Unable to copy.', 'error' );
            return;
        }

        copyText( text )
            .then( function() {
                notify( window.subscriptionproRazorpayAdmin ? window.subscriptionproRazorpayAdmin.copied : 'Copied.', 'success' );
            } )
            .catch( function() {
                notify( window.subscriptionproRazorpayAdmin ? window.subscriptionproRazorpayAdmin.copyFailed : 'Unable to copy.', 'error' );
            } );
    } );
}( window, document ) );
