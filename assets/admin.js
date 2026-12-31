( function () {
	'use strict';
	var gn = window.guardngin;
	var cards = document.getElementById( 'gn-cards' );
	var root = document.querySelector( '.guardngin' );
	var busy = false;
	// A fix can wait for the server: nobody may think that the page hangs.
	var slow = 'Working. This can take up to half a minute.';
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
				return null;
			} ).then( function ( answer ) {
				// WordPress says 0 to somebody who is not logged in any more.
				return answer && 'object' === typeof answer ? answer : { success: false, data: 'The server stopped (' + r.status + ').' };
			} );
		} ).catch( function () {
			return { success: false, data: 'No connection to the server.' };
		} );
	}

	function wait( seconds ) {
		return new Promise( function ( ok ) {
			setTimeout( ok, 1000 * seconds );
		} );
	}

	// The same request again while another check has the lock, up to two and a half minutes.
	function ask( name, data, left ) {
		left = undefined === left ? 50 : left;
		return send( name, data ).then( function ( r ) {
			if ( r.success && r.data.busy ) {
				return left ? wait( 3 ).then( function () {
					return ask( name, data, left - 1 );
				} ) : { success: false, data: 'Another check is running. Try again in a few minutes.' };
			}
			return r;
		} );
	}

	// A change on a slow website needs several requests. A step without an answer is no end: the timer goes on with it, for
	// example when new addresses have ended this login.
	function whole( name, data, going ) {
		return ask( name, data ).then( function ( r ) {
			if ( r.success && r.data.more ) {
				message( r.data.message );
				return whole( name, data, true );
			}
			if ( going && ! r.success && /^(The server stopped|No connection)/.test( r.data ) ) {
				r.data = 'This page got no answer. GuardNgin goes on with the test by itself. Open this page again in five minutes, and log in when WordPress asks for it.';
			}
			return r;
		} );
	}

	function show( module, data ) {
		var card = cards && cards.querySelector( '[data-module="' + module + '"]' );
		if ( card && data.html ) {
			card.outerHTML = data.html;
		}
		[ 'summary', 'tips' ].forEach( function ( part ) {
			var box = document.getElementById( 'gn-' + part );
			if ( box && undefined !== data[ part ] ) {
				box.innerHTML = data[ part ];
			}
		} );
	}

	// A module can need several requests. When one of them dies, the next one goes on after it.
	function check( module, start, bad ) {
		var card = cards.querySelector( '[data-module="' + module + '"]' );
		card.classList.add( 'gn-busy' );
		return ask( 'check', { module: module, start: false === start ? '' : 1 } ).then( function ( r ) {
			if ( r.success && r.data.more ) {
				return check( module, false, 0 );
			}
			if ( r.success ) {
				show( module, r.data );
				return true;
			}
			if ( ( bad || 0 ) < 3 ) {
				return wait( 2 ).then( function () {
					return check( module, false, ( bad || 0 ) + 1 );
				} );
			}
			card.classList.remove( 'gn-busy' );
			card.querySelector( '.gn-note' ).textContent = 'did not finish: ' + r.data;
			return false;
		} );
	}

	// Modules one after the other. Gives the names that did not finish.
	function run( list, each ) {
		var failed = [];
		return list.reduce( function ( before, id, n ) {
			return before.then( function () {
				each( id, n );
				return check( id );
			} ).then( function ( ok ) {
				if ( ! ok ) {
					failed.push( gn.modules[ id ] );
				}
			} );
		}, Promise.resolve() ).then( function () {
			return failed;
		} );
	}

	// The automatic fixes, one per request, of all modules or of one. Gives the modules that must be checked again.
	function fixes( again, module ) {
		return ask( 'fixes', { module: module || '' } ).then( function ( r ) {
			if ( module && r.success ) {
				show( module, r.data );
				if ( r.data.message ) {
					message( r.data.message );
				}
			} else if ( module ) {
				// The server stopped during a fix: the point says it now.
				again = again.concat( module );
			}
			return r.success && r.data.more ? fixes( again.concat( r.data.again ), module ) : again.filter( function ( id, n ) {
				return again.indexOf( id ) === n;
			} );
		} );
	}

	// One card, for a person: its automatic fixes run at once, and then it is checked once more.
	function alone( module ) {
		return check( module ).then( function ( ok ) {
			return ok ? fixes( [], module ) : [];
		} ).then( function ( again ) {
			return run( again, function () {} );
		} );
	}

	function all() {
		var list = Object.keys( gn.modules );
		var bar = document.getElementById( 'gn-progress' );
		var failed = [];
		function step( id, n ) {
			bar.querySelector( 'progress' ).value = Math.round( 100 * n / list.length );
			bar.querySelector( 'span' ).textContent = gn.modules[ id ];
		}
		bar.hidden = false;
		message( '' );
		return run( list, step ).then( function ( bad ) {
			failed = bad;
			bar.querySelector( 'progress' ).value = 100;
			bar.querySelector( 'span' ).textContent = 'Last step';
			return fixes( [] );
		} ).then( function ( again ) {
			return run( again, function () {} );
		} ).then( function ( bad ) {
			failed = failed.concat( bad );
			return ask( 'finish' );
		} ).then( function ( r ) {
			bar.hidden = true;
			if ( r.success ) {
				cards.innerHTML = r.data.html;
				show( '', { summary: r.data.summary, tips: r.data.tips } );
			}
			message( failed.length || ! r.success ? 'Not finished: ' + ( failed.join( ', ' ) || r.data ) + '. Check these again alone.' : 'All checks are done.' + ( r.data.fixes ? ' Fixed by itself: ' + r.data.fixes : '' ), failed.length || ! r.success );
		} );
	}

	// The question before a button does something. For a form test the server says it now: add-ons can have changed
	// since the last check. Gives true or false.
	function sure( what, button ) {
		if ( 'formtest' !== what ) {
			return Promise.resolve( ( ! button.getAttribute( 'data-confirm' ) && 'fix' !== what ) || window.confirm( button.getAttribute( 'data-confirm' ) || button.textContent + '?' ) );
		}
		return send( 'formask', { form: button.getAttribute( 'data-form' ) } ).then( function ( r ) {
			if ( ! r.success ) {
				message( r.data, true );
			}
			return r.success && window.confirm( r.data.message );
		} );
	}

	root.addEventListener( 'click', function ( e ) {
		var button = e.target.closest( '#gn-all, [data-do]' );
		var card, module, what, job;
		if ( ! button ) {
			return;
		}
		if ( busy ) {
			if ( 'checkbox' === button.type ) {
				e.preventDefault();
			}
			return;
		}
		card = button.closest( '[data-module]' );
		module = card ? card.getAttribute( 'data-module' ) : '';
		what = button.id ? 'all' : button.getAttribute( 'data-do' );
		busy = true;
		button.disabled = true;
		job = sure( what, button ).then( function ( yes ) {
			if ( ! yes ) {
				return;
			}
			if ( 'all' === what ) {
				return all();
			}
			if ( 'check' === what ) {
				message( slow );
				return alone( module );
			}
			message( slow );
			return whole( what, { module: module, form: button.getAttribute( 'data-form' ) || '', to: button.getAttribute( 'data-to' ) || '', fix: button.getAttribute( 'data-fix' ) || '', item: button.getAttribute( 'data-item' ) || '', key: button.getAttribute( 'data-key' ) || '' } ).then( function ( r ) {
				message( r.success ? r.data.message || '' : r.data, ! r.success );
				if ( ! r.success && 'checkbox' === button.type ) {
					button.checked = ! button.checked;
				}
				if ( r.success ) {
					show( module, r.data );
					if ( 'undo' === what ) {
						button.replaceWith( 'Undone' );
					}
				}
				// Also when it did not work: then the point can say something else now, and nothing is tried twice.
				// Not when the fix has ended the login of this page: its next request would be refused.
				if ( ( 'fix' === what || 'know' === what || 'knowall' === what ) && ! ( r.success && r.data.login ) ) {
					return r.success ? alone( module ) : check( module );
				}
			} );
		} );
		job.then( function () {
			if ( slow === document.getElementById( 'gn-message' ).textContent ) {
				message( '' );
			}
			busy = false;
			button.disabled = false;
		} );
	} );
}() );
