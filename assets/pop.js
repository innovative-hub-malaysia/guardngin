/* The pop-up of GuardNgin, for every one of its pages: a question before a button does something. The words come from the server, on
   the button: data-ask = the title, data-text, data-yes = the word on the button, data-red = it cannot be undone, data-care = the
   keyboard begins at Cancel, as it does with data-red, data-why = a person has to write a reason, and this stands above the field. A
   button with only data-confirm has all of it in one line.
   And the panel: more about one thing of the page, on top of it. */
( function () {
	'use strict';
	var open = false;

	function make( tag, name, text ) {
		var el = document.createElement( tag );
		el.className = name || '';
		el.textContent = text || '';
		return el;
	}

	// On top of the page. What the page says meanwhile has to be in it: behind it nobody sees it, and no screen reader says it.
	function show( box, done ) {
		var from = document.activeElement;
		var say = document.getElementById( 'gn-message' );
		var home = say ? say.parentNode : null;
		var down = null;
		var born = Date.now();
		document.querySelector( '.gn' ).appendChild( box );
		box.addEventListener( 'mousedown', function ( e ) {
			down = e.target;
		} );
		box.addEventListener( 'click', function ( e ) {
			// Beside it. Not when somebody marks a text and lets go outside, and not with the second click on the same button.
			if ( e.target === box && down === box && Date.now() - born > 400 ) {
				box.close();
			}
		} );
		box.addEventListener( 'close', function () {
			if ( say ) {
				home.appendChild( say );
			}
			box.remove();
			if ( from && from.isConnected ) {
				from.focus( { preventScroll: true } );
			}
			done();
		} );
		box.showModal();
		if ( say ) {
			box.appendChild( say );
		}
	}

	// Gives null for Cancel, or else why: what the person wrote.
	function ask( q ) {
		var box = make( 'dialog', 'gn-pop' );
		var inside = make( 'div', 'gn-pop-in' );
		var title = make( 'h2', '', q.title );
		var text = make( 'p', '', q.text );
		var label = make( 'label', '' );
		var field = make( 'textarea', '' );
		var wrong = make( 'p', 'gn-wrong' );
		var line = make( 'div', 'gn-btns' );
		var no = make( 'button', 'gn-btn', 'Cancel' );
		var yes = make( 'button', 'gn-btn ' + ( q.red ? 'gn-danger' : 'gn-main' ), q.yes );
		var answer = null;
		if ( open ) {
			return Promise.resolve( null );
		}
		open = true;
		title.id = 'gn-pop-title';
		text.id = 'gn-pop-text';
		box.setAttribute( 'aria-labelledby', title.id );
		box.setAttribute( 'aria-describedby', text.id );
		no.type = yes.type = 'button';
		inside.appendChild( title );
		if ( q.text ) {
			inside.appendChild( text );
		}
		if ( q.why ) {
			label.appendChild( make( 'span', '', q.why ) );
			field.rows = 3;
			label.appendChild( field );
			inside.appendChild( label );
			wrong.setAttribute( 'role', 'alert' );
			inside.appendChild( wrong );
		}
		line.appendChild( no );
		line.appendChild( yes );
		inside.appendChild( line );
		box.appendChild( inside );
		return new Promise( function ( ok ) {
			var born = Date.now();
			no.addEventListener( 'click', function () {
				box.close();
			} );
			yes.addEventListener( 'click', function () {
				// The second half of a double click on the button behind it is no answer.
				if ( Date.now() - born < 300 ) {
					return;
				}
				if ( q.why && '' === field.value.trim() ) {
					wrong.textContent = 'Write a few words first.';
					field.focus();
					return;
				}
				answer = { why: field.value.trim() };
				box.close();
			} );
			show( box, function () {
				open = false;
				ok( answer );
			} );
			( q.why ? field : ( q.red || q.care ? no : yes ) ).focus();
		} );
	}

	// A panel with a title and what the page has about it. Gives the place of it, for when there is news. done = after it is closed.
	function sheet( title, body, done ) {
		var box = make( 'dialog', 'gn-pop gn-sheet' );
		var inside = make( 'div', 'gn-pop-in' );
		var head = make( 'div', 'gn-sheet-head' );
		var name = make( 'h2', '', title );
		var close = make( 'button', 'gn-x' );
		name.id = 'gn-sheet-title';
		name.tabIndex = -1;
		box.setAttribute( 'aria-labelledby', name.id );
		close.type = 'button';
		close.setAttribute( 'aria-label', 'Close' );
		close.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
		close.addEventListener( 'click', function () {
			box.close();
		} );
		head.appendChild( name );
		head.appendChild( close );
		inside.appendChild( head );
		inside.appendChild( body );
		box.appendChild( inside );
		show( box, done );
		name.focus();
		return inside;
	}

	// The question on a button. null = it has none.
	function of( button ) {
		var get = function ( name ) {
			return button.getAttribute( 'data-' + name ) || '';
		};
		var copy = button.cloneNode( true );
		var q = { title: get( 'ask' ), text: get( 'text' ), yes: get( 'yes' ), red: get( 'red' ), care: get( 'care' ), why: get( 'why' ) };
		var one = get( 'confirm' );
		var part;
		copy.querySelectorAll( '.screen-reader-text' ).forEach( function ( el ) {
			el.remove();
		} );
		copy = copy.textContent.trim();
		if ( ! q.title && ! q.why && ! one ) {
			return null;
		}
		if ( ! q.title && one ) {
			// One line: the question at its start is the title. Without one the word on the button is.
			part = /^([^.?!]+\?)\s*([\s\S]*)$/.exec( one );
			q.title = part ? part[ 1 ] : copy + '?';
			q.text = part ? part[ 2 ] : one.replace( /\s*[^.?!]+\?$/, '' );
		}
		q.title = q.title || copy + '?';
		q.yes = q.yes || ( q.why ? 'Save' : copy );
		return q;
	}

	// lane 153: "Need help?" in the corner goes away while a button, a link, a field or the arrow of a row is under it. The row itself
	// is as wide as the page: there the corner takes nothing away, and without it nobody would see "Need help?" on a phone.
	function corner() {
		var help = document.querySelector( '.gn-help' );
		var page = document.getElementById( 'wpbody-content' );
		var soon = false;
		if ( ! help || ! page ) {
			return;
		}
		function look() {
			var h = help.getBoundingClientRect();
			var gap = 4;
			soon = false;
			help.classList.toggle( 'gn-off', h.width > 0 && Array.prototype.some.call( page.querySelectorAll( 'a, button, input, select, textarea, .gn-arrow' ), function ( el ) {
				var r = el.getBoundingClientRect();
				return el !== help && r.width > 0 && r.right > h.left - gap && r.left < h.right + gap && r.bottom > h.top - gap && r.top < h.bottom + gap &&
					( ! el.checkVisibility || el.checkVisibility() );
			} ) );
		}
		function later() {
			if ( ! soon ) {
				soon = true;
				window.requestAnimationFrame( look );
			}
		}
		window.addEventListener( 'scroll', later, { passive: true } );
		window.addEventListener( 'resize', later );
		window.addEventListener( 'load', later );
		// The page changes without loading again: news after a click, a row that opens.
		new MutationObserver( later ).observe( page, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'open', 'hidden' ] } );
		look();
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', corner );
	} else {
		corner();
	}

	// On a phone the place where you are can be seen in the menu of the places, also when the letters are large.
	function here() {
		var at = document.querySelector( '.gn-side [aria-current]' );
		if ( at ) {
			at.parentNode.scrollLeft = at.offsetLeft - 60;
		}
	}
	here();

	window.guardnginPop = { ask: ask, of: of, sheet: sheet, here: here };
}() );
