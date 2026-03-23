/**
 * WP Webhook Connector — Admin JavaScript
 *
 * Handles: connector template pre-fill, dynamic header rows,
 * custom hook field toggle, test webhook, toggle rule status,
 * retry delivery, merge tag click-to-copy, and detail modal.
 */

( function ( $ ) {
    'use strict';

    $( document ).ready( function () {

        /* ----------------------------------------------------------
         * Connector Template Pre-fill
         * --------------------------------------------------------*/

        $( '#connector_type' ).on( 'change', function () {
            var type = $( this ).val();
            var templates = whcData.templates || {};
            var tpl = templates[ type ];

            if ( ! tpl ) return;

            if ( tpl.payload ) {
                $( '#payload_template' ).val( tpl.payload );
            }
            if ( tpl.url_hint ) {
                $( '#destination_url' ).attr( 'placeholder', tpl.url_hint );
            }
            if ( tpl.hint ) {
                $( '#whc-connector-hint' ).text( tpl.hint ).show();
            } else {
                $( '#whc-connector-hint' ).hide();
            }
        } );

        /* ----------------------------------------------------------
         * Trigger Event — Show/Hide Custom Hook Field
         * --------------------------------------------------------*/

        $( '#trigger_event' ).on( 'change', function () {
            if ( $( this ).val() === 'custom_hook' ) {
                $( '#whc-custom-hook-field' ).slideDown( 200 );
            } else {
                $( '#whc-custom-hook-field' ).slideUp( 200 );
            }
        } );

        /* ----------------------------------------------------------
         * Dynamic Header Rows
         * --------------------------------------------------------*/

        $( '#whc-add-header' ).on( 'click', function () {
            var row = '<div class="whc-header-row">' +
                '<input type="text" name="header_key[]" value="" placeholder="Header name" class="regular-text" />' +
                '<input type="text" name="header_value[]" value="" placeholder="Header value" class="regular-text" />' +
                '<button type="button" class="button whc-remove-header">✕</button>' +
                '</div>';
            $( '#whc-headers-container' ).append( row );
        } );

        $( document ).on( 'click', '.whc-remove-header', function () {
            $( this ).closest( '.whc-header-row' ).remove();
        } );

        /* ----------------------------------------------------------
         * Merge Tag Click-to-Copy
         * --------------------------------------------------------*/

        $( document ).on( 'click', '.whc-tag-item', function () {
            var tag = $( this ).data( 'tag' );
            var textarea = document.getElementById( 'payload_template' );

            if ( textarea ) {
                var start = textarea.selectionStart;
                var end = textarea.selectionEnd;
                var text = textarea.value;
                textarea.value = text.substring( 0, start ) + tag + text.substring( end );
                textarea.selectionStart = textarea.selectionEnd = start + tag.length;
                textarea.focus();
            } else {
                // Fallback: copy to clipboard.
                navigator.clipboard.writeText( tag );
            }

            // Visual feedback.
            var $item = $( this );
            $item.css( 'background', '#d1fae5' );
            setTimeout( function () {
                $item.css( 'background', '' );
            }, 500 );
        } );

        /* ----------------------------------------------------------
         * Test Webhook (AJAX)
         * --------------------------------------------------------*/

        $( '#whc-test-webhook' ).on( 'click', function () {
            var $btn = $( this );
            var ruleId = $btn.data( 'rule-id' );
            var $result = $( '#whc-test-result' );

            $btn.prop( 'disabled', true ).text( '⏳ ' + whcData.strings.testing );

            $.post( whcData.ajaxUrl, {
                action: 'whc_test_webhook',
                nonce: whcData.nonce,
                rule_id: ruleId,
            }, function ( response ) {
                $result.show();

                if ( response.success ) {
                    $result.attr( 'class', 'whc-result-success' )
                        .html( '<strong>✅ ' + response.data.message + '</strong>' +
                            ( response.data.response_body ? '<pre>' + escHtml( response.data.response_body.substring( 0, 300 ) ) + '</pre>' : '' ) );
                } else {
                    $result.attr( 'class', 'whc-result-error' )
                        .html( '<strong>❌ ' + response.data.message + '</strong>' );
                }
            } ).fail( function () {
                $result.show().attr( 'class', 'whc-result-error' )
                    .html( '<strong>❌ Network error. Please try again.</strong>' );
            } ).always( function () {
                $btn.prop( 'disabled', false ).html( '🚀 ' + whcData.strings.testBtn );
            } );
        } );

        /* ----------------------------------------------------------
         * Toggle Rule Status (AJAX)
         * --------------------------------------------------------*/

        $( document ).on( 'click', '.whc-toggle-btn', function () {
            var $btn = $( this );
            var ruleId = $btn.data( 'rule-id' );

            $.post( whcData.ajaxUrl, {
                action: 'whc_toggle_rule',
                nonce: whcData.nonce,
                rule_id: ruleId,
            }, function ( response ) {
                if ( response.success ) {
                    var status = response.data.status;
                    $btn.removeClass( 'whc-status-active whc-status-inactive' )
                        .addClass( 'whc-status-' + status )
                        .text( status === 'active' ? 'Active' : 'Inactive' );
                }
            } );
        } );

        /* ----------------------------------------------------------
         * Retry Failed Delivery (AJAX)
         * --------------------------------------------------------*/

        $( document ).on( 'click', '.whc-retry-btn', function () {
            var $btn = $( this );
            var logId = $btn.data( 'log-id' );
            var originalText = $btn.text();

            $btn.prop( 'disabled', true ).text( whcData.strings.retrying );

            $.post( whcData.ajaxUrl, {
                action: 'whc_retry_delivery',
                nonce: whcData.nonce,
                log_id: logId,
            }, function ( response ) {
                if ( response.success ) {
                    $btn.text( '✅ ' + response.data.message );
                    setTimeout( function () { location.reload(); }, 1500 );
                } else {
                    $btn.text( '❌ Failed' );
                    setTimeout( function () { $btn.text( originalText ).prop( 'disabled', false ); }, 2000 );
                }
            } ).fail( function () {
                $btn.text( originalText ).prop( 'disabled', false );
            } );
        } );

        /* ----------------------------------------------------------
         * Detail Modal
         * --------------------------------------------------------*/

        $( document ).on( 'click', '.whc-view-detail', function () {
            var payload  = $( this ).data( 'payload' ) || '';
            var response = $( this ).data( 'response' ) || '';
            var error    = $( this ).data( 'error' ) || '';
            var headers  = $( this ).data( 'headers' ) || '';

            // Try to pretty-print JSON.
            $( '#whc-detail-headers' ).text( formatJson( headers ) );
            $( '#whc-detail-payload' ).text( formatJson( payload ) );
            $( '#whc-detail-response' ).text( formatJson( response ) );

            if ( error ) {
                $( '#whc-detail-error' ).html( '<p style="color:#991b1b;"><strong>Error:</strong> ' + escHtml( error ) + '</p>' ).show();
            } else {
                $( '#whc-detail-error' ).hide();
            }

            $( '#whc-detail-modal' ).fadeIn( 200 );
        } );

        $( document ).on( 'click', '.whc-modal-close', function () {
            $( '#whc-detail-modal' ).fadeOut( 200 );
        } );

        $( '#whc-detail-modal' ).on( 'click', function ( e ) {
            if ( e.target === this ) {
                $( this ).fadeOut( 200 );
            }
        } );

        /* ----------------------------------------------------------
         * Helpers
         * --------------------------------------------------------*/

        function formatJson( str ) {
            if ( ! str ) return '(empty)';
            try {
                var obj = typeof str === 'string' ? JSON.parse( str ) : str;
                return JSON.stringify( obj, null, 2 );
            } catch ( e ) {
                return String( str );
            }
        }

        function escHtml( str ) {
            var div = document.createElement( 'div' );
            div.appendChild( document.createTextNode( str ) );
            return div.innerHTML;
        }
    } );
} )( jQuery );