/* global jQuery, masarAdmin, Chart */
( function ( $ ) {
	'use strict';

	var cfg = window.masarAdmin || {};

	function post( action, data ) {
		var body = new URLSearchParams();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce || '' );
		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	function initSortable() {
		if ( ! $.fn.sortable ) {
			return;
		}
		$( '.masar-lane' ).each( function () {
			var lane = this;
			$( lane ).find( '.masar-task-list' ).sortable( {
				items: '.masar-task',
				connectWith: '.masar-task-list',
				placeholder: 'masar-task-placeholder',
				start: function () {
					$( lane ).addClass( 'is-sorting' );
				},
				update: function () {
					var laneName = $( lane ).data( 'lane' );
					var order = [];
					$( lane ).find( '.masar-task' ).each( function ( index ) {
						order.push( { id: parseInt( $( this ).data( 'task' ), 10 ), sort: index } );
					} );
					if ( ! order.length ) {
						return;
					}
					post( 'masar_reorder', {
						lane: laneName,
						order: JSON.stringify( order )
					} ).then( function ( res ) {
						if ( ! res || ! res.success ) {
							window.alert( ( res && res.data && res.data.message ) || 'Reorder failed.' );
						}
					} );
				}
			} );
		} );
	}

	function initCopy() {
		document.addEventListener( 'click', function ( event ) {
			var trigger = event.target.closest( '[data-masar-copy]' );
			if ( ! trigger ) {
				return;
			}
			event.preventDefault();
			var value = trigger.getAttribute( 'data-masar-copy' );
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( value );
			}
			var original = trigger.textContent;
			trigger.textContent = cfg.copied || 'Copied';
			window.setTimeout( function () {
				trigger.textContent = original;
			}, 1500 );
		} );
	}

	function initMedia() {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		document.addEventListener( 'click', function ( event ) {
			var single = event.target.closest( '[data-masar-media]' );
			var multi = event.target.closest( '[data-masar-media-multi]' );
			if ( ! single && ! multi ) {
				return;
			}
			event.preventDefault();
			var button = single || multi;
			var field = document.getElementById( button.getAttribute( single ? 'data-masar-media' : 'data-masar-media-multi' ) );
			if ( ! field ) {
				return;
			}
			var frame = window.wp.media( {
				multiple: !! multi,
				library: { type: 'image' }
			} );
			frame.on( 'select', function () {
				var selection = frame.state().get( 'selection' );
				var ids = [];
				selection.each( function ( item ) {
					ids.push( item.id );
				} );
				field.value = ids.join( ',' );
				var preview = document.querySelector( '[data-masar-media-preview="' + field.id + '"]' );
				if ( preview ) {
					preview.textContent = ids.length ? ids.join( ', ' ) : '';
				}
			} );
			frame.open();
		} );
	}

	function initCurrentToggle() {
		$( document ).on( 'click', '[data-masar-current]', function ( event ) {
			event.preventDefault();
			var button = $( this );
			var taskId = button.data( 'masar-current' );
			post( 'masar_task_current', { task_id: taskId } ).then( function ( res ) {
				if ( res && res.success ) {
					window.location.reload();
				}
			} );
		} );
	}

	function initStatusButtons() {
		$( document ).on( 'click', '[data-masar-status]', function ( event ) {
			event.preventDefault();
			var button = $( this );
			post( 'masar_task_status', {
				task_id: button.data( 'task' ),
				status: button.data( 'masar-status' )
			} ).then( function ( res ) {
				if ( res && res.success ) {
					window.location.reload();
				} else {
					window.alert( ( res && res.data && res.data.message ) || 'Change failed.' );
				}
			} );
		} );
	}

	function initCharts() {
		var holder = document.getElementById( 'masar-admin-chart-data' );
		if ( ! holder || ! window.Chart ) {
			return;
		}
		var payload;
		try {
			payload = JSON.parse( holder.textContent );
		} catch ( error ) {
			return;
		}
		// One chart per KPI.
		payload.forEach( function ( item ) {
			var canvas = document.getElementById( 'masar-admin-chart-' + item.id );
			var data = item.data || {};
			if ( ! canvas || ! data.datasets ) {
				return;
			}
			new Chart( canvas, {
				type: 'line',
				data: { labels: data.labels || [], datasets: data.datasets },
				options: {
					responsive: true,
					maintainAspectRatio: false,
					interaction: { mode: 'index', intersect: false },
					plugins: {
						legend: { position: 'bottom' },
						annotation: { annotations: data.annotations || {} }
					},
					scales: {
						x: { grid: { display: false }, reverse: 'rtl' === document.documentElement.dir },
						y: { beginAtZero: false }
					}
				}
			} );
		} );
	}

	function initFileLists() {
		$( document ).on( 'click', '[data-masar-file-remove]', function ( event ) {
			event.preventDefault();
			var row = this.closest( 'li' );
			if ( row ) {
				row.remove();
			}
		} );
	}

	function initAppearance() {
		var root = document.querySelector( '[data-masar-appearance]' );
		if ( ! root ) {
			return;
		}

		var frame = root.querySelector( '[data-masar-preview]' );
		var base = frame ? frame.getAttribute( 'data-preview-base' ) : '';
		var defaults = {};
		try {
			defaults = JSON.parse( root.getAttribute( 'data-theme-defaults' ) || '{}' );
		} catch ( error ) {
			defaults = {};
		}

		function themeValue() {
			var checked = root.querySelector( 'input[name="portal_theme"]:checked' );
			return checked ? checked.value : 'cards';
		}

		function colorValue( kind ) {
			var reset = root.querySelector( '[data-masar-reset="' + kind + '"]' );
			if ( reset && reset.checked ) {
				return '';
			}
			var input = root.querySelector( '[data-masar-color="' + kind + '"]' );
			return input ? input.value : '';
		}

		function effectiveColor( kind ) {
			var value = colorValue( kind );
			if ( value ) {
				return value;
			}
			var theme = defaults[ themeValue() ] || {};
			return theme[ kind ] || '';
		}

		function luminance( hex ) {
			hex = String( hex || '' ).replace( '#', '' );
			if ( 3 === hex.length ) {
				hex = hex[ 0 ] + hex[ 0 ] + hex[ 1 ] + hex[ 1 ] + hex[ 2 ] + hex[ 2 ];
			}
			var parts = hex.match( /[0-9a-f]{2}/gi ) || [ '00', '00', '00' ];
			var channels = parts.slice( 0, 3 ).map( function ( pair ) {
				var value = parseInt( pair, 16 ) / 255;
				return value <= 0.03928 ? value / 12.92 : Math.pow( ( value + 0.055 ) / 1.055, 2.4 );
			} );
			return 0.2126 * channels[ 0 ] + 0.7152 * channels[ 1 ] + 0.0722 * channels[ 2 ];
		}

		function ratio( first, second ) {
			var one = luminance( first );
			var two = luminance( second );
			return ( Math.max( one, two ) + 0.05 ) / ( Math.min( one, two ) + 0.05 );
		}

		function readableOn( hex ) {
			return ratio( hex, '#ffffff' ) >= ratio( hex, '#0b1220' ) ? '#ffffff' : '#0b1220';
		}

		function mixHex( base, target, amount ) {
			var a = String( base || '' ).replace( '#', '' );
			var b = String( target || '' ).replace( '#', '' );
			if ( 3 === a.length ) {
				a = a[ 0 ] + a[ 0 ] + a[ 1 ] + a[ 1 ] + a[ 2 ] + a[ 2 ];
			}
			if ( 3 === b.length ) {
				b = b[ 0 ] + b[ 0 ] + b[ 1 ] + b[ 1 ] + b[ 2 ] + b[ 2 ];
			}
			var out = '#';
			for ( var i = 0; i < 3; i++ ) {
				var from = parseInt( a.substr( i * 2, 2 ), 16 );
				var to = parseInt( b.substr( i * 2, 2 ), 16 );
				var value = Math.round( from + ( ( to - from ) * amount ) );
				out += ( '0' + value.toString( 16 ) ).slice( -2 );
			}
			return out;
		}

		function refreshContrast() {
			var anyFail = false;
			root.querySelectorAll( '[data-contrast-row]' ).forEach( function ( row ) {
				var first = row.getAttribute( 'data-contrast-first' );
				var second = row.getAttribute( 'data-contrast-second' ) || '#ffffff';
				var use = row.getAttribute( 'data-contrast-use' );
				var soft = row.getAttribute( 'data-contrast-soft' );

				if ( soft ) {
					second = mixHex(
						effectiveColor( soft ),
						row.getAttribute( 'data-contrast-surface' ) || '#ffffff',
						0.88
					);
				} else if ( use ) {
					var brand = effectiveColor( use );
					if ( 'Text on the brand colour' === row.getAttribute( 'data-contrast-row' ) ) {
						first = readableOn( brand );
						second = brand;
					} else {
						first = brand;
					}
				}
				if ( ! first ) {
					return;
				}

				var value = ratio( first, second );
				var pass = value >= 4.5;
				if ( ! pass ) {
					anyFail = true;
				}
				row.className = pass ? 'is-pass' : 'is-fail';
				var swatch = row.querySelector( '.masar-contrast-swatch' );
				if ( swatch ) {
					swatch.style.background = second;
					swatch.style.color = first;
				}
				var strong = row.querySelector( 'strong' );
				if ( strong ) {
					strong.textContent = value.toFixed( 2 ) + ':1';
				}
				var verdict = row.querySelector( '.masar-contrast-verdict' );
				if ( verdict ) {
					verdict.textContent = pass
						? ( window.masarAppearanceStrings ? window.masarAppearanceStrings.pass : 'passes AA' )
						: ( window.masarAppearanceStrings ? window.masarAppearanceStrings.fail : 'fails AA (needs 4.5:1)' );
				}
			} );

			var warning = root.querySelector( '[data-contrast-warning]' );
			if ( warning ) {
				warning.hidden = ! anyFail;
			}
		}

		function refreshPreview() {
			if ( ! frame || ! base ) {
				return;
			}
			var params = [ 'masar_preview=1', 'masar_theme=' + encodeURIComponent( themeValue() ) ];
			var primary = colorValue( 'primary' ).replace( '#', '' );
			var accent = colorValue( 'accent' ).replace( '#', '' );
			if ( primary ) {
				params.push( 'masar_primary=' + encodeURIComponent( primary ) );
			}
			if ( accent ) {
				params.push( 'masar_accent=' + encodeURIComponent( accent ) );
			}
			frame.src = base + ( base.indexOf( '?' ) > -1 ? '&' : '?' ) + params.join( '&' );
		}

		var timer = null;
		function schedule() {
			refreshContrast();
			window.clearTimeout( timer );
			timer = window.setTimeout( refreshPreview, 350 );
		}

		root.addEventListener( 'change', schedule );
		root.addEventListener( 'input', function ( event ) {
			if ( event.target.matches( '[data-masar-color]' ) ) {
				schedule();
			}
		} );

		root.querySelectorAll( '[data-masar-preview-size]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				if ( ! frame ) {
					return;
				}
				frame.classList.toggle( 'is-mobile', 'mobile' === button.getAttribute( 'data-masar-preview-size' ) );
			} );
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		initSortable();
		initCopy();
		initMedia();
		initCurrentToggle();
		initStatusButtons();
		initCharts();
		initFileLists();
		initAppearance();
	} );
}( jQuery ) );
