/*! BoltChat AI launcher. Loads the chat window on first interaction. */
(function () {
	'use strict';
	var B = window.BoltChatBoot;
	if ( ! B || document.querySelector( 'boltchat-root' ) ) {
		return;
	}
	B.t = Math.floor( Date.now() / 1000 );
	var LOGO = '<svg viewBox="0 0 39.44 38.23" aria-hidden="true" focusable="false"><defs>' +
		'<radialGradient id="bcl1" cx="18.47" cy="18.57" fx="18.47" fy="18.57" r="18.52" gradientTransform="translate(0 38.23) scale(1 -1)" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#6d28d9"/><stop offset="1" stop-color="#0f0031"/></radialGradient>' +
		'<radialGradient id="bcl2" cx="33.6" cy="32.36" fx="33.6" fy="32.36" r="5.86" gradientTransform="translate(0 38.23) scale(1 -1)" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#6d28d9"/><stop offset="1" stop-color="#0f0031"/></radialGradient></defs>' +
		'<path fill="url(#bcl1)" d="M16.43,32.28l2.05,5.95,2.3-6.66c.48-1.4,1.03-2.67,1.72-3.96.88-1.69,2.19-2.95,3.88-3.82,1.02-.53,2.01-.97,3.1-1.37l7.45-2.76-7.13-2.64c-1.13-.42-2.17-.87-3.24-1.4-1.9-.93-3.34-2.39-4.27-4.3-.68-1.37-1.22-2.73-1.73-4.19l-2.09-6.03-2.52,7.23c-.45,1.29-.98,2.47-1.64,3.64-.75,1.36-1.8,2.41-3.12,3.21-1.16.67-2.33,1.2-3.6,1.67l-7.59,2.81,6.64,2.44c1.27.46,2.45.95,3.65,1.54,2,.95,3.49,2.46,4.44,4.45C15.38,29.46,15.92,30.8,16.43,32.28Z"/>' +
		'<path fill="url(#bcl2)" d="M33.61,11.75l1.04-2.88c.35-.95,1.06-1.57,2-1.94l2.79-1.06-2.79-1.05c-.98-.38-1.67-1.06-2.05-2.04l-1-2.78c-.36,1.05-.68,2-1.08,2.97-.36.89-1.03,1.5-1.93,1.84l-2.84,1.06,2.95,1.12c.89.34,1.49.99,1.86,1.84L33.61,11.75Z"/></svg>';
	var ICONS = {
		chat: '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
		question: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14"/><path d="M12 17.5h.01"/>'
	};
	var host = document.createElement( 'boltchat-root' );
	var root = host.attachShadow ? host.attachShadow( { mode: 'open' } ) : host;
	var side = B.position === 'left' ? 'left' : 'right';
	var ink = B.ink || '#0B0B14';
	var css = ':host{all:initial}' +
		'.l{position:fixed;bottom:20px;' + side + ':20px;z-index:2147483000;height:58px;padding:0 22px 0 9px;border:0;border-radius:999px;' +
		'background:' + ink + ';color:#fff;display:flex;align-items:center;gap:10px;cursor:pointer;' +
		'font:600 15px/1 Geist,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;' +
		'box-shadow:0 14px 30px -10px rgba(109,40,217,.55),0 4px 12px -4px rgba(11,11,20,.3);transition:transform .18s ease-out}' +
		'.c{width:40px;height:40px;flex:none;border-radius:999px;background:#fff;color:' + B.primary + ';display:flex;align-items:center;justify-content:center;padding:6px;box-sizing:border-box}' +
		'.c svg{display:block;width:100%;height:100%}' +
		'.l:hover{transform:translateY(-2px)}.l:focus-visible{outline:3px solid ' + B.accent + ';outline-offset:3px}' +
		'.l[hidden]{display:none}@media (prefers-reduced-motion:reduce){.l{transition:none}}' +
		'@media (max-width:480px){.l{padding:0 9px}.t{display:none}}' +
		'.p{position:absolute;top:2px;' + ( side === 'left' ? 'right' : 'left' ) + ':2px;width:14px;height:14px;border-radius:999px;background:' + B.accent + ';border:2px solid #fff}';
	var style = document.createElement( 'style' );
	style.textContent = css;
	var btn = document.createElement( 'button' );
	btn.className = 'l';
	btn.type = 'button';
	btn.setAttribute( 'aria-label', B.label || 'Open chat' );
	btn.setAttribute( 'aria-expanded', 'false' );
	var glyph = ICONS[ B.icon ] ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONS[ B.icon ] + '</svg>' : LOGO;
	btn.innerHTML = '<span class="c">' + glyph + '</span><span class="t"></span>' + ( B.preview ? '<span class="p" title="Preview mode"></span>' : '' );
	btn.querySelector( '.t' ).textContent = B.cta || 'Ask us';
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
