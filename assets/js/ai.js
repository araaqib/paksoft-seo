/* Paksoft SEO – AI assistant UI (settings, editor box, bulk editor, media library). No dependencies. */
( function () {
	'use strict';
	var cfg = window.PaksoftSEO || { i18n: {} };
	var t = cfg.i18n || {};

	function api( path, data, method ) {
		var opts = {
			method: method || ( data ? 'POST' : 'GET' ),
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' }
		};
		if ( data && opts.method !== 'GET' ) {
			opts.body = JSON.stringify( data );
		}
		return fetch( cfg.rest + path, opts ).then( function ( r ) {
			return r.json().then( function ( j ) {
				if ( ! r.ok ) {
					throw new Error( ( j && j.message ) || ( 'HTTP ' + r.status ) );
				}
				return j;
			} );
		} );
	}

	function el( tag, attrs, text ) {
		var e = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( k === 'class' ) { e.className = attrs[ k ]; } else { e.setAttribute( k, attrs[ k ] ); }
		} );
		if ( text !== undefined && text !== null ) { e.textContent = String( text ); }
		return e;
	}

	function setVal( input, v ) {
		if ( ! input ) { return; }
		input.value = v;
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	function busy( btn, on ) {
		if ( ! btn ) { return; }
		btn.disabled = on;
		btn.classList.toggle( 'pkseo-busy', on );
	}

	/* =================================================================== */
	/* Settings: AI Assistant tab                                          */
	/* =================================================================== */
	var prov = document.querySelector( '.pkseo-ai-provider' );
	if ( prov ) {
		var note = document.querySelector( '.pkseo-ai-note' );
		var model = document.getElementById( 'pkseo-ai_model' );
		var base = document.getElementById( 'pkseo-ai_base_url' );
		var showNote = function () {
			var o = prov.options[ prov.selectedIndex ];
			note.textContent = o.dataset.note || '';
			if ( model ) { model.placeholder = o.dataset.model || ''; }
			if ( base ) { base.closest( 'tr' ).style.display = /ollama|custom/.test( prov.value ) ? '' : 'none'; }
		};
		prov.addEventListener( 'change', showNote );
		showNote();
	}

	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '.pkseo-ai-test, .pkseo-ai-models, .pkseo-ai-site, .pkseo-ai-site-save, .pkseo-ai-model-pick' );
		if ( ! b ) { return; }
		e.preventDefault();
		var msg = document.querySelector( '.pkseo-ai-tools-msg' );
		if ( b.classList.contains( 'pkseo-ai-model-pick' ) ) {
			var m = document.getElementById( 'pkseo-ai_model' );
			setVal( m, b.dataset.model );
			m.scrollIntoView( { block: 'center' } );
			m.focus();
			return;
		}
		if ( b.classList.contains( 'pkseo-ai-test' ) ) {
			busy( b, true );
			msg.textContent = t.working;
			api( 'ai/test', {} ).then( function ( r ) {
				msg.className = 'pkseo-ai-tools-msg good';
				msg.textContent = '✓ ' + r.reply;
			} ).catch( function ( err ) {
				msg.className = 'pkseo-ai-tools-msg bad';
				msg.textContent = t.error + ' ' + err.message;
			} ).finally( function () { busy( b, false ); } );
		} else if ( b.classList.contains( 'pkseo-ai-models' ) ) {
			busy( b, true );
			var list = document.querySelector( '.pkseo-ai-models-list' );
			list.textContent = t.working;
			api( 'ai/models' ).then( function ( models ) {
				list.textContent = '';
				if ( ! models.length ) { list.textContent = t.none; return; }
				models.slice( 0, 300 ).forEach( function ( id ) {
					list.appendChild( el( 'button', { type: 'button', class: 'button button-small pkseo-ai-model-pick', 'data-model': id }, id ) );
				} );
			} ).catch( function ( err ) {
				list.textContent = t.error + ' ' + err.message;
			} ).finally( function () { busy( b, false ); } );
		} else {
			var save = b.classList.contains( 'pkseo-ai-site-save' );
			var out = document.querySelector( '.pkseo-ai-site-out' );
			busy( b, true );
			if ( ! save ) { out.textContent = t.working; }
			api( 'ai/run', { task: 'site', save: save ? 1 : 0 } ).then( function ( r ) {
				out.textContent = '';
				out.appendChild( el( 'p', {}, r.home_title ) ).style.fontWeight = '600';
				out.appendChild( el( 'p', {}, r.home_desc ) );
				if ( r.org_description ) { out.appendChild( el( 'p', { class: 'description' }, r.org_description ) ); }
				if ( save ) {
					out.appendChild( el( 'p', { class: 'pkseo-ai-tools-msg good' }, '✓ ' + t.saved ) );
				} else {
					out.appendChild( el( 'button', { type: 'button', class: 'button button-primary pkseo-ai-site-save' }, t.apply ) );
				}
			} ).catch( function ( err ) {
				out.textContent = t.error + ' ' + err.message;
			} ).finally( function () { busy( b, false ); } );
		}
	} );

	/* =================================================================== */
	/* Media library: alt text                                             */
	/* =================================================================== */
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '.pkseo-ai-alt' );
		if ( ! b ) { return; }
		e.preventDefault();
		var msg = b.parentNode.querySelector( '.pkseo-ai-alt-msg' );
		busy( b, true );
		msg.textContent = ' ' + t.working;
		api( 'ai/run', { task: 'alt', attachment_id: +b.dataset.id, save: 1 } ).then( function ( r ) {
			msg.textContent = ' ✓';
			// Update the visible alt field in the media modal / edit screen.
			var scope = b.closest( '.attachment-details, .compat-item, form, .media-modal' ) || document;
			var alt = scope.querySelector( '#attachment-details-two-column-alt-text, #attachment-details-alt-text, [data-setting="alt"] textarea, [data-setting="alt"] input, #attachment_alt' );
			if ( alt ) { setVal( alt, r.alt ); }
		} ).catch( function ( err ) {
			msg.textContent = ' ' + t.error + ' ' + err.message;
		} ).finally( function () { busy( b, false ); } );
	} );

	/* =================================================================== */
	/* Editor box                                                           */
	/* =================================================================== */
	var box = document.querySelector( '.pkseo-box' );
	var out = box && box.querySelector( '.pkseo-ai-out' );
	var $ = function ( id ) { return document.getElementById( id ); };

	function editorData() {
		return window.PaksoftSEOBox ? window.PaksoftSEOBox.data() : { title: '', content: '' };
	}

	function fillFaq( items ) {
		var rows = box.querySelector( '.pkseo-faq-rows' );
		var tpl = rows.querySelector( '.pkseo-faq-row' );
		rows.querySelectorAll( '.pkseo-faq-row' ).forEach( function ( r, i ) { if ( i ) { r.remove(); } } );
		items.forEach( function ( it, i ) {
			var row = i ? tpl.cloneNode( true ) : tpl;
			row.querySelector( 'input' ).value = it.q || '';
			row.querySelector( 'textarea' ).value = it.a || '';
			if ( i ) { rows.appendChild( row ); }
		} );
		document.dispatchEvent( new Event( 'pkseo-faq-change' ) );
		box.querySelector( '.pkseo-ai' ).open = true;
	}

	function fillSchema( type, data ) {
		var sel = $( 'pkseo_schema' );
		if ( ! sel || ! type ) { return; }
		var ok = Array.prototype.some.call( sel.options, function ( o ) { return o.value === type; } );
		if ( ! ok ) { return; }
		setVal( sel, type );
		var fs = box.querySelector( '.pkseo-schema-fields[data-type="' + type + '"]' );
		if ( fs && data ) {
			Object.keys( data ).forEach( function ( k ) {
				var f = fs.querySelector( '[data-key="' + k + '"]' );
				if ( f && data[ k ] !== null && data[ k ] !== '' ) { setVal( f, Array.isArray( data[ k ] ) ? data[ k ].join( '\n' ) : data[ k ] ); }
			} );
		}
		box.querySelector( '.pkseo-advanced' ).open = true;
	}

	var appliers = {
		title: function ( v ) { setVal( $( 'pkseo_title' ), v ); },
		description: function ( v ) { setVal( $( 'pkseo_desc' ), v ); },
		focus_keywords: function ( v ) { setVal( $( 'pkseo_focus_kw' ), [].concat( v ).join( ', ' ) ); },
		takeaways: function ( v ) { setVal( $( 'pkseo_takeaways' ), [].concat( v ).join( '\n' ) ); box.querySelector( '.pkseo-ai' ).open = true; },
		faq: function ( v ) { fillFaq( [].concat( v ) ); }
	};

	function row( label, value, onUse ) {
		var r = el( 'div', { class: 'pkseo-ai-row' } );
		r.appendChild( el( 'strong', {}, label ) );
		var v = el( 'div', { class: 'pkseo-ai-val' } );
		if ( Array.isArray( value ) ) {
			var ul = el( 'ul' );
			value.forEach( function ( x ) {
				ul.appendChild( el( 'li', {}, typeof x === 'object' ? ( x.q + ' — ' + x.a ) : x ) );
			} );
			v.appendChild( ul );
		} else {
			v.textContent = value;
			if ( typeof value === 'string' ) { v.appendChild( el( 'span', { class: 'description' }, ' (' + value.length + ')' ) ); }
		}
		r.appendChild( v );
		if ( onUse ) {
			var b = el( 'button', { type: 'button', class: 'button button-small' }, t.apply );
			b.addEventListener( 'click', function () { onUse(); b.textContent = '✓'; } );
			r.appendChild( b );
		}
		return r;
	}

	function render( task, r ) {
		out.textContent = '';
		var notice = el( 'p', { class: 'description' }, '' );
		if ( task === 'all' ) {
			var all = el( 'button', { type: 'button', class: 'button button-primary' }, t.applyAll );
			out.appendChild( all );
			var labels = { title: 'SEO title', description: 'Meta description', focus_keywords: 'Focus keywords', takeaways: 'Key takeaways', faq: 'FAQ' };
			Object.keys( labels ).forEach( function ( k ) {
				if ( r[ k ] && ( ! Array.isArray( r[ k ] ) || r[ k ].length ) ) {
					out.appendChild( row( labels[ k ], r[ k ], function () { appliers[ k ]( r[ k ] ); } ) );
				}
			} );
			if ( r.schema_type && r.schema_type !== 'none' ) {
				out.appendChild( row( 'Schema', r.schema_type, function () { fillSchema( r.schema_type ); } ) );
			}
			all.addEventListener( 'click', function () {
				Object.keys( appliers ).forEach( function ( k ) { if ( r[ k ] ) { appliers[ k ]( r[ k ] ); } } );
				if ( r.schema_type && r.schema_type !== 'none' ) { fillSchema( r.schema_type ); }
				notice.textContent = t.applied;
				all.textContent = '✓';
			} );
		} else if ( task === 'title' || task === 'description' ) {
			[].concat( r[ task === 'title' ? 'titles' : 'descriptions' ] || [] ).forEach( function ( v, i ) {
				out.appendChild( row( '#' + ( i + 1 ), v, function () { appliers[ task ]( v ); } ) );
			} );
		} else if ( task === 'keywords' ) {
			out.appendChild( row( 'Focus keywords', r.focus_keywords || [], function () { appliers.focus_keywords( r.focus_keywords ); } ) );
		} else if ( task === 'takeaways' ) {
			out.appendChild( row( 'Key takeaways', r.takeaways || [], function () { appliers.takeaways( r.takeaways ); } ) );
		} else if ( task === 'faq' ) {
			out.appendChild( row( 'FAQ', r.faq || [], function () { appliers.faq( r.faq ); } ) );
		} else if ( task === 'schema' ) {
			var lines = Object.keys( r.data || {} ).map( function ( k ) { return k + ': ' + r.data[ k ]; } );
			out.appendChild( row( r.type || 'Schema', lines, function () { fillSchema( r.type, r.data ); } ) );
		} else if ( task === 'review' ) {
			var sc = el( 'div', { class: 'pkseo-ai-review' } );
			var pill = el( 'span', { class: 'pkseo-score-pill ' + ( r.score >= 80 ? 'good' : r.score >= 50 ? 'warn' : 'bad' ) }, ( t.score || 'Score' ) + ' ' );
			pill.appendChild( el( 'b', {}, ( r.score || 0 ) + '/100' ) );
			sc.appendChild( pill );
			sc.appendChild( el( 'p', {}, r.summary || '' ) );
			var ul = el( 'ol' );
			( r.suggestions || [] ).forEach( function ( s ) { ul.appendChild( el( 'li', {}, s ) ); } );
			sc.appendChild( ul );
			out.appendChild( sc );
		} else if ( task === 'links' ) {
			renderLinks( r.links || [], true );
			out.hidden = true;
			return;
		}
		out.appendChild( notice );
		out.hidden = false;
	}

	function renderLinks( links, ai ) {
		var ul = box.querySelector( '.pkseo-links-list' );
		box.querySelector( '.pkseo-links-wrap' ).open = true;
		ul.textContent = '';
		if ( ! links.length ) { ul.appendChild( el( 'li', {}, t.none ) ); return; }
		links.forEach( function ( l ) {
			var li = el( 'li' );
			li.appendChild( el( 'a', { href: l.url, target: '_blank', rel: 'noopener' }, l.title ) );
			if ( ai && l.anchor ) { li.appendChild( el( 'span', { class: 'description' }, ' — anchor: “' + l.anchor + '”' + ( l.reason ? ' · ' + l.reason : '' ) ) ); }
			var c = el( 'button', { type: 'button', class: 'button-link' }, ' ⧉' );
			c.title = 'Copy';
			c.addEventListener( 'click', function () {
				var html = ai && l.anchor ? '<a href="' + l.url + '">' + l.anchor.replace( /</g, '&lt;' ) + '</a>' : l.url;
				( navigator.clipboard ? navigator.clipboard.writeText( html ) : Promise.reject() ).then( function () { c.textContent = ' ' + t.copy; } ).catch( function () { window.prompt( 'Copy:', html ); } );
			} );
			li.appendChild( c );
			ul.appendChild( li );
		} );
	}

	if ( box ) {
		box.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '.pkseo-ai-btn' );
			var find = e.target.closest( '.pkseo-links-find' );
			if ( find ) {
				e.preventDefault();
				var d0 = editorData();
				busy( find, true );
				api( 'links?post_id=' + cfg.postId + '&title=' + encodeURIComponent( d0.title ) + '&keyword=' + encodeURIComponent( ( $( 'pkseo_focus_kw' ) || {} ).value || '' ) )
					.then( function ( r ) { renderLinks( r, false ); } )
					.catch( function ( err ) { renderLinks( [], false ); window.console && console.warn( err ); } )
					.finally( function () { busy( find, false ); } );
				return;
			}
			if ( ! b ) { return; }
			e.preventDefault();
			var task = b.dataset.task;
			var d = editorData();
			box.querySelectorAll( '.pkseo-ai-btn' ).forEach( function ( x ) { busy( x, true ); } );
			out.hidden = false;
			out.textContent = t.working;
			api( 'ai/run', {
				task: task,
				post_id: cfg.postId,
				title: d.title,
				content: d.content,
				keyword: ( $( 'pkseo_focus_kw' ) || {} ).value || ''
			} ).then( function ( r ) {
				render( task, r );
			} ).catch( function ( err ) {
				out.textContent = t.error + ' ' + err.message;
			} ).finally( function () {
				box.querySelectorAll( '.pkseo-ai-btn' ).forEach( function ( x ) { busy( x, false ); } );
			} );
		} );
	}

	/* Expose for the block editor sidebar. */
	window.PaksoftSEOAI = { api: api, run: function ( task ) {
		var b = box && box.querySelector( '.pkseo-ai-btn[data-task="' + task + '"]' );
		if ( b ) { b.click(); box.scrollIntoView( { behavior: 'smooth' } ); }
	} };

	/* =================================================================== */
	/* Bulk editor                                                          */
	/* =================================================================== */
	var bulk = document.getElementById( 'pkseo-bulk' );
	if ( ! bulk ) { return; }
	var stop = false;

	function counter( input ) {
		var c = input.parentNode.querySelector( '.pkseo-count-mini' );
		if ( ! c ) { return; }
		var max = input.classList.contains( 'pkseo-b-title' ) ? 60 : 160, len = input.value.length;
		c.textContent = len ? len + '/' + max : '';
		c.className = 'pkseo-count-mini ' + ( ! len ? '' : len > max ? 'bad' : 'good' );
	}
	bulk.querySelectorAll( '.pkseo-b-title, .pkseo-b-desc' ).forEach( function ( i ) {
		counter( i );
		i.addEventListener( 'input', function () { counter( i ); } );
	} );

	function doRow( tr, onlyEmpty ) {
		var ti = tr.querySelector( '.pkseo-b-title' ), de = tr.querySelector( '.pkseo-b-desc' ), kw = tr.querySelector( '.pkseo-b-kw' );
		if ( onlyEmpty && ti.value && de.value && kw.value ) { return Promise.resolve( 'skip' ); }
		tr.classList.add( 'is-working' );
		return api( 'ai/run', { task: 'all', post_id: +tr.dataset.id } ).then( function ( r ) {
			if ( r.title && ( ! onlyEmpty || ! ti.value ) ) { setVal( ti, r.title ); }
			if ( r.description && ( ! onlyEmpty || ! de.value ) ) { setVal( de, r.description ); }
			if ( r.focus_keywords && ( ! onlyEmpty || ! kw.value ) ) { setVal( kw, [].concat( r.focus_keywords ).join( ', ' ) ); }
			tr.classList.add( 'is-changed' );
			return 'ok';
		} ).finally( function () { tr.classList.remove( 'is-working' ); } );
	}

	bulk.addEventListener( 'click', function ( e ) {
		var one = e.target.closest( '.pkseo-bulk-row-ai' );
		var many = e.target.closest( '.pkseo-bulk-ai' );
		var st = e.target.closest( '.pkseo-bulk-stop' );
		var prog = bulk.querySelector( '.pkseo-bulk-progress' );
		if ( st ) { stop = true; return; }
		if ( one ) {
			e.preventDefault();
			busy( one, true );
			doRow( one.closest( 'tr' ), false ).catch( function ( err ) { prog.textContent = t.error + ' ' + err.message; } ).finally( function () { busy( one, false ); } );
			return;
		}
		if ( ! many ) { return; }
		e.preventDefault();
		var rows = Array.prototype.slice.call( bulk.querySelectorAll( 'tbody tr[data-id]' ) );
		var onlyEmpty = many.dataset.mode === 'empty';
		var i = 0, done = 0, errors = 0;
		stop = false;
		bulk.querySelectorAll( '.pkseo-bulk-ai' ).forEach( function ( x ) { busy( x, true ); } );
		bulk.querySelector( '.pkseo-bulk-stop' ).hidden = false;
		( function next() {
			if ( stop || i >= rows.length ) {
				bulk.querySelectorAll( '.pkseo-bulk-ai' ).forEach( function ( x ) { busy( x, false ); } );
				bulk.querySelector( '.pkseo-bulk-stop' ).hidden = true;
				prog.textContent = t.done + ' ' + done + ' ✓' + ( errors ? ' · ' + errors + ' ✗' : '' ) + ( done ? ' — ' + t.unsaved : '' );
				return;
			}
			var tr = rows[ i++ ];
			prog.textContent = i + ' / ' + rows.length + ' …';
			doRow( tr, onlyEmpty ).then( function ( res ) {
				if ( res === 'ok' ) { done++; }
				setTimeout( next, res === 'skip' ? 0 : 600 ); // Gentle on free-tier rate limits.
			} ).catch( function ( err ) {
				errors++;
				tr.classList.add( 'is-error' );
				tr.title = err.message;
				if ( /429|rate|quota|too many/i.test( err.message ) ) {
					prog.textContent = t.error + ' ' + err.message;
					i--; // Retry this row after a pause.
					errors--;
					tr.classList.remove( 'is-error' );
					setTimeout( next, 20000 );
				} else {
					setTimeout( next, 600 );
				}
			} );
		} )();
	} );
} )();
