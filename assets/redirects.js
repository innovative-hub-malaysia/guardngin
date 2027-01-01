( function () {
	'use strict';
	var gr = window.guardnginRedirects;
	var root = document.querySelector( '.gn' );
	var find = document.getElementById( 'gr-find' );
	var page = 1;
	var timer = 0;
	var late = 0;
	var busy = false;
	var moving = false;
	if ( ! gr || ! root || ! find ) {
		return;
	}

	// A short message at the bottom. It goes away by itself, but not while somebody is on it.
	function message( text, error ) {
		var box = document.getElementById( 'gn-message' );
		clearTimeout( timer );
		box.textContent = text || '';
		box.classList.toggle( 'gn-bad', !! error );
		if ( text ) {
			timer = setTimeout( function away() {
				if ( box.matches( ':hover, :focus-within' ) ) {
					timer = setTimeout( away, 3000 );
				} else {
					message( '' );
				}
			}, error ? 30000 : 15000 );
		}
	}

	// One request. Always resolves.
	function send( what, data ) {
		var body = new FormData();
		body.append( 'action', 'guardngin_redirect' );
		body.append( 'nonce', gr.nonce );
		body.append( 'what', what );
		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return fetch( gr.url, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
			return r.json().then( function ( say ) {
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

	// New rows in place of the old ones. What is open stays open.
	function put( id, html ) {
		var box = document.getElementById( id );
		var open = Array.prototype.map.call( box.querySelectorAll( 'details[open][data-key]' ), function ( row ) {
			return row.getAttribute( 'data-key' );
		} );
		box.innerHTML = html;
		box.querySelectorAll( 'details[data-key]' ).forEach( function ( row ) {
			row.open = open.indexOf( row.getAttribute( 'data-key' ) ) > -1;
		} );
	}

	function list() {
		var mine = ++late;
		return send( 'list', { search: find.elements.search.value, only: find.elements.only.value, page: page } ).then( function ( r ) {
			// An answer that comes after the one of a newer question is not shown.
			if ( mine === late ) {
				if ( r.success ) {
					put( 'gr-list', r.data.html );
				} else {
					message( r.data, true );
				}
			}
		} );
	}

	function missed() {
		return send( 'missed' ).then( function ( r ) {
			if ( r.success ) {
				put( 'gr-missed', r.data.html );
			}
		} );
	}

	// The values of a form.
	function values( form ) {
		var out = {};
		[ 'old', 'new', 'kind', 'code', 'note' ].forEach( function ( name ) {
			if ( form.elements[ name ] ) {
				out[ name ] = form.elements[ name ].value;
			}
		} );
		return out;
	}

	// Only one thing at a time, and the button says that it works.
	function work( button, run ) {
		if ( busy ) {
			return;
		}
		busy = true;
		root.setAttribute( 'aria-busy', 'true' );
		if ( button ) {
			button.setAttribute( 'aria-disabled', 'true' );
		}
		message( 'Working. GuardNgin tests the addresses.' );
		run().catch( function () {
			message( 'The page stopped. Load it again.', true );
		} ).then( function () {
			busy = false;
			root.removeAttribute( 'aria-busy' );
			if ( button ) {
				button.removeAttribute( 'aria-disabled' );
			}
		} );
	}

	// What the tests ask a person.
	function sure( is ) {
		var other = 'other' === is.ask;
		message( '' );
		return window.guardnginPop.ask( {
			title: other ? 'Lead visitors to another website?' : 'Save it without a test?',
			text: other ? is.message.replace( /\s*Is this right\?$/, '' ) : is.message,
			yes: other ? 'Yes, lead them there' : 'Yes, save it'
		} );
	}

	// Add one. A question of the tests is asked once, and the answer goes with the next try.
	function one( row, yes ) {
		return send( 'add', { list: JSON.stringify( [ row ] ), yes: yes.join( ',' ) } ).then( function ( r ) {
			var is = r.success ? r.data.done[ 0 ] : { ok: false, message: r.data };
			function end() {
				message( is.message, ! is.ok || 'hidden' === is.code );
				return is.ok;
			}
			return ! is.ok && is.ask && yes.indexOf( is.ask ) < 0 ? sure( is ).then( function ( answer ) {
				return answer ? one( row, yes.concat( is.ask ) ) : end();
			} ) : end();
		} );
	}

	// The text of a file. Excel saves in other codes than UTF-8.
	function decode( data ) {
		var start = new Uint8Array( data.slice( 0, 2 ) );
		if ( 255 === start[ 0 ] && 254 === start[ 1 ] ) {
			return new TextDecoder( 'utf-16le' ).decode( data );
		}
		try {
			return new TextDecoder( 'utf-8', { fatal: true } ).decode( data );
		} catch ( e ) {
			return new TextDecoder( 'windows-1252' ).decode( data );
		}
	}

	function change( id, row, yes ) {
		return send( 'change', { id: id, list: JSON.stringify( row ), yes: yes.join( ',' ) } ).then( function ( r ) {
			if ( ! r.success && r.data && r.data.ask ) {
				return ( yes.indexOf( r.data.ask ) < 0 ? sure( r.data ) : Promise.resolve( null ) ).then( function ( answer ) {
					if ( answer ) {
						return change( id, row, yes.concat( r.data.ask ) );
					}
					message( r.data.message, true );
					return false;
				} );
			}
			message( r.success ? r.data.message : r.data, ! r.success || 'hidden' === r.data.code );
			return r.success;
		} );
	}

	// Many: some in every request, so that nothing takes too long.
	function many( rows, yes, done ) {
		var box = document.getElementById( 'gr-result' );
		var part = rows.slice( done.length, done.length + 6 );
		if ( ! part.length ) {
			return Promise.resolve( done );
		}
		box.textContent = done.length + ' of ' + rows.length + ' tested. Keep this page open.';
		return send( 'add', { list: JSON.stringify( part ), yes: yes.join( ',' ) } ).then( function ( r ) {
			var got = r.success ? r.data.done : part.map( function () {
				return { ok: false, code: 'server', message: r.data };
			} );
			// No time left on the server for the last ones: they come again.
			var n = got.findIndex( function ( is ) {
				return 'later' === is.code;
			} );
			return many( rows, yes, done.concat( n > 0 ? got.slice( 0, n ) : got ) );
		} );
	}

	function report( rows, done ) {
		var box = document.getElementById( 'gr-result' );
		var bad = [];
		var ask = [];
		var ul = document.createElement( 'ul' );
		var text = document.createElement( 'p' );
		var button;
		done.forEach( function ( is, n ) {
			if ( ! is.ok || 'hidden' === is.code ) {
				bad.push( n );
			}
			if ( is.ask ) {
				ask.push( n );
			}
		} );
		text.textContent = done.filter( function ( is ) {
			return is.ok;
		} ).length + ' of ' + done.length + ' are saved.' + ( bad.length ? ' Look at these:' : '' );
		box.textContent = '';
		box.appendChild( text );
		bad.slice( 0, 200 ).forEach( function ( n ) {
			var li = document.createElement( 'li' );
			var b = document.createElement( 'b' );
			b.textContent = rows[ n ].old;
			li.appendChild( b );
			li.appendChild( document.createTextNode( ': ' + done[ n ].message ) );
			ul.appendChild( li );
		} );
		box.appendChild( ul );
		if ( bad.length > 200 ) {
			text.textContent += ' The first 200 of ' + bad.length + '.';
		}
		if ( ask.length ) {
			button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'gn-btn';
			button.textContent = 'Yes, the ones with a question are right. Save them too';
			button.addEventListener( 'click', function () {
				var again = ask.map( function ( n ) {
					return rows[ n ];
				} );
				work( button, function () {
					return all( again, [ 'other', 'unsure' ] );
				} );
			} );
			box.appendChild( button );
		}
	}

	function all( rows, yes ) {
		return many( rows, yes, [] ).then( function ( done ) {
			report( rows, done );
			message( '' );
			page = 1;
			return list().then( missed );
		} );
	}

	// The test goes on as long as somebody looks at this page.
	function move( bad ) {
		moving = true;
		send( 'move-part' ).then( function ( r ) {
			if ( ! moving ) {
				return;
			}
			if ( ( r.success && r.data.busy ) || ( ! r.success && bad < 5 ) ) {
				wait( 3 ).then( function () {
					move( r.success ? 0 : bad + 1 );
				} );
				return;
			}
			if ( ! r.success ) {
				moving = false;
				message( r.data, true );
				return;
			}
			put( 'gr-other', r.data.html );
			if ( r.data.more ) {
				move( 0 );
				return;
			}
			moving = false;
			message( r.data.message || 'The test is over. Read what it found.' );
			page = 1;
			list().then( missed );
		} );
	}

	root.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		var button = form.querySelector( '[type=submit]' );
		e.preventDefault();
		if ( 'gr-find' === form.id ) {
			page = 1;
			list();
		} else if ( 'gr-new' === form.id ) {
			work( button, function () {
				return one( values( form ), [] ).then( function ( ok ) {
					if ( ok ) {
						form.reset();
						page = 1;
						return list().then( missed );
					}
				} );
			} );
		} else if ( 'gr-many' === form.id ) {
			work( button, function () {
				var file = form.elements.file.files[ 0 ];
				return ( file ? file.arrayBuffer().then( decode ) : Promise.resolve( form.elements.text.value ) ).then( function ( text ) {
					return send( 'lines', { text: text } );
				} ).then( function ( r ) {
					if ( ! r.success ) {
						message( r.data, true );
						return;
					}
					return all( r.data.list, [] );
				} );
			} );
		} else if ( form.matches( '.gr-edit' ) ) {
			work( button, function () {
				return change( form.getAttribute( 'data-id' ), values( form ), [] ).then( function ( ok ) {
					return ok && list();
				} );
			} );
		} else if ( form.matches( '.gr-take' ) ) {
			take( form, form.elements[ 'new' ].value, button );
		}
	} );

	function take( form, to, button ) {
		work( button, function () {
			return one( { old: form.getAttribute( 'data-old' ), 'new': to, code: 301 }, [] ).then( function ( ok ) {
				return ok && missed().then( list );
			} );
		} );
	}

	find.addEventListener( 'input', function () {
		clearTimeout( find.wait );
		find.wait = setTimeout( function () {
			page = 1;
			list();
		}, 400 );
	} );

	root.addEventListener( 'click', function ( e ) {
		var button = e.target.closest( '[data-gr]' );
		var what = button ? button.getAttribute( 'data-gr' ) : '';
		var form = button ? button.closest( 'form' ) : null;
		var hosts = document.getElementById( 'gr-hosts' );
		if ( ! what || 'remove-all' === what ) {
			return;
		}
		if ( 'page' === what ) {
			page = parseInt( button.getAttribute( 'data-page' ), 10 );
			list().then( function () {
				document.getElementById( 'gr-list' ).scrollIntoView();
			} );
		} else if ( 'on' === what || 'off' === what ) {
			work( button, function () {
				return change( form.getAttribute( 'data-id' ), { active: 'on' === what }, [] ).then( list );
			} );
		} else if ( 'remove' === what || 'refuse' === what ) {
			( 'refuse' === what ? Promise.resolve( true ) : window.guardnginPop.ask( { title: 'Delete this redirect?', text: 'Visitors of the old address see "not found" then. This cannot be undone.', yes: 'Delete it', red: 1 } ) ).then( function ( yes ) {
				return yes && work( button, function () {
					return send( what, { id: form.getAttribute( 'data-id' ) || 0, key: form.getAttribute( 'data-key' ) || '' } ).then( function ( r ) {
						message( r.success ? r.data.message : r.data, ! r.success );
						return 'remove' === what ? list() : missed();
					} );
				} );
			} );
		} else if ( 'take' === what ) {
			take( form, button.getAttribute( 'data-new' ), button );
		} else if ( 'move' === what ) {
			if ( hosts && ! hosts.checked ) {
				message( 'Look at the names of the other websites first, and tick the box.', true );
				hosts.focus();
				return;
			}
			work( button, function () {
				return send( 'move', { hosts: hosts ? hosts.value : '' } ).then( function ( r ) {
					if ( r.success && r.data.busy ) {
						message( 'Another check is running. Try again in a few minutes.', true );
						return;
					}
					message( r.success ? r.data.message : r.data, ! r.success );
					if ( r.success ) {
						put( 'gr-other', r.data.html );
						move( 0 );
					}
				} );
			} );
		} else if ( 'move-stop' === what ) {
			moving = false;
			work( button, function () {
				return send( 'move-stop' ).then( function ( r ) {
					message( r.success && ! r.data.busy ? r.data.message : 'A test is running. Press Stop again in a moment.', ! r.success );
					if ( r.success && r.data.html !== undefined ) {
						put( 'gr-other', r.data.html );
					} else {
						move( 0 );
					}
				} );
			} );
		}
	} );

	root.addEventListener( 'change', function ( e ) {
		if ( e.target.matches( '[data-gr="remove-all"]' ) ) {
			send( 'remove-all', { to: e.target.checked ? 'on' : '' } ).then( function ( r ) {
				message( r.success ? r.data.message : r.data, ! r.success );
			} );
		}
	} );

	if ( document.querySelector( '[data-gr-move="on"]' ) ) {
		move( 0 );
	}
}() );
