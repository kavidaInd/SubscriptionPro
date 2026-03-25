/**
 * Subscription admin helpers.
 *
 * @package SubscriptionPro
 */

( function ( $, window, document ) {
    'use strict';

    var state = {
        uploadToken: '',
        importToken: '',
        importMap: {}
    };

    function applyResponse( response, sourceElement ) {
        if (
            response &&
            window.SubscriptionProInstance &&
            window.SubscriptionProInstance.responseHandler &&
            typeof window.SubscriptionProInstance.responseHandler.handle === 'function'
        ) {
            window.SubscriptionProInstance.responseHandler.handle( response, {
                sourceElement: $( sourceElement || document.body ),
                sourceType: 'subscription-admin'
            } );
        }
    }

    function postAjax( action, data, done, fail ) {
        $.post(
            subscriptionproSubscriptionAdmin.ajaxUrl,
            $.extend(
                {
                    action: action,
                    nonce: subscriptionproSubscriptionAdmin.nonce
                },
                data || {}
            )
        ).done( function ( response ) {
            applyResponse( response );
            if ( typeof done === 'function' ) {
                done( response );
            }
        } ).fail( fail || function () {} );
    }

    function renderUserResults( results ) {
        var container = $( '[data-subscriptionpro-user-results]' );

        container.empty();

        if ( ! results.length ) {
            return;
        }

        results.forEach( function ( result ) {
            var button = $( '<button type="button" class="button button-secondary subscriptionpro-user-result"></button>' );

            button.text( result.label );
            button.attr( 'data-user-id', result.id );
            container.append( button );
        } );
    }

    $( document ).on( 'input', '[name="subscription_admin_user_query"]', function () {
        var value = $( this ).val();

        if ( ! value || value.length < 2 ) {
            renderUserResults( [] );
            return;
        }

        postAjax( 'subscriptionpro_subscription_admin_user_search', { term: value }, function ( response ) {
            renderUserResults( response.success && response.data && response.data.results ? response.data.results : [] );
        } );
    } );

    $( document ).on( 'click', '.subscriptionpro-user-result', function () {
        $( '[name="subscription_admin_user_id"]' ).val( $( this ).data( 'user-id' ) );
        $( '[name="subscription_admin_user_query"]' ).val( $( this ).text() );
        $( '[data-subscriptionpro-user-results]' ).empty();
    } );

    $( document ).on( 'submit', '[data-subscriptionpro-import-upload]', function ( event ) {
        var formData = new window.FormData( this );

        event.preventDefault();
        formData.append( 'action', 'subscriptionpro_upload_subscription_import' );
        formData.append( 'nonce', subscriptionproSubscriptionAdmin.nonce );

        $.ajax( {
            url: subscriptionproSubscriptionAdmin.ajaxUrl,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false
        } ).done( function ( response ) {
            applyResponse( response, '[data-subscriptionpro-import-upload]' );
            if ( ! response.success ) {
                return;
            }

            state.uploadToken = response.data.token || '';

            renderMapper( response.data.headers || [], response.data.preview || [], response.data.fields || {} );
        } );
    } );

    function renderMapper( headers, preview, fields ) {
        var mapper = $( '[data-subscriptionpro-import-mapper]' );
        var previewContainer = $( '[data-subscriptionpro-import-preview]' );
        var options = '<option value="">Select field</option>';

        Object.keys( fields ).forEach( function ( key ) {
            options += '<option value="' + key + '">' + fields[ key ] + '</option>';
        } );

        options += '<option value="__skip__">Skip Column</option>';

        mapper.empty();
        previewContainer.empty();

        if ( ! headers.length ) {
            return;
        }

        mapper.append( '<h4>Column Mapping</h4>' );

        headers.forEach( function ( header, index ) {
            mapper.append(
                '<label class="subscriptionpro-import-map-row"><span>' + header + '</span><select data-import-header="' + header.replace( /"/g, '&quot;' ) + '"><option value="">Select field</option>' + options + '</select></label>'
            );
            state.importMap[ header ] = index < 6 ? Object.keys( fields )[ index ] || '' : '__skip__';
        } );

        mapper.find( 'select[data-import-header]' ).each( function () {
            var header = $( this ).data( 'import-header' );
            $( this ).val( state.importMap[ header ] || '' );
        } );

        if ( preview.length ) {
            var table = '<table class="widefat"><thead><tr>';

            headers.forEach( function ( header ) {
                table += '<th>' + header + '</th>';
            } );

            table += '</tr></thead><tbody>';

            preview.forEach( function ( row ) {
                table += '<tr>';
                row.forEach( function ( cell ) {
                    table += '<td>' + cell + '</td>';
                } );
                table += '</tr>';
            } );

            table += '</tbody></table>';
            previewContainer.html( table );
        }
    }

    function collectMap() {
        var map = {};

        $( '[data-import-header]' ).each( function () {
            map[ $( this ).data( 'import-header' ) ] = $( this ).val();
        } );

        return map;
    }

    $( document ).on( 'click', '[data-subscriptionpro-import-dry-run]', function () {
        postAjax(
            'subscriptionpro_dry_run_subscription_import',
            {
                upload_token: state.uploadToken,
                column_map: collectMap()
            },
            function ( response ) {
                var summary = response.data.summary || {};
                $( '[data-subscriptionpro-import-preview]' ).append(
                    '<div class="notice notice-info inline"><p>Total: ' + ( summary.total || 0 ) + ' | Valid: ' + ( summary.valid || 0 ) + ' | Invalid: ' + ( summary.invalid || 0 ) + '</p></div>'
                );
            }
        );
    } );

    $( document ).on( 'click', '[data-subscriptionpro-import-start]', function () {
        postAjax(
            'subscriptionpro_start_subscription_import',
            {
                upload_token: state.uploadToken,
                column_map: collectMap()
            },
            function ( response ) {
                state.importToken = response.data.token || '';
                $( '[data-subscriptionpro-import-progress]' ).prop( 'hidden', false );
                pollImportStatus();
            }
        );
    } );

    function pollImportStatus() {
        if ( ! state.importToken ) {
            return;
        }

        postAjax(
            'subscriptionpro_get_subscription_import_status',
            { token: state.importToken },
            function ( response ) {
                var job = response.data.job || {};
                var total = parseInt( job.total || 0, 10 );
                var completed = parseInt( job.imported || 0, 10 ) + parseInt( job.failed || 0, 10 );
                var percent = total > 0 ? Math.min( 100, Math.round( ( completed / total ) * 100 ) ) : 0;

                $( '[data-subscriptionpro-import-progress-fill]' ).css( 'width', percent + '%' );
                $( '[data-subscriptionpro-import-progress-text]' ).text(
                    'Status: ' + ( job.status || 'queued' ) + ' | Imported: ' + ( job.imported || 0 ) + ' | Failed: ' + ( job.failed || 0 )
                );

                if ( job.status !== 'completed' ) {
                    window.setTimeout( pollImportStatus, 3000 );
                }
            }
        );
    }
}( jQuery, window, document ) );
