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
	var pop;
	var gone = null;
	if ( ! gr || ! root || ! find ) {
		return;
	}
	// What is in the pop-up "New redirect". It is there once, so what was typed is not lost when somebody closes it by mistake.
	pop = document.importNode( document.getElementById( 'gr-pop' ).content, true ).firstElementChild;

	// A short message: in the pop-up as long as that is open, else at the bottom.
	function message( text, error ) {
		var line = pop.isConnected && pop.querySelector( 'form:not([hidden]) .gr-say' );
		if ( line ) {
			line.textContent = text || '';
			line.classList.toggle( 'gn-wrong', !! error );
		}
		toast( line ? '' : text, error );
	}

	// At the bottom. It goes away by itself, but not while somebody is on it.
	function toast( text, error ) {
		var box = document.getElementById( 'gn-message' );
		clearTimeout( timer );
		box.textContent = text || '';
		box.classList.toggle( 'gn-bad', !! error );
		if ( text ) {
			timer = setTimeout( function away() {
				if ( box.matches( ':hover, :focus-within' ) ) {
					timer = setTimeout( away, 3000 );
				} else {
					toast( '' );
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

	// New rows in place of the old ones. What is open stays open, and the keyboard stays where it was.
	function put( id, html ) {
		var box = document.getElementById( id );
		var at = box.contains( document.activeElement ) ? document.activeElement.closest( 'details[data-key]' ) || box : null;
		var key = at && at !== box ? at.getAttribute( 'data-key' ) : '';
		var open = Array.prototype.map.call( box.querySelectorAll( 'details[open][data-key]' ), function ( row ) {
			return row.getAttribute( 'data-key' );
		} );
		box.innerHTML = html;
		box.querySelectorAll( 'details[data-key]' ).forEach( function ( row ) {
			row.open = open.indexOf( row.getAttribute( 'data-key' ) ) > -1;
			if ( at && key === row.getAttribute( 'data-key' ) ) {
				at = row.querySelector( 'summary' );
			}
		} );
		if ( at ) {
			if ( ! at.isConnected || at === box ) {
				at = box;
				box.tabIndex = -1;
			}
			at.focus( { preventScroll: true } );
		}
	}

	function list() {
		var mine = ++late;
		return send( 'list', { search: find.elements.search.value, only: find.elements.only.value, page: page } ).then( function ( r ) {
			// An answer that comes after the one of a newer question is not shown.
			if ( mine === late ) {
				if ( r.success ) {
					put( 'gr-list', r.data.html );
					// With a word in it, it stays: else nobody could take the word away.
					find.hidden = ! r.data.many && ! find.elements.search.value && ! find.elements.only.value;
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

	// Add one. A question of the tests is asked once, and the answer goes with the next try. Gives what the tests said.
	function one( row, yes ) {
		return send( 'add', { list: JSON.stringify( [ row ] ), yes: yes.join( ',' ) } ).then( function ( r ) {
			var is = r.success ? r.data.done[ 0 ] : { ok: false, message: r.data };
			return ! is.ok && is.ask && yes.indexOf( is.ask ) < 0 ? sure( is ).then( function ( answer ) {
				return answer ? one( row, yes.concat( is.ask ) ) : is;
			} ) : is;
		} );
	}

	// ---------------------------------------------------------------- The pop-up "New redirect".

	function part( name ) {
		return pop.querySelector( '.gr-' + name );
	}

	function clean( form ) {
		form.reset();
		form.removeAttribute( 'data-key' );
		form.querySelectorAll( 'details' ).forEach( function ( more ) {
			more.open = false;
		} );
		form.querySelectorAll( '.gr-say, .gr-result, .gr-to-one' ).forEach( function ( el ) {
			el.textContent = '';
		} );
	}

	// One, or many at once.
	function view( name ) {
		var title = document.getElementById( 'gn-sheet-title' );
		var key = part( 'one' ).getAttribute( 'data-key' );
		part( 'one' ).hidden = 'one' !== name;
		part( 'many' ).hidden = 'many' !== name;
		pop.querySelector( '[data-gr="many"]' ).hidden = !! key;
		pop.querySelector( '[data-gr="refuse"]' ).hidden = ! key;
		if ( pop.isConnected ) {
			title.textContent = 'one' === name ? 'New redirect' : 'Many redirects';
			part( name ).querySelector( 'input, textarea' ).focus();
		}
	}

	// The button of a missing address brings that address along, and where it could lead.
	function open( button ) {
		var key = button.getAttribute( 'data-key' );
		var to = JSON.parse( button.getAttribute( 'data-to' ) || '[]' );
		var form = part( 'one' );
		var name = part( 'one' ).hidden ? 'many' : 'one';
		if ( ! busy ) {
			if ( key || form.getAttribute( 'data-key' ) ) {
				clean( form );
				name = 'one';
			}
			form.querySelector( '.gr-say' ).textContent = '';
			if ( key ) {
				form.setAttribute( 'data-key', key );
				form.elements.old.value = button.getAttribute( 'data-old' );
				form.elements[ 'new' ].value = 1 === to.length ? to[ 0 ] : '';
				if ( to.length > 1 ) {
					form.querySelector( '.gr-to-one' ).textContent = 'It could be: ';
				}
				to.length > 1 && to.forEach( function ( url ) {
					var one = document.createElement( 'button' );
					one.type = 'button';
					one.className = 'gn-btn';
					one.textContent = url;
					one.setAttribute( 'data-gr', 'this' );
					form.querySelector( '.gr-to-one' ).appendChild( one );
				} );
			}
		}
		window.guardnginPop.sheet( '', pop, function () {
			if ( gone ) {
				gone();
				gone = null;
			}
		} );
		view( name );
		if ( key && 1 === to.length ) {
			form.querySelector( '[type=submit]' ).focus();
		} else if ( key ) {
			form.elements[ 'new' ].focus();
		}
	}

	// The browser says a moment later that it is closed. Only then a message is at the bottom of the page again.
	function close() {
		return new Promise( function ( ok ) {
			if ( ! pop.isConnected ) {
				ok();
				return;
			}
			gone = ok;
			pop.closest( 'dialog' ).close();
		} );
	}

	// It is in the list: the pop-up goes, and the new rows are marked for a moment.
	function saved( ids, text, error ) {
		return close().then( function () {
			message( text, error );
			find.reset();
			page = 1;
			return list();
		} ).then( function () {
			mark( ids );
			return missed();
		} );
	}

	function mark( ids ) {
		ids.forEach( function ( id, n ) {
			var row = document.querySelector( '#gr-list details[data-key="r' + id + '"]' );
			if ( row ) {
				row.classList.add( 'gr-fresh' );
				if ( ! n ) {
					row.scrollIntoView( { block: 'nearest' } );
				}
				wait( 4 ).then( function () {
					row.classList.remove( 'gr-fresh' );
				} );
			}
		} );
	}

	// A field that needs something in it. The words are ours, not the ones of the browser.
	function empty( form ) {
		var field = Array.prototype.find.call( form.elements, function ( el ) {
			return el.required && ! el.value.trim();
		} );
		if ( field ) {
			message( 'Write the ' + field.name + ' address first.', true );
			field.focus();
		}
		return !! field;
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
		var some = rows.slice( done.length, done.length + 6 );
		if ( ! some.length ) {
			return Promise.resolve( done );
		}
		part( 'result' ).textContent = done.length + ' of ' + rows.length + ' tested. Keep this page open.';
		return send( 'add', { list: JSON.stringify( some ), yes: yes.join( ',' ) } ).then( function ( r ) {
			var got = r.success ? r.data.done : some.map( function () {
				return { ok: false, code: 'server', message: r.data };
			} );
			// No time left on the server for the last ones: they come again.
			var n = got.findIndex( function ( is ) {
				return 'later' === is.code;
			} );
			return many( rows, yes, done.concat( n > 0 ? got.slice( 0, n ) : got ) );
		} );
	}

	// What the tests said about many. When all are good, the pop-up goes as with one.
	function report( rows, done ) {
		var box = part( 'result' );
		var bad = [];
		var ask = [];
		var ids = [];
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
			if ( is.ok ) {
				ids.push( is.id );
			}
		} );
		box.textContent = '';
		if ( ! bad.length ) {
			clean( part( 'many' ) );
			return saved( ids, 1 === ids.length ? 'Saved.' : ids.length + ' redirects are saved.' ).then( function () {
				view( 'one' );
			} );
		}
		text.textContent = ids.length + ' of ' + done.length + ' are saved. Look at these:';
		message( pop.isConnected ? '' : ids.length + ' of ' + done.length + ' are saved. Press "New redirect" to see the others.', true );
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
			button.textContent = 'Yes, save the ones with a question too';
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
		page = 1;
		return list().then( missed );
	}

	function all( rows, yes ) {
		return many( rows, yes, [] ).then( function ( done ) {
			return report( rows, done );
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
		} else if ( empty( form ) ) {
			return;
		} else if ( form.matches( '.gr-one' ) ) {
			work( button, function () {
				return one( values( form ), [] ).then( function ( is ) {
					if ( ! is.ok ) {
						message( is.message, true );
						return;
					}
					clean( form );
					return saved( [ is.id ], is.message, 'hidden' === is.code );
				} );
			} );
		} else if ( form.matches( '.gr-many' ) ) {
			work( button, function () {
				var file = form.elements.file.files[ 0 ];
				return ( file ? file.arrayBuffer().then( decode ) : Promise.resolve( form.elements.text.value ) ).then( function ( text ) {
					return send( 'lines', { text: text } );
				} ).then( function ( r ) {
					if ( ! r.success ) {
						message( r.data, true );
						return;
					}
					message( '' );
					return all( r.data.list, [] );
				} );
			} );
		} else if ( form.matches( '.gr-edit' ) ) {
			work( button, function () {
				return change( form.getAttribute( 'data-id' ), values( form ), [] ).then( function ( ok ) {
					return ok && list().then( function () {
						mark( [ form.getAttribute( 'data-id' ) ] );
					} );
				} );
			} );
		}
	} );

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
		if ( ! what ) {
			return;
		}
		if ( 'new' === what ) {
			open( button );
		} else if ( 'one' === what || 'many' === what ) {
			if ( ! busy ) {
				view( what );
			}
		} else if ( 'this' === what ) {
			form.elements[ 'new' ].value = button.textContent;
			form.querySelector( '[type=submit]' ).focus();
		} else if ( 'refuse' === what ) {
			work( button, function () {
				return send( 'refuse', { key: form.getAttribute( 'data-key' ) } ).then( function ( r ) {
					if ( ! r.success ) {
						message( r.data, true );
						return;
					}
					clean( form );
					return close().then( function () {
						message( r.data.message );
						return missed();
					} );
				} );
			} );
		} else if ( 'page' === what ) {
			page = parseInt( button.getAttribute( 'data-page' ), 10 );
			list().then( function () {
				document.getElementById( 'gr-list' ).scrollIntoView();
			} );
		} else if ( 'on' === what || 'off' === what ) {
			work( button, function () {
				return change( form.getAttribute( 'data-id' ), { active: 'on' === what }, [] ).then( list );
			} );
		} else if ( 'remove' === what ) {
			window.guardnginPop.ask( { title: 'Delete this redirect?', text: 'Visitors of the old address see "not found" then. This cannot be undone.', yes: 'Delete it', red: 1 } ).then( function ( yes ) {
				return yes && work( button, function () {
					return send( 'remove', { id: form.getAttribute( 'data-id' ) } ).then( function ( r ) {
						message( r.success ? r.data.message : r.data, ! r.success );
						return list();
					} );
				} );
			} );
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

	if ( document.querySelector( '[data-gr-move="on"]' ) ) {
		move( 0 );
	}
}() );
