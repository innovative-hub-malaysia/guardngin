( function () {
	'use strict';
	var gn = window.guardngin;
	var cards = document.getElementById( 'gn-cards' );
	var root = document.querySelector( '.guardngin' );
	var busy = false;
	if ( ! gn || ! root ) {
		return;
	}

	function message( text, error ) {
		var box = document.getElementById( 'gn-message' );
		box.textContent = text || '';
		box.className = error ? 'gn-error' : '';
	}

	// One request. Always resolves: a server that stops half-way must not stop the round.
	function send( name, data ) {
		var body = new FormData();
		body.append( 'action', 'guardngin_' + name );
		body.append( 'nonce', gn.nonce );
		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return fetch( gn.url, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
			return r.json().catch( function () {
				return { success: false, data: 'The server stopped (' + r.status + ').' };
			} );
		} ).catch( function () {
			return { success: false, data: 'No connection to the server.' };
		} );
	}

	function show( module, data ) {
		var card = cards && cards.querySelector( '[data-module="' + module + '"]' );
		if ( card && data.html ) {
			card.outerHTML = data.html;
		}
		if ( data.summary && document.getElementById( 'gn-summary' ) ) {
			document.getElementById( 'gn-summary' ).innerHTML = data.summary;
		}
	}

	function check( module ) {
		var card = cards.querySelector( '[data-module="' + module + '"]' );
		card.classList.add( 'gn-busy' );
		return send( 'check', { module: module } ).then( function ( r ) {
			if ( r.success ) {
				show( module, r.data );
				return true;
			}
			card.classList.remove( 'gn-busy' );
			card.querySelector( '.gn-note' ).textContent = 'did not finish: ' + r.data;
			return false;
		} );
	}

	function all() {
		var list = Object.keys( gn.modules );
		var total = list.length;
		var failed = [];
		var bar = document.getElementById( 'gn-progress' );
		bar.hidden = false;
		message( '' );
		function next() {
			var id = list.shift();
			if ( ! id ) {
				bar.querySelector( 'span' ).textContent = 'Last step';
				return send( 'finish' ).then( function ( r ) {
					bar.hidden = true;
					if ( r.success ) {
						cards.innerHTML = r.data.html;
						document.getElementById( 'gn-summary' ).innerHTML = r.data.summary;
					}
					message( failed.length || ! r.success ? 'Not finished: ' + ( failed.join( ', ' ) || r.data ) + '. Check these again alone.' : 'All checks are done.', failed.length || ! r.success );
				} );
			}
			bar.querySelector( 'progress' ).value = Math.round( 100 * ( total - list.length - 1 ) / total );
			bar.querySelector( 'span' ).textContent = gn.modules[ id ];
			return check( id ).then( function ( ok ) {
				if ( ! ok ) {
					failed.push( gn.modules[ id ] );
				}
				return next();
			} );
		}
		return next();
	}

	root.addEventListener( 'click', function ( e ) {
		var button = e.target.closest( '#gn-all, [data-do]' );
		var card, module, what, job;
		if ( ! button || busy ) {
			return;
		}
		card = button.closest( '[data-module]' );
		module = card ? card.getAttribute( 'data-module' ) : '';
		what = button.id ? 'all' : button.getAttribute( 'data-do' );
		if ( 'fix' === what && ! window.confirm( button.textContent + '?' ) ) {
			return;
		}
		busy = true;
		button.disabled = true;
		if ( 'all' === what ) {
			job = all();
		} else if ( 'check' === what ) {
			job = check( module );
		} else {
			job = send( what, { module: module, fix: button.getAttribute( 'data-fix' ) || '', item: button.getAttribute( 'data-item' ) || '', key: button.getAttribute( 'data-key' ) || '' } ).then( function ( r ) {
				message( r.success ? r.data.message || '' : r.data, ! r.success );
				if ( r.success ) {
					show( module, r.data );
					if ( 'undo' === what ) {
						button.replaceWith( 'Undone' );
					}
				}
			} );
		}
		job.then( function () {
			busy = false;
			button.disabled = false;
		} );
	} );
}() );
