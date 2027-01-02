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

	// History: another time needs no button.
	var when = root.querySelector( '.gn-when' );
	if ( when ) {
		when.addEventListener( 'change', function () {
			when.submit();
		} );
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
		if ( board ) {
			body.append( 'place', board.querySelector( '[data-place]' ).getAttribute( 'data-place' ) );
		}
		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return fetch( gn.url, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
			return r.text().then( function ( text ) {
				var say;
				try {
					say = JSON.parse( text );
				} catch ( e ) {
					// lane 157: the page of guard.php. It answers before WordPress is loaded, so nothing of this click was done.
					return 503 === r.status && -1 !== text.indexOf( 'This website gets an update.' ) ? { success: false, data: 'The website gets an update at this moment. Try again in a few minutes.', code: 503, closed: true } : { success: false, data: 'The server stopped (' + r.status + ').', code: r.status };
				}
				// WordPress answers "0" when nobody is logged in any more.
				return say && 'object' === typeof say ? say : { success: false, data: 'The server did not take this (' + r.status + '). Load the page again.' };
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
			// lane 157: every other button waits until the update is over.
			if ( r.closed && 'update' !== name && left ) {
				return wait( 5 ).then( function () {
					return ask( name, data, left - 1 );
				} );
			}
			// lane 157: the web server gave up waiting, or the website is closed. The update goes on without this page: ask for its end.
			if ( 'update' === name && r.code >= 500 && left ) {
				data.after = '1';
				return wait( 5 ).then( function () {
					return ask( name, data, left - 1 );
				} );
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

	// News for a part of the page. What was open stays open, and the keyboard stays where it was.
	function renew( place, change ) {
		var open = {};
		var at = document.activeElement;
		var was = place.contains( at ) ? name( at ) : '';
		place.querySelectorAll( 'details[data-key]' ).forEach( function ( row ) {
			open[ row.getAttribute( 'data-key' ) ] = row.open;
		} );
		change();
		place.querySelectorAll( 'details[data-key]' ).forEach( function ( row ) {
			var key = row.getAttribute( 'data-key' );
			if ( undefined !== open[ key ] ) {
				row.open = open[ key ];
			}
		} );
		if ( was && ! place.contains( document.activeElement ) ) {
			at = Array.prototype.filter.call( place.querySelectorAll( 'summary, button, input' ), function ( el ) {
				return name( el ) === was && ! el.closest( 'details:not([open]) > :not(summary)' );
			} )[ 0 ] || place.querySelector( 'h1, h2' );
			at.focus( { preventScroll: true } );
		}
	}

	// The new dashboard in place of the old one, and the same for the area that is open on top of it.
	function put( data ) {
		if ( ! board || ! data.html ) {
			return;
		}
		renew( board, function () {
			board.innerHTML = data.html;
			window.guardnginPop.here();
			recall();
		} );
		live();
		works(); // lane clean-progress
		if ( panel ) {
			renew( panel.place, function () {
				var now = area( panel.key );
				if ( now ) {
					panel.place.replaceChild( inside( now ), panel.place.lastChild );
				}
			} );
		}
	}

	// lane look156. A check runs: the card at the top says where it is, and so does every area. What was there before is kept, because a
	// check can also end without news. What moves is CSS, and it must not start again: so only numbers and words change.
	var before = null;
	var shown = {};
	function mark( id, html ) {
		var is = area( 'area-' + id ) && area( 'area-' + id ).querySelector( 'summary > .gn-is' );
		if ( is && shown[ id ] !== html ) {
			shown[ id ] = html;
			is.outerHTML = html;
		}
	}
	function paint( run ) {
		var top = board.querySelector( '.gn-top' );
		var now, high;
		if ( ! top ) {
			return;
		}
		if ( ! top.matches( '.gn-running' ) ) {
			high = top.offsetHeight;
			now = document.createElement( 'div' );
			now.innerHTML = gn.run.card;
			now = now.firstChild;
			now.style.minHeight = high + 'px';
			before = { top: top, areas: {} };
			Object.keys( gn.modules ).forEach( function ( id ) {
				var is = area( 'area-' + id ) && area( 'area-' + id ).querySelector( 'summary > .gn-is' );
				before.areas[ id ] = is ? is.outerHTML : '';
			} );
			shown = {};
			board.classList.remove( 'gn-doubt' );
			top.replaceWith( now );
			top = now;
			top.querySelector( 'h1' ).focus( { preventScroll: true } );
		}
		top.querySelector( '.gn-fill' ).setAttribute( 'stroke-dashoffset', 100 - Math.round( 100 * run.done / run.all ) );
		top.querySelector( '.gn-ring > span' ).textContent = Math.min( run.done + 1, run.all );
		top.querySelector( '.gn-now' ).textContent = run.text;
		Object.keys( run.states ).forEach( function ( id ) {
			mark( id, run.states[ id ] );
		} );
	}
	// The check is over. With news the card changes to the result, in the same height. Without news everything is as before.
	function over( data ) {
		var top = board.querySelector( '.gn-running' );
		var high = top ? top.offsetHeight : 0;
		if ( data && data.html ) {
			put( data );
			top = board.querySelector( '.gn-top' );
			if ( high && top && ! top.matches( '.gn-running' ) ) {
				top.style.minHeight = high + 'px';
				top.classList.add( 'gn-fresh' );
			}
		} else if ( top && before ) {
			top.replaceWith( before.top );
			Object.keys( before.areas ).forEach( function ( id ) {
				if ( shown[ id ] && before.areas[ id ] ) {
					mark( id, before.areas[ id ] );
				}
			} );
		}
		before = null;
		shown = {};
	}
	// An area that is done: its new row, out of the page that the server sends with every answer.
	function done( id, html ) {
		var page = document.createElement( 'template' );
		var row = area( 'area-' + id );
		var at = !! row && row.contains( document.activeElement );
		page.innerHTML = html || '';
		page = page.content.querySelector( '.gn-area[data-key="area-' + id + '"]' );
		if ( row && page ) {
			page.classList.add( 'gn-fresh' );
			row.replaceWith( page );
			shown[ id ] = '';
			if ( at ) {
				page.querySelector( 'summary' ).focus( { preventScroll: true } );
			}
		}
	}

	// The small copies of pictures are made now, or a check runs by itself: how far they are, every few seconds, while somebody looks at
	// the page.
	var watch = 0;
	function live( bad ) {
		clearTimeout( watch );
		if ( ! board || ! board.querySelector( '[data-live], [data-self]' ) ) {
			return;
		}
		watch = setTimeout( function () {
			if ( document.hidden || busy ) {
				live( bad );
				return;
			}
			send( 'progress' ).then( function ( r ) {
				var card = board.querySelector( '[data-live]' );
				if ( board.querySelector( '[data-self]' ) ) {
					if ( busy ) {
						live();
					} else if ( r.success && r.data.run ) {
						paint( r.data.run );
						live();
					} else if ( r.success && r.data.html ) {
						over( r.data );
					} else if ( ( bad || 0 ) < 5 ) {
						live( ( bad || 0 ) + 1 );
					}
				} else if ( ! card || busy ) {
					live();
				} else if ( r.success && r.data.card ) {
					renew( board, function () {
						card.outerHTML = r.data.card;
					} );
					card = board.querySelector( '.gn-pics' );
					if ( card && ! card.hasAttribute( 'data-live' ) ) {
						say( card.querySelector( '.gn-go' ) ? card.querySelector( '.gn-go p' ).textContent : '' );
						board.querySelector( '#gn-progress' ).classList.add( 'screen-reader-text' );
					}
					live();
				} else if ( ( bad || 0 ) < 5 ) {
					live( ( bad || 0 ) + 1 );
				}
			} );
		}, 4000 );
	}

	// lane clean-progress. Something is being deleted or put back: where it is, every ten seconds, while somebody looks at the page. It stops
	// by itself when nothing of it is on the page any more.
	var working = 0;
	function works( bad, soon ) {
		clearTimeout( working );
		if ( ! root.querySelector( '[data-works]' ) ) {
			return;
		}
		working = setTimeout( function () {
			var is = {};
			if ( document.hidden || busy ) {
				works( bad );
				return;
			}
			root.querySelectorAll( '[data-works]' ).forEach( function ( el ) {
				is[ el.getAttribute( 'data-works' ) ] = true;
			} );
			send( 'running', { works: Object.keys( is ).join( ',' ) } ).then( function ( r ) {
				if ( ! r.success ) {
					if ( ( bad || 0 ) < 5 ) {
						works( ( bad || 0 ) + 1 );
					}
					return;
				}
				if ( busy ) {
					works();
					return;
				}
				root.querySelectorAll( '[data-works]' ).forEach( function ( el ) {
					var key = el.getAttribute( 'data-works' ).split( ':' )[ 0 ];
					var step = el.querySelector( '.gn-step' );
					if ( undefined !== r.data.say[ key ] && step.textContent !== r.data.say[ key ] ) {
						step.textContent = r.data.say[ key ];
					}
				} );
				Object.keys( r.data.rows ).forEach( function ( key ) {
					line( key, r.data.rows[ key ] );
				} );
				if ( r.data.html ) {
					put( r.data );
				}
				if ( r.data.end ) {
					message( r.data.end );
				}
				works();
			} );
		}, soon ? 500 : 10000 );
	}
	// History: the new line of a deletion, at the same place.
	function line( key, html ) {
		var row = root.querySelector( '.gn-hist [data-works^="' + key + ':"]' );
		var page = document.createElement( 'template' );
		if ( ! row ) {
			return;
		}
		page.innerHTML = html;
		page = page.content.firstChild;
		if ( ! page ) {
			row.removeAttribute( 'data-works' );
			return;
		}
		page.classList.add( 'gn-fresh' );
		renew( row.parentNode, function () {
			row.replaceWith( page );
		} );
	}
	document.addEventListener( 'visibilitychange', function () {
		if ( ! document.hidden ) {
			works( 0, true );
		}
	} );

	// An area opens on top of the page. The page keeps its own copy: that is what stands there without JavaScript.
	var panel = null;
	function area( key ) {
		return board.querySelector( '.gn-area[data-key="' + key + '"]' );
	}
	function inside( row ) {
		return row.querySelector( '.gn-in' ).cloneNode( true );
	}
	function show( row ) {
		var key = row.getAttribute( 'data-key' );
		panel = { key: key, place: null };
		panel.place = window.guardnginPop.sheet( row.querySelector( 'summary > b' ).textContent, inside( row ), function () {
			panel = null;
			// After news the row is a new one.
			if ( area( key ) ) {
				area( key ).querySelector( 'summary' ).focus( { preventScroll: true } );
			}
		} );
	}

	// A module can need several requests. When one of them dies, the next one goes on after it. In a round of all modules only the card
	// at the top and the rows of the areas change, the rest at the end: nothing moves away while somebody reads.
	function check( module, round, more, bad ) {
		return ask( 'check', { module: module, start: more ? '' : 1 } ).then( function ( r ) {
			if ( r.success && r.data.more ) {
				return check( module, round, true, 0 );
			}
			if ( r.success ) {
				if ( ! round ) {
					put( r.data );
				} else {
					done( module, r.data.html );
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
	function run( list, each, round, failed ) {
		failed = failed || [];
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
			} else if ( r.success && r.data.done ) {
				paint( last( gn.fixing.replace( '{done}', r.data.done ) ) );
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

	// lane loader. On the page History nothing shows the points, but the dashboard must be right when somebody goes there. So the step of
	// what was taken back is checked behind the page too. The next click comes first, and then it goes on.
	var due = [];
	var turn = 0;
	function next() {
		var mine = ++turn;
		if ( due.length && ! busy ) {
			behind( due[ 0 ], false, 40, function () {
				// A click in between has begun a new turn.
				if ( mine === turn ) {
					due.shift();
					next();
				}
			} );
		}
	}

	// lane kill. The same behind the page, when it says already what a person has done. Nobody waits for it: with the next click it ends.
	function behind( module, more, left, then ) {
		if ( busy || ! left ) {
			return;
		}
		send( 'check', { module: module, start: more ? '' : 1, behind: 1 } ).then( function ( r ) {
			if ( busy || ! r.success ) {
				return;
			}
			if ( r.data.busy || r.data.more ) {
				wait( r.data.busy ? 3 : 1 ).then( function () {
					behind( module, more || r.data.more, left - 1, then );
				} );
				return;
			}
			put( r.data );
			if ( then ) {
				then();
			}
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
	// A check that did not come to its end is no good news: nothing on the page is called fine, and an area was good. When there is
	// nothing else to do, the title asks for a new check.
	function doubt( is ) {
		var ring = board.querySelector( '.gn-ring > span' );
		board.classList.toggle( 'gn-doubt', is );
		if ( ! is ) {
			return;
		}
		say( 'The last check stopped early. What you see is from the check before.' );
		board.querySelectorAll( '.gn-area > summary .gn-is-good' ).forEach( function ( state ) {
			if ( /^Good/.test( state.textContent ) ) {
				state.outerHTML = gn.was;
			}
		} );
		if ( ring && ! /\d/.test( ring.textContent ) ) {
			ring.innerHTML = gn.clock;
			board.querySelector( 'h1' ).textContent = 'Please check again';
			board.querySelector( '[data-do="all"]' ).classList.add( 'gn-main' );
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

	// lane look156. This tab knows where its check is: after a reload it goes on there, and the page looks the same.
	function place( data ) {
		try {
			if ( data ) {
				window.sessionStorage.setItem( 'guardngin-running', JSON.stringify( [ gn.url, Date.now(), data.at, data.failed ] ) );
			} else if ( null === data ) {
				window.sessionStorage.removeItem( 'guardngin-running' );
			} else {
				data = JSON.parse( window.sessionStorage.getItem( 'guardngin-running' ) );
				return data && data[ 0 ] === gn.url && Date.now() - data[ 1 ] < 600000 && data[ 2 ] in gn.modules ? { at: data[ 2 ], failed: data[ 3 ] } : null;
			}
		} catch ( e ) {
			// No storage in this browser: then a reload ends the check.
		}
		return null;
	}
	// The last step: everything was looked at, and something can still be repaired.
	function last( text ) {
		var n = Object.keys( gn.modules ).length;
		return { done: n, all: n, text: text, states: {} };
	}

	function all( from ) {
		var list = Object.keys( gn.modules );
		var first = from ? list.indexOf( from.at ) : 0;
		var failed = from ? from.failed : [];
		var half = Math.floor( list.length / 2 );
		function step( id, n ) {
			var run = { done: first + n, all: list.length, text: gn.going.replace( '{name}', gn.modules[ id ] ).replace( '{n}', first + n + 1 ).replace( '{all}', list.length ), states: {} };
			list.slice( first + n ).forEach( function ( one ) {
				run.states[ one ] = one === id ? gn.run.now : gn.run.wait;
			} );
			paint( run );
			place( { at: id, failed: failed } );
			// Who only hears the page hears three sentences, not one for every area.
			if ( 0 === n ) {
				say( 'Checking and repairing. Keep this page open.' );
			} else if ( first + n === half ) {
				say( 'Half of the check is done.' );
			}
		}
		message( '' );
		return run( list.slice( first ), step, true, failed ).then( function ( bad ) {
			failed = bad;
			paint( last( gn.ending ) );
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
			place( null );
			if ( r.success ) {
				remember( false );
				over( r.data );
				say( '' );
				// What was repaired stands in the card at the top, with a link to each of them.
				message( text || 'All checks are done.', !! text );
				return;
			}
			over();
			remember( true );
			recall();
			message( '' );
		} );
	}

	// The question before a button does something, see pop.js. For a form test the server says it now: add-ons can have changed
	// since the last check. Gives true or false. why = what a person wrote.
	var why = '';
	function sure( what, button ) {
		var q = window.guardnginPop.of( button );
		function pop( q ) {
			return window.guardnginPop.ask( q ).then( function ( answer ) {
				why = answer ? answer.why : '';
				return !! answer;
			} );
		}
		if ( 'formtest' !== what ) {
			return q ? pop( q ) : Promise.resolve( true );
		}
		return send( 'formask', { form: button.getAttribute( 'data-form' ), every: button.getAttribute( 'data-every' ) || '' } ).then( function ( r ) {
			if ( ! r.success ) {
				message( r.data, true );
				return false;
			}
			return pop( { title: button.getAttribute( 'data-every' ) ? 'Test this form now, and every month?' : 'Test this form now?', text: r.data.message, yes: 'Send test' } );
		} );
	}

	// lane maintenance: what stands in a field beside this button.
	function field( button, name ) {
		var box = button.closest( '.gn-contact' );
		return box ? box.querySelector( '[name="' + name + '"]' ).value : '';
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

	// An address can name a row: then it is open, and on the screen.
	function named() {
		var key = '';
		var row, up;
		try {
			key = decodeURIComponent( window.location.hash.slice( 1 ) );
		} catch ( e ) {
			key = ''; // Such as "#%": no name, and the rest of the page must still start.
		}
		row = key && board ? Array.prototype.filter.call( board.querySelectorAll( 'details[data-key]' ), function ( el ) {
			return el.getAttribute( 'data-key' ) === key;
		} )[ 0 ] : null;
		up = row;
		if ( ! row ) {
			return;
		}
		if ( row.matches( '.gn-area' ) ) {
			show( row );
			return;
		}
		while ( up && board.contains( up ) ) {
			up.open = true;
			up = up.parentNode.closest( 'details' );
		}
		row.querySelector( 'summary' ).focus( { preventScroll: true } );
		row.scrollIntoView( { block: 'center' } );
	}

	recall();
	named();
	live();
	works(); // lane clean-progress
	// lane look156: this tab was in the middle of a check when the page was loaded again.
	if ( board && board.querySelector( '.gn-top:not(.gn-running)' ) && place() ) {
		busy = true;
		root.setAttribute( 'aria-busy', 'true' );
		all( place() ).then( function () {
			busy = false;
			root.removeAttribute( 'aria-busy' );
		} );
	}
	window.addEventListener( 'hashchange', named );
	if ( board && gn.again ) {
		again( 12 );
	}
	root.addEventListener( 'click', function ( e ) {
		var button = e.target.closest( '[data-do]' );
		var row = e.target.closest( '.gn-area > summary' );
		var link = e.target.closest( 'a[href^="#area-"]' );
		var card, module, what, key, later, at;
		if ( link && area( link.hash.slice( 1 ) ) ) { // lane 157: a second click on it changes no address, so named() does not hear it.
			e.preventDefault();
			show( area( link.hash.slice( 1 ) ) );
			return;
		}
		if ( row ) {
			e.preventDefault();
			show( row.parentNode );
			return;
		}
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
		busy = true;
		why = '';
		sure( what, button ).then( function ( yes ) {
			if ( ! yes ) {
				return;
			}
			root.setAttribute( 'aria-busy', 'true' );
			button.setAttribute( 'aria-disabled', 'true' );
			if ( 'all' === what ) {
				return all();
			}
			if ( 'check' === what ) {
				message( slow );
				return alone( module );
			}
			message( slow );
			return whole( what, { module: module, form: button.getAttribute( 'data-form' ) || '', every: button.getAttribute( 'data-every' ) || '', to: button.getAttribute( 'data-to' ) || '', fix: button.getAttribute( 'data-fix' ) || '', item: button.getAttribute( 'data-item' ) || '', key: button.getAttribute( 'data-key' ) || '', why: why, phone: field( button, 'phone' ), whatsapp: field( button, 'whatsapp' ) } ).then( function ( r ) {
				message( r.success ? r.data.message || '' : r.data, ! r.success );
				if ( ! r.success && 'checkbox' === button.type ) {
					button.checked = ! button.checked;
				}
				if ( r.success ) {
					put( r.data );
					// lane 170: the page Emergency has its news in one part.
					if ( r.data.part && document.getElementById( 'gn-news' ) ) {
						document.getElementById( 'gn-news' ).outerHTML = r.data.part;
					}
					key = r.data.key;
					if ( 'undo' === what && ! board && r.data.row ) { // lane clean-progress
						at = button.closest( '.gn-row' );
						at.outerHTML = r.data.row;
						works();
					} else if ( 'undo' === what && ! board ) {
						button.replaceWith( 'Taken back' );
					}
					// join 1517: not while it is still being put back. Its end looks at it by itself.
					if ( 'undo' === what && ! board && r.data.part && due.indexOf( r.data.part ) < 0 && ! /data-works=/.test( r.data.row || '' ) ) {
						due.push( r.data.part );
					}
				}
				// lane kill: the points say it already. Only a sign that was marked as repaired is looked for once more.
				if ( r.success && r.data.now ) {
					later = 'repaired' === what;
					return;
				}
				// Also when it did not work: then the point can say something else now, and nothing is tried twice.
				// Not when the fix has ended the login of this page: its next request would be refused.
				if ( ( 'fix' === what || 'know' === what || 'knowall' === what || 'repaired' === what || 'meant' === what || 'space' === what || ( 'law' === what && ! why ) || ( 'undo' === what && board ) ) && ! ( r.success && r.data.login ) ) {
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
			if ( later ) {
				behind( module, false, 40 );
			}
			next();
		} );
	} );
}() );
