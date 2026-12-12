/*! BoltChat AI chat window. Rendered with DOM APIs only: no innerHTML for any text that came from the server or the visitor. */
( function () {
	'use strict';

	var SVG_NS = 'http://www.w3.org/2000/svg';
	var PATHS = {
		bolt: [ 'M13 2 4 14h7l-1 8 9-12h-7z' ],
		chat: [ 'M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z' ],
		question: [ 'M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14', 'M12 17.5h.01', 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z' ],
		reset: [ 'M3 12a9 9 0 1 0 3-6.7L3 8', 'M3 3v5h5' ],
		more: [ 'M12 5h.01', 'M12 12h.01', 'M12 19h.01' ],
		down: [ 'M6 9l6 6 6-6' ],
		close: [ 'M6 6l12 12', 'M18 6 6 18' ],
		arrow: [ 'M5 12h14', 'M13 6l6 6-6 6' ],
		link: [ 'M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7', 'M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7' ]
	};
	var HEART = 'M12 20s-7-4.35-7-10a4 4 0 0 1 7-2.65A4 4 0 0 1 19 10c0 5.65-7 10-7 10Z';
	var CRACK = 'M12 7.4 10.4 11l3 2-1.6 3.6';
	var PLANE = 'M3.7 20.6 21.2 12.9a1 1 0 0 0 0-1.8L3.7 3.4a.8.8 0 0 0-1.1.95L4.6 11H12a1 1 0 0 1 0 2H4.6l-2 6.65a.8.8 0 0 0 1.1.95Z';
	// The BoltChat sparkle mark (two four-point stars, purple radial gradient).
	var LOGO = [
		[ 'M16.43,32.28l2.05,5.95,2.3-6.66c.48-1.4,1.03-2.67,1.72-3.96.88-1.69,2.19-2.95,3.88-3.82,1.02-.53,2.01-.97,3.1-1.37l7.45-2.76-7.13-2.64c-1.13-.42-2.17-.87-3.24-1.4-1.9-.93-3.34-2.39-4.27-4.3-.68-1.37-1.22-2.73-1.73-4.19l-2.09-6.03-2.52,7.23c-.45,1.29-.98,2.47-1.64,3.64-.75,1.36-1.8,2.41-3.12,3.21-1.16.67-2.33,1.2-3.6,1.67l-7.59,2.81,6.64,2.44c1.27.46,2.45.95,3.65,1.54,2,.95,3.49,2.46,4.44,4.45C15.38,29.46,15.92,30.8,16.43,32.28Z', 18.47, 18.57, 18.52 ],
		[ 'M33.61,11.75l1.04-2.88c.35-.95,1.06-1.57,2-1.94l2.79-1.06-2.79-1.05c-.98-.38-1.67-1.06-2.05-2.04l-1-2.78c-.36,1.05-.68,2-1.08,2.97-.36.89-1.03,1.5-1.93,1.84l-2.84,1.06,2.95,1.12c.89.34,1.49.99,1.86,1.84L33.61,11.75Z', 33.6, 32.36, 5.86 ]
	];
	var logoCount = 0;

	function svgEl( tag, attrs ) {
		var el = document.createElementNS( SVG_NS, tag );
		Object.keys( attrs ).forEach( function ( k ) {
			el.setAttribute( k, attrs[ k ] );
		} );
		return el;
	}

	function logoSvg() {
		var svg = svgEl( 'svg', { viewBox: '0 0 39.44 38.23', 'aria-hidden': 'true', focusable: 'false' } );
		var defs = svgEl( 'defs', {} );
		svg.appendChild( defs );
		LOGO.forEach( function ( part ) {
			var id = 'bclogo' + ( ++logoCount );
			var g = svgEl( 'radialGradient', { id: id, cx: part[ 1 ], cy: part[ 2 ], fx: part[ 1 ], fy: part[ 2 ], r: part[ 3 ], gradientTransform: 'translate(0 38.23) scale(1 -1)', gradientUnits: 'userSpaceOnUse' } );
			g.appendChild( svgEl( 'stop', { offset: '0', 'stop-color': '#6d28d9' } ) );
			g.appendChild( svgEl( 'stop', { offset: '1', 'stop-color': '#0f0031' } ) );
			defs.appendChild( g );
			svg.appendChild( svgEl( 'path', { d: part[ 0 ], fill: 'url(#' + id + ')' } ) );
		} );
		return svg;
	}

	function heartIcon( broken ) {
		var svg = svgEl( 'svg', { width: 17, height: 17, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': 2, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' } );
		svg.appendChild( svgEl( 'path', { class: 'heart', d: HEART } ) );
		if ( broken ) {
			svg.appendChild( svgEl( 'path', { class: 'crack', d: CRACK } ) );
		}
		return svg;
	}

	function planeIcon() {
		var svg = svgEl( 'svg', { width: 20, height: 20, viewBox: '0 0 24 24', 'aria-hidden': 'true' } );
		svg.appendChild( svgEl( 'path', { d: PLANE, fill: 'currentColor' } ) );
		return svg;
	}

	function icon( name, size ) {
		var svg = document.createElementNS( SVG_NS, 'svg' );
		svg.setAttribute( 'width', size || 18 );
		svg.setAttribute( 'height', size || 18 );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'fill', 'none' );
		svg.setAttribute( 'stroke', 'currentColor' );
		svg.setAttribute( 'stroke-width', '2' );
		svg.setAttribute( 'stroke-linecap', 'round' );
		svg.setAttribute( 'stroke-linejoin', 'round' );
		svg.setAttribute( 'aria-hidden', 'true' );
		( PATHS[ name ] || [] ).forEach( function ( d ) {
			var p = document.createElementNS( SVG_NS, 'path' );
			p.setAttribute( 'd', d );
			svg.appendChild( p );
		} );
		return svg;
	}

	// h( 'div', { class: 'x', onclick: fn }, [ children | 'text' ] )
	function h( tag, attrs, children ) {
		var el = document.createElement( tag );
		if ( attrs ) {
			Object.keys( attrs ).forEach( function ( k ) {
				var v = attrs[ k ];
				if ( v === null || v === undefined || v === false ) {
					return;
				}
				if ( k.indexOf( 'on' ) === 0 && typeof v === 'function' ) {
					el.addEventListener( k.slice( 2 ), v );
				} else if ( k === 'class' ) {
					el.className = v;
				} else if ( k === 'text' ) {
					el.textContent = v;
				} else {
					el.setAttribute( k, v === true ? '' : String( v ) );
				}
			} );
		}
		( children || [] ).forEach( function ( c ) {
			if ( c === null || c === undefined || c === false ) {
				return;
			}
			el.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
		} );
		return el;
	}

	var store = {
		get: function ( k ) {
			try {
				return window.localStorage.getItem( 'boltchat.' + k );
			} catch ( e ) {
				return store.mem[ k ] || null;
			}
		},
		set: function ( k, v ) {
			try {
				if ( v === null ) {
					window.localStorage.removeItem( 'boltchat.' + k );
				} else {
					window.localStorage.setItem( 'boltchat.' + k, v );
				}
			} catch ( e ) {
				store.mem[ k ] = v;
			}
		},
		mem: {}
	};

	function uuid() {
		if ( window.crypto && window.crypto.randomUUID ) {
			return window.crypto.randomUUID();
		}
		var b = new Uint8Array( 16 );
		window.crypto.getRandomValues( b );
		b[ 6 ] = ( b[ 6 ] & 15 ) | 64;
		b[ 8 ] = ( b[ 8 ] & 63 ) | 128;
		var x = Array.prototype.map.call( b, function ( n ) {
			return ( n + 256 ).toString( 16 ).slice( 1 );
		} ).join( '' );
		return x.slice( 0, 8 ) + '-' + x.slice( 8, 12 ) + '-' + x.slice( 12, 16 ) + '-' + x.slice( 16, 20 ) + '-' + x.slice( 20 );
	}

	function time( iso ) {
		var d = iso ? new Date( iso ) : new Date();
		if ( isNaN( d.getTime() ) ) {
			d = new Date();
		}
		try {
			return d.toLocaleTimeString( [], { hour: 'numeric', minute: '2-digit' } );
		} catch ( e ) {
			return d.getHours() + ':' + ( '0' + d.getMinutes() ).slice( -2 );
		}
	}

	// ---- Safe Markdown subset: paragraphs, lists, **bold**, *italic*, `code`, [links](url), bare URLs. ----
	function safeUrl( raw, hosts ) {
		var u;
		try {
			u = new URL( raw, window.location.href );
		} catch ( e ) {
			return null;
		}
		if ( u.protocol !== 'https:' && u.protocol !== 'http:' ) {
			return null;
		}
		if ( u.protocol === 'http:' && u.hostname !== window.location.hostname ) {
			return null;
		}
		var host = u.hostname.toLowerCase();
		var ok = ( hosts || [] ).some( function ( a ) {
			return host === a || host === 'www.' + a || 'www.' + host === a;
		} );
		return ok ? u : null;
	}

	function inline( text, hosts, parent ) {
		var re = /(\*\*([^*]+)\*\*)|(`([^`]+)`)|(\[([^\]]+)\]\(([^)\s]+)\))|(https?:\/\/[^\s<>()]+[^\s<>().,;:!?'"])|(\*([^*\s][^*]*)\*)/g;
		var last = 0;
		var m;
		while ( ( m = re.exec( text ) ) !== null ) {
			if ( m.index > last ) {
				parent.appendChild( document.createTextNode( text.slice( last, m.index ) ) );
			}
			if ( m[ 1 ] ) {
				parent.appendChild( h( 'strong', { text: m[ 2 ] } ) );
			} else if ( m[ 3 ] ) {
				parent.appendChild( h( 'code', { text: m[ 4 ] } ) );
			} else if ( m[ 5 ] ) {
				var u = safeUrl( m[ 7 ], hosts );
				parent.appendChild( u ? link( u, m[ 6 ] ) : document.createTextNode( m[ 6 ] ) );
			} else if ( m[ 8 ] ) {
				var u2 = safeUrl( m[ 8 ], hosts );
				parent.appendChild( u2 ? link( u2, m[ 8 ] ) : document.createTextNode( m[ 8 ] ) );
			} else if ( m[ 9 ] ) {
				parent.appendChild( h( 'em', { text: m[ 10 ] } ) );
			}
			last = re.lastIndex;
		}
		if ( last < text.length ) {
			parent.appendChild( document.createTextNode( text.slice( last ) ) );
		}
	}

	function link( u, label ) {
		var own = u.hostname === window.location.hostname;
		return h( 'a', { href: u.href, rel: 'noopener', target: own ? null : '_blank', text: label } );
	}

	function markdown( src, hosts ) {
		var frag = document.createDocumentFragment();
		var lines = String( src || '' ).replace( /\r\n?/g, '\n' ).split( '\n' );
		var para = [];
		var list = null;
		function flush() {
			if ( para.length ) {
				var p = h( 'p' );
				para.forEach( function ( line, i ) {
					if ( i ) {
						p.appendChild( h( 'br' ) );
					}
					inline( line, hosts, p );
				} );
				frag.appendChild( p );
				para = [];
			}
		}
		lines.forEach( function ( raw ) {
			var line = raw.replace( /^#{1,6}\s+/, '' );
			var ul = /^\s*[-*•]\s+(.*)$/.exec( line );
			var ol = /^\s*\d+[.)]\s+(.*)$/.exec( line );
			if ( ul || ol ) {
				flush();
				var type = ul ? 'ul' : 'ol';
				if ( ! list || list.tagName.toLowerCase() !== type ) {
					list = h( type );
					frag.appendChild( list );
				}
				var li = h( 'li' );
				inline( ( ul || ol )[ 1 ], hosts, li );
				list.appendChild( li );
				return;
			}
			list = null;
			if ( line.trim() === '' ) {
				flush();
			} else {
				para.push( line );
			}
		} );
		flush();
		return frag;
	}

	// ---- Widget ----
	function Widget( root, launcher, boot, config ) {
		this.root = root;
		this.launcher = launcher;
		this.boot = boot;
		this.cfg = config || {};
		this.t = this.cfg.i18n || {};
		this.loadedAt = boot.t || Math.floor( Date.now() / 1000 ) - 2;
		this.busy = false;
		this.restored = false;
		this.build();
	}

	Widget.prototype.s = function ( key, fallback ) {
		return this.t[ key ] || fallback;
	};

	Widget.prototype.build = function () {
		var self = this;
		var th = this.cfg.theme || {};
		var name = this.cfg.name || 'Assistant';

		this.win = h( 'section', {
			class: 'bc ' + ( th.position === 'left' ? 'left ' : '' ) + ( th.size || 'medium' ) + ( th.header === 'light' ? ' light' : '' ),
			role: 'dialog',
			'aria-label': name,
			hidden: true
		} );
		var vars = '--bc-primary:' + ( th.primary || '#6D28D9' ) + ';--bc-accent:' + ( th.accent || '#B5EB00' ) + ';--bc-ink:' + ( th.ink || '#0B0B14' ) + ';--bc-radius:' + ( typeof th.radius === 'number' ? th.radius : 22 ) + 'px';
		this.win.setAttribute( 'style', vars );

		var avatar = this.logo( 'av' );
		avatar.appendChild( h( 'span', { class: 'dot', 'aria-hidden': 'true' } ) );

		this.pop = h( 'div', { class: 'pop', hidden: true, role: 'menu' }, [
			h( 'button', { type: 'button', role: 'menuitem', onclick: function () {
				self.togglePop( false );
				self.reset( false );
			}, text: this.s( 'reset', 'Start a new chat' ) } ),
			h( 'button', { type: 'button', role: 'menuitem', class: 'danger', onclick: function () {
				self.togglePop( false );
				self.deleteChat();
			}, text: this.s( 'delete', 'Delete my chat' ) } )
		] );
		this.moreBtn = h( 'button', { class: 'ib', type: 'button', 'aria-label': this.s( 'reset', 'Start a new chat' ), 'aria-haspopup': 'menu', 'aria-expanded': 'false', onclick: function () {
			self.togglePop();
		} }, [ icon( 'reset', 17 ) ] );

		var header = h( 'div', { class: 'hd' }, [
			h( 'div', { class: 'bar' }, [
				avatar,
				h( 'div', { class: 'who' }, [
					h( 'div', { class: 'nm', text: name } ),
					h( 'div', { class: 'st', text: this.s( 'online', 'Website assistant · online' ) } )
				] ),
				h( 'div', { class: 'menu' }, [ this.moreBtn, this.pop ] ),
				h( 'button', { class: 'ib', type: 'button', 'aria-label': this.s( 'minimise', 'Minimise chat' ), onclick: function () {
					self.close();
				} }, [ icon( 'down', 17 ) ] )
			] ),
			h( 'h2', { class: 'hero', text: this.cfg.welcome || 'Hi! How can I help?' } )
		] );

		this.list = h( 'div', { class: 'body', 'aria-live': 'polite', 'aria-relevant': 'additions', tabindex: '-1' } );
		this.welcome = this.buildWelcome();
		this.list.appendChild( this.welcome );

		this.input = h( 'textarea', {
			rows: '1',
			'aria-label': this.s( 'placeholder', 'Message' ),
			placeholder: this.s( 'placeholder', 'Ask a question…' ),
			maxlength: String( ( ( this.cfg.limits || {} ).max_message_length || 1000 ) + 50 )
		} );
		this.hp = h( 'input', { class: 'hp', type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off', 'aria-hidden': 'true' } );
		this.sendBtn = h( 'button', { class: 'send', type: 'submit', 'aria-label': this.s( 'send', 'Send message' ), disabled: true }, [ planeIcon() ] );
		this.counter = h( 'span', { class: 'cnt', 'aria-live': 'polite' } );
		var left = h( 'span' );
		var parts = [];
		if ( this.cfg.powered_by ) {
			parts.push( document.createTextNode( this.s( 'powered', 'Powered by BoltChat' ) ) );
		}
		parts.push( document.createTextNode( this.s( 'mistakes', 'AI can make mistakes' ) ) );
		if ( this.cfg.privacy_url ) {
			parts.push( h( 'a', { href: this.cfg.privacy_url, title: this.cfg.privacy_notice || '', text: this.s( 'privacy', 'Privacy' ) } ) );
		}
		parts.forEach( function ( part, i ) {
			if ( i ) {
				left.appendChild( document.createTextNode( ' · ' ) );
			}
			left.appendChild( part );
		} );
		var form = h( 'form', { class: 'comp', onsubmit: function ( e ) {
			e.preventDefault();
			self.send( self.input.value );
		} }, [
			h( 'div', { class: 'box' }, [ this.input, this.hp, this.sendBtn ] ),
			h( 'div', { class: 'hint' }, [ left, this.counter ] )
		] );

		this.input.addEventListener( 'input', function () {
			self.autosize();
		} );
		this.input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' && ! e.shiftKey && ! e.isComposing ) {
				e.preventDefault();
				self.send( self.input.value );
			}
		} );
		this.win.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' ) {
				if ( ! self.pop.hidden ) {
					self.togglePop( false );
				} else {
					self.close();
				}
			} else if ( e.key === 'Tab' ) {
				self.trap( e );
			}
		} );

		this.win.appendChild( header );
		this.win.appendChild( this.list );
		this.win.appendChild( form );
		this.root.appendChild( this.win );
	};

	// The sparkle logo on a circle, or the admin's avatar picture.
	Widget.prototype.logo = function ( cls ) {
		var el = h( 'span', { class: 'logo ' + cls + ( this.cfg.avatar_url ? ' has-img' : '' ), 'aria-hidden': 'true' } );
		el.appendChild( this.cfg.avatar_url ? h( 'img', { src: this.cfg.avatar_url, alt: '', loading: 'lazy' } ) : logoSvg() );
		return el;
	};

	Widget.prototype.buildWelcome = function () {
		var self = this;
		var wrap = h( 'div', { class: 'row' } );
		wrap.appendChild( h( 'div', { class: 'welcome' }, [
			h( 'p', { text: this.cfg.intro || this.s( 'intro', "I answer from this website's pages and link the pages I used." ) } )
		] ) );
		this.chips = null;
		var qs = ( this.cfg.suggested || [] ).filter( Boolean );
		if ( qs.length ) {
			this.chips = h( 'div', { class: 'chips' }, [ h( 'div', { class: 'lbl', text: this.s( 'popular', 'Popular questions' ) } ) ] );
			qs.forEach( function ( q ) {
				self.chips.appendChild( h( 'button', { class: 'chip', type: 'button', onclick: function () {
					self.send( q );
				} }, [ q, icon( 'arrow', 16 ) ] ) );
			} );
			wrap.appendChild( this.chips );
		}
		return wrap;
	};

	Widget.prototype.togglePop = function ( show ) {
		var open = typeof show === 'boolean' ? show : this.pop.hidden;
		this.pop.hidden = ! open;
		this.moreBtn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		if ( open ) {
			this.pop.querySelector( 'button' ).focus();
		}
	};

	Widget.prototype.trap = function ( e ) {
		var nodes = Array.prototype.filter.call( this.win.querySelectorAll( 'button, a[href], textarea, input:not(.hp)' ), function ( n ) {
			return ! n.disabled && n.offsetParent !== null;
		} );
		if ( ! nodes.length ) {
			return;
		}
		var first = nodes[ 0 ];
		var last = nodes[ nodes.length - 1 ];
		var active = this.root.activeElement || document.activeElement;
		if ( e.shiftKey && active === first ) {
			e.preventDefault();
			last.focus();
		} else if ( ! e.shiftKey && active === last ) {
			e.preventDefault();
			first.focus();
		}
	};

	Widget.prototype.autosize = function () {
		var max = ( this.cfg.limits || {} ).max_message_length || 1000;
		var len = this.input.value.length;
		this.input.style.height = 'auto';
		this.input.style.height = Math.min( 120, this.input.scrollHeight ) + 'px';
		this.sendBtn.disabled = this.busy || ! this.input.value.trim() || len > max;
		if ( len > max * 0.8 ) {
			this.counter.textContent = ( max - len ) + ' ' + this.s( 'chars_left', 'characters left' );
			this.counter.className = 'cnt' + ( len > max ? ' over' : '' );
		} else {
			this.counter.textContent = '';
			this.counter.className = 'cnt';
		}
	};

	Widget.prototype.open = function ( silent ) {
		this.win.hidden = false;
		this.launcher.hidden = true;
		this.launcher.setAttribute( 'aria-expanded', 'true' );
		store.set( 'open', '1' );
		this.restore();
		if ( ! silent ) {
			this.input.focus();
		}
		this.scroll();
	};

	Widget.prototype.close = function () {
		this.win.hidden = true;
		this.launcher.hidden = false;
		this.launcher.setAttribute( 'aria-expanded', 'false' );
		store.set( 'open', null );
		this.launcher.focus();
	};

	Widget.prototype.scroll = function () {
		var l = this.list;
		window.requestAnimationFrame( function () {
			l.scrollTop = l.scrollHeight;
		} );
	};

	Widget.prototype.headers = function () {
		var hd = { 'Content-Type': 'application/json', Accept: 'application/json' };
		var token = store.get( 'session' );
		if ( token ) {
			hd[ 'X-BoltChat-Session' ] = token;
		}
		if ( this.boot.nonce ) {
			hd[ 'X-WP-Nonce' ] = this.boot.nonce;
		}
		return hd;
	};

	Widget.prototype.api = function ( method, path, body ) {
		var opts = { method: method, headers: this.headers(), credentials: 'same-origin' };
		if ( body ) {
			opts.body = JSON.stringify( body );
		}
		return fetch( this.boot.rest + path, opts ).then( function ( r ) {
			return r.json().catch( function () {
				return {};
			} ).then( function ( data ) {
				if ( ! r.ok ) {
					var err = new Error( ( data && data.message ) || 'error' );
					err.code = ( data && data.code ) || 'internal_error';
					err.status = r.status;
					err.retryAfter = data && data.data && data.data.retry_after;
					throw err;
				}
				return data;
			} );
		} );
	};

	Widget.prototype.ensureSession = function ( force ) {
		if ( ! force && store.get( 'session' ) ) {
			return Promise.resolve();
		}
		store.set( 'session', null );
		return this.api( 'POST', 'sessions', { hp: this.hp.value, t: this.loadedAt } ).then( function ( d ) {
			store.set( 'session', d.session_token );
		} );
	};

	Widget.prototype.restore = function () {
		var self = this;
		if ( this.restored ) {
			return;
		}
		this.restored = true;
		var cid = store.get( 'conversation' );
		if ( ! cid || ! store.get( 'session' ) ) {
			return;
		}
		this.api( 'GET', 'conversations/' + encodeURIComponent( cid ) + '?limit=20' ).then( function ( d ) {
			if ( d.messages && d.messages.length ) {
				self.hideChips();
				d.messages.forEach( function ( m ) {
					self.render( m );
				} );
				self.scroll();
			}
		} ).catch( function ( e ) {
			if ( e.status === 404 || e.status === 401 ) {
				store.set( 'conversation', null );
			}
		} );
	};

	Widget.prototype.hideChips = function () {
		if ( this.welcome ) {
			this.welcome.hidden = true;
		}
		this.win.classList.add( 'started' );
		this.input.placeholder = this.s( 'followup', 'Ask a follow-up…' );
	};

	Widget.prototype.render = function ( m ) {
		var self = this;
		var hosts = this.cfg.allowed_hosts || [ window.location.hostname ];
		if ( m.role === 'user' ) {
			var r = h( 'div', { class: 'row me' }, [
				h( 'div', { class: 'msg', text: m.content } ),
				h( 'div', { class: 'ts', text: time( m.created_at ) } )
			] );
			this.list.appendChild( r );
			return r;
		}
		var body = h( 'div', { class: 'msg' } );
		body.appendChild( markdown( m.content, hosts ) );
		this.hideChips();
		var sources = ( m.sources || [] ).filter( function ( s ) {
			return s && s.title;
		} );
		if ( sources.length ) {
			var wrap = h( 'div', { class: 'srcs', 'aria-label': this.s( 'sources', 'Sources' ) } );
			sources.forEach( function ( s, i ) {
				var u = s.url ? safeUrl( s.url, hosts ) : null;
				var chip = u ? h( 'a', { class: 'src', href: u.href, rel: 'noopener', target: u.hostname === window.location.hostname ? null : '_blank' }, [ icon( 'link', 12 ), h( 'span', { text: s.title } ) ] ) : h( 'span', { class: 'src' }, [ icon( 'link', 12 ), h( 'span', { text: s.title } ) ] );
				if ( i >= 3 ) {
					chip.hidden = true;
				}
				wrap.appendChild( chip );
			} );
			if ( sources.length > 3 ) {
				var more = h( 'button', { class: 'srcmore', type: 'button', text: '+' + ( sources.length - 3 ) + ' ' + this.s( 'more', 'more' ), onclick: function () {
					Array.prototype.forEach.call( wrap.children, function ( c ) {
						c.hidden = false;
					} );
					more.remove();
				} } );
				wrap.appendChild( more );
			}
			body.appendChild( wrap );
		}
		var meta = h( 'div', { class: 'meta' }, [ h( 'span', { class: 'ts', text: time( m.created_at ) } ) ] );
		var col = h( 'div', { class: 'col' }, [ body, meta ] );
		var row = h( 'div', { class: 'row bot' }, [ this.logo( 'bav' ), col ] );
		if ( m.id ) {
			this.feedback( m.id, meta, col );
		}
		this.list.appendChild( row );
		return row;
	};

	Widget.prototype.feedback = function ( id, meta, row ) {
		var self = this;
		var up = h( 'button', { class: 'fb up', type: 'button', title: this.s( 'helpful', 'Helpful' ), 'aria-label': this.s( 'helpful', 'Helpful' ), 'aria-pressed': 'false' }, [ heartIcon( false ) ] );
		var down = h( 'button', { class: 'fb down', type: 'button', title: this.s( 'not_helpful', 'Not helpful' ), 'aria-label': this.s( 'not_helpful', 'Not helpful' ), 'aria-pressed': 'false' }, [ heartIcon( true ) ] );
		var thanks = h( 'span', { class: 'ts' } );
		function sendRating( rating, comment ) {
			up.setAttribute( 'aria-pressed', rating === 1 ? 'true' : 'false' );
			down.setAttribute( 'aria-pressed', rating === -1 ? 'true' : 'false' );
			self.api( 'POST', 'feedback', { message_id: id, rating: rating, comment: comment || '' } ).then( function () {
				thanks.textContent = self.s( 'thanks', 'Thanks for the feedback!' );
			} ).catch( function () {} );
		}
		up.addEventListener( 'click', function () {
			sendRating( 1 );
		} );
		down.addEventListener( 'click', function () {
			sendRating( -1 );
			if ( row.querySelector( '.fbform' ) ) {
				return;
			}
			var input = h( 'input', { type: 'text', maxlength: '500', 'aria-label': self.s( 'feedback_ask', 'What was missing?' ), placeholder: self.s( 'feedback_ask', 'What was missing? (optional)' ) } );
			var form = h( 'form', { class: 'fbform', onsubmit: function ( e ) {
				e.preventDefault();
				sendRating( -1, input.value.trim() );
				form.remove();
			} }, [ input, h( 'button', { type: 'submit', text: self.s( 'feedback_send', 'Send' ) } ) ] );
			row.appendChild( form );
			input.focus();
		} );
		meta.appendChild( up );
		meta.appendChild( down );
		meta.appendChild( thanks );
	};

	Widget.prototype.note = function ( text ) {
		this.list.appendChild( h( 'div', { class: 'note', role: 'status', text: text } ) );
		this.scroll();
	};

	Widget.prototype.send = function ( text, retry ) {
		var self = this;
		text = String( text || '' ).trim();
		var max = ( this.cfg.limits || {} ).max_message_length || 1000;
		if ( ! text || this.busy || text.length > max ) {
			return;
		}
		this.busy = true;
		this.sendBtn.disabled = true;
		this.hideChips();
		var clientId = retry ? retry.clientId : uuid();
		if ( ! retry ) {
			this.render( { role: 'user', content: text } );
			this.input.value = '';
			this.autosize();
		}
		var typing = h( 'div', { class: 'row bot' }, [
			this.logo( 'bav' ),
			h( 'div', { class: 'msg typing', role: 'status', 'aria-label': ( this.cfg.name || '' ) + ' ' + this.s( 'typing', 'is typing' ) }, [ h( 'i' ), h( 'i' ), h( 'i' ) ] )
		] );
		this.list.appendChild( typing );
		this.scroll();

		var attempt = function ( again ) {
			return self.ensureSession( again ).then( function () {
				return self.api( 'POST', 'chat', {
					conversation_id: store.get( 'conversation' ),
					message: text,
					page_url: window.location.href.split( '#' )[ 0 ],
					client_message_id: clientId,
					locale: document.documentElement.lang || navigator.language || ''
				} );
			} ).catch( function ( e ) {
				if ( ! again && ( e.code === 'invalid_session' || ( e.code === 'not_found' && store.get( 'conversation' ) ) ) ) {
					store.set( 'conversation', null );
					self.note( self.s( 'expired', 'Your previous chat expired, so this is a new one.' ) );
					return attempt( true );
				}
				throw e;
			} );
		};

		attempt( false ).then( function ( d ) {
			typing.remove();
			if ( d.conversation_id ) {
				store.set( 'conversation', d.conversation_id );
			}
			self.render( d.message );
			self.scroll();
		} ).catch( function ( e ) {
			typing.remove();
			var msg = navigator.onLine === false ? self.s( 'offline', "You're offline." ) : ( e.message && e.message !== 'error' && e.message !== 'Failed to fetch' ? e.message : self.s( 'error', 'Something went wrong. Please try again.' ) );
			var bubble = h( 'div', { class: 'row bot err' }, [ self.logo( 'bav' ), h( 'div', { class: 'msg', role: 'alert' }, [
				h( 'div', { text: msg } ),
				e.code === 'invalid_request' || e.code === 'forbidden' ? null : h( 'button', { class: 'retry', type: 'button', text: self.s( 'retry', 'Try again' ), onclick: function () {
					bubble.remove();
					self.send( text, { clientId: clientId } );
				} } )
			] ) ] );
			self.list.appendChild( bubble );
			self.scroll();
		} ).then( function () {
			self.busy = false;
			self.autosize();
		} );
	};

	Widget.prototype.clearList = function () {
		while ( this.list.firstChild ) {
			this.list.removeChild( this.list.firstChild );
		}
		this.welcome = this.buildWelcome();
		this.list.appendChild( this.welcome );
		this.win.classList.remove( 'started' );
		this.input.placeholder = this.s( 'placeholder', 'Ask a question…' );
	};

	Widget.prototype.reset = function () {
		store.set( 'conversation', null );
		store.set( 'session', null ); // A fresh token is issued on the next message.
		this.clearList();
		this.input.focus();
	};

	Widget.prototype.deleteChat = function () {
		var self = this;
		var cid = store.get( 'conversation' );
		if ( ! window.confirm( this.s( 'confirm_del', 'Delete this chat from the server? This cannot be undone.' ) ) ) {
			return;
		}
		var done = function () {
			self.reset();
			self.note( self.s( 'deleted', 'Your chat was deleted.' ) );
		};
		if ( ! cid || ! store.get( 'session' ) ) {
			return done();
		}
		this.api( 'DELETE', 'conversations/' + encodeURIComponent( cid ) ).then( done, done );
	};

	window.BoltChatWidget = {
		mount: function ( root, launcher, boot, config ) {
			if ( ! root.__boltchat ) {
				root.__boltchat = new Widget( root, launcher, boot, config );
			}
			return root.__boltchat;
		},
		// Exposed for the admin appearance preview and tests.
		markdown: markdown,
		safeUrl: safeUrl
	};
}() );
