( function () {
	'use strict';
	var gn = window.guardngin;
	var root = document.querySelector( '.gn' );
	var board = document.getElementById( 'gn-board' );
	var busy = false;
	var timer = 0;
	// A fix can wait for the server: nobody may think that the page hangs.
	var slow = 'Working. This can take up to half a minute.';
	// The same for a test in several steps.
	var step = '';
	if ( ! gn || ! root ) {
		return;
	}

	// A short message at the bottom. It goes away by itself, but not while somebody is on it. What it says is in History too.
	function message( text, error, key, module ) {
		var box = document.getElementById( 'gn-message' );
		var undo;
		clearTimeout( timer );
		box.textContent = text || '';
		box.classList.toggle( 'gn-bad', !! error );
		if ( text && key ) {
			undo = document.createElement( 'button' );
			undo.type = 'button';
			undo.className = 'gn-undo';
			undo.textContent = 'Undo';
			undo.setAttribute( 'data-do', 'undo' );
			undo.setAttribute( 'data-key', key );
			undo.setAttribute( 'data-module', module );
			box.appendChild( undo );
		}
		if ( text && text !== slow && text !== step ) {
			timer = setTimeout( function away() {
				if ( box.matches( ':hover, :focus-within' ) ) {
					timer = setTimeout( away, 3000 );
				} else {
					message( '' );
				}
			}, error || key ? 30000 : 15000 );
		}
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
			return r.json().then( function ( say ) {
				// WordPress answers "0" when nobody is logged in any more.
				return say && 'object' === typeof say ? say : { success: false, data: 'The server did not take this (' + r.status + '). Load the page again.' };
			}, function () {
				return { success: false, data: 'The server stopped (' + r.status + ').' };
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
	// example when new addresses have ended this login. fresh: nothing was changed yet, so the timer does not go on with it.
	function whole( what, data, going ) {
		return ask( what, data ).then( function ( r ) {
			if ( r.success && r.data.more ) {
				step = r.data.message;
				message( step );
				return whole( what, data, ! r.data.fresh );
			}
			if ( going && ! r.success && /^(The server stopped|The server did not take this|No connection)/.test( r.data ) ) {
				r.data = 'This page got no answer. GuardNgin goes on with the test by itself. Open this page again in five minutes, and log in when WordPress asks for it.';
			}
			return r;
		} );
	}

	// What makes a button or a row the same one after the page has news.
	function name( el ) {
		return [ 'data-key', 'data-do', 'data-fix', 'data-item', 'data-form', 'data-module' ].map( function ( key ) {
			return ( el.matches( 'summary' ) ? el.parentNode : el ).getAttribute( key ) || '';
		} ).join( '|' );
	}

	// The new dashboard in place of the old one. What was open stays open, and the keyboard stays where it was.
	function put( data ) {
		var open = {};
		var at = document.activeElement;
		var was = '';
		if ( ! board || ! data.html ) {
			return;
		}
		board.querySelectorAll( 'details[data-key]' ).forEach( function ( row ) {
			open[ row.getAttribute( 'data-key' ) ] = row.open;
		} );
		if ( board.contains( at ) ) {
			was = name( at );
		}
		board.innerHTML = data.html;
		board.querySelectorAll( 'details[data-key]' ).forEach( function ( row ) {
			var key = row.getAttribute( 'data-key' );
			if ( undefined !== open[ key ] ) {
				row.open = open[ key ];
			}
		} );
		recall();
		if ( was ) {
			at = Array.prototype.filter.call( board.querySelectorAll( 'summary, button, input' ), function ( el ) {
				return name( el ) === was && ! el.closest( 'details:not([open]) > :not(summary)' );
			} )[ 0 ] || board.querySelector( 'h1' );
			at.focus( { preventScroll: true } );
		}
	}

	// A module can need several requests. When one of them dies, the next one goes on after it. In a round of all modules the
	// page changes only at the end: nothing moves away while somebody reads.
	function check( module, round, more, bad ) {
		return ask( 'check', { module: module, start: more ? '' : 1 } ).then( function ( r ) {
			if ( r.success && r.data.more ) {
				return check( module, round, true, 0 );
			}
			if ( r.success ) {
				if ( ! round ) {
					put( r.data );
				}
				return true;
			}
			if ( ( bad || 0 ) < 3 ) {
				return wait( 2 ).then( function () {
					return check( module, round, true, ( bad || 0 ) + 1 );
				} );
			}
			if ( ! round ) {
				message( gn.modules[ module ] + ' did not finish: ' + r.data, true );
			}
			return false;
		} );
	}

	// Modules one after the other. Gives the ones that did not finish.
	function run( list, each, round ) {
		var failed = [];
		return list.reduce( function ( before, id, n ) {
			return before.then( function () {
				each( id, n );
				return check( id, round );
			} ).then( function ( ok ) {
				if ( ! ok ) {
					failed.push( id );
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
				put( r.data );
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

	// One module, for a person: its automatic fixes run at once, and then it is checked once more.
	function alone( module ) {
		return check( module ).then( function ( ok ) {
			return ok ? fixes( [], module ) : [];
		} ).then( function ( again ) {
			return run( again, function () {} );
		} );
	}

	function say( text ) {
		document.getElementById( 'gn-progress' ).textContent = text;
	}

	function names( list ) {
		return list.map( function ( id ) {
			return gn.modules[ id ];
		} ).join( ', ' );
	}

	// The end of a round. The server writes down what did not finish, so the page says it until the next round. One answer that
	// gets lost must not lose that.
	function finish( failed, left ) {
		return ask( 'finish', { left: failed.join( ',' ) } ).then( function ( r ) {
			return r.success || ! left ? r : wait( 2 ).then( function () {
				return finish( failed, left - 1 );
			} );
		} );
	}

	// When the server could not write down the end of a check, this browser remembers it until there is a newer round.
	var stopped = null;
	function round() {
		return board ? board.querySelector( '[data-round]' ).getAttribute( 'data-round' ) : '';
	}
	// A check that did not come to its end is no good news: nothing on the page is called fine. When there is nothing else to do, this
	// is the one thing.
	function doubt( is ) {
		var ring = board.querySelector( '.gn-ring > span' );
		board.classList.toggle( 'gn-doubt', is );
		if ( ! is ) {
			return;
		}
		// "Working well" is hidden now. Without a point in the other two groups nothing from the check before is on the page.
		say( 'The last check stopped early. ' + ( board.querySelector( '.gn-part:not(.gn-well)' ) ? 'What you see is from the check before.' : 'Press Check now to do it again.' ) );
		if ( ring && ( ring.querySelector( 'svg' ) || '0' === ring.textContent ) ) {
			ring.textContent = '1';
			board.querySelector( 'h1' ).textContent = '1 thing to do';
		}
	}
	function remember( is ) {
		stopped = is ? [ gn.url, round() ] : null;
		try {
			if ( is ) {
				window.localStorage.setItem( 'guardngin-stopped', JSON.stringify( stopped ) );
			} else {
				window.localStorage.removeItem( 'guardngin-stopped' );
			}
		} catch ( e ) {
			// No storage in this browser: then the text is there until the page is loaded again.
		}
	}
	function recall() {
		var was = stopped;
		try {
			was = was || JSON.parse( window.localStorage.getItem( 'guardngin-stopped' ) );
		} catch ( e ) {
			was = null;
		}
		if ( board ) {
			doubt( !! was && was[ 0 ] === gn.url && was[ 1 ] === round() );
		}
	}

	function all() {
		var list = Object.keys( gn.modules );
		var failed = [];
		function step( id, n ) {
			say( 'Checking ' + gn.modules[ id ] + ', ' + ( n + 1 ) + ' of ' + list.length + '. Keep this page open.' );
		}
		message( '' );
		return run( list, step, true ).then( function ( bad ) {
			failed = bad;
			say( 'Last step. Keep this page open.' );
			return fixes( [] );
		} ).then( function ( again ) {
			return run( again, function () {}, true );
		} ).then( function ( bad ) {
			failed = failed.concat( bad.filter( function ( id ) {
				return failed.indexOf( id ) < 0;
			} ) );
			return finish( failed, 3 );
		} ).then( function ( r ) {
			var text = failed.length ? 'Not finished: ' + names( failed ) + '.' : '';
			if ( r.success ) {
				remember( false );
				put( r.data );
				say( '' );
				message( text || 'All checks are done.' + ( r.data.fixes ? ' Fixed by itself: ' + r.data.fixes : '' ), !! text );
				return;
			}
			remember( true );
			recall();
			message( '' );
		} );
	}

	// Without https a browser gives no clipboard: then the old way.
	function copy( button ) {
		var letter = button.closest( 'li' ).querySelector( '.gn-letter' );
		var range = document.createRange();
		function old() {
			range.selectNodeContents( letter );
			window.getSelection().removeAllRanges();
			window.getSelection().addRange( range );
			return document.execCommand( 'copy' );
		}
		return ( navigator.clipboard ? navigator.clipboard.writeText( letter.textContent ).then( function () {
			return true;
		}, old ) : Promise.resolve( old() ) ).then( function ( ok ) {
			message( ok ? 'Copied.' : 'The browser did not allow it. The message is marked: copy it with the keyboard.', ! ok );
		} );
	}

	// The question before a button does something. For a form test the server says it now: add-ons can have changed
	// since the last check. Gives true or false.
	var why = '';
	function sure( what, button ) {
		// Lane clean: here a person writes a reason.
		if ( 'meant' === what ) {
			why = window.prompt( button.getAttribute( 'data-confirm' ), '' );
			return Promise.resolve( null !== why );
		}
		if ( 'formtest' !== what ) {
			return Promise.resolve( ( ! button.getAttribute( 'data-confirm' ) && 'fix' !== what ) || window.confirm( button.getAttribute( 'data-confirm' ) || button.getAttribute( 'data-title' ) + '?' ) );
		}
		return send( 'formask', { form: button.getAttribute( 'data-form' ), every: button.getAttribute( 'data-every' ) || '' } ).then( function ( r ) {
			if ( ! r.success ) {
				message( r.data, true );
			}
			return r.success && window.confirm( r.data.message );
		} );
	}

	// What was open when the page was made can be repaired by now. The server looks once more, in short pieces, and the page changes
	// only when there is news and nobody has pressed a button.
	function again( left ) {
		if ( ! left || busy ) {
			return;
		}
		send( 'again' ).then( function ( r ) {
			if ( ! r.success || r.data.busy ) {
				return;
			}
			if ( ! busy ) {
				put( r.data );
			}
			if ( r.data.more ) {
				wait( 1 ).then( function () {
					again( left - 1 );
				} );
			}
		} );
	}

	recall();
	if ( board && gn.again ) {
		again( 12 );
	}
	root.addEventListener( 'click', function ( e ) {
		var button = e.target.closest( '[data-do]' );
		var card, module, what, key;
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
		what = button.getAttribute( 'data-do' );
		if ( 'copy' === what ) {
			copy( button );
			return;
		}
		busy = true;
		root.setAttribute( 'aria-busy', 'true' );
		sure( what, button ).then( function ( yes ) {
			if ( ! yes ) {
				return;
			}
			button.setAttribute( 'aria-disabled', 'true' );
			if ( 'all' === what ) {
				return all();
			}
			if ( 'check' === what ) {
				message( slow );
				return alone( module );
			}
			message( slow );
			return whole( what, { module: module, form: button.getAttribute( 'data-form' ) || '', every: button.getAttribute( 'data-every' ) || '', to: button.getAttribute( 'data-to' ) || '', fix: button.getAttribute( 'data-fix' ) || '', item: button.getAttribute( 'data-item' ) || '', key: button.getAttribute( 'data-key' ) || '', why: 'meant' === what ? why : '' } ).then( function ( r ) {
				message( r.success ? r.data.message || '' : r.data, ! r.success );
				if ( ! r.success && 'checkbox' === button.type ) {
					button.checked = ! button.checked;
				}
				if ( r.success ) {
					put( r.data );
					key = r.data.key;
					if ( 'undo' === what && ! board ) {
						button.replaceWith( 'Undone' );
					}
				}
				// Also when it did not work: then the point can say something else now, and nothing is tried twice.
				// Not when the fix has ended the login of this page: its next request would be refused.
				if ( ( 'fix' === what || 'know' === what || 'knowall' === what || 'repaired' === what || 'meant' === what || ( 'undo' === what && board ) ) && ! ( r.success && r.data.login ) ) {
					return ( r.success && 'undo' !== what ? alone( module ) : check( module ) ).then( function () {
						// The button for it only now: before, the page is still busy.
						if ( key ) {
							message( r.data.message, false, key, module );
						}
					} );
				}
			} );
		} ).then( function () {
			if ( slow === document.getElementById( 'gn-message' ).textContent ) {
				message( '' );
			}
			busy = false;
			root.removeAttribute( 'aria-busy' );
			button.removeAttribute( 'aria-disabled' );
		} );
	} );
}() );
