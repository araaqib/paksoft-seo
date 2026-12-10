/* Paksoft SEO – block editor sidebar panel (scores + AI shortcuts). Fields stay in the meta box so saving is unchanged. */
( function ( wp ) {
	'use strict';
	if ( ! wp || ! wp.plugins || ! wp.element ) { return; }
	var el = wp.element.createElement;
	var useState = wp.element.useState, useEffect = wp.element.useEffect;
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	var Button = wp.components.Button;
	if ( ! Panel ) { return; }
	var cfg = window.PaksoftSEO || { i18n: {} };

	function Pill( props ) {
		var v = props.value;
		var cls = null === v || undefined === v ? '' : v >= 80 ? 'good' : v >= 50 ? 'warn' : 'bad';
		return el( 'span', { className: 'pkseo-score-pill ' + cls }, props.label + ' ', el( 'b', null, null === v || undefined === v ? '–' : v + '/100' ) );
	}

	function SEOPanel() {
		var st = useState( window.PaksoftSEOScores || {} );
		var scores = st[ 0 ], set = st[ 1 ];
		useEffect( function () {
			var h = function ( e ) { set( e.detail ); };
			document.addEventListener( 'pkseo-scores', h );
			return function () { document.removeEventListener( 'pkseo-scores', h ); };
		}, [] );
		var go = function () {
			var b = document.getElementById( 'paksoft-seo' );
			if ( b ) { b.scrollIntoView( { behavior: 'smooth' } ); }
		};
		var kids = [
			el( 'p', { key: 's' }, el( Pill, { label: 'SEO', value: scores.seo } ), ' ', el( Pill, { label: 'Read', value: scores.read } ) )
		];
		if ( cfg.ai ) {
			kids.push( el( Button, { key: 'a', variant: 'primary', onClick: function () { window.PaksoftSEOAI.run( 'all' ); } }, '✨ AI: generate all SEO' ) );
			kids.push( el( 'p', { key: 'b', style: { marginTop: '8px' } },
				el( Button, { variant: 'secondary', size: 'small', onClick: function () { window.PaksoftSEOAI.run( 'review' ); } }, 'AI review' ), ' ',
				el( Button, { variant: 'secondary', size: 'small', onClick: function () { window.PaksoftSEOAI.run( 'faq' ); } }, 'AI FAQ' )
			) );
		}
		kids.push( el( Button, { key: 'c', variant: 'link', onClick: go }, 'Open SEO box ↓' ) );
		return el( Panel, { name: 'paksoft-seo-panel', title: 'Paksoft SEO', className: 'pkseo-sidebar' }, kids );
	}

	wp.plugins.registerPlugin( 'paksoft-seo', { render: SEOPanel, icon: 'chart-line' } );
} )( window.wp );
