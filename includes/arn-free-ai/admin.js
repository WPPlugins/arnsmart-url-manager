/* ARN Free AI settings screen: shows the chosen engine and providers, and runs Test, Load models, Remove saved key and Clear usage. Without JavaScript every section stays visible and the form still saves. */
( function () {
	'use strict';

	var config = window.arnFreeAi || {};
	var form = document.querySelector( '[data-arn-free-ai-form]' );

	if ( ! form ) {
		return;
	}

	function engine() {
		var checked = form.querySelector( '[data-arn-free-ai-engine]:checked' );

		return checked ? checked.value : '';
	}

	function refresh() {
		var current = engine();
		var text = form.querySelector( '[data-arn-free-ai-text]' ).value;
		var image = form.querySelector( '[data-arn-free-ai-image]' ).value;

		form.querySelectorAll( '[data-arn-free-ai-panel]' ).forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-arn-free-ai-panel' ) !== current;
		} );

		form.querySelectorAll( '.arn-free-ai__card' ).forEach( function ( card ) {
			var id = card.getAttribute( 'data-arn-free-ai-card' );

			card.hidden = id !== text && ! ( 'same' !== image && id === image );
		} );
	}

	function status( holder, message, type ) {
		var target = holder.querySelector( '[data-arn-free-ai-status]' );

		target.textContent = message;
		target.classList.remove( 'is-error', 'is-success' );
		if ( type ) {
			target.classList.add( 'is-' + type );
		}
	}

	function field( card, name ) {
		var input = card.querySelector( '[data-arn-free-ai-field="' + name + '"]' );

		return input ? input.value : '';
	}

	function send( task, data, holder, done ) {
		var body = new FormData();

		body.append( 'action', 'arn_free_ai_' + task );
		body.append( 'nonce', config.nonces[ task ] );
		Object.keys( data ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );

		status( holder, config.text.working, '' );

		fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		} )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( answer ) {
				var message = answer && answer.data && answer.data.message ? answer.data.message : config.text.failed;

				status( holder, message, answer && answer.success ? 'success' : 'error' );
				if ( answer && answer.success && done ) {
					done( answer.data );
				}
			} )
			.catch( function () {
				status( holder, config.text.failed, 'error' );
			} );
	}

	function act( button ) {
		var action = button.getAttribute( 'data-arn-free-ai-action' );
		var holder = button.closest( '[data-arn-free-ai-card]' );
		var id = holder.getAttribute( 'data-arn-free-ai-card' );

		if ( 'test' === action ) {
			send(
				'test',
				{
					engine: 'wordpress' === id ? 'wordpress' : 'direct',
					provider: id,
					model: field( holder, 'model' ),
					endpoint: field( holder, 'endpoint' ),
					key: field( holder, 'key' )
				},
				holder
			);
		} else if ( 'models' === action ) {
			send(
				'models',
				{
					provider: id,
					endpoint: field( holder, 'endpoint' ),
					key: field( holder, 'key' )
				},
				holder,
				function ( data ) {
					var list = holder.querySelector( '[data-arn-free-ai-models]' );

					list.textContent = '';
					data.models.forEach( function ( model ) {
						var option = document.createElement( 'option' );

						option.value = model;
						list.appendChild( option );
					} );
					status( holder, data.message + ' ' + config.text.modelsFound, 'success' );
				}
			);
		} else if ( 'remove_key' === action ) {
			if ( window.confirm( config.text.removeKey ) ) {
				send( 'remove_key', { provider: id }, holder, function ( data ) {
					var badge = holder.querySelector( '[data-arn-free-ai-key-badge]' );
					var source = 'constant' === data.source ? 'constant' : 'none';

					form.querySelector( '[data-arn-free-ai-revision]' ).value = data.revision;
					button.remove();
					// The card says where the key comes from now (1.0.6): the wp-config.php constant, or no key.
					if ( badge ) {
						badge.textContent = config.text.keySource[ source ];
						badge.className = 'arn-free-ai__badge arn-free-ai__badge--' + source;
					}
				} );
			}
		} else if ( 'clear_usage' === action ) {
			if ( window.confirm( config.text.clearUsage ) ) {
				send( 'clear_usage', {}, holder, function () {
					clearUsage( holder.closest( '[data-arn-free-ai-usage]' ) );
				} );
			}
		}
	}

	/*
	 * The totals and reports on the page were drawn from the deleted history (1.0.6): the totals go back to their empty
	 * values and the reports are removed in place. Reloading the page would lose what is typed in the form and not yet
	 * saved (an API key) and show the notice of an earlier save again.
	 */
	function clearUsage( section ) {
		if ( ! section ) {
			return;
		}

		section.querySelectorAll( '[data-arn-free-ai-empty]' ).forEach( function ( value ) {
			value.textContent = value.getAttribute( 'data-arn-free-ai-empty' );
		} );
		section.querySelectorAll( '[data-arn-free-ai-usage-report]' ).forEach( function ( report ) {
			report.remove();
		} );
	}

	form.addEventListener( 'change', function ( event ) {
		if ( event.target.matches( '[data-arn-free-ai-engine], [data-arn-free-ai-text], [data-arn-free-ai-image]' ) ) {
			refresh();
		}
	} );

	form.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-arn-free-ai-action]' );

		if ( button ) {
			event.preventDefault();
			act( button );
		}
	} );

	refresh();
}() );
