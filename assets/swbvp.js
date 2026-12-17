/*!
 * Bible Verse Previews - verse previews for linked Bible references.
 * Plain JavaScript, no libraries. Talks only to this site's own REST endpoint; no cookies are sent,
 * nothing is stored, nothing is tracked. Without this script the references are ordinary links.
 *
 * Hover and keyboard focus: a text-only tooltip (role="tooltip"; its link is for the mouse only).
 * Tap: a small non-modal dialog, inserted right after the link, that takes focus and gives it back.
 * On short screens the tap dialog is a bottom sheet. Verses that overflow can be scrolled by keyboard.
 */
( function () {
	'use strict';
	var C = window.swbvpConfig;
	var doc = document;
	if ( ! C || ! C.rest || ! window.fetch || ! doc.addEventListener || ! window.Element || ! Element.prototype.closest ) {
		return;
	}
	var L = C.l || {};
	var tip = null;
	var live = null;
	var cur = null;
	var mode = '';
	var side = '';
	var showT = 0;
	var hideT = 0;
	var req = 0;
	var cache = {};
	var lastType = '';
	var lastDown = 0;
	var raf = 0;
	var lastW = window.innerWidth;
	var quiet = false; /* set while focus is moved back to a link, so that focus does not reopen the preview */
	var passive = { passive: true };

	function refOf( t ) {
		return t && t.closest ? t.closest( 'a.swbvp-ref' ) : null;
	}
	function recentTouch() {
		return lastType === 'touch' && Date.now() - lastDown < 1200;
	}
	function el( tag, cls, text ) {
		var n = doc.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( text != null ) {
			n.textContent = text;
		}
		return n;
	}
	function narrow() {
		return window.innerWidth < 480;
	}
	function shortScreen() {
		return window.innerHeight < 480;
	}
	/* Fewer verses where there is less room: 4 on a narrow screen, 3 on a short one. */
	function verseCount() {
		if ( shortScreen() ) {
			return 3;
		}
		return narrow() ? 4 : 0;
	}
	function isSheet() {
		return mode === 'touch' && shortScreen();
	}
	/* "Match my site": dark previews only on a dark site, whatever the device setting. */
	function siteIsDark() {
		var nodes = [ doc.body, doc.documentElement ];
		for ( var i = 0; i < nodes.length; i++ ) {
			var m = window.getComputedStyle( nodes[ i ] ).backgroundColor.match( /rgba?\(\s*(\d+)[,\s]+(\d+)[,\s]+(\d+)(?:[,\s/]+([\d.]+))?/ );
			if ( m && ( m[ 4 ] === undefined || parseFloat( m[ 4 ] ) > 0.5 ) ) {
				return ( 0.2126 * m[ 1 ] + 0.7152 * m[ 2 ] + 0.0722 * m[ 3 ] ) < 110;
			}
		}
		return false;
	}
	function build() {
		var style = C.style || 'auto';
		if ( style === 'auto' ) {
			style = siteIsDark() ? 'dark' : 'light';
		}
		tip = el( 'div', 'swbvp-tip swbvp-' + style );
		tip.id = 'swbvp-tip';
		tip.hidden = true;
		tip.addEventListener( 'mouseenter', function () {
			clearTimeout( hideT );
		} );
		tip.addEventListener( 'mouseleave', function () {
			if ( mode === 'hover' ) {
				later( 250 );
			}
		} );
		/* Tab or Shift+Tab out of the tap dialog: give focus back to the reference, do not lose the reader's place. */
		tip.addEventListener( 'focusout', function ( e ) {
			var to = e.relatedTarget;
			if ( mode === 'touch' && to && ! tip.contains( to ) && to !== cur ) {
				hide( true );
			}
		} );
		doc.body.appendChild( tip );
		live = el( 'div', 'swbvp-sr' );
		live.setAttribute( 'aria-live', 'polite' );
		doc.body.appendChild( live );
	}
	function later( ms ) {
		clearTimeout( hideT );
		hideT = setTimeout( function () {
			hide( false );
		}, ms );
	}
	function endpoint( key, n ) {
		return C.rest + ( C.rest.indexOf( '?' ) < 0 ? '?' : '&' ) + 'r=' + encodeURIComponent( key ) + '&t=' + encodeURIComponent( C.tr || '' ) + ( n ? '&n=' + n : '' );
	}
	function load( key, cb ) {
		var n = verseCount();
		var ck = key + '|' + n;
		var c = cache[ ck ];
		if ( c && c.d ) {
			cb( c.d );
			return;
		}
		if ( c ) {
			c.w.push( cb );
			return;
		}
		c = cache[ ck ] = { w: [ cb ] };
		fetch( endpoint( key, n ), { credentials: 'omit', headers: { Accept: 'application/json' } } )
			.then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( String( r.status ) );
				}
				return r.json();
			} )
			.then( function ( d ) {
				if ( ! d || ! d.verses ) {
					throw new Error( 'bad' );
				}
				c.d = d;
				var w = c.w;
				c.w = [];
				w.forEach( function ( f ) {
					f( d );
				} );
			} )
			[ 'catch' ]( function () {
				delete cache[ ck ];
				c.w.forEach( function ( f ) {
					f( null );
				} );
			} );
	}
	function plainText( d ) {
		return d.verses.map( function ( v ) {
			return v.t;
		} ).join( ' ' ) + ( d.more ? ' …' : '' );
	}
	function render( a, d ) {
		tip.textContent = '';
		var data = typeof d === 'object' ? d : null;
		var touch = mode === 'touch';
		var head = el( 'div', 'swbvp-tip__head' );
		head.appendChild( el( 'strong', 'swbvp-tip__ref', data ? data.ref : a.textContent.replace( /\s+/g, ' ' ).trim() ) );
		if ( data && data.tr ) {
			head.appendChild( el( 'span', 'swbvp-tip__tr', data.tr ) );
		}
		if ( touch ) {
			var x = el( 'button', 'swbvp-tip__close', '×' );
			x.type = 'button';
			x.setAttribute( 'aria-label', L.close || 'Close' );
			x.addEventListener( 'click', function () {
				hide( true );
			} );
			head.appendChild( x );
		}
		tip.appendChild( head );
		var body;
		if ( ! data ) {
			body = el( 'p', 'swbvp-tip__msg', d === 'error' ? L.error : L.loading );
		} else if ( ! data.verses.length ) {
			body = el( 'p', 'swbvp-tip__msg', L.empty );
		} else {
			body = el( 'p', 'swbvp-tip__text' );
			var lastC = data.verses[ 0 ].c;
			data.verses.forEach( function ( v, i ) {
				if ( i ) {
					body.appendChild( doc.createTextNode( ' ' ) );
				}
				body.appendChild( el( 'sup', 'swbvp-tip__vn', ( v.c !== lastC ? v.c + ':' : '' ) + v.v ) );
				lastC = v.c;
				body.appendChild( doc.createTextNode( v.t ) );
			} );
			if ( data.more ) {
				body.appendChild( doc.createTextNode( ' …' ) );
			}
		}
		body.id = 'swbvp-tip-text';
		tip.appendChild( body );
		var foot = el( 'p', 'swbvp-tip__foot' );
		var link = el( 'a', 'swbvp-tip__link', data && data.more ? L.more : L.read );
		link.href = a.href;
		if ( C.newTab ) {
			link.target = '_blank';
			link.appendChild( el( 'span', 'swbvp-sr', ' ' + ( L.newTab || '' ) ) );
		}
		if ( C.rel ) {
			link.rel = C.rel;
		}
		if ( ! touch ) {
			/* A tooltip holds no interactive content for assistive technology; the reference itself is the link. */
			link.tabIndex = -1;
			link.setAttribute( 'aria-hidden', 'true' );
		}
		foot.appendChild( link );
		tip.appendChild( foot );
		if ( C.notice && data ) {
			tip.appendChild( el( 'p', 'swbvp-tip__notice', C.notice ) );
		}
		/* While loading, keep the final width and a few lines of height, so the card does not jump when the text arrives. */
		tip.classList.toggle( 'swbvp-loading', ! data );
		if ( data && ! touch && doc.activeElement === cur ) {
			live.textContent = data.ref + '. ' + plainText( data );
		}
	}
	function rectOf( a ) {
		var rs = a.getClientRects();
		return rs.length ? rs[ 0 ] : a.getBoundingClientRect();
	}
	/* Verses that do not fit scroll; make the scroller reachable by keyboard. */
	function scroller() {
		var body = tip ? doc.getElementById( 'swbvp-tip-text' ) : null;
		if ( ! body ) {
			return null;
		}
		if ( body.scrollHeight > body.clientHeight + 1 ) {
			body.tabIndex = 0;
			body.setAttribute( 'role', 'region' );
			body.setAttribute( 'aria-label', L.verses || 'Verses' );
		} else {
			body.removeAttribute( 'tabindex' );
			body.removeAttribute( 'role' );
			body.removeAttribute( 'aria-label' );
		}
		return body;
	}
	function place() {
		if ( ! cur || ! tip || tip.hidden ) {
			return;
		}
		if ( isSheet() ) {
			/* Bottom sheet: it may cover the link; it has a close button. */
			tip.classList.add( 'swbvp-sheet' );
			tip.classList.remove( 'swbvp-compact' );
			tip.style.left = '';
			tip.style.top = '';
			tip.style.maxHeight = '';
			tip.removeAttribute( 'data-side' );
			scroller();
			return;
		}
		tip.classList.remove( 'swbvp-sheet' );
		var r = rectOf( cur );
		var vw = doc.documentElement.clientWidth || window.innerWidth;
		var vh = window.innerHeight;
		if ( r.bottom < 0 || r.top > vh ) {
			/* The reference has scrolled out of view. Keep a hover that started on another reference after the scroll
			   (the pointer resting where the page scrolled to): cancelling it left that reference dead until re-entered. */
			hide( false, true );
			return;
		}
		var below = vh - r.bottom - 16;
		var above = r.top - 16;
		tip.style.maxHeight = '';
		tip.classList.remove( 'swbvp-compact' );
		var h = tip.offsetHeight;
		if ( ! side || ( side === 'below' && h > below && above > below ) || ( side === 'above' && h > above && below > above ) ) {
			side = ( h <= below || below >= above ) ? 'below' : 'above';
		}
		var room = Math.max( 120, side === 'below' ? below : above );
		tip.style.maxHeight = room + 'px';
		if ( tip.scrollHeight > tip.clientHeight + 1 ) {
			/* Not enough room for head, verses and foot: drop the notice line and tighten the chrome, so Scripture stays visible. */
			tip.classList.add( 'swbvp-compact' );
		}
		h = tip.offsetHeight;
		var w = tip.offsetWidth;
		var left = Math.max( 8, Math.min( r.left, vw - w - 8 ) );
		var top = side === 'below' ? r.bottom + 8 : r.top - h - 8;
		tip.style.left = Math.round( left ) + 'px';
		tip.style.top = Math.round( Math.max( 8, top ) ) + 'px';
		tip.setAttribute( 'data-side', side );
		scroller();
	}
	function showTip() {
		var fresh = tip.hidden;
		tip.hidden = false;
		place();
		if ( fresh && tip && ! tip.hidden ) {
			tip.classList.remove( 'swbvp-on' );
			window.requestAnimationFrame( function () {
				if ( tip && ! tip.hidden ) {
					tip.classList.add( 'swbvp-on' );
				}
			} );
			if ( mode === 'touch' ) {
				try {
					tip.focus( { preventScroll: true } );
				} catch ( e ) {
					tip.focus();
				}
			}
		}
	}
	function clearAria( a ) {
		a.removeAttribute( 'aria-describedby' );
		a.removeAttribute( 'aria-expanded' );
		a.removeAttribute( 'aria-controls' );
	}
	function open( a, m ) {
		clearTimeout( hideT );
		clearTimeout( showT );
		if ( ! tip ) {
			build();
		}
		if ( cur && cur !== a ) {
			clearAria( cur );
			tip.hidden = true;
		}
		if ( cur !== a ) {
			side = '';
		}
		cur = a;
		mode = m;
		live.textContent = '';
		if ( m === 'touch' ) {
			tip.setAttribute( 'role', 'dialog' );
			tip.setAttribute( 'aria-label', ( L.preview ? L.preview + ': ' : '' ) + a.textContent.replace( /\s+/g, ' ' ).trim() );
			tip.tabIndex = -1;
			a.setAttribute( 'aria-expanded', 'true' );
			a.setAttribute( 'aria-controls', 'swbvp-tip' );
			/* Right after the link in the DOM (it is position: fixed, so nothing moves), so Tab order stays in place. */
			if ( a.nextSibling !== tip ) {
				a.insertAdjacentElement( 'afterend', tip );
			}
		} else {
			tip.setAttribute( 'role', 'tooltip' );
			tip.removeAttribute( 'aria-label' );
			tip.removeAttribute( 'tabindex' );
			if ( tip.parentNode !== doc.body ) {
				doc.body.appendChild( tip );
			}
		}
		var key = a.getAttribute( 'data-swbvp' ) || '';
		var my = ++req;
		var c = cache[ key + '|' + verseCount() ];
		function done( d ) {
			render( a, d );
			if ( m !== 'touch' ) {
				a.setAttribute( 'aria-describedby', 'swbvp-tip-text' );
			}
			showTip();
		}
		if ( c && c.d ) {
			done( c.d );
			return;
		}
		/* Show "Loading" only if the answer is slow, so the preview does not flash. */
		var slow = setTimeout( function () {
			if ( my === req && cur === a ) {
				render( a, 'loading' );
				showTip();
			}
		}, 300 );
		load( key, function ( d ) {
			clearTimeout( slow );
			if ( my !== req || cur !== a ) {
				return;
			}
			done( d || 'error' );
		} );
	}
	function hide( back, keepPending ) {
		if ( ! keepPending ) {
			clearTimeout( showT );
		}
		clearTimeout( hideT );
		req++;
		if ( ! tip ) {
			return;
		}
		var had = tip.contains( doc.activeElement ) || doc.activeElement === tip;
		tip.hidden = true;
		tip.classList.remove( 'swbvp-on' );
		live.textContent = '';
		side = '';
		if ( cur ) {
			clearAria( cur );
			if ( back || had ) {
				quiet = true;
				try {
					cur.focus( { preventScroll: true } );
				} catch ( e ) {
					cur.focus();
				}
				quiet = false;
			}
		}
		cur = null;
		mode = '';
	}

	doc.addEventListener( 'pointerdown', function ( e ) {
		lastType = e.pointerType || 'mouse';
		lastDown = Date.now();
		/* Also while the preview is still loading (tip hidden): a tap elsewhere cancels it, so it does not pop up after the
		   reader has moved on (stress test 9 Nov 2026). */
		if ( cur && tip && ! tip.contains( e.target ) && refOf( e.target ) !== cur ) {
			hide( false );
		}
	}, passive );
	doc.addEventListener( 'touchstart', function () {
		lastType = 'touch';
		lastDown = Date.now();
	}, passive );
	doc.addEventListener( 'mouseover', function ( e ) {
		var a = refOf( e.target );
		if ( ! a || recentTouch() ) {
			return;
		}
		clearTimeout( hideT );
		if ( cur === a && mode ) {
			return;
		}
		clearTimeout( showT );
		showT = setTimeout( function () {
			open( a, 'hover' );
		}, 150 );
	}, passive );
	doc.addEventListener( 'mouseout', function ( e ) {
		var a = refOf( e.target );
		if ( ! a ) {
			return;
		}
		var to = e.relatedTarget;
		if ( to && ( a.contains( to ) || ( tip && tip.contains( to ) ) ) ) {
			return;
		}
		clearTimeout( showT );
		if ( cur === a && mode === 'hover' ) {
			later( 250 );
		}
	}, passive );
	doc.addEventListener( 'focusin', function ( e ) {
		var a = refOf( e.target );
		if ( quiet ) {
			return;
		}
		if ( a ) {
			/* A tap or a mouse click also focuses the link; only keyboard focus opens the preview here. */
			if ( recentTouch() || ( lastType && Date.now() - lastDown < 600 ) ) {
				return;
			}
			if ( cur !== a || mode === 'hover' ) {
				open( a, 'focus' );
			}
			return;
		}
		if ( cur && tip && ! tip.contains( e.target ) && e.target !== tip ) {
			hide( false );
		}
	} );
	doc.addEventListener( 'focusout', function ( e ) {
		if ( ! cur || mode !== 'focus' ) {
			return;
		}
		var to = e.relatedTarget;
		if ( to && ( to === cur || ( tip && tip.contains( to ) ) ) ) {
			return;
		}
		later( 120 );
	} );
	doc.addEventListener( 'keydown', function ( e ) {
		if ( ! cur || ! tip || tip.hidden ) {
			return;
		}
		if ( e.key === 'Escape' || e.key === 'Esc' ) {
			hide( tip.contains( doc.activeElement ) || doc.activeElement === tip || doc.activeElement === cur );
			return;
		}
		/* Up and Down on the reference (or in the dialog) scroll the verses. */
		if ( ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) && ( doc.activeElement === cur || doc.activeElement === tip ) ) {
			var body = doc.getElementById( 'swbvp-tip-text' );
			if ( body && body.scrollHeight > body.clientHeight + 1 ) {
				body.scrollTop += e.key === 'ArrowDown' ? 40 : -40;
				e.preventDefault();
			}
		}
	} );
	doc.addEventListener( 'click', function ( e ) {
		var a = refOf( e.target );
		if ( ! a || ! recentTouch() ) {
			return;
		}
		if ( cur === a && mode === 'touch' && tip && ! tip.hidden ) {
			return; /* Second tap: follow the link. */
		}
		e.preventDefault();
		open( a, 'touch' );
	} );
	window.addEventListener( 'scroll', function () {
		if ( ! cur || raf || isSheet() ) {
			return;
		}
		raf = window.requestAnimationFrame( function () {
			raf = 0;
			place();
		} );
	}, passive );
	/* Mobile address bars change the height while scrolling: close only when the width changes. */
	window.addEventListener( 'resize', function () {
		var w = window.innerWidth;
		if ( Math.abs( w - lastW ) > 1 ) {
			lastW = w;
			if ( cur ) {
				hide( false );
			}
		} else if ( cur ) {
			place();
		}
	}, passive );
}() );
