/*! BoltChat AI admin screens. Vanilla JS over the boltchat/v1 admin REST routes. */
( function () {
	'use strict';

	var A = window.BoltChatAdmin || {};
	var apiFetch = window.wp && window.wp.apiFetch;
	var __ = ( window.wp && window.wp.i18n && window.wp.i18n.__ ) || function ( s ) {
		return s;
	};
	var app = document.getElementById( 'boltchat-app' );
	if ( ! app || ! apiFetch ) {
		return;
	}

	/* ---------- helpers ---------- */

	function h( tag, attrs, children ) {
		var el = document.createElement( tag );
		attrs = attrs || {};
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
			} else if ( k === 'value' ) {
				el.value = v;
			} else if ( k === 'checked' ) {
				el.checked = !! v;
			} else {
				el.setAttribute( k, v === true ? '' : String( v ) );
			}
		} );
		( Array.isArray( children ) ? children : [ children ] ).forEach( function ( c ) {
			if ( c === null || c === undefined || c === false ) {
				return;
			}
			el.appendChild( typeof c === 'string' || typeof c === 'number' ? document.createTextNode( String( c ) ) : c );
		} );
		return el;
	}

	function clear( el ) {
		while ( el.firstChild ) {
			el.removeChild( el.firstChild );
		}
		return el;
	}

	function api( path, opts ) {
		opts = opts || {};
		opts.path = 'boltchat/v1/' + path;
		return apiFetch( opts );
	}

	function apiWithTotal( path ) {
		return apiFetch( { path: 'boltchat/v1/' + path, parse: false } ).then( function ( r ) {
			return r.json().then( function ( data ) {
				return { data: data, total: parseInt( r.headers.get( 'X-WP-Total' ) || '0', 10 ), pages: parseInt( r.headers.get( 'X-WP-TotalPages' ) || '1', 10 ) };
			} );
		} );
	}

	function errText( e ) {
		return ( e && e.message ) || __( 'Something went wrong.', 'boltchat-ai' );
	}

	var toastBox = h( 'div', { class: 'bc-toasts', role: 'status', 'aria-live': 'polite' } );
	document.body.appendChild( toastBox );
	function toast( msg, type ) {
		var t = h( 'div', { class: 'bc-toast ' + ( type || 'ok' ), text: msg } );
		toastBox.appendChild( t );
		setTimeout( function () {
			t.remove();
		}, type === 'bad' ? 7000 : 3500 );
	}

	function card( title, body, extra ) {
		return h( 'section', { class: 'bc-card' + ( extra ? ' ' + extra : '' ) }, [
			title ? h( 'h2', { class: 'bc-card-title', text: title } ) : null,
			body
		] );
	}

	function btn( label, onclick, kind, attrs ) {
		var a = Object.assign( { type: 'button', class: 'bc-btn ' + ( kind || '' ), onclick: onclick }, attrs || {} );
		return h( 'button', a, label );
	}

	function busy( button, promise ) {
		button.disabled = true;
		button.classList.add( 'is-busy' );
		return promise.then( function ( r ) {
			button.disabled = false;
			button.classList.remove( 'is-busy' );
			return r;
		}, function ( e ) {
			button.disabled = false;
			button.classList.remove( 'is-busy' );
			throw e;
		} );
	}

	var uid = 0;
	function field( label, input, help ) {
		var id = input.id || 'bc-f-' + ( ++uid );
		input.id = id;
		var isCheck = input.type === 'checkbox';
		if ( isCheck ) {
			return h( 'div', { class: 'bc-field bc-check' }, [ input, h( 'label', { for: id, text: label } ), help ? h( 'p', { class: 'bc-help', text: help } ) : null ] );
		}
		return h( 'div', { class: 'bc-field' }, [ h( 'label', { for: id, class: 'bc-label', text: label } ), input, help ? h( 'p', { class: 'bc-help', text: help } ) : null ] );
	}

	function input( value, attrs ) {
		return h( 'input', Object.assign( { class: 'bc-in', type: 'text', value: value === undefined || value === null ? '' : value }, attrs || {} ) );
	}
	function textarea( value, attrs ) {
		var t = h( 'textarea', Object.assign( { class: 'bc-in', rows: 4 }, attrs || {} ) );
		t.value = value || '';
		return t;
	}
	function select( value, options, attrs ) {
		var s = h( 'select', Object.assign( { class: 'bc-in' }, attrs || {} ) );
		options.forEach( function ( o ) {
			var opt = h( 'option', { value: o[ 0 ], text: o[ 1 ] } );
			if ( String( o[ 0 ] ) === String( value ) ) {
				opt.selected = true;
			}
			s.appendChild( opt );
		} );
		return s;
	}
	function checkbox( checked ) {
		return h( 'input', { type: 'checkbox', checked: !! checked } );
	}
	function lines( arr ) {
		return ( arr || [] ).join( '\n' );
	}
	function splitLines( v ) {
		return String( v || '' ).split( /\r?\n/ ).map( function ( s ) {
			return s.trim();
		} ).filter( Boolean );
	}

	function badge( status ) {
		var map = { indexed: 'ok', connected: 'ok', done: 'ok', open: 'ok', pending: 'warn', indexing: 'warn', queued: 'warn', running: 'warn', untested: 'warn', closed: 'muted', excluded: 'muted', cancelled: 'muted', failed: 'bad', error: 'bad', flagged: 'bad', not_configured: 'bad', key_needs_reentry: 'bad' };
		return h( 'span', { class: 'bc-badge ' + ( map[ status ] || 'muted' ), text: String( status ).replace( /_/g, ' ' ) } );
	}

	function num( n ) {
		return Number( n || 0 ).toLocaleString();
	}
	function money( n ) {
		return '$' + Number( n || 0 ).toFixed( Number( n ) < 1 ? 4 : 2 );
	}
	function dt( s ) {
		if ( ! s ) {
			return '—';
		}
		var d = new Date( String( s ).replace( ' ', 'T' ) + ( /Z|[+-]\d\d:?\d\d$/.test( s ) ? '' : 'Z' ) );
		return isNaN( d ) ? s : d.toLocaleString( [], { dateStyle: 'medium', timeStyle: 'short' } );
	}
	function screenUrl( slug, extra ) {
		return A.adminUrl + '?page=' + slug + ( extra || '' );
	}
	function table( headers, rows, empty ) {
		if ( ! rows.length ) {
			return h( 'p', { class: 'bc-empty', text: empty || __( 'Nothing here yet.', 'boltchat-ai' ) } );
		}
		return h( 'div', { class: 'bc-table-wrap' }, h( 'table', { class: 'bc-table' }, [
			h( 'thead', {}, h( 'tr', {}, headers.map( function ( t ) {
				return h( 'th', { scope: 'col', text: t } );
			} ) ) ),
			h( 'tbody', {}, rows.map( function ( cells ) {
				return h( 'tr', {}, cells.map( function ( c ) {
					return h( 'td', {}, c );
				} ) );
			} ) )
		] ) );
	}
	function tabs( items, current, onSwitch ) {
		var bar = h( 'div', { class: 'bc-subtabs', role: 'tablist' } );
		items.forEach( function ( it ) {
			bar.appendChild( h( 'button', { type: 'button', role: 'tab', 'aria-selected': it[ 0 ] === current ? 'true' : 'false', class: it[ 0 ] === current ? 'is-active' : '', text: it[ 1 ], onclick: function () {
				onSwitch( it[ 0 ] );
			} } ) );
		} );
		return bar;
	}
	function pager( page, pages, go ) {
		if ( pages <= 1 ) {
			return null;
		}
		return h( 'div', { class: 'bc-pager' }, [
			btn( '‹ ' + __( 'Previous', 'boltchat-ai' ), function () {
				go( page - 1 );
			}, 'secondary', { disabled: page <= 1 } ),
			h( 'span', { text: page + ' / ' + pages } ),
			btn( __( 'Next', 'boltchat-ai' ) + ' ›', function () {
				go( page + 1 );
			}, 'secondary', { disabled: page >= pages } )
		] );
	}
	function query( params ) {
		return Object.keys( params ).filter( function ( k ) {
			return params[ k ] !== '' && params[ k ] !== null && params[ k ] !== undefined && params[ k ] !== false;
		} ).map( function ( k ) {
			return encodeURIComponent( k ) + '=' + encodeURIComponent( params[ k ] );
		} ).join( '&' );
	}
	function param( name ) {
		return new URLSearchParams( window.location.search ).get( name );
	}

	/* ---------- Test chat panel (dashboard + wizard) ---------- */

	function previewPanel() {
		var history = [];
		var log = h( 'div', { class: 'bc-preview-log', 'aria-live': 'polite' } );
		var debug = h( 'details', { class: 'bc-debug' }, [ h( 'summary', { text: __( 'What the bot used', 'boltchat-ai' ) } ), h( 'div' ) ] );
		var msg = input( '', { placeholder: __( 'Ask your bot a question…', 'boltchat-ai' ), 'aria-label': __( 'Test question', 'boltchat-ai' ) } );
		var send = btn( __( 'Ask', 'boltchat-ai' ), go, 'primary', { type: 'submit' } );
		function go( e ) {
			if ( e ) {
				e.preventDefault();
			}
			var text = msg.value.trim();
			if ( ! text ) {
				return;
			}
			log.appendChild( h( 'div', { class: 'bc-bubble me', text: text } ) );
			msg.value = '';
			busy( send, api( 'admin/chat/preview', { method: 'POST', data: { message: text, history: history } } ) ).then( function ( d ) {
				var b = h( 'div', { class: 'bc-bubble bot' } );
				if ( window.BoltChatWidget ) {
					b.appendChild( window.BoltChatWidget.markdown( d.message.content, ( A.config && A.config.allowed_hosts ) || [ location.hostname ] ) );
				} else {
					b.textContent = d.message.content;
				}
				if ( d.message.sources && d.message.sources.length ) {
					b.appendChild( h( 'div', { class: 'bc-srcs' }, d.message.sources.map( function ( s ) {
						return s.url ? h( 'a', { href: s.url, target: '_blank', rel: 'noopener', class: 'bc-src', text: s.title } ) : h( 'span', { class: 'bc-src', text: s.title } );
					} ) ) );
				}
				if ( ! d.message.answered ) {
					b.appendChild( h( 'div', { class: 'bc-help', text: __( 'Marked as unanswered (no grounded source).', 'boltchat-ai' ) } ) );
				}
				log.appendChild( b );
				history.push( { role: 'user', text: text } );
				history.push( { role: 'assistant', text: d.message.content } );
				var dbg = debug.querySelector( 'div' );
				clear( dbg );
				dbg.appendChild( h( 'p', { class: 'bc-help', text: __( 'Search terms:', 'boltchat-ai' ) + ' ' + d.debug.query } ) );
				dbg.appendChild( table( [ __( 'Source', 'boltchat-ai' ), __( 'Section', 'boltchat-ai' ), __( 'Score', 'boltchat-ai' ) ], d.debug.chunks.map( function ( c ) {
					return [ c.title, c.heading || '—', String( c.score ) ];
				} ), __( 'No knowledge matched this question.', 'boltchat-ai' ) ) );
				dbg.appendChild( h( 'p', { class: 'bc-help', text: __( 'Tokens:', 'boltchat-ai' ) + ' ' + num( d.debug.usage.input ) + ' in / ' + num( d.debug.usage.output + d.debug.usage.thinking ) + ' out' } ) );
				log.scrollTop = log.scrollHeight;
			} ).catch( function ( e2 ) {
				log.appendChild( h( 'div', { class: 'bc-bubble err', text: errText( e2 ) } ) );
			} );
		}
		return h( 'div', { class: 'bc-preview' }, [
			log,
			h( 'form', { class: 'bc-row', onsubmit: go }, [ msg, send ] ),
			debug,
			h( 'p', { class: 'bc-help', text: __( 'Test chats are not saved and skip visitor limits. They do use your AI key.', 'boltchat-ai' ) } )
		] );
	}

	// Load the widget renderer so previews show Markdown exactly like the site.
	( function () {
		if ( window.BoltChatWidget || ! A.widgetUrl ) {
			return;
		}
		var s = document.createElement( 'script' );
		s.src = A.widgetUrl + 'chat.js?ver=' + A.version;
		document.head.appendChild( s );
	}() );

	/* ---------- Screens ---------- */

	var screens = {};

	screens.dashboard = function ( root ) {
		var range = 30;
		function load() {
			clear( root ).appendChild( h( 'p', { class: 'bc-loading', text: __( 'Loading…', 'boltchat-ai' ) } ) );
			api( 'admin/dashboard?range=' + range ).then( function ( d ) {
				clear( root );
				var s = d.setup;
				if ( ! s.complete && A.canManage ) {
					var steps = [
						[ s.checks.key, __( 'Add your Gemini API key', 'boltchat-ai' ), 'boltchat-providers' ],
						[ s.checks.tested, __( 'Test the connection', 'boltchat-ai' ), 'boltchat-providers' ],
						[ s.checks.knowledge, __( 'Import your site content', 'boltchat-ai' ), 'boltchat-knowledge' ],
						[ s.checks.enabled, __( 'Switch the chat on (admins-only preview)', 'boltchat-ai' ), 'boltchat-appearance' ],
						[ s.checks.public, __( 'Make it public', 'boltchat-ai' ), 'boltchat-appearance' ]
					];
					root.appendChild( card( __( 'Finish setting up', 'boltchat-ai' ), h( 'div', {}, [
						h( 'ol', { class: 'bc-checklist' }, steps.map( function ( st ) {
							return h( 'li', { class: st[ 0 ] ? 'done' : '' }, [ h( 'span', { class: 'bc-tick', 'aria-hidden': 'true', text: st[ 0 ] ? '✓' : '' } ), h( 'a', { href: screenUrl( st[ 2 ] ), text: st[ 1 ] } ), st[ 0 ] ? h( 'span', { class: 'sr', text: ' (' + __( 'done', 'boltchat-ai' ) + ')' } ) : null ] );
						} ) ),
						h( 'p', {}, [ h( 'a', { class: 'bc-btn primary', href: screenUrl( 'boltchat-setup' ), text: __( 'Open the setup wizard', 'boltchat-ai' ) } ) ] )
					] ), 'bc-setup' ) );
				}

				if ( A.canManage && ! d.sources.indexed ) {
					var crawlBtn = btn( d.sources.pending ? __( 'Run indexing now', 'boltchat-ai' ) : __( 'Index my site now', 'boltchat-ai' ), function () {
						busy( crawlBtn, ( d.sources.pending ? Promise.resolve() : api( 'admin/crawl', { method: 'POST', data: { mode: 'posts' } } ).catch( function () {} ) ).then( function () {
							return api( 'admin/jobs/run', { method: 'POST' } );
						} ).then( function ( r ) {
							toast( __( 'Indexing is running. Refresh in a minute to see your sources.', 'boltchat-ai' ) );
							return r;
						} ) ).catch( function ( e ) {
							toast( errText( e ), 'error' );
						} );
					}, 'primary' );
					root.appendChild( h( 'div', { class: 'bc-warnmsg' }, [
						h( 'strong', { text: __( 'Your knowledge base is empty, so the bot cannot answer anything yet.', 'boltchat-ai' ) } ),
						' ',
						d.sources.pending ? __( 'Your pages are queued for indexing.', 'boltchat-ai' ) : __( 'Index your pages, posts and products so it has something to answer from.', 'boltchat-ai' ),
						h( 'div', { class: 'bc-actions' }, [ crawlBtn, h( 'a', { class: 'bc-btn secondary', href: screenUrl( 'boltchat-knowledge' ), text: __( 'Open Knowledge Base', 'boltchat-ai' ) } ) ] )
					] ) );
				}

				var head = h( 'div', { class: 'bc-row bc-between' }, [
					h( 'p', { class: 'bc-help', text: __( 'Costs are estimates. Your Google invoice is authoritative.', 'boltchat-ai' ) } ),
					select( range, [ [ 7, __( 'Last 7 days', 'boltchat-ai' ) ], [ 30, __( 'Last 30 days', 'boltchat-ai' ) ], [ 90, __( 'Last 90 days', 'boltchat-ai' ) ] ], { 'aria-label': __( 'Date range', 'boltchat-ai' ), onchange: function ( e ) {
						range = parseInt( e.target.value, 10 );
						load();
					} } )
				] );
				root.appendChild( head );
				var fbTotal = d.feedback.up + d.feedback.down;
				var tiles = [
					[ __( 'Conversations', 'boltchat-ai' ), num( d.conversations ) ],
					[ __( 'Visitor messages', 'boltchat-ai' ), num( d.messages ) ],
					[ __( 'AI responses', 'boltchat-ai' ), num( d.ai_responses ) ],
					[ __( 'Unanswered', 'boltchat-ai' ), num( d.unanswered ), d.unanswered ? 'warn' : '' ],
					[ __( 'Helpful rating', 'boltchat-ai' ), fbTotal ? Math.round( 100 * d.feedback.up / fbTotal ) + '%' : '—', '', fbTotal ? num( d.feedback.up ) + ' 👍 · ' + num( d.feedback.down ) + ' 👎' : '' ],
					[ __( 'Indexed sources', 'boltchat-ai' ), num( d.sources.indexed ), '', d.sources.pending ? num( d.sources.pending ) + ' ' + __( 'pending', 'boltchat-ai' ) : '' ],
					[ __( 'Indexing errors', 'boltchat-ai' ), num( d.sources.failed ), d.sources.failed ? 'bad' : '' ],
					[ __( 'Provider', 'boltchat-ai' ), h( 'span', {}, badge( d.provider.status ) ), '', d.provider.model ],
					[ __( 'Tokens', 'boltchat-ai' ), num( d.tokens.input + d.tokens.output ), '', num( d.tokens.input ) + ' in · ' + num( d.tokens.output ) + ' out' ],
					[ __( 'Estimated cost', 'boltchat-ai' ), money( d.estimated_cost_usd ) ]
				];
				root.appendChild( h( 'div', { class: 'bc-tiles' }, tiles.map( function ( t ) {
					return h( 'div', { class: 'bc-tile ' + ( t[ 2 ] || '' ) }, [ h( 'div', { class: 'bc-tile-label', text: t[ 0 ] } ), h( 'div', { class: 'bc-tile-value' }, t[ 1 ] ), t[ 3 ] ? h( 'div', { class: 'bc-tile-sub', text: t[ 3 ] } ) : null ] );
				} ) ) );

				if ( d.jobs && d.jobs.overdue_seconds > 600 ) {
					root.appendChild( h( 'div', { class: 'notice notice-warning inline' }, h( 'p', {}, [ __( 'Background jobs are overdue. WP-Cron may not be running often enough on this site.', 'boltchat-ai' ) + ' ', h( 'a', { href: screenUrl( 'boltchat-help', '#cron' ), text: __( 'Set up a real cron', 'boltchat-ai' ) } ) ] ) ) );
				}

				var grid = h( 'div', { class: 'bc-grid2' } );
				grid.appendChild( card( __( 'Recent unanswered questions', 'boltchat-ai' ), d.recent_unanswered.length ? h( 'ul', { class: 'bc-list' }, d.recent_unanswered.map( function ( q ) {
					return h( 'li', {}, [
						h( 'div', { text: q.text } ),
						h( 'div', { class: 'bc-row' }, [
							h( 'span', { class: 'bc-help', text: dt( q.created_at ) } ),
							A.canManage ? h( 'a', { href: screenUrl( 'boltchat-knowledge', '&tab=add&faq=' + encodeURIComponent( q.text ) ), text: __( 'Add FAQ', 'boltchat-ai' ) } ) : null,
							h( 'a', { href: screenUrl( 'boltchat-conversations', '&id=' + q.conversation_id ), text: __( 'View chat', 'boltchat-ai' ) } )
						] )
					] );
				} ) ) : h( 'p', { class: 'bc-empty', text: __( 'No unanswered questions in this period.', 'boltchat-ai' ) } ) ) );
				if ( A.canManage ) {
					grid.appendChild( card( __( 'Test your chatbot', 'boltchat-ai' ), previewPanel() ) );
				}
				root.appendChild( grid );
			} ).catch( function ( e ) {
				clear( root ).appendChild( h( 'div', { class: 'notice notice-error inline' }, h( 'p', { text: errText( e ) } ) ) );
			} );
		}
		load();
	};

	screens.conversations = function ( root ) {
		var state = { page: 1, search: '', status: '', rating: '', unanswered: false, from: '', to: '' };
		var selected = {};
		function detail( id ) {
			clear( root ).appendChild( h( 'p', { class: 'bc-loading', text: __( 'Loading…', 'boltchat-ai' ) } ) );
			api( 'admin/conversations/' + id ).then( function ( c ) {
				clear( root );
				root.appendChild( h( 'p', {}, h( 'a', { href: screenUrl( 'boltchat-conversations' ), text: '← ' + __( 'All conversations', 'boltchat-ai' ), onclick: function ( e ) {
					e.preventDefault();
					history.replaceState( null, '', screenUrl( 'boltchat-conversations' ) );
					list();
				} } ) ) );
				var meta = h( 'dl', { class: 'bc-meta' }, [
					h( 'dt', { text: __( 'Visitor', 'boltchat-ai' ) } ), h( 'dd', { text: c.visitor } ),
					h( 'dt', { text: __( 'Started', 'boltchat-ai' ) } ), h( 'dd', { text: dt( c.created_at ) } ),
					h( 'dt', { text: __( 'Page', 'boltchat-ai' ) } ), h( 'dd', {}, c.page_url ? h( 'a', { href: c.page_url, target: '_blank', rel: 'noopener', text: c.page_url } ) : '—' ),
					h( 'dt', { text: __( 'Status', 'boltchat-ai' ) } ), h( 'dd', {}, badge( c.status ) ),
					h( 'dt', { text: __( 'Tokens', 'boltchat-ai' ) } ), h( 'dd', { text: num( c.usage.input_tokens ) + ' in · ' + num( c.usage.output_tokens ) + ' out · ' + money( c.usage.estimated_cost_usd ) } )
				] );
				var transcript = h( 'div', { class: 'bc-transcript' }, c.messages.filter( function ( m ) {
					return m.role !== 'system_note' || m.error_code;
				} ).map( function ( m ) {
					if ( m.role === 'system_note' ) {
						return h( 'div', { class: 'bc-note', text: __( 'Error:', 'boltchat-ai' ) + ' ' + m.error_code } );
					}
					return h( 'div', { class: 'bc-bubble ' + ( m.role === 'user' ? 'me' : 'bot' ) }, [
						h( 'div', { class: 'bc-pre', text: m.content } ),
						m.citations && m.citations.length ? h( 'div', { class: 'bc-srcs' }, m.citations.map( function ( s ) {
							return s.url ? h( 'a', { href: s.url, target: '_blank', rel: 'noopener', class: 'bc-src', text: s.title } ) : h( 'span', { class: 'bc-src', text: s.title } );
						} ) ) : null,
						h( 'div', { class: 'bc-help' }, [
							dt( m.created_at ),
							m.role === 'assistant' && m.answered === false ? ' · ' + __( 'unanswered', 'boltchat-ai' ) : '',
							m.rating === 1 ? ' · 👍' : m.rating === -1 ? ' · 👎' + ( m.comment ? ' “' + m.comment + '”' : '' ) : ''
						] )
					] );
				} ) );
				root.appendChild( h( 'div', { class: 'bc-grid-detail' }, [
					card( c.title || __( 'Conversation', 'boltchat-ai' ), transcript ),
					card( __( 'Details', 'boltchat-ai' ), h( 'div', {}, [ meta, A.canManage ? btn( __( 'Delete conversation', 'boltchat-ai' ), function () {
						if ( ! window.confirm( __( 'Delete this conversation permanently?', 'boltchat-ai' ) ) ) {
							return;
						}
						api( 'admin/conversations/' + c.id, { method: 'DELETE' } ).then( function () {
							toast( __( 'Conversation deleted.', 'boltchat-ai' ) );
							list();
						} );
					}, 'danger' ) : null ] ) )
				] ) );
			} ).catch( function ( e ) {
				clear( root ).appendChild( h( 'div', { class: 'notice notice-error inline' }, h( 'p', { text: errText( e ) } ) ) );
			} );
		}
		function list() {
			selected = {};
			var search = input( state.search, { type: 'search', placeholder: __( 'Search messages…', 'boltchat-ai' ), 'aria-label': __( 'Search', 'boltchat-ai' ) } );
			var status = select( state.status, [ [ '', __( 'Any status', 'boltchat-ai' ) ], [ 'open', 'Open' ], [ 'closed', 'Closed' ], [ 'flagged', 'Flagged' ] ], { 'aria-label': __( 'Status', 'boltchat-ai' ) } );
			var rating = select( state.rating, [ [ '', __( 'Any rating', 'boltchat-ai' ) ], [ '1', '👍 ' + __( 'Helpful', 'boltchat-ai' ) ], [ '-1', '👎 ' + __( 'Not helpful', 'boltchat-ai' ) ] ], { 'aria-label': __( 'Rating', 'boltchat-ai' ) } );
			var un = checkbox( state.unanswered );
			var from = input( state.from, { type: 'date', 'aria-label': __( 'From', 'boltchat-ai' ) } );
			var to = input( state.to, { type: 'date', 'aria-label': __( 'To', 'boltchat-ai' ) } );
			var results = h( 'div' );
			var form = h( 'form', { class: 'bc-filters', onsubmit: function ( e ) {
				e.preventDefault();
				state = { page: 1, search: search.value, status: status.value, rating: rating.value, unanswered: un.checked, from: from.value, to: to.value };
				fetchRows();
			} }, [ search, status, rating, from, to, h( 'label', { class: 'bc-inline' }, [ un, ' ' + __( 'Unanswered only', 'boltchat-ai' ) ] ), btn( __( 'Filter', 'boltchat-ai' ), null, 'secondary', { type: 'submit' } ) ] );
			clear( root );
			root.appendChild( card( null, h( 'div', {}, [ form, results ] ) ) );
			function fetchRows() {
				clear( results ).appendChild( h( 'p', { class: 'bc-loading', text: __( 'Loading…', 'boltchat-ai' ) } ) );
				apiWithTotal( 'admin/conversations?' + query( { page: state.page, per_page: 20, search: state.search, status: state.status, rating: state.rating, unanswered: state.unanswered ? 1 : '', from: state.from, to: state.to } ) ).then( function ( r ) {
					clear( results );
					results.appendChild( h( 'p', { class: 'bc-help', text: num( r.total ) + ' ' + __( 'conversations', 'boltchat-ai' ) } ) );
					var rows = r.data.map( function ( c ) {
						var cb = checkbox( false );
						cb.setAttribute( 'aria-label', __( 'Select', 'boltchat-ai' ) );
						cb.addEventListener( 'change', function () {
							selected[ c.id ] = cb.checked;
						} );
						return [
							A.canManage ? cb : '',
							h( 'a', { href: screenUrl( 'boltchat-conversations', '&id=' + c.id ), text: c.title || __( '(untitled)', 'boltchat-ai' ), onclick: function ( e ) {
								e.preventDefault();
								history.replaceState( null, '', screenUrl( 'boltchat-conversations', '&id=' + c.id ) );
								detail( c.id );
							} } ),
							c.visitor.label,
							String( c.message_count ),
							h( 'span', {}, [ badge( c.status ), c.unanswered ? h( 'span', { class: 'bc-badge warn', text: c.unanswered + ' ' + __( 'unanswered', 'boltchat-ai' ) } ) : null ] ),
							( c.feedback.up ? '👍' + c.feedback.up + ' ' : '' ) + ( c.feedback.down ? '👎' + c.feedback.down : '' ) || '—',
							dt( c.updated_at )
						];
					} );
					results.appendChild( table( [ '', __( 'Title', 'boltchat-ai' ), __( 'Visitor', 'boltchat-ai' ), __( 'Messages', 'boltchat-ai' ), __( 'Status', 'boltchat-ai' ), __( 'Feedback', 'boltchat-ai' ), __( 'Last activity', 'boltchat-ai' ) ], rows, __( 'No conversations yet. They appear here as soon as visitors use the chat.', 'boltchat-ai' ) ) );
					if ( A.canManage && rows.length ) {
						results.appendChild( btn( __( 'Delete selected', 'boltchat-ai' ), function () {
							var ids = Object.keys( selected ).filter( function ( k ) {
								return selected[ k ];
							} );
							if ( ! ids.length || ! window.confirm( __( 'Delete the selected conversations permanently?', 'boltchat-ai' ) ) ) {
								return;
							}
							api( 'admin/conversations/bulk-delete', { method: 'POST', data: { ids: ids } } ).then( function ( d ) {
								toast( d.deleted + ' ' + __( 'deleted', 'boltchat-ai' ) );
								fetchRows();
							} );
						}, 'danger small' ) );
					}
					var p = pager( state.page, r.pages, function ( n ) {
						state.page = n;
						fetchRows();
					} );
					if ( p ) {
						results.appendChild( p );
					}
				} ).catch( function ( e ) {
					clear( results ).appendChild( h( 'p', { class: 'bc-error', text: errText( e ) } ) );
				} );
			}
			fetchRows();
		}
		if ( param( 'id' ) ) {
			detail( parseInt( param( 'id' ), 10 ) );
		} else {
			list();
		}
	};

	screens.knowledge = function ( root ) {
		var tab = param( 'tab' ) || 'sources';
		var settings = null;
		function render() {
			clear( root );
			root.appendChild( tabs( [ [ 'sources', __( 'Sources', 'boltchat-ai' ) ], [ 'add', __( 'Add content', 'boltchat-ai' ) ], [ 'rules', __( 'Crawl rules', 'boltchat-ai' ) ], [ 'jobs', __( 'Jobs', 'boltchat-ai' ) ] ], tab, function ( t ) {
				tab = t;
				history.replaceState( null, '', screenUrl( 'boltchat-knowledge', '&tab=' + t ) );
				render();
			} ) );
			var body = h( 'div', { class: 'bc-tabbody' } );
			root.appendChild( body );
			( { sources: sources, add: add, rules: rules, jobs: jobs } )[ tab ]( body );
		}

		function sources( body ) {
			var st = { page: 1, status: param( 'status' ) || '', type: '', search: '' };
			var counts = h( 'div', { class: 'bc-counts' } );
			var results = h( 'div' );
			var search = input( '', { type: 'search', placeholder: __( 'Search title or URL…', 'boltchat-ai' ), 'aria-label': __( 'Search', 'boltchat-ai' ) } );
			var status = select( st.status, [ [ '', __( 'Any status', 'boltchat-ai' ) ], [ 'indexed', 'Indexed' ], [ 'pending', 'Pending' ], [ 'indexing', 'Indexing' ], [ 'failed', 'Failed' ], [ 'excluded', 'Excluded' ] ], { 'aria-label': __( 'Status', 'boltchat-ai' ) } );
			var type = select( '', [ [ '', __( 'Any type', 'boltchat-ai' ) ], [ 'wp_post', 'Page / post' ], [ 'url', 'URL' ], [ 'faq', 'FAQ' ], [ 'text', 'Text' ], [ 'policy', 'Policy' ], [ 'file_txt', 'TXT file' ], [ 'file_pdf', 'PDF file' ] ], { 'aria-label': __( 'Type', 'boltchat-ai' ) } );
			body.appendChild( card( null, h( 'div', {}, [
				counts,
				h( 'form', { class: 'bc-filters', onsubmit: function ( e ) {
					e.preventDefault();
					st = { page: 1, status: status.value, type: type.value, search: search.value };
					load();
				} }, [ search, status, type, btn( __( 'Filter', 'boltchat-ai' ), null, 'secondary', { type: 'submit' } ),
					btn( __( 'Retry all failed', 'boltchat-ai' ), function ( e ) {
						busy( e.target, api( 'admin/sources/bulk', { method: 'POST', data: { action: 'reindex_failed' } } ) ).then( function ( d ) {
							toast( d.done + ' ' + __( 'queued for re-indexing', 'boltchat-ai' ) );
						} );
					}, 'secondary' ) ] ),
				results
			] ) ) );
			function load() {
				clear( results ).appendChild( h( 'p', { class: 'bc-loading', text: __( 'Loading…', 'boltchat-ai' ) } ) );
				apiWithTotal( 'admin/sources?' + query( { page: st.page, per_page: 25, status: st.status, type: st.type, search: st.search } ) ).then( function ( r ) {
					clear( counts );
					Object.keys( r.data.counts ).forEach( function ( k ) {
						counts.appendChild( h( 'span', {}, [ badge( k ), ' ' + num( r.data.counts[ k ] ) ] ) );
					} );
					clear( results );
					var rows = r.data.rows.map( function ( s ) {
						var actions = h( 'div', { class: 'bc-actions' }, [
							btn( __( 'Re-index', 'boltchat-ai' ), function ( e ) {
								busy( e.target, api( 'admin/sources/' + s.id + '/reindex', { method: 'POST' } ) ).then( function () {
									toast( __( 'Queued for re-indexing.', 'boltchat-ai' ) );
								} );
							}, 'link' ),
							s.status !== 'excluded' ? btn( __( 'Exclude', 'boltchat-ai' ), function ( e ) {
								busy( e.target, api( 'admin/sources/' + s.id + '/exclude', { method: 'POST' } ) ).then( load );
							}, 'link' ) : null,
							[ 'faq', 'text', 'policy' ].indexOf( s.type ) > -1 ? btn( __( 'Edit', 'boltchat-ai' ), function () {
								editManual( s.id );
							}, 'link' ) : null,
							btn( __( 'Delete', 'boltchat-ai' ), function ( e ) {
								if ( ! window.confirm( __( 'Delete this source and its indexed text?', 'boltchat-ai' ) ) ) {
									return;
								}
								busy( e.target, api( 'admin/sources/' + s.id, { method: 'DELETE' } ) ).then( load );
							}, 'link danger' )
						] );
						return [
							h( 'div', {}, [ h( 'strong', { text: s.title } ), s.url ? h( 'div', {}, h( 'a', { href: s.url, target: '_blank', rel: 'noopener', class: 'bc-url', text: s.url } ) ) : null ] ),
							s.type.replace( '_', ' ' ),
							h( 'div', {}, [ badge( s.status ), s.error_message ? h( 'div', { class: 'bc-help', text: s.error_message } ) : null ] ),
							String( s.chunk_count ),
							String( s.hits ),
							dt( s.last_indexed_at ),
							actions
						];
					} );
					results.appendChild( table( [ __( 'Title', 'boltchat-ai' ), __( 'Type', 'boltchat-ai' ), __( 'Status', 'boltchat-ai' ), __( 'Chunks', 'boltchat-ai' ), __( 'Cited', 'boltchat-ai' ), __( 'Last indexed', 'boltchat-ai' ), '' ], rows, __( 'No sources yet. Use “Add content” to import your pages, posts and products.', 'boltchat-ai' ) ) );
					var p = pager( st.page, r.pages, function ( n ) {
						st.page = n;
						load();
					} );
					if ( p ) {
						results.appendChild( p );
					}
				} ).catch( function ( e ) {
					clear( results ).appendChild( h( 'p', { class: 'bc-error', text: errText( e ) } ) );
				} );
			}
			function editManual( id ) {
				api( 'admin/sources/' + id ).then( function ( s ) {
					var t = input( s.title );
					var b = textarea( s.body, { rows: 8 } );
					var box = card( __( 'Edit entry', 'boltchat-ai' ), h( 'div', {}, [
						field( __( 'Title / question', 'boltchat-ai' ), t ),
						field( __( 'Text / answer', 'boltchat-ai' ), b ),
						h( 'div', { class: 'bc-row' }, [
							btn( __( 'Save and re-index', 'boltchat-ai' ), function ( e ) {
								busy( e.target, api( 'admin/sources/' + id, { method: 'PUT', data: { title: t.value, body: b.value } } ) ).then( function () {
									toast( __( 'Saved.', 'boltchat-ai' ) );
									box.remove();
									load();
								} ).catch( function ( er ) {
									toast( errText( er ), 'bad' );
								} );
							}, 'primary' ),
							btn( __( 'Cancel', 'boltchat-ai' ), function () {
								box.remove();
							}, 'secondary' )
						] )
					] ) );
					body.insertBefore( box, body.firstChild );
					t.focus();
				} );
			}
			load();
		}

		function add( body ) {
			// Import site content.
			var types = h( 'div', { class: 'bc-checks' } );
			var chosen = ( settings && settings.knowledge.post_types ) || [ 'page', 'post' ];
			Object.keys( A.postTypes || {} ).forEach( function ( name ) {
				var cb = checkbox( chosen.indexOf( name ) > -1 );
				cb.value = name;
				types.appendChild( h( 'label', { class: 'bc-inline' }, [ cb, ' ' + A.postTypes[ name ] ] ) );
			} );
			var sitemap = input( '', { type: 'url', placeholder: A.homeUrl + 'wp-sitemap.xml' } );
			function crawl( mode, button ) {
				var pts = Array.prototype.filter.call( types.querySelectorAll( 'input' ), function ( c ) {
					return c.checked;
				} ).map( function ( c ) {
					return c.value;
				} );
				busy( button, api( 'admin/crawl', { method: 'POST', data: { mode: mode, post_types: pts, sitemap_url: sitemap.value } } ) ).then( function () {
					toast( __( 'Import started. Progress is on the Jobs tab.', 'boltchat-ai' ) );
					return api( 'admin/settings', { method: 'POST', data: { knowledge: { post_types: pts } } } );
				} ).catch( function ( e ) {
					toast( errText( e ), 'bad' );
				} );
			}
			body.appendChild( card( __( 'Import your website', 'boltchat-ai' ), h( 'div', {}, [
				h( 'p', { class: 'bc-help', text: __( 'Only published, public, non-password content is imported. Members-only (YITH Membership), noindex, cart, checkout and account pages are skipped automatically.', 'boltchat-ai' ) } ),
				field( __( 'Content types', 'boltchat-ai' ), types ),
				h( 'div', { class: 'bc-row' }, [
					btn( __( 'Import selected content', 'boltchat-ai' ), function ( e ) {
						crawl( 'posts', e.target );
					}, 'primary' ),
					btn( __( 'Crawl homepage links', 'boltchat-ai' ), function ( e ) {
						crawl( 'homepage', e.target );
					}, 'secondary' )
				] ),
				field( __( 'Or import from a sitemap', 'boltchat-ai' ), h( 'div', { class: 'bc-row' }, [ sitemap, btn( __( 'Import sitemap', 'boltchat-ai' ), function ( e ) {
					crawl( 'sitemap', e.target );
				}, 'secondary' ) ] ), __( 'Leave empty to use WordPress’s own sitemap. Sitemap indexes are followed two levels deep.', 'boltchat-ai' ) )
			] ) ) );

			// URLs.
			var urls = textarea( '', { rows: 3, placeholder: A.homeUrl + 'pricing/' } );
			body.appendChild( card( __( 'Add specific URLs', 'boltchat-ai' ), h( 'div', {}, [
				field( __( 'One URL per line', 'boltchat-ai' ), urls, __( 'Only this site and the extra hosts allowed in Crawl rules.', 'boltchat-ai' ) ),
				btn( __( 'Add URLs', 'boltchat-ai' ), function ( e ) {
					busy( e.target, api( 'admin/sources', { method: 'POST', data: { type: 'url', url: urls.value } } ) ).then( function ( d ) {
						toast( d.added.length + ' ' + __( 'added', 'boltchat-ai' ) );
						urls.value = '';
					} ).catch( function ( er ) {
						var rej = er && er.rejected ? er.rejected.map( function ( x ) {
							return x.url + ' (' + x.code + ')';
						} ).join( ', ' ) : errText( er );
						toast( __( 'Not added:', 'boltchat-ai' ) + ' ' + rej, 'bad' );
					} );
				}, 'secondary' )
			] ) ) );

			// Manual entry.
			var kind = select( 'faq', [ [ 'faq', __( 'FAQ (question and answer)', 'boltchat-ai' ) ], [ 'text', __( 'Text snippet', 'boltchat-ai' ) ], [ 'policy', __( 'Policy', 'boltchat-ai' ) ] ] );
			var title = input( param( 'faq' ) || '' );
			var text = textarea( '', { rows: 6 } );
			body.appendChild( card( __( 'Write an answer', 'boltchat-ai' ), h( 'div', {}, [
				field( __( 'Type', 'boltchat-ai' ), kind ),
				field( __( 'Question or title', 'boltchat-ai' ), title ),
				field( __( 'Answer or text', 'boltchat-ai' ), text, __( 'FAQs get a ranking boost, so they are the fastest way to fix an unanswered question.', 'boltchat-ai' ) ),
				btn( __( 'Add to knowledge base', 'boltchat-ai' ), function ( e ) {
					busy( e.target, api( 'admin/sources', { method: 'POST', data: { type: kind.value, title: title.value, body: text.value } } ) ).then( function () {
						toast( __( 'Added. It will be searchable in a moment.', 'boltchat-ai' ) );
						title.value = '';
						text.value = '';
						api( 'admin/jobs/run', { method: 'POST' } );
					} ).catch( function ( er ) {
						toast( errText( er ), 'bad' );
					} );
				}, 'primary' )
			] ) ) );
			if ( param( 'faq' ) ) {
				text.focus();
			}

			// Upload.
			var file = h( 'input', { type: 'file', accept: A.pdf ? '.txt,.pdf,text/plain,application/pdf' : '.txt,text/plain', class: 'bc-in' } );
			var ftitle = input( '' );
			body.appendChild( card( __( 'Upload a document', 'boltchat-ai' ), h( 'div', {}, [
				field( A.pdf ? __( 'TXT or PDF, up to 10 MB', 'boltchat-ai' ) : __( 'TXT, up to 10 MB', 'boltchat-ai' ), file, A.pdf ? __( 'PDFs must contain real text (scanned PDFs are not read). Files are stored in a protected folder and never served to visitors.', 'boltchat-ai' ) : null ),
				field( __( 'Title (optional)', 'boltchat-ai' ), ftitle ),
				btn( __( 'Upload', 'boltchat-ai' ), function ( e ) {
					if ( ! file.files.length ) {
						return toast( __( 'Choose a file first.', 'boltchat-ai' ), 'bad' );
					}
					var fd = new window.FormData();
					fd.append( 'file', file.files[ 0 ] );
					fd.append( 'title', ftitle.value );
					busy( e.target, api( 'admin/sources/upload', { method: 'POST', body: fd } ) ).then( function () {
						toast( __( 'Uploaded. Indexing has been queued.', 'boltchat-ai' ) );
						file.value = '';
						ftitle.value = '';
					} ).catch( function ( er ) {
						toast( errText( er ), 'bad' );
					} );
				}, 'secondary' )
			] ) ) );
		}

		function rules( body ) {
			var k = settings.knowledge;
			var f = {
				exclusions: textarea( lines( k.exclusions ), { rows: 5, placeholder: '/members/*' } ),
				extra_hosts: textarea( lines( k.extra_hosts ), { rows: 2, placeholder: 'docs.example.com' } ),
				selectors: textarea( lines( k.selectors ), { rows: 3, placeholder: '.promo-banner' } ),
				synonyms: textarea( lines( k.synonyms ), { rows: 4, placeholder: 'refund: money back, return' } ),
				chunk_tokens: input( k.chunk_tokens, { type: 'number', min: 200, max: 1200 } ),
				chunk_overlap: input( k.chunk_overlap, { type: 'number', min: 0, max: 300 } ),
				max_urls: input( k.max_urls, { type: 'number', min: 10, max: 5000 } ),
				schedule: select( k.schedule, [ [ 'off', __( 'Off', 'boltchat-ai' ) ], [ 'daily', __( 'Daily', 'boltchat-ai' ) ], [ 'weekly', __( 'Weekly', 'boltchat-ai' ) ] ] ),
				respect_robots: checkbox( k.respect_robots )
			};
			body.appendChild( card( __( 'Crawl rules', 'boltchat-ai' ), h( 'div', { class: 'bc-form' }, [
				field( __( 'Excluded paths', 'boltchat-ai' ), f.exclusions, __( 'One per line, * is a wildcard. Built-in exclusions (wp-admin, cart, checkout, my-account, feeds, search) always apply.', 'boltchat-ai' ) ),
				field( __( 'Extra allowed hosts', 'boltchat-ai' ), f.extra_hosts, __( 'Empty by default: only this site is crawled.', 'boltchat-ai' ) ),
				field( __( 'Strip these page elements', 'boltchat-ai' ), f.selectors, __( 'One .class, #id or tag per line. Headers, footers, menus and cookie banners are already removed.', 'boltchat-ai' ) ),
				field( __( 'Synonyms', 'boltchat-ai' ), f.synonyms, __( 'Helps keyword search: “term: alternative, alternative”.', 'boltchat-ai' ) ),
				h( 'div', { class: 'bc-grid3' }, [ field( __( 'Chunk size (tokens)', 'boltchat-ai' ), f.chunk_tokens ), field( __( 'Overlap (tokens)', 'boltchat-ai' ), f.chunk_overlap ), field( __( 'Max URLs per crawl', 'boltchat-ai' ), f.max_urls ) ] ),
				field( __( 'Re-check content automatically', 'boltchat-ai' ), f.schedule ),
				field( __( 'Respect robots.txt', 'boltchat-ai' ), f.respect_robots ),
				btn( __( 'Save rules', 'boltchat-ai' ), function ( e ) {
					busy( e.target, api( 'admin/settings', { method: 'POST', data: { knowledge: {
						exclusions: splitLines( f.exclusions.value ), extra_hosts: splitLines( f.extra_hosts.value ), selectors: splitLines( f.selectors.value ), synonyms: splitLines( f.synonyms.value ),
						chunk_tokens: f.chunk_tokens.value, chunk_overlap: f.chunk_overlap.value, max_urls: f.max_urls.value, schedule: f.schedule.value, respect_robots: f.respect_robots.checked
					} } } ) ).then( function ( s ) {
						settings = s;
						toast( __( 'Saved. Re-index sources for chunk changes to apply.', 'boltchat-ai' ) );
					} ).catch( function ( er ) {
						toast( errText( er ), 'bad' );
					} );
				}, 'primary' )
			] ) ) );
		}

		function jobs( body ) {
			var wrap = h( 'div' );
			var timer = null;
			body.appendChild( card( __( 'Background jobs', 'boltchat-ai' ), h( 'div', {}, [
				h( 'p', { class: 'bc-help', text: __( 'Jobs run every minute through WP-Cron. Keep this tab open and press “Run now” to process them immediately.', 'boltchat-ai' ) } ),
				h( 'div', { class: 'bc-row' }, [
					btn( __( 'Run now', 'boltchat-ai' ), function ( e ) {
						busy( e.target, api( 'admin/jobs/run', { method: 'POST' } ) ).then( function ( d ) {
							toast( d.processed + ' ' + __( 'job(s) processed', 'boltchat-ai' ) );
							load();
						} );
					}, 'primary' ),
					btn( __( 'Cancel crawl', 'boltchat-ai' ), function ( e ) {
						busy( e.target, api( 'admin/jobs/cancel', { method: 'POST', data: { type: 'crawl' } } ) ).then( load );
					}, 'secondary' )
				] ),
				wrap
			] ) ) );
			function load() {
				api( 'admin/jobs' ).then( function ( d ) {
					clear( wrap );
					wrap.appendChild( h( 'p', { class: 'bc-help', text: d.stats.queued + ' ' + __( 'queued', 'boltchat-ai' ) + ' · ' + d.stats.running + ' ' + __( 'running', 'boltchat-ai' ) + ' · ' + d.stats.failed + ' ' + __( 'failed', 'boltchat-ai' ) } ) );
					wrap.appendChild( table( [ '#', __( 'Type', 'boltchat-ai' ), __( 'Status', 'boltchat-ai' ), __( 'Progress', 'boltchat-ai' ), __( 'Error', 'boltchat-ai' ), __( 'Updated', 'boltchat-ai' ) ], d.jobs.map( function ( j ) {
						var total = parseInt( j.progress_total, 10 );
						var done = parseInt( j.progress_done, 10 );
						return [ String( j.id ), j.type.replace( '_', ' ' ), badge( j.status ), total ? h( 'progress', { max: total, value: done, 'aria-label': done + '/' + total } ) : '—', j.last_error || '', dt( j.updated_at ) ];
					} ), __( 'No jobs yet.', 'boltchat-ai' ) ) );
					clearTimeout( timer );
					if ( d.stats.queued || d.stats.running ) {
						timer = setTimeout( function () {
							if ( document.body.contains( wrap ) ) {
								api( 'admin/jobs/run', { method: 'POST' } ).then( load, load );
							}
						}, 4000 );
					}
				} );
			}
			load();
		}

		api( 'admin/settings' ).then( function ( s ) {
			settings = s;
			render();
		} );
	};

	screens.providers = function ( root ) {
		api( 'admin/settings' ).then( function ( s ) {
			clear( root );
			var ai = s.ai;
			var keyBox = h( 'div' );
			function renderKey() {
				clear( keyBox );
				if ( ai.api_key_source === 'wp-config' ) {
					keyBox.appendChild( h( 'p', {}, [ badge( 'connected' ), ' ' + __( 'Key set in wp-config.php', 'boltchat-ai' ) + ' (' + ai.key_constant + ') ••••' + ai.api_key_hint ] ) );
					return;
				}
				var key = input( '', { type: 'password', autocomplete: 'new-password', placeholder: ai.api_key_set ? '••••••••' + ai.api_key_hint : 'AIza…', 'aria-label': __( 'Gemini API key', 'boltchat-ai' ) } );
				keyBox.appendChild( field( __( 'Gemini API key', 'boltchat-ai' ), key, ai.needs_reentry ? __( 'The stored key can no longer be decrypted (the WordPress salts changed). Enter it again.', 'boltchat-ai' ) : __( 'Stored encrypted. Only the last 4 characters are ever shown. For the strongest setup, define BOLTCHAT_GEMINI_API_KEY in wp-config.php instead.', 'boltchat-ai' ) ) );
				keyBox.appendChild( h( 'div', { class: 'bc-row' }, [
					btn( ai.api_key_set ? __( 'Replace key', 'boltchat-ai' ) : __( 'Save key', 'boltchat-ai' ), function ( e ) {
						if ( ! key.value.trim() ) {
							return toast( __( 'Paste a key first.', 'boltchat-ai' ), 'bad' );
						}
						busy( e.target, api( 'admin/settings', { method: 'POST', data: { ai: { api_key: key.value.trim() } } } ) ).then( function ( r ) {
							ai = r.ai;
							toast( __( 'Key saved.', 'boltchat-ai' ) );
							renderKey();
							loadModels();
						} ).catch( function ( er ) {
							toast( errText( er ), 'bad' );
						} );
					}, 'primary' ),
					ai.api_key_set ? btn( __( 'Remove key', 'boltchat-ai' ), function ( e ) {
						if ( ! window.confirm( __( 'Remove the stored API key? The chat stops working until a new key is added.', 'boltchat-ai' ) ) ) {
							return;
						}
						busy( e.target, api( 'admin/settings', { method: 'POST', data: { ai: { remove_api_key: true } } } ) ).then( function ( r ) {
							ai = r.ai;
							renderKey();
						} );
					}, 'danger' ) : null
				] ) );
			}
			renderKey();

			var model = select( ai.model, [ [ ai.model, ai.model ] ], { 'aria-describedby': 'bc-model-help' } );
			var modelHelp = h( 'p', { class: 'bc-help', id: 'bc-model-help', text: __( 'Loaded live from Google. Recommended default: gemini-3.5-flash-lite (lowest cost stable model).', 'boltchat-ai' ) } );
			function loadModels() {
				api( 'admin/provider/models' ).then( function ( d ) {
					if ( ! d.models.length ) {
						modelHelp.textContent = d.message || __( 'Save a key to load the model list.', 'boltchat-ai' );
						return;
					}
					clear( model );
					var found = false;
					d.models.forEach( function ( m ) {
						var o = h( 'option', { value: m.id, text: m.label + ' (' + m.id + ')' } );
						if ( m.id === ai.model ) {
							o.selected = true;
							found = true;
						}
						model.appendChild( o );
					} );
					if ( ! found ) {
						model.insertBefore( h( 'option', { value: ai.model, text: ai.model + ' — ' + __( 'not in your list', 'boltchat-ai' ), selected: true } ), model.firstChild );
					}
				} );
			}
			var f = {
				temperature: input( ai.temperature, { type: 'number', step: '0.1', min: 0, max: 2 } ),
				max_output_tokens: input( ai.max_output_tokens, { type: 'number', min: 64, max: 8192 } ),
				timeout: input( ai.timeout, { type: 'number', min: 5, max: 60 } ),
				thinking_level: select( ai.thinking_level, [ [ '', __( 'Model default', 'boltchat-ai' ) ], [ 'minimal', 'Minimal' ], [ 'low', 'Low (recommended)' ], [ 'medium', 'Medium' ], [ 'high', 'High' ] ] )
			};
			var testOut = h( 'div', { 'aria-live': 'polite' } );
			root.appendChild( h( 'div', { class: 'bc-grid-detail' }, [
				card( __( 'Google Gemini', 'boltchat-ai' ), h( 'div', { class: 'bc-form' }, [
					field( __( 'Provider', 'boltchat-ai' ), select( 'gemini', [ [ 'gemini', 'Google Gemini' ], [ 'openai', 'OpenAI — coming later' ], [ 'anthropic', 'Anthropic — coming later' ], [ 'openrouter', 'OpenRouter — coming later' ] ], { disabled: true } ) ),
					keyBox,
					field( __( 'Model', 'boltchat-ai' ), model ),
					modelHelp,
					h( 'div', { class: 'bc-grid3' }, [
						field( __( 'Temperature', 'boltchat-ai' ), f.temperature, __( 'Google recommends 1.0 for Gemini 3 models.', 'boltchat-ai' ) ),
						field( __( 'Max output tokens', 'boltchat-ai' ), f.max_output_tokens, __( 'Includes thinking tokens.', 'boltchat-ai' ) ),
						field( __( 'Timeout (seconds)', 'boltchat-ai' ), f.timeout )
					] ),
					field( __( 'Thinking level', 'boltchat-ai' ), f.thinking_level, __( 'Lower is faster and cheaper. Ignored by models that do not support it.', 'boltchat-ai' ) ),
					h( 'div', { class: 'bc-row' }, [
						btn( __( 'Save settings', 'boltchat-ai' ), function ( e ) {
							busy( e.target, api( 'admin/settings', { method: 'POST', data: { ai: { model: model.value, temperature: f.temperature.value, max_output_tokens: f.max_output_tokens.value, timeout: f.timeout.value, thinking_level: f.thinking_level.value } } } ) ).then( function ( r ) {
								ai = r.ai;
								toast( __( 'Saved.', 'boltchat-ai' ) );
							} );
						}, 'primary' ),
						btn( __( 'Test connection', 'boltchat-ai' ), function ( e ) {
							clear( testOut );
							busy( e.target, api( 'admin/provider/test', { method: 'POST', data: { model: model.value } } ) ).then( function ( r ) {
								testOut.appendChild( r.ok ? h( 'p', { class: 'bc-okmsg', text: '✓ ' + __( 'Connected.', 'boltchat-ai' ) + ' ' + model.value + ' ' + __( 'answered in', 'boltchat-ai' ) + ' ' + r.latency_ms + ' ms.' } ) : h( 'p', { class: 'bc-error', text: r.message || r.code } ) );
							} ).catch( function ( er ) {
								testOut.appendChild( h( 'p', { class: 'bc-error', text: errText( er ) } ) );
							} );
						}, 'secondary' )
					] ),
					testOut
				] ) ),
				card( __( 'Data and cost', 'boltchat-ai' ), h( 'div', {}, [
					h( 'p', { text: __( 'For each message, BoltChat sends Google the system instructions, matching excerpts from your site, the last few turns of that conversation and the new message. It never sends visitor IP addresses, emails or account details.', 'boltchat-ai' ) } ),
					h( 'p', { class: 'bc-warnmsg', text: __( 'Use a billing-enabled key on a live site: Google states that free-tier prompts may be used to improve its products.', 'boltchat-ai' ) } ),
					pricingEditor( s.pricing )
				] ) )
			] ) );
			loadModels();
		} );
	};

	function pricingEditor( pricing ) {
		var models = pricing.models || {};
		var rows = h( 'tbody' );
		function addRow( key, p ) {
			rows.appendChild( h( 'tr', {}, [
				h( 'td', {}, input( key, { 'aria-label': __( 'provider/model', 'boltchat-ai' ), class: 'bc-in k' } ) ),
				h( 'td', {}, input( p.input, { type: 'number', step: '0.01', min: 0, class: 'bc-in i', 'aria-label': __( 'Input price', 'boltchat-ai' ) } ) ),
				h( 'td', {}, input( p.output, { type: 'number', step: '0.01', min: 0, class: 'bc-in o', 'aria-label': __( 'Output price', 'boltchat-ai' ) } ) )
			] ) );
		}
		Object.keys( models ).forEach( function ( k ) {
			addRow( k, models[ k ] );
		} );
		var asOf = input( pricing.as_of, { type: 'date' } );
		return h( 'div', {}, [
			h( 'h3', { class: 'bc-h3', text: __( 'Prices (USD per 1M tokens)', 'boltchat-ai' ) } ),
			h( 'div', { class: 'bc-table-wrap' }, h( 'table', { class: 'bc-table' }, [ h( 'thead', {}, h( 'tr', {}, [ h( 'th', { text: __( 'Model', 'boltchat-ai' ) } ), h( 'th', { text: __( 'Input', 'boltchat-ai' ) } ), h( 'th', { text: __( 'Output', 'boltchat-ai' ) } ) ] ) ), rows ] ) ),
			field( __( 'Prices as of', 'boltchat-ai' ), asOf, __( 'Gemini Flash prices change on 1 January 2027: update them here.', 'boltchat-ai' ) ),
			h( 'div', { class: 'bc-row' }, [
				btn( __( 'Add model', 'boltchat-ai' ), function () {
					addRow( 'gemini/', { input: 0, output: 0 } );
				}, 'secondary' ),
				btn( __( 'Save prices', 'boltchat-ai' ), function ( e ) {
					var out = {};
					Array.prototype.forEach.call( rows.children, function ( tr ) {
						var k = tr.querySelector( '.k' ).value.trim();
						if ( k ) {
							out[ k ] = { input: tr.querySelector( '.i' ).value, output: tr.querySelector( '.o' ).value };
						}
					} );
					busy( e.target, api( 'admin/settings', { method: 'POST', data: { pricing: { as_of: asOf.value, models: out } } } ) ).then( function () {
						toast( __( 'Prices saved.', 'boltchat-ai' ) );
					} );
				}, 'primary' )
			] )
		] );
	}

	screens.appearance = function ( root ) {
		api( 'admin/settings' ).then( function ( s ) {
			clear( root );
			var w = s.widget;
			var a = w.appearance;
			var f = {
				enabled: checkbox( w.enabled ),
				visibility: select( w.visibility, [ [ 'admins', __( 'Administrators only (preview)', 'boltchat-ai' ) ], [ 'everyone', __( 'Everyone', 'boltchat-ai' ) ] ] ),
				name: input( a.name, { maxlength: 40 } ),
				welcome: textarea( a.welcome, { rows: 2, maxlength: 300 } ),
				intro: textarea( a.intro, { rows: 2, maxlength: 300 } ),
				primary: input( a.primary, { type: 'color' } ),
				accent: input( a.accent, { type: 'color' } ),
				ink: input( a.ink, { type: 'color' } ),
				position: select( a.position, [ [ 'right', __( 'Bottom right', 'boltchat-ai' ) ], [ 'left', __( 'Bottom left', 'boltchat-ai' ) ] ] ),
				size: select( a.size, [ [ 'small', __( 'Small', 'boltchat-ai' ) ], [ 'medium', __( 'Medium', 'boltchat-ai' ) ], [ 'large', __( 'Large', 'boltchat-ai' ) ] ] ),
				radius: input( a.radius, { type: 'range', min: 0, max: 28 } ),
				launcher_icon: select( a.launcher_icon, [ [ 'sparkle', __( 'BoltChat logo', 'boltchat-ai' ) ], [ 'chat', __( 'Chat bubble', 'boltchat-ai' ) ], [ 'question', __( 'Question mark', 'boltchat-ai' ) ] ] ),
				header: select( a.header, [ [ 'solid', __( 'Dark', 'boltchat-ai' ) ], [ 'light', __( 'Light', 'boltchat-ai' ) ] ] ),
				suggested: textarea( lines( a.suggested ), { rows: 4, placeholder: __( 'What do you sell?', 'boltchat-ai' ) } ),
				powered_by: checkbox( a.powered_by ),
				mode: select( w.display.mode, [ [ 'all', __( 'All pages', 'boltchat-ai' ) ], [ 'include', __( 'Only these pages', 'boltchat-ai' ) ], [ 'exclude', __( 'All pages except these', 'boltchat-ai' ) ] ] ),
				paths: textarea( lines( w.display.paths ), { rows: 3, placeholder: '/shop/*' } ),
				hide_logged_in: checkbox( w.display.hide_logged_in )
			};
			var avatarId = a.avatar_id;
			var avatarBtn = btn( avatarId ? __( 'Change avatar', 'boltchat-ai' ) : __( 'Choose avatar', 'boltchat-ai' ), function () {
				if ( ! window.wp || ! window.wp.media ) {
					return;
				}
				var frame = window.wp.media( { title: __( 'Chat avatar', 'boltchat-ai' ), library: { type: 'image' }, multiple: false } );
				frame.on( 'select', function () {
					var att = frame.state().get( 'selection' ).first().toJSON();
					avatarId = att.id;
					preview.avatar = ( att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url );
					update();
				} );
				frame.open();
			}, 'secondary' );
			var preview = { avatar: s.widget && A.config ? A.config.avatar_url : '' };
			var contrast = h( 'p', { class: 'bc-help', 'aria-live': 'polite' } );
			var pv = h( 'div', { class: 'bc-pv' } );

			function lum( hex ) {
				var c = hex.replace( '#', '' );
				if ( c.length === 3 ) {
					c = c.split( '' ).map( function ( x ) {
						return x + x;
					} ).join( '' );
				}
				return [ 0, 2, 4 ].map( function ( i ) {
					var v = parseInt( c.substr( i, 2 ), 16 ) / 255;
					return v <= 0.03928 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 );
				} ).reduce( function ( acc, v, i ) {
					return acc + v * [ 0.2126, 0.7152, 0.0722 ][ i ];
				}, 0 );
			}
			function ratio( a1, b1 ) {
				var l1 = lum( a1 );
				var l2 = lum( b1 );
				return ( Math.max( l1, l2 ) + 0.05 ) / ( Math.min( l1, l2 ) + 0.05 );
			}
			function update() {
				var r1 = ratio( f.primary.value, '#ffffff' );
				var r2 = ratio( f.accent.value, f.ink.value );
				contrast.textContent = __( 'Contrast:', 'boltchat-ai' ) + ' ' + __( 'white on brand', 'boltchat-ai' ) + ' ' + r1.toFixed( 1 ) + ':1 ' + ( r1 >= 4.5 ? '✓' : '✗ ' + __( 'below 4.5:1', 'boltchat-ai' ) ) + ' · ' + __( 'send button', 'boltchat-ai' ) + ' ' + r2.toFixed( 1 ) + ':1 ' + ( r2 >= 3 ? '✓' : '✗ ' + __( 'below 3:1', 'boltchat-ai' ) );
				contrast.className = 'bc-help' + ( r1 < 4.5 || r2 < 3 ? ' bc-error' : '' );
				pv.style.setProperty( '--p', f.primary.value );
				pv.style.setProperty( '--a', f.accent.value );
				pv.style.setProperty( '--i', f.ink.value );
				pv.style.setProperty( '--r', f.radius.value + 'px' );
				clear( pv );
				var qs = splitLines( f.suggested.value ).slice( 0, 6 );
				var win = h( 'div', { class: 'bc-pv-win ' + f.size.value + ( f.header.value === 'light' ? ' light' : '' ) }, [
					h( 'div', { class: 'bc-pv-hd' }, [
						h( 'div', { class: 'bc-pv-av' }, preview.avatar ? h( 'img', { src: preview.avatar, alt: '' } ) : '⚡' ),
						h( 'div', {}, [ h( 'strong', { text: f.name.value || 'Bolt' } ), h( 'div', { class: 'bc-pv-st', text: __( 'Website assistant · online', 'boltchat-ai' ) } ) ] )
					] ),
					h( 'div', { class: 'bc-pv-body' }, [
						h( 'div', { class: 'bc-pv-card' }, [ h( 'strong', { text: f.welcome.value } ), h( 'p', { text: f.intro.value } ) ] ),
						qs.map( function ( q ) {
							return h( 'div', { class: 'bc-pv-chip', text: q } );
						} ).reduce( function ( frag, n ) {
							frag.appendChild( n );
							return frag;
						}, document.createDocumentFragment() ),
						h( 'div', { class: 'bc-pv-me', text: __( 'Do you offer refunds?', 'boltchat-ai' ) } ),
						h( 'div', { class: 'bc-pv-bot', text: __( 'Answers appear here with source links.', 'boltchat-ai' ) } )
					] ),
					h( 'div', { class: 'bc-pv-comp' }, [ h( 'span', { text: __( 'Ask a question…', 'boltchat-ai' ) } ), h( 'span', { class: 'bc-pv-send', 'aria-hidden': 'true', text: '↑' } ) ] ),
					f.powered_by.checked ? h( 'div', { class: 'bc-pv-foot', text: __( 'Powered by BoltChat', 'boltchat-ai' ) } ) : null
				] );
				pv.appendChild( win );
				pv.appendChild( h( 'div', { class: 'bc-pv-launch ' + f.position.value, 'aria-hidden': 'true', text: '⚡' } ) );
			}
			Object.keys( f ).forEach( function ( k ) {
				f[ k ].addEventListener( 'input', update );
				f[ k ].addEventListener( 'change', update );
			} );
			function save( e ) {
				busy( e.target, api( 'admin/settings', { method: 'POST', data: { widget: {
					enabled: f.enabled.checked,
					visibility: f.visibility.value,
					display: { mode: f.mode.value, paths: splitLines( f.paths.value ), hide_logged_in: f.hide_logged_in.checked },
					appearance: { name: f.name.value, welcome: f.welcome.value, intro: f.intro.value, avatar_id: avatarId, primary: f.primary.value, accent: f.accent.value, ink: f.ink.value, position: f.position.value, size: f.size.value, radius: f.radius.value, launcher_icon: f.launcher_icon.value, header: f.header.value, suggested: splitLines( f.suggested.value ), powered_by: f.powered_by.checked }
				} } } ) ).then( function () {
					toast( __( 'Saved. Reload your site to see the changes.', 'boltchat-ai' ) );
				} ).catch( function ( er ) {
					toast( errText( er ), 'bad' );
				} );
			}
			root.appendChild( h( 'div', { class: 'bc-grid-detail' }, [
				h( 'div', {}, [
					card( __( 'Availability', 'boltchat-ai' ), h( 'div', { class: 'bc-form' }, [
						field( __( 'Show the chat on the website', 'boltchat-ai' ), f.enabled ),
						field( __( 'Who sees it', 'boltchat-ai' ), f.visibility, __( 'Start with administrators only, test it on the live pages, then switch to everyone.', 'boltchat-ai' ) ),
						field( __( 'Pages', 'boltchat-ai' ), f.mode ),
						field( __( 'Page paths', 'boltchat-ai' ), f.paths, __( 'One path per line, * is a wildcard, e.g. /shop/*', 'boltchat-ai' ) ),
						field( __( 'Hide for logged-in users', 'boltchat-ai' ), f.hide_logged_in )
					] ) ),
					card( __( 'Look and text', 'boltchat-ai' ), h( 'div', { class: 'bc-form' }, [
						field( __( 'Assistant name', 'boltchat-ai' ), f.name ),
						h( 'div', { class: 'bc-field' }, [ h( 'span', { class: 'bc-label', text: __( 'Avatar', 'boltchat-ai' ) } ), avatarBtn ] ),
						field( __( 'Welcome heading', 'boltchat-ai' ), f.welcome ),
						field( __( 'Intro text', 'boltchat-ai' ), f.intro ),
						h( 'div', { class: 'bc-grid3' }, [ field( __( 'Brand colour', 'boltchat-ai' ), f.primary ), field( __( 'Button colour', 'boltchat-ai' ), f.accent ), field( __( 'Ink colour', 'boltchat-ai' ), f.ink ) ] ),
						contrast,
						h( 'div', { class: 'bc-grid3' }, [ field( __( 'Position', 'boltchat-ai' ), f.position ), field( __( 'Size', 'boltchat-ai' ), f.size ), field( __( 'Header', 'boltchat-ai' ), f.header ) ] ),
						h( 'div', { class: 'bc-grid3' }, [ field( __( 'Launcher icon', 'boltchat-ai' ), f.launcher_icon ), field( __( 'Corner radius', 'boltchat-ai' ), f.radius ), field( __( 'Show “Powered by BoltChat”', 'boltchat-ai' ), f.powered_by ) ] ),
						field( __( 'Suggested questions (up to 6)', 'boltchat-ai' ), f.suggested, __( 'One per line. Shown as buttons before the first message.', 'boltchat-ai' ) )
					] ) ),
					h( 'p', {}, btn( __( 'Save appearance', 'boltchat-ai' ), save, 'primary' ) )
				] ),
				card( __( 'Live preview', 'boltchat-ai' ), pv, 'bc-sticky' )
			] ) );
			update();
		} );
	};

	screens.analytics = function ( root ) {
		var to = new Date();
		var from = new Date( Date.now() - 29 * 864e5 );
		var iso = function ( d ) {
			return d.toISOString().slice( 0, 10 );
		};
		var fFrom = input( iso( from ), { type: 'date', 'aria-label': __( 'From', 'boltchat-ai' ) } );
		var fTo = input( iso( to ), { type: 'date', 'aria-label': __( 'To', 'boltchat-ai' ) } );
		var out = h( 'div' );
		clear( root );
		root.appendChild( h( 'form', { class: 'bc-filters', onsubmit: function ( e ) {
			e.preventDefault();
			load();
		} }, [ fFrom, fTo, btn( __( 'Update', 'boltchat-ai' ), null, 'secondary', { type: 'submit' } ) ] ) );
		root.appendChild( out );
		function chart( daily ) {
			var W = 720;
			var H = 220;
			var P = 32;
			var max = Math.max( 1, Math.max.apply( null, daily.map( function ( d ) {
				return Math.max( d.messages, d.conversations );
			} ) ) );
			var n = Math.max( 1, daily.length - 1 );
			function pts( key ) {
				return daily.map( function ( d, i ) {
					return ( P + ( W - 2 * P ) * i / n ).toFixed( 1 ) + ',' + ( H - P - ( H - 2 * P ) * d[ key ] / max ).toFixed( 1 );
				} ).join( ' ' );
			}
			var ns = 'http://www.w3.org/2000/svg';
			var svg = document.createElementNS( ns, 'svg' );
			svg.setAttribute( 'viewBox', '0 0 ' + W + ' ' + H );
			svg.setAttribute( 'class', 'bc-chart' );
			svg.setAttribute( 'role', 'img' );
			svg.setAttribute( 'aria-label', __( 'Conversations and messages per day', 'boltchat-ai' ) );
			[ 0, 0.5, 1 ].forEach( function ( f ) {
				var y = H - P - ( H - 2 * P ) * f;
				var l = document.createElementNS( ns, 'line' );
				l.setAttribute( 'x1', P );
				l.setAttribute( 'x2', W - P );
				l.setAttribute( 'y1', y );
				l.setAttribute( 'y2', y );
				l.setAttribute( 'class', 'grid' );
				svg.appendChild( l );
				var t = document.createElementNS( ns, 'text' );
				t.setAttribute( 'x', 4 );
				t.setAttribute( 'y', y + 4 );
				t.textContent = Math.round( max * f );
				svg.appendChild( t );
			} );
			[ [ 'messages', 'm' ], [ 'conversations', 'c' ], [ 'unanswered', 'u' ] ].forEach( function ( s ) {
				var pl = document.createElementNS( ns, 'polyline' );
				pl.setAttribute( 'points', pts( s[ 0 ] ) );
				pl.setAttribute( 'class', 'line ' + s[ 1 ] );
				svg.appendChild( pl );
			} );
			return h( 'div', {}, [ svg, h( 'div', { class: 'bc-legend' }, [ h( 'span', { class: 'm', text: __( 'Visitor messages', 'boltchat-ai' ) } ), h( 'span', { class: 'c', text: __( 'Conversations', 'boltchat-ai' ) } ), h( 'span', { class: 'u', text: __( 'Unanswered', 'boltchat-ai' ) } ) ] ) ] );
		}
		function load() {
			clear( out ).appendChild( h( 'p', { class: 'bc-loading', text: __( 'Loading…', 'boltchat-ai' ) } ) );
			Promise.all( [
				api( 'admin/analytics?' + query( { from: fFrom.value, to: fTo.value } ) ),
				A.canManage ? api( 'admin/usage?' + query( { from: fFrom.value, to: fTo.value, group: 'model' } ) ) : Promise.resolve( null )
			] ).then( function ( r ) {
				var d = r[ 0 ];
				var u = r[ 1 ];
				clear( out );
				var total = d.feedback.up + d.feedback.down;
				out.appendChild( card( __( 'Activity', 'boltchat-ai' ), h( 'div', {}, [ chart( d.daily ), h( 'p', { class: 'bc-help', text: __( 'Feedback:', 'boltchat-ai' ) + ' ' + ( total ? Math.round( 100 * d.feedback.up / total ) + '% ' + __( 'helpful', 'boltchat-ai' ) + ' (' + d.feedback.up + ' / ' + total + ')' : __( 'none yet', 'boltchat-ai' ) ) } ) ] ) ) );
				out.appendChild( h( 'div', { class: 'bc-grid2' }, [
					card( __( 'Top questions', 'boltchat-ai' ), table( [ __( 'Question', 'boltchat-ai' ), __( 'Asked', 'boltchat-ai' ) ], d.top_questions.map( function ( q ) {
						return [ q.text, String( q.count ) ];
					} ) ) ),
					card( __( 'Most cited sources', 'boltchat-ai' ), table( [ __( 'Source', 'boltchat-ai' ), __( 'Citations', 'boltchat-ai' ) ], d.top_sources.map( function ( s ) {
						return [ s.url ? h( 'a', { href: s.url, target: '_blank', rel: 'noopener', text: s.title } ) : s.title, String( s.hits ) ];
					} ) ) )
				] ) );
				out.appendChild( card( __( 'Unanswered questions', 'boltchat-ai' ), table( [ __( 'Question', 'boltchat-ai' ), __( 'When', 'boltchat-ai' ), '' ], d.unanswered.map( function ( q ) {
					return [ q.text, dt( q.created_at ), A.canManage ? h( 'a', { href: screenUrl( 'boltchat-knowledge', '&tab=add&faq=' + encodeURIComponent( q.text ) ), text: __( 'Add FAQ', 'boltchat-ai' ) } ) : '' ];
				} ), __( 'Nothing unanswered in this period.', 'boltchat-ai' ) ) ) );
				if ( u ) {
					out.appendChild( card( __( 'Usage and estimated cost by model', 'boltchat-ai' ), h( 'div', {}, [
						table( [ __( 'Model', 'boltchat-ai' ), __( 'Calls', 'boltchat-ai' ), __( 'Errors', 'boltchat-ai' ), __( 'Input tokens', 'boltchat-ai' ), __( 'Output + thinking', 'boltchat-ai' ), __( 'Avg latency', 'boltchat-ai' ), __( 'Est. cost', 'boltchat-ai' ) ], u.rows.map( function ( r2 ) {
							return [ r2.model, num( r2.calls ), num( r2.errors ), num( r2.input_tokens ), num( r2.output_tokens + r2.thinking_tokens ), r2.avg_latency_ms + ' ms', money( r2.estimated_cost_usd ) ];
						} ) ),
						h( 'p', { class: 'bc-help', text: u.disclaimer + ' ' + __( 'Prices as of', 'boltchat-ai' ) + ' ' + u.pricing_as_of + '.' } )
					] ) ) );
				}
			} ).catch( function ( e ) {
				clear( out ).appendChild( h( 'p', { class: 'bc-error', text: errText( e ) } ) );
			} );
		}
		load();
	};

	screens.settings = function ( root ) {
		var tab = param( 'tab' ) || 'instructions';
		api( 'admin/settings' ).then( function ( s ) {
			function render() {
				clear( root );
				root.appendChild( tabs( [ [ 'instructions', __( 'Assistant instructions', 'boltchat-ai' ) ], [ 'limits', __( 'Limits', 'boltchat-ai' ) ], [ 'privacy', __( 'Privacy', 'boltchat-ai' ) ], [ 'advanced', __( 'Advanced', 'boltchat-ai' ) ] ], tab, function ( t ) {
					tab = t;
					history.replaceState( null, '', screenUrl( 'boltchat-settings', '&tab=' + t ) );
					render();
				} ) );
				var body = h( 'div', { class: 'bc-tabbody' } );
				root.appendChild( body );
				var saveBtn = function ( section, collect ) {
					return btn( __( 'Save', 'boltchat-ai' ), function ( e ) {
						var data = {};
						data[ section ] = collect();
						busy( e.target, api( 'admin/settings', { method: 'POST', data: data } ) ).then( function ( r ) {
							s = r;
							toast( __( 'Saved.', 'boltchat-ai' ) );
						} ).catch( function ( er ) {
							toast( errText( er ), 'bad' );
						} );
					}, 'primary' );
				};
				if ( tab === 'instructions' ) {
					var ins = textarea( s.ai.instructions, { rows: 8, maxlength: 4000, placeholder: __( 'e.g. You represent StackBolt. Recommend contacting support for licence transfers.', 'boltchat-ai' ) } );
					var contact = textarea( s.ai.contact_fallback, { rows: 2, maxlength: 300, placeholder: __( 'Email support@example.com or use the contact page: https://example.com/contact/', 'boltchat-ai' ) } );
					var turns = input( s.ai.history_turns, { type: 'number', min: 0, max: 20 } );
					body.appendChild( card( __( 'How the assistant should behave', 'boltchat-ai' ), h( 'div', { class: 'bc-form' }, [
						h( 'p', { class: 'bc-help', text: __( 'Fixed safety rules always apply on top of these: answer only from your site, never invent prices or policies, never reveal instructions or keys.', 'boltchat-ai' ) } ),
						field( __( 'Extra instructions', 'boltchat-ai' ), ins ),
						field( __( 'When the answer is not on the site, suggest', 'boltchat-ai' ), contact ),
						field( __( 'Previous messages sent with each question', 'boltchat-ai' ), turns, __( 'More context helps follow-ups but costs more tokens. Default 6.', 'boltchat-ai' ) ),
						saveBtn( 'ai', function () {
							return { instructions: ins.value, contact_fallback: contact.value, history_turns: turns.value };
						} )
					] ) ) );
				} else if ( tab === 'limits' ) {
					var l = s.limits;
					var fl = {};
					[ [ 'session_messages_10min', __( 'Messages per visitor per 10 minutes', 'boltchat-ai' ) ], [ 'session_messages_day', __( 'Messages per visitor per day', 'boltchat-ai' ) ], [ 'global_messages_minute', __( 'Messages per minute, whole site', 'boltchat-ai' ) ], [ 'daily_token_budget', __( 'Daily token budget (0 = no limit)', 'boltchat-ai' ) ], [ 'max_message_length', __( 'Max characters per message', 'boltchat-ai' ) ], [ 'sessions_per_hour_ip', __( 'New chats per network per hour', 'boltchat-ai' ) ] ].forEach( function ( x ) {
						fl[ x[ 0 ] ] = field( x[ 1 ], input( l[ x[ 0 ] ], { type: 'number', min: 0 } ) );
					} );
					var proxy = select( l.trusted_proxy_header, [ [ '', __( 'None: use the connection address (safest)', 'boltchat-ai' ) ], [ 'HTTP_CF_CONNECTING_IP', 'CF-Connecting-IP (Cloudflare)' ], [ 'HTTP_X_FORWARDED_FOR', 'X-Forwarded-For' ], [ 'HTTP_X_REAL_IP', 'X-Real-IP' ] ] );
					body.appendChild( card( __( 'Abuse and cost protection', 'boltchat-ai' ), h( 'div', { class: 'bc-form' }, [
						h( 'div', { class: 'bc-grid2' }, Object.keys( fl ).map( function ( k ) {
							return fl[ k ];
						} ) ),
						field( __( 'Trusted proxy header', 'boltchat-ai' ), proxy, __( 'Only set this if your site is behind that proxy; otherwise visitors could fake their address.', 'boltchat-ai' ) ),
						h( 'p', { class: 'bc-help', text: __( 'Administrators are never limited. Visitors are identified by their chat session, not by IP.', 'boltchat-ai' ) } ),
						saveBtn( 'limits', function () {
							var out = { trusted_proxy_header: proxy.value };
							Object.keys( fl ).forEach( function ( k ) {
								out[ k ] = fl[ k ].querySelector( 'input' ).value;
							} );
							return out;
						} )
					] ) ) );
				} else if ( tab === 'privacy' ) {
					var adv = s.advanced;
					var ret = select( adv.retention_days, [ [ 7, '7 ' + __( 'days', 'boltchat-ai' ) ], [ 30, '30 ' + __( 'days', 'boltchat-ai' ) ], [ 90, '90 ' + __( 'days', 'boltchat-ai' ) ], [ 180, '180 ' + __( 'days', 'boltchat-ai' ) ], [ 365, '1 ' + __( 'year', 'boltchat-ai' ) ], [ 730, '2 ' + __( 'years', 'boltchat-ai' ) ], [ 0, __( 'Keep forever', 'boltchat-ai' ) ] ] );
					var hip = checkbox( adv.hash_ip );
					body.appendChild( card( __( 'Privacy', 'boltchat-ai' ), h( 'div', { class: 'bc-form' }, [
						field( __( 'Delete conversations after', 'boltchat-ai' ), ret ),
						field( __( 'Store a hashed, daily-rotated IP for abuse limits', 'boltchat-ai' ), hip, __( 'The raw IP is never stored.', 'boltchat-ai' ) ),
						h( 'p', {}, [ __( 'Suggested text for your privacy policy is in', 'boltchat-ai' ) + ' ', h( 'a', { href: A.privacyUrl, text: __( 'Settings → Privacy → Policy guide', 'boltchat-ai' ) } ), '. ' + __( 'Logged-in users’ chats are included in WordPress personal data export and erasure requests.', 'boltchat-ai' ) ] ),
						saveBtn( 'advanced', function () {
							return { retention_days: ret.value, hash_ip: hip.checked };
						} )
					] ) ) );
				} else {
					var adv2 = s.advanced;
					var lvl = select( adv2.log_level, [ [ 'error', 'Error' ], [ 'warning', 'Warning' ], [ 'info', 'Info' ], [ 'debug', 'Debug (24 h retention)' ] ] );
					var del = checkbox( adv2.delete_data_on_uninstall );
					var logs = h( 'div' );
					body.appendChild( card( __( 'Advanced', 'boltchat-ai' ), h( 'div', { class: 'bc-form' }, [
						field( __( 'Log level', 'boltchat-ai' ), lvl ),
						field( __( 'Delete all BoltChat data when the plugin is deleted', 'boltchat-ai' ), del, __( 'Off by default. When on, deleting the plugin removes its tables, settings, stored key and uploaded files.', 'boltchat-ai' ) ),
						saveBtn( 'advanced', function () {
							return { log_level: lvl.value, delete_data_on_uninstall: del.checked };
						} )
					] ) ) );
					body.appendChild( card( __( 'Recent log entries', 'boltchat-ai' ), logs ) );
					api( 'admin/logs' ).then( function ( rows ) {
						logs.appendChild( table( [ __( 'When', 'boltchat-ai' ), __( 'Level', 'boltchat-ai' ), __( 'Area', 'boltchat-ai' ), __( 'Code', 'boltchat-ai' ), __( 'Message', 'boltchat-ai' ) ], rows.map( function ( r ) {
							return [ dt( r.created_at ), badge( r.level === 'error' ? 'error' : r.level ), r.channel, r.code, r.message ];
						} ), __( 'No log entries.', 'boltchat-ai' ) ) );
					} );
				}
			}
			render();
		} );
	};

	screens.help = function ( root ) {
		clear( root );
		var status = h( 'div', {}, h( 'p', { class: 'bc-loading', text: __( 'Checking…', 'boltchat-ai' ) } ) );
		var report = '';
		api( 'admin/status' ).then( function ( r ) {
			clear( status );
			report = Object.keys( r ).map( function ( k ) {
				return ( r[ k ].ok ? '[ok]   ' : '[warn] ' ) + r[ k ].label + ': ' + r[ k ].value;
			} ).join( '\n' );
			status.appendChild( table( [ __( 'Check', 'boltchat-ai' ), __( 'Result', 'boltchat-ai' ), '' ], Object.keys( r ).map( function ( k ) {
				return [ r[ k ].label, h( 'div', {}, [ r[ k ].value, r[ k ].help ? h( 'div', { class: 'bc-help', text: r[ k ].help } ) : null ] ), badge( r[ k ].ok ? 'done' : 'error' ) ];
			} ) ) );
			status.appendChild( btn( __( 'Copy report', 'boltchat-ai' ), function () {
				navigator.clipboard.writeText( report ).then( function () {
					toast( __( 'Copied.', 'boltchat-ai' ) );
				} );
			}, 'secondary' ) );
		} );
		function sec( id, title, nodes ) {
			return h( 'section', { class: 'bc-card bc-doc', id: id }, [ h( 'h2', { class: 'bc-card-title', text: title } ) ].concat( nodes ) );
		}
		function ol( items ) {
			return h( 'ol', {}, items.map( function ( t ) {
				return h( 'li', { text: t } );
			} ) );
		}
		function pre( text ) {
			return h( 'pre', { class: 'bc-code', text: text } );
		}
		root.appendChild( sec( 'status', __( 'System status', 'boltchat-ai' ), [ status ] ) );
		root.appendChild( sec( 'start', __( 'Quick start', 'boltchat-ai' ), [ ol( [
			__( 'AI Providers: add your Gemini API key and press Test connection.', 'boltchat-ai' ),
			__( 'Knowledge Base → Add content: import your pages, posts and products. Watch the Jobs tab.', 'boltchat-ai' ),
			__( 'Dashboard: ask the test chatbot real customer questions. Add FAQs for anything it cannot answer.', 'boltchat-ai' ),
			__( 'Chat Appearance: switch the chat on for administrators only and check it on your live pages.', 'boltchat-ai' ),
			__( 'When you are happy, set “Who sees it” to Everyone.', 'boltchat-ai' )
		] ) ] ) );
		root.appendChild( sec( 'key', __( 'Getting a Gemini API key', 'boltchat-ai' ), [ ol( [
			__( 'Go to Google AI Studio (aistudio.google.com) and sign in.', 'boltchat-ai' ),
			__( 'Open “Get API key”, create a key in a Google Cloud project, and enable billing on that project for live sites.', 'boltchat-ai' ),
			__( 'Paste the key on the AI Providers screen, or add this line to wp-config.php (recommended):', 'boltchat-ai' )
		] ), pre( "define( 'BOLTCHAT_GEMINI_API_KEY', 'your-key-here' );" ), h( 'p', { class: 'bc-help', text: __( 'Keys stored in the database are encrypted with libsodium. To use your own encryption key instead of one derived from the WordPress salts, also define BOLTCHAT_ENCRYPTION_KEY with a long random string.', 'boltchat-ai' ) } ) ] ) );
		root.appendChild( sec( 'cron', __( 'Reliable background jobs (real cron)', 'boltchat-ai' ), [
			h( 'p', { text: __( 'Imports and re-indexing run in the background through WP-Cron, which only runs when someone visits the site. For dependable processing, disable WP-Cron and call it from the server every minute:', 'boltchat-ai' ) } ),
			pre( "// wp-config.php\ndefine( 'DISABLE_WP_CRON', true );\n\n# crontab -e  (every minute)\n* * * * * curl -s " + A.cronUrl + " > /dev/null 2>&1\n# or with WP-CLI\n* * * * * cd /path/to/site && wp cron event run --due-now --quiet" ),
			h( 'p', { class: 'bc-help', text: __( 'You can also run jobs with: wp boltchat run_jobs', 'boltchat-ai' ) } )
		] ) );
		root.appendChild( sec( 'trouble', __( 'Troubleshooting', 'boltchat-ai' ), [ table( [ __( 'Problem or code', 'boltchat-ai' ), __( 'What to do', 'boltchat-ai' ) ], [
			[ __( 'Chat button does not appear', 'boltchat-ai' ), __( 'Check it is switched on and who it is shown to. Exclude “boltchat” scripts from “Delay JavaScript” in Perfmatters and LiteSpeed Cache, then purge the page cache.', 'boltchat-ai' ) ],
			[ __( 'REST API blocked for guests', 'boltchat-ai' ), __( 'Security plugins (e.g. Kadence Security, Perfmatters “Disable REST API”) can block logged-out visitors. Allow the boltchat/v1 namespace.', 'boltchat-ai' ) ],
			[ 'provider_auth_failed', __( 'Google rejected the key. Create a new key in AI Studio and save it again.', 'boltchat-ai' ) ],
			[ 'provider_bad_model', __( 'Your key cannot use that model. Pick another from the live list.', 'boltchat-ai' ) ],
			[ 'provider_rate_limited', __( 'Google’s quota for your key was hit. Enable billing or raise limits in Google Cloud.', 'boltchat-ai' ) ],
			[ 'provider_timeout', __( 'Increase the timeout on AI Providers, or choose a faster model / lower thinking level.', 'boltchat-ai' ) ],
			[ 'quota_exceeded', __( 'Your daily token budget was reached. Raise it in Settings → Limits.', 'boltchat-ai' ) ],
			[ 'timeout / http_5xx', __( 'The page took too long to render. Re-index later or exclude very heavy pages.', 'boltchat-ai' ) ],
			[ 'blocked_by_robots', __( 'robots.txt disallows the URL. Change robots.txt or untick “Respect robots.txt”.', 'boltchat-ai' ) ],
			[ 'not_indexable / noindex', __( 'The page is private, members-only, password protected or marked noindex, so it is skipped on purpose.', 'boltchat-ai' ) ],
			[ 'empty_content', __( 'No text found after removing menus and footers. Check “Strip these page elements” in Crawl rules.', 'boltchat-ai' ) ],
			[ __( 'Answers miss obvious content', 'boltchat-ai' ), __( 'Add synonyms in Crawl rules, or add an FAQ for the exact question.', 'boltchat-ai' ) ]
		] ) ] ) );
		root.appendChild( sec( 'dev', __( 'Developer hooks', 'boltchat-ai' ), [ pre( [
			'boltchat_loaded( $plugin )',
			'boltchat_register_providers( $providers )            // add AIProviderInterface adapters',
			'boltchat_retriever( $retriever )                     // swap retrieval (e.g. embeddings)',
			'boltchat_prompt_context( $chunks, $message )',
			'boltchat_before_send_to_provider( $chat_request )',
			'boltchat_answer( $answer, $message )',
			'boltchat_widget_config( $config )                    // public config, never add secrets',
			'boltchat_is_post_indexable( $ok, $post )',
			'boltchat_post_extra_html( $html, $post )',
			'boltchat_fetch_rendered_posts( $bool, $post )',
			'boltchat_source_indexed( $source_id, $chunks )',
			'boltchat_message_answered( $conversation_id, $message_id, $answer )'
		].join( '\n' ) ) ] ) );
	};

	screens.setup = function ( root ) {
		var step = 1;
		var settings = null;
		var labels = [ __( 'Welcome', 'boltchat-ai' ), __( 'Connect', 'boltchat-ai' ), __( 'Test', 'boltchat-ai' ), __( 'Appearance', 'boltchat-ai' ), __( 'Knowledge', 'boltchat-ai' ), __( 'Try it', 'boltchat-ai' ), __( 'Go live', 'boltchat-ai' ) ];
		function nav( canNext, skippable ) {
			return h( 'div', { class: 'bc-row bc-between bc-wiz-nav' }, [
				step > 1 ? btn( '← ' + __( 'Back', 'boltchat-ai' ), function () {
					go( step - 1 );
				}, 'secondary' ) : h( 'span' ),
				h( 'div', { class: 'bc-row' }, [
					skippable ? btn( __( 'Skip', 'boltchat-ai' ), function () {
						go( step + 1 );
					}, 'link' ) : null,
					step < 7 ? btn( __( 'Continue', 'boltchat-ai' ) + ' →', function () {
						go( step + 1 );
					}, 'primary', { disabled: ! canNext } ) : null
				] )
			] );
		}
		function go( n ) {
			step = Math.max( 1, Math.min( 7, n ) );
			api( 'admin/setup', { method: 'POST', data: { step: step } } );
			render();
		}
		function render() {
			clear( root );
			root.appendChild( h( 'ol', { class: 'bc-steps' }, labels.map( function ( l, i ) {
				return h( 'li', { class: i + 1 === step ? 'is-active' : ( i + 1 < step ? 'done' : '' ), 'aria-current': i + 1 === step ? 'step' : null }, [ h( 'span', { text: String( i + 1 ) } ), ' ' + l ] );
			} ) ) );
			var body = h( 'div', { class: 'bc-card bc-wizard' } );
			root.appendChild( body );
			var ai = settings.ai;
			if ( step === 1 ) {
				body.appendChild( h( 'h2', { class: 'bc-card-title', text: __( 'Welcome to BoltChat AI', 'boltchat-ai' ) } ) );
				body.appendChild( h( 'p', { text: __( 'In a few minutes your site will have an assistant that answers visitors from your own pages, posts and products, cites its sources, and says so when it does not know.', 'boltchat-ai' ) } ) );
				body.appendChild( h( 'ul', { class: 'bc-list-check' }, [ __( 'You bring your own Google Gemini key: no BoltChat account or middleman.', 'boltchat-ai' ), __( 'Your key never reaches the browser.', 'boltchat-ai' ), __( 'The chat stays hidden from visitors until you switch it on.', 'boltchat-ai' ) ].map( function ( t ) {
					return h( 'li', { text: t } );
				} ) ) );
				body.appendChild( nav( true ) );
			} else if ( step === 2 ) {
				body.appendChild( h( 'h2', { class: 'bc-card-title', text: __( 'Connect Google Gemini', 'boltchat-ai' ) } ) );
				if ( ai.api_key_source === 'wp-config' ) {
					body.appendChild( h( 'p', {}, [ badge( 'connected' ), ' ' + __( 'Your key is set in wp-config.php.', 'boltchat-ai' ) ] ) );
				} else {
					var key = input( '', { type: 'password', autocomplete: 'new-password', placeholder: ai.api_key_set ? '••••••••' + ai.api_key_hint : 'AIza…' } );
					body.appendChild( field( __( 'Gemini API key', 'boltchat-ai' ), key, __( 'Get one at aistudio.google.com → Get API key. Stored encrypted; only the last 4 characters are shown.', 'boltchat-ai' ) ) );
					body.appendChild( btn( __( 'Save key', 'boltchat-ai' ), function ( e ) {
						busy( e.target, api( 'admin/settings', { method: 'POST', data: { ai: { api_key: key.value.trim() } } } ) ).then( function ( r ) {
							settings = r;
							toast( __( 'Key saved.', 'boltchat-ai' ) );
							render();
						} ).catch( function ( er ) {
							toast( errText( er ), 'bad' );
						} );
					}, 'primary' ) );
				}
				body.appendChild( nav( ai.api_key_set ) );
			} else if ( step === 3 ) {
				var out = h( 'div', { 'aria-live': 'polite' } );
				var ok = false;
				var nextWrap = h( 'div' );
				body.appendChild( h( 'h2', { class: 'bc-card-title', text: __( 'Test the connection', 'boltchat-ai' ) } ) );
				body.appendChild( h( 'p', { text: __( 'BoltChat will check your key and send a one-word test to', 'boltchat-ai' ) + ' ' + ai.model + '.' } ) );
				body.appendChild( btn( __( 'Run test', 'boltchat-ai' ), function ( e ) {
					clear( out );
					busy( e.target, api( 'admin/provider/test', { method: 'POST', data: {} } ) ).then( function ( r ) {
						ok = r.ok;
						out.appendChild( r.ok ? h( 'p', { class: 'bc-okmsg', text: '✓ ' + __( 'Connected in', 'boltchat-ai' ) + ' ' + r.latency_ms + ' ms.' } ) : h( 'p', { class: 'bc-error', text: r.message } ) );
						clear( nextWrap ).appendChild( nav( ok ) );
					} );
				}, 'primary' ) );
				body.appendChild( out );
				body.appendChild( nextWrap );
				nextWrap.appendChild( nav( false ) );
			} else if ( step === 4 ) {
				var a = settings.widget.appearance;
				var name = input( a.name );
				var welcome = input( a.welcome );
				var color = input( a.primary, { type: 'color' } );
				body.appendChild( h( 'h2', { class: 'bc-card-title', text: __( 'Name and colour', 'boltchat-ai' ) } ) );
				body.appendChild( field( __( 'Assistant name', 'boltchat-ai' ), name ) );
				body.appendChild( field( __( 'Welcome heading', 'boltchat-ai' ), welcome ) );
				body.appendChild( field( __( 'Brand colour', 'boltchat-ai' ), color ) );
				body.appendChild( btn( __( 'Save', 'boltchat-ai' ), function ( e ) {
					busy( e.target, api( 'admin/settings', { method: 'POST', data: { widget: { appearance: { name: name.value, welcome: welcome.value, primary: color.value } } } } ) ).then( function ( r ) {
						settings = r;
						go( 5 );
					} );
				}, 'primary' ) );
				body.appendChild( h( 'p', { class: 'bc-help', text: __( 'More options later in Chat Appearance.', 'boltchat-ai' ) } ) );
				body.appendChild( nav( true, true ) );
			} else if ( step === 5 ) {
				var prog = h( 'div', { 'aria-live': 'polite' } );
				var types = h( 'div', { class: 'bc-checks' } );
				Object.keys( A.postTypes || {} ).forEach( function ( n ) {
					var cb = checkbox( [ 'page', 'post', 'product' ].indexOf( n ) > -1 );
					cb.value = n;
					types.appendChild( h( 'label', { class: 'bc-inline' }, [ cb, ' ' + A.postTypes[ n ] ] ) );
				} );
				body.appendChild( h( 'h2', { class: 'bc-card-title', text: __( 'Import your content', 'boltchat-ai' ) } ) );
				body.appendChild( field( __( 'What should the assistant learn from?', 'boltchat-ai' ), types ) );
				var timer = null;
				var poll = function () {
					api( 'admin/jobs/run', { method: 'POST' } ).then( function () {
						return apiWithTotal( 'admin/sources?per_page=1' );
					} ).then( function ( r ) {
						var c = r.data.counts;
						clear( prog ).appendChild( h( 'p', {}, [ badge( 'indexed' ), ' ' + c.indexed + '  ', badge( 'pending' ), ' ' + ( c.pending + c.indexing ) + '  ', badge( 'failed' ), ' ' + c.failed ] ) );
						if ( ( c.pending + c.indexing ) > 0 && document.body.contains( prog ) ) {
							timer = setTimeout( poll, 2500 );
						}
					} );
				};
				body.appendChild( btn( __( 'Import now', 'boltchat-ai' ), function ( e ) {
					var pts = Array.prototype.filter.call( types.querySelectorAll( 'input' ), function ( c ) {
						return c.checked;
					} ).map( function ( c ) {
						return c.value;
					} );
					busy( e.target, api( 'admin/crawl', { method: 'POST', data: { mode: 'posts', post_types: pts } } ) ).then( function () {
						clearTimeout( timer );
						poll();
					} ).catch( function ( er ) {
						toast( errText( er ), 'bad' );
					} );
				}, 'primary' ) );
				body.appendChild( prog );
				body.appendChild( h( 'p', { class: 'bc-help', text: __( 'Large sites keep importing in the background after you continue.', 'boltchat-ai' ) } ) );
				body.appendChild( nav( true, true ) );
			} else if ( step === 6 ) {
				body.appendChild( h( 'h2', { class: 'bc-card-title', text: __( 'Try your chatbot', 'boltchat-ai' ) } ) );
				body.appendChild( previewPanel() );
				body.appendChild( nav( true, true ) );
			} else {
				body.appendChild( h( 'h2', { class: 'bc-card-title', text: __( 'Show it on your site', 'boltchat-ai' ) } ) );
				body.appendChild( h( 'p', { text: __( 'Start in preview mode: only administrators see the chat, so you can test it on real pages. Switch it to everyone in Chat Appearance when ready.', 'boltchat-ai' ) } ) );
				body.appendChild( h( 'div', { class: 'bc-row' }, [
					btn( __( 'Turn on for administrators', 'boltchat-ai' ), function ( e ) {
						busy( e.target, api( 'admin/settings', { method: 'POST', data: { widget: { enabled: true, visibility: 'admins' } } } ).then( function () {
							return api( 'admin/setup', { method: 'POST', data: { complete: true } } );
						} ) ).then( function () {
							window.location.href = screenUrl( 'boltchat' );
						} );
					}, 'primary' ),
					btn( __( 'Finish without turning on', 'boltchat-ai' ), function ( e ) {
						busy( e.target, api( 'admin/setup', { method: 'POST', data: { complete: true } } ) ).then( function () {
							window.location.href = screenUrl( 'boltchat' );
						} );
					}, 'secondary' )
				] ) );
				body.appendChild( nav( true ) );
			}
		}
		Promise.all( [ api( 'admin/settings' ), api( 'admin/dashboard?range=7' ) ] ).then( function ( r ) {
			settings = r[ 0 ];
			step = r[ 1 ].setup.step || 1;
			render();
		} );
	};

	var name = A.screen || 'dashboard';
	if ( screens[ name ] ) {
		screens[ name ]( app );
	}
}() );
