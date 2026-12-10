/* Paksoft SEO admin – dependency-free (no jQuery, no build step). */
( function () {
	'use strict';
	var cfg = window.PaksoftSEO || { sep: '-', sitename: '', i18n: {} };

	/* ---------- Media picker ---------- */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.pkseo-media-btn' );
		if ( ! btn || ! window.wp || ! wp.media ) {
			return;
		}
		e.preventDefault();
		var input = document.getElementById( btn.dataset.target );
		var frame = wp.media( { title: cfg.i18n.select, button: { text: cfg.i18n.use }, library: { type: 'image' }, multiple: false } );
		frame.on( 'select', function () {
			var a = frame.state().get( 'selection' ).first().toJSON();
			input.value = a.url;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		frame.open();
	} );

	/* ---------- Check all ---------- */
	document.addEventListener( 'change', function ( e ) {
		if ( e.target.classList.contains( 'pkseo-check-all' ) ) {
			e.target.closest( 'table' ).querySelectorAll( 'tbody input[type=checkbox]' ).forEach( function ( c ) {
				c.checked = e.target.checked;
			} );
		}
	} );

	/* ---------- FAQ editor ---------- */
	document.addEventListener( 'click', function ( e ) {
		var add = e.target.closest( '.pkseo-faq-add' );
		var rm = e.target.closest( '.pkseo-faq-remove' );
		if ( add ) {
			e.preventDefault();
			var rows = add.parentNode.querySelector( '.pkseo-faq-rows' );
			var row = rows.querySelector( '.pkseo-faq-row' ).cloneNode( true );
			row.querySelectorAll( 'input, textarea' ).forEach( function ( f ) { f.value = ''; } );
			rows.appendChild( row );
			row.querySelector( 'input' ).focus();
		} else if ( rm ) {
			e.preventDefault();
			var all = rm.closest( '.pkseo-faq-rows' ).querySelectorAll( '.pkseo-faq-row' );
			var r = rm.closest( '.pkseo-faq-row' );
			if ( all.length > 1 ) {
				r.remove();
			} else {
				r.querySelectorAll( 'input, textarea' ).forEach( function ( f ) { f.value = ''; } );
			}
			document.dispatchEvent( new Event( 'pkseo-faq-change' ) );
		}
	} );

	/* ---------- Post SEO box ---------- */
	var box = document.querySelector( '.pkseo-box' );
	if ( ! box ) {
		return;
	}
	var $ = function ( id ) { return document.getElementById( id ); };
	var titleIn = $( 'pkseo_title' ), descIn = $( 'pkseo_desc' ), kwIn = $( 'pkseo_focus_kw' );
	var pvTitle = box.querySelector( '.pkseo-preview-title' ), pvDesc = box.querySelector( '.pkseo-preview-desc' );
	var analysis = box.querySelector( '.pkseo-analysis' );

	function editorData() {
		var title = '', content = '', slug = '', excerpt = '';
		if ( window.wp && wp.data && wp.data.select( 'core/editor' ) ) {
			var ed = wp.data.select( 'core/editor' );
			title = ed.getEditedPostAttribute( 'title' ) || '';
			content = ed.getEditedPostContent() || '';
			slug = ed.getEditedPostAttribute( 'slug' ) || '';
			excerpt = ed.getEditedPostAttribute( 'excerpt' ) || '';
		} else {
			title = ( $( 'title' ) || {} ).value || '';
			if ( window.tinymce && tinymce.get( 'content' ) && ! tinymce.get( 'content' ).isHidden() ) {
				content = tinymce.get( 'content' ).getContent();
			} else {
				content = ( $( 'content' ) || {} ).value || '';
			}
			slug = ( $( 'post_name' ) || {} ).value || '';
			excerpt = ( $( 'excerpt' ) || {} ).value || '';
		}
		return { title: title, content: content, slug: slug, excerpt: excerpt };
	}

	function strip( html ) {
		var d = document.createElement( 'div' );
		d.innerHTML = html.replace( /<!--[\s\S]*?-->/g, ' ' );
		return ( d.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	}

	function fill( tpl, d ) {
		return tpl
			.replace( /%%title%%/g, d.title )
			.replace( /%%sitename%%/g, cfg.sitename )
			.replace( /%%sep%%/g, cfg.sep )
			.replace( /%%[a-z_]+%%/g, '' )
			.replace( /\s+/g, ' ' )
			.trim();
	}

	function count( el ) {
		var c = box.querySelector( '.pkseo-count[data-for="' + el.id + '"]' );
		if ( ! c ) { return; }
		var len = ( el.value || el.placeholder || '' ).length, max = +c.dataset.max;
		c.textContent = len + ' / ' + max;
		c.className = 'pkseo-count ' + ( len === 0 ? '' : len > max ? 'bad' : len < max * 0.5 ? 'warn' : 'good' );
	}

	function check( ok, text ) {
		return '<li class="' + ( ok ? 'good' : 'bad' ) + '">' + ( ok ? '✓ ' : '✗ ' ) + text + '</li>';
	}

	function update() {
		var d = editorData();
		var text = strip( d.content );
		var title = titleIn.value ? fill( titleIn.value, d ) : fill( box.dataset.titleTemplate, d );
		var desc = descIn.value || strip( d.excerpt ) || text.slice( 0, 155 );
		pvTitle.textContent = title.length > 62 ? title.slice( 0, 60 ) + '…' : title;
		pvDesc.textContent = desc.length > 160 ? desc.slice( 0, 157 ) + '…' : desc;
		count( titleIn );
		count( descIn );

		var kws = ( kwIn.value || '' ).split( ',' ).map( function ( k ) { return k.trim().toLowerCase(); } ).filter( Boolean );
		var kw = kws[ 0 ] || '';
		var words = text ? text.split( /\s+/ ).length : 0;
		var html = '';
		if ( kw ) {
			var lc = text.toLowerCase();
			var occurrences = lc.split( kw ).length - 1;
			var density = words ? ( occurrences * kw.split( /\s+/ ).length / words ) * 100 : 0;
			var first = lc.slice( 0, Math.max( 300, Math.floor( lc.length * 0.1 ) ) );
			var slugKw = kw.normalize( 'NFKD' ).replace( /[^\w\s-]/g, '' ).replace( /\s+/g, '-' );
			html += check( title.toLowerCase().indexOf( kw ) > -1, 'Focus keyword in SEO title' );
			html += check( desc.toLowerCase().indexOf( kw ) > -1, 'Focus keyword in meta description' );
			html += check( ! slugKw || decodeURIComponent( d.slug ).toLowerCase().indexOf( slugKw ) > -1 || decodeURIComponent( d.slug ).toLowerCase().indexOf( kw ) > -1, 'Focus keyword in URL' );
			html += check( first.indexOf( kw ) > -1, 'Focus keyword at the beginning of the content' );
			html += check( density >= 0.5 && density <= 3, 'Keyword density ' + density.toFixed( 1 ) + '% (aim for 0.5–3%)' );
			html += check( /<h[2-4][^>]*>[^<]*/i.test( d.content ) && new RegExp( '<h[2-4][^>]*>[^<]*' + kw.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ), 'i' ).test( d.content ), 'Focus keyword in a subheading' );
		}
		kws.slice( 1, 5 ).forEach( function ( k ) {
			var n = text.toLowerCase().split( k ).length - 1;
			html += check( n > 0, 'Secondary keyword "' + k + '" used ' + n + '×' + ( n ? '' : ' – mention it at least once' ) );
		} );
		html += check( words >= 300, 'Content length: ' + words + ' words (300+ recommended)' );
		html += check( /<img[^>]+alt=["'][^"']+["']/i.test( d.content ) || ! /<img/i.test( d.content ), 'Images have alt text' );
		html += check( /<a\s[^>]*href=["'](https?:)?\/\//i.test( d.content ), 'Contains links' );
		html += check( title.length >= 30 && title.length <= 62, 'SEO title length ' + title.length + ' chars (30–60)' );
		html += check( desc.length >= 70 && desc.length <= 160, 'Meta description length ' + desc.length + ' chars (70–160)' );
		analysis.innerHTML = html;
		aiChecks( d, text, desc );
		readability( d.content, text );
		scores();
	}

	/* ---------- Readability ---------- */
	var readList = box.querySelector( '.pkseo-readability' );
	var isEn = /^en/i.test( cfg.locale || 'en' );
	var transitions = /\b(however|therefore|because|for example|for instance|in addition|moreover|furthermore|meanwhile|finally|first|second|third|also|although|as a result|consequently|in contrast|on the other hand|similarly|in short|in conclusion|instead|still|then|thus|so|but|besides|overall|specifically|likewise|nevertheless|otherwise|after|before|while|since|unless)\b/i;
	function syllables( w ) {
		w = w.toLowerCase().replace( /[^a-z]/g, '' );
		if ( ! w ) { return 0; }
		if ( w.length <= 3 ) { return 1; }
		w = w.replace( /(?:[^laeiouy]es|ed|[^laeiouy]e)$/, '' ).replace( /^y/, '' );
		var m = w.match( /[aeiouy]{1,2}/g );
		return m ? m.length : 1;
	}
	function readability( html, text ) {
		if ( ! readList ) { return; }
		var sentences = text.split( /(?<=[.!?\u061F\u06D4\u3002])\s+/ ).map( function ( s ) { return s.trim(); } ).filter( function ( s ) { return s.split( /\s+/ ).length > 2; } );
		var paras = ( html.match( /<p[^>]*>[\s\S]*?<\/p>/gi ) || [] ).map( strip ).filter( Boolean );
		if ( ! paras.length && text ) { paras = text.split( /\n{2,}/ ); }
		var out = '';
		if ( ! sentences.length ) {
			readList.innerHTML = '<li>' + 'Add some content to see readability.' + '</li>';
			return;
		}
		var long = sentences.filter( function ( s ) { return s.split( /\s+/ ).length > 20; } ).length;
		var longPct = Math.round( long / sentences.length * 100 );
		out += check( longPct <= 25, longPct + '% of sentences are longer than 20 words (keep under 25%)' );
		var longParas = paras.filter( function ( p ) { return p.split( /\s+/ ).length > 150; } ).length;
		out += check( ! longParas, longParas ? longParas + ' paragraph(s) over 150 words – split them' : 'Paragraphs are a good length' );
		// Text between subheadings.
		var sections = html.split( /<h[2-6][^>]*>/i ).map( function ( s ) { return strip( s ).split( /\s+/ ).filter( Boolean ).length; } );
		var bigSection = Math.max.apply( null, sections.concat( [ 0 ] ) );
		var words = text.split( /\s+/ ).length;
		out += check( words < 300 || bigSection <= 350, bigSection > 350 && words >= 300 ? 'A section has ' + bigSection + ' words without a subheading – add H2/H3s' : 'Subheadings are well distributed' );
		// Repeated sentence starts.
		var starts = sentences.map( function ( s ) { return s.split( /\s+/ )[ 0 ].toLowerCase().replace( /[^\p{L}\p{N}]/gu, '' ); } ), rep = 0;
		for ( var i = 2; i < starts.length; i++ ) { if ( starts[ i ] && starts[ i ] === starts[ i - 1 ] && starts[ i ] === starts[ i - 2 ] ) { rep++; } }
		out += check( ! rep, rep ? rep + '× three sentences in a row start with the same word' : 'Varied sentence beginnings' );
		if ( isEn ) {
			var w = text.split( /\s+/ ).filter( Boolean ), syl = 0;
			w.forEach( function ( x ) { syl += syllables( x ); } );
			var flesch = Math.round( 206.835 - 1.015 * ( w.length / sentences.length ) - 84.6 * ( syl / w.length ) );
			var label = flesch >= 60 ? 'easy' : flesch >= 50 ? 'fairly difficult' : 'difficult';
			out += check( flesch >= 50, 'Flesch reading ease ' + flesch + ' (' + label + '; 60+ is ideal for the web)' );
			var passive = sentences.filter( function ( s ) { return /\b(am|is|are|was|were|be|been|being)\s+(\w+ly\s+)?\w+(ed|en|wn|ung|ought)\b/i.test( s ); } ).length;
			var pPct = Math.round( passive / sentences.length * 100 );
			out += check( pPct <= 10, pPct + '% passive voice (keep under 10%)' );
			var tr = sentences.filter( function ( s ) { return transitions.test( s ); } ).length;
			var tPct = Math.round( tr / sentences.length * 100 );
			out += check( tPct >= 20, tPct + '% of sentences use transition words (aim for 20%+)' );
		}
		readList.innerHTML = out;
	}

	/* ---------- Scores ---------- */
	function pct( list ) {
		if ( ! list ) { return null; }
		var all = list.querySelectorAll( 'li.good, li.bad' ).length;
		return all ? Math.round( list.querySelectorAll( 'li.good' ).length / all * 100 ) : null;
	}
	function scores() {
		var s = { seo: pct( analysis ), read: pct( readList ) };
		box.querySelectorAll( '.pkseo-score-pill' ).forEach( function ( el ) {
			var v = s[ el.dataset.kind ];
			el.querySelector( 'b' ).textContent = null === v ? '–' : v + '/100';
			el.className = 'pkseo-score-pill ' + ( null === v ? '' : v >= 80 ? 'good' : v >= 50 ? 'warn' : 'bad' );
		} );
		window.PaksoftSEOScores = s;
		document.dispatchEvent( new CustomEvent( 'pkseo-scores', { detail: s } ) );
	}

	/* ---------- Schema field groups ---------- */
	var schemaSel = $( 'pkseo_schema' );
	if ( schemaSel ) {
		var def = ( schemaSel.options[ 0 ].text.match( /\(([^)]+)\)/ ) || [] )[ 1 ] || '';
		var toggleSchema = function () {
			var t = schemaSel.value || def;
			box.querySelectorAll( '.pkseo-schema-fields' ).forEach( function ( f ) {
				var wcProduct = f.dataset.type === 'Product' && f.querySelector( '.description' );
				f.hidden = ! ( f.dataset.type === t || wcProduct );
			} );
		};
		schemaSel.addEventListener( 'change', toggleSchema );
		toggleSchema();
	}

	/* ---------- AI readiness ---------- */
	var aiList = box.querySelector( '.pkseo-ai-checks' );
	function aiChecks( d, text, desc ) {
		if ( ! aiList ) { return; }
		var takeaways = ( ( $( 'pkseo_takeaways' ) || {} ).value || '' ).split( /\n/ ).filter( function ( l ) { return l.trim(); } );
		var faqQs = Array.prototype.filter.call( box.querySelectorAll( '.pkseo-faq-row input' ), function ( i ) { return i.value.trim(); } );
		var qHeadings = ( d.content.match( /<h[2-4][^>]*>[^<]*\?\s*<\/h[2-4]>/gi ) || [] ).length;
		var firstP = d.content.match( /<p[^>]*>([\s\S]*?)<\/p>/i );
		var firstWords = firstP ? strip( firstP[ 1 ] ).split( /\s+/ ).filter( Boolean ).length : 0;
		var hasList = /<(ul|ol|table)[\s>]/i.test( d.content );
		var hasExternal = new RegExp( '<a\\s[^>]*href=["\']https?://(?!' + location.hostname.replace( /\./g, '\\.' ) + ')', 'i' ).test( d.content );
		var a = cfg.author || {};
		var h = '';
		h += check( takeaways.length >= 2 && takeaways.length <= 6, 'Key takeaways: ' + takeaways.length + ' (aim for 3–5 short facts)' );
		h += check( faqQs.length > 0 || qHeadings > 0, 'Questions answered (FAQ: ' + faqQs.length + ', question headings: ' + qHeadings + ')' );
		h += check( firstWords >= 15 && firstWords <= 80, 'First paragraph gives a direct answer (' + firstWords + ' words; 15–80 is ideal)' );
		h += check( hasList, 'Uses a list or table (easy for AI to extract)' );
		h += check( hasExternal, 'Cites at least one external source' );
		h += check( desc.length >= 70, 'Has a clear summary (meta description)' );
		h += check( !! a.bio, 'Author has a biography (Users → Profile)' );
		h += check( !! a.job, 'Author has a job title (Users → Profile → Paksoft SEO)' );
		h += check( !! a.links, 'Author has profile links (sameAs)' );
		aiList.innerHTML = h;
	}

	var timer;
	function schedule() {
		clearTimeout( timer );
		timer = setTimeout( update, 400 );
	}
	[ titleIn, descIn, kwIn ].forEach( function ( el ) { el.addEventListener( 'input', schedule ); } );
	box.addEventListener( 'input', function ( e ) {
		if ( e.target.closest( '.pkseo-ai' ) ) { schedule(); }
	} );
	document.addEventListener( 'pkseo-faq-change', schedule );
	document.addEventListener( 'input', function ( e ) {
		if ( e.target && ( e.target.id === 'title' || e.target.id === 'content' ) ) { schedule(); }
	} );
	if ( window.wp && wp.data && wp.data.subscribe ) {
		wp.data.subscribe( schedule );
	}
	if ( window.tinymce && tinymce.on ) {
		var hook = function ( ed ) { if ( ed && ed.on ) { ed.on( 'keyup change SetContent', schedule ); } };
		tinymce.on( 'AddEditor', function ( e ) { hook( e.editor ); } );
		if ( tinymce.get( 'content' ) ) { hook( tinymce.get( 'content' ) ); }
	}
	update();
	window.PaksoftSEOBox = { data: editorData, update: schedule, strip: strip };
} )();
