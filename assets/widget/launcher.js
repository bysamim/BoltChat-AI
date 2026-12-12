/*! BoltChat AI launcher. Loads the chat window on first interaction. */
(function () {
	'use strict';
	var B = window.BoltChatBoot;
	if ( ! B || document.querySelector( 'boltchat-root' ) ) {
		return;
	}
	B.t = Math.floor( Date.now() / 1000 );
	var ICONS = {
		bolt: '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
		chat: '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
		question: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14"/><path d="M12 17.5h.01"/>'
	};
	var host = document.createElement( 'boltchat-root' );
	var root = host.attachShadow ? host.attachShadow( { mode: 'open' } ) : host;
	var side = B.position === 'left' ? 'left' : 'right';
	var css = ':host{all:initial}.l{position:fixed;bottom:20px;' + side + ':20px;z-index:2147483000;width:60px;height:60px;border:0;border-radius:999px;' +
		'background:' + B.primary + ';color:#fff;display:flex;align-items:center;justify-content:center;cursor:pointer;' +
		'box-shadow:0 14px 30px -8px rgba(11,11,20,.45);transition:transform .18s ease-out}' +
		'.l:hover{transform:translateY(-2px)}.l:focus-visible{outline:3px solid ' + B.accent + ';outline-offset:3px}' +
		'.l[hidden]{display:none}@media (prefers-reduced-motion:reduce){.l{transition:none}}' +
		'.p{position:absolute;top:2px;' + ( side === 'left' ? 'right' : 'left' ) + ':2px;width:14px;height:14px;border-radius:999px;background:' + B.accent + ';border:2px solid #fff}';
	var style = document.createElement( 'style' );
	style.textContent = css;
	var btn = document.createElement( 'button' );
	btn.className = 'l';
	btn.type = 'button';
	btn.setAttribute( 'aria-label', B.label || 'Open chat' );
	btn.setAttribute( 'aria-expanded', 'false' );
	btn.innerHTML = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ( ICONS[ B.icon ] || ICONS.bolt ) + '</svg>' + ( B.preview ? '<span class="p" title="Preview mode"></span>' : '' );
	root.appendChild( style );
	root.appendChild( btn );

	var configPromise = null;
	var loading = null;
	function config() {
		if ( ! configPromise ) {
			configPromise = fetch( B.rest + 'widget-config?v=' + encodeURIComponent( B.v ), { credentials: 'same-origin' } ).then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( 'config' );
				}
				return r.json();
			} );
			configPromise.catch( function () {
				configPromise = null;
			} );
		}
		return configPromise;
	}
	function load() {
		if ( loading ) {
			return loading;
		}
		var link = document.createElement( 'link' );
		link.rel = 'stylesheet';
		link.href = B.chatCss;
		root.appendChild( link );
		loading = Promise.all( [
			config(),
			new Promise( function ( resolve, reject ) {
				if ( window.BoltChatWidget ) {
					return resolve();
				}
				var s = document.createElement( 'script' );
				s.src = B.chatJs;
				s.async = true;
				s.onload = resolve;
				s.onerror = reject;
				document.head.appendChild( s );
			} ),
			new Promise( function ( resolve ) {
				link.onload = resolve;
				link.onerror = resolve;
				setTimeout( resolve, 3000 );
			} )
		] ).then( function ( res ) {
			return window.BoltChatWidget.mount( root, btn, B, res[ 0 ] );
		} );
		loading.catch( function () {
			loading = null;
			btn.disabled = false;
		} );
		return loading;
	}
	btn.addEventListener( 'pointerenter', config, { once: true } );
	btn.addEventListener( 'focus', config, { once: true } );
	btn.addEventListener( 'click', function () {
		btn.disabled = true;
		load().then( function ( w ) {
			btn.disabled = false;
			w.open();
		} );
	} );
	function start() {
		document.body.appendChild( host );
		var wasOpen = false;
		try {
			wasOpen = window.localStorage.getItem( 'boltchat.open' ) === '1';
		} catch ( e ) {}
		if ( wasOpen ) {
			load().then( function ( w ) {
				w.open( true );
			} );
		}
	}
	if ( document.body ) {
		start();
	} else {
		document.addEventListener( 'DOMContentLoaded', start );
	}
})();
