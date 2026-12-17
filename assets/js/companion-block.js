/**
 * Manny Wenas SEO companion: block editor (Gutenberg) sidebar.
 *
 * Uses WordPress's own PluginSidebar, so the companion lives in the native
 * sidebar region (pinned Manny icon in the editor toolbar) and never overlays
 * the writing canvas. Open/closed and pinned state are persisted by core.
 *
 * Headings come from the block-editor store (core/heading blocks), not from
 * the DOM. Clicking one calls the supported selectBlock() action; no content
 * or attribute is ever changed.
 *
 * @package MannyWenasSEO
 */

( function ( wp, core ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wp.element || ! wp.data || ! core ) {
		return;
	}

	var el               = wp.element.createElement;
	var useState         = wp.element.useState;
	var useEffect        = wp.element.useEffect;
	var useRef           = wp.element.useRef;
	var Fragment         = wp.element.Fragment;
	var useSelect        = wp.data.useSelect;
	var Button           = wp.components.Button;
	var PanelBody        = wp.components.PanelBody;
	var t                = core.i18n;
	var editorApi        = wp.editor || {};
	var editPostApi      = wp.editPost || {};
	var PluginSidebar    = editorApi.PluginSidebar || editPostApi.PluginSidebar;
	var PluginSidebarMoreMenuItem = editorApi.PluginSidebarMoreMenuItem || editPostApi.PluginSidebarMoreMenuItem;

	if ( ! PluginSidebar ) {
		return;
	}

	var NAME = 'mwseo-companion';

	/** Approved monogram, traced from the approved artwork (see assets/images/mwseo-logo.svg). */
	var LOGO_PATH = 'M331.49 105.7 L314.83 105.7 L243.72 293.08 L211.65 219.25 L204.75 233.04 L237.67 310.28 L244.76 324.05 L319.61 127.41 L319.61 295.25 L331.49 294.47Z M125.55 78.43 L125.55 185.86 L137.43 215.69 L137.43 108.14 L189.19 199.88 L195.72 187.64 L135.59 78.43Z M275.4 78.49 L265.48 78.49 L197.62 201.07 L157.22 292.1 L152.47 281.76 L86.27 106.12 L69.16 106.12 L69.16 294.77 L81.16 294.77 L81.16 129.53 L86.87 141.89 L155.93 323.75 L160.78 315.03 L207.49 207.37 L263.5 107.13 L263.49 121.21 L263.49 217.63 L275.4 185.98Z';

	var icon = el(
		wp.primitives.SVG,
		{ xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 400 400', width: 24, height: 24 },
		el( wp.primitives.Circle, { cx: 200, cy: 200, r: 200, fill: '#721E97' } ),
		el( wp.primitives.Path, { d: LOGO_PATH, fill: '#ffffff' } )
	);

	// --- Block-editor helpers -------------------------------------------------

	var textCache = {};
	function textOf( value ) {
		var key = String( value == null ? '' : value );
		if ( ! Object.prototype.hasOwnProperty.call( textCache, key ) ) {
			if ( Object.keys( textCache ).length > 500 ) {
				textCache = {};
			}
			textCache[ key ] = core.plainText( key );
		}
		return textCache[ key ];
	}

	/** Preserve core's document order on WordPress 6.4 as well as newer versions. */
	function blockIdsByName( be, name ) {
		if ( ! be ) {
			return [];
		}
		if ( be.getBlocksByName ) {
			return be.getBlocksByName( name );
		}
		return be.getClientIdsWithDescendants().filter( function ( id ) {
			return be.getBlockName( id ) === name;
		} );
	}

	/** H2/H3 headings as a JSON string, so unrelated editor changes do not re-render. */
	function headingSignature( select ) {
		var be  = select( 'core/block-editor' );
		var ids = blockIdsByName( be, 'core/heading' );
		var out = [];
		ids.forEach( function ( id ) {
			var a     = be.getBlockAttributes( id ) || {};
			var level = Number( a.level ) || 2;
			if ( level === 2 || level === 3 ) {
				out.push( [ id, level, textOf( a.content ) ] );
			}
		} );
		return JSON.stringify( out );
	}

	function canvasDocuments() {
		var docs   = [ document ];
		var frames = document.querySelectorAll( 'iframe[name="editor-canvas"]' );
		Array.prototype.forEach.call( frames, function ( f ) {
			try {
				if ( f.contentDocument ) {
					docs.push( f.contentDocument );
				}
			} catch ( e ) {} // eslint-disable-line no-empty
		} );
		return docs;
	}

	/** selectBlock() focuses the block; this only makes sure it is on screen. */
	function ensureVisible( clientId ) {
		window.requestAnimationFrame( function () {
			canvasDocuments().some( function ( doc ) {
				var node = doc.getElementById( 'block-' + clientId );
				if ( ! node ) {
					return false;
				}
				var r = node.getBoundingClientRect();
				var h = doc.defaultView.innerHeight;
				if ( r.top < 0 || r.bottom > h ) {
					node.scrollIntoView( { block: 'center', behavior: 'auto' } );
				}
				return true;
			} );
		} );
	}

	function goToBlock( clientId ) {
		wp.data.dispatch( 'core/block-editor' ).selectBlock( clientId );
		ensureVisible( clientId );
	}

	function firstParagraphId() {
		var be  = wp.data.select( 'core/block-editor' );
		var ids = blockIdsByName( be, 'core/paragraph' );
		for ( var i = 0; i < ids.length; i++ ) {
			var a = be.getBlockAttributes( ids[ i ] ) || {};
			if ( textOf( a.content ) ) {
				return ids[ i ];
			}
		}
		return null;
	}

	// --- UI -------------------------------------------------------------------

	// Tabs, in the order of the writer's moment: the intent first, the structure after writing, then the packaging.
	var TABS = [ 'focus', 'headings', 'checks', 'snippet', 'advanced' ];
	// The chosen tab is a user preference in Manny's own core/preferences scope: it never touches the post.
	var PREF_SCOPE = 'mwseo';
	var PREF_KEY   = 'companionTab';
	// Checks about one field are shown under that field (Snippet tab), not in the Checks tab.
	var FIELD_CHECKS = { title: [ 'title_keyphrase' ], desc: [ 'desc_keyphrase' ], slug: [ 'slug_keyphrase', 'clean_slug' ] };
	var FIELD_CHECK_IDS = [].concat( FIELD_CHECKS.title, FIELD_CHECKS.desc, FIELD_CHECKS.slug );
	// Which tab holds a field a check can jump to.
	var FIELD_TAB = { mwseo_focus: 'focus', mwseo_related_0: 'focus', mwseo_title: 'snippet', mwseo_desc: 'snippet', mwseo_slug: 'snippet' };

	function savedTab() {
		var prefs = wp.data.select( 'core/preferences' );
		var value = prefs && prefs.get ? prefs.get( PREF_SCOPE, PREF_KEY ) : null;
		return TABS.indexOf( value ) >= 0 ? value : 'focus';
	}
	function saveTab( name ) {
		var prefs = wp.data.dispatch( 'core/preferences' );
		if ( prefs && prefs.set && savedTab() !== name ) {
			prefs.set( PREF_SCOPE, PREF_KEY, name );
		}
	}

	/** WordPress's distraction-free mode: 'core' scope from 6.5, 'core/edit-post' before. */
	function distractionFree( select ) {
		var prefs = select( 'core/preferences' );
		if ( ! prefs || ! prefs.get ) {
			return false;
		}
		return !! ( prefs.get( 'core', 'distractionFree' ) || prefs.get( 'core/edit-post', 'distractionFree' ) );
	}

	/**
	 * A value that only changes after a pause: while the writer types, the sidebar keeps showing the
	 * last settled value, so nothing in it moves per key. The first value is used at once.
	 */
	function useSettled( value ) {
		var pair = useState( value ), settled = pair[ 0 ], setSettled = pair[ 1 ];
		useEffect( function () {
			if ( value === settled ) {
				return;
			}
			var timer = setTimeout( function () { setSettled( value ); }, core.PAUSE );
			return function () { clearTimeout( timer ); };
		}, [ value ] );
		return settled;
	}

	/** Score and verdict. Neutral: the number and the words carry the meaning, not a colour. */
	function Ring( props ) {
		var res = props.res;
		return el(
			'div',
			// One announcement with the number and the verdict together.
			{ className: 'mwseo-cmp__head', 'aria-live': 'polite', 'aria-atomic': 'true' },
			el(
				'div',
				{ className: 'mwseo-ring mwseo-cmp__ring', role: 'img', 'aria-label': t.checksScore + ( res ? ': ' + res.score : '' ) },
				el( 'span', null, res ? res.score : '–' )
			),
			el( 'strong', { className: 'mwseo-cmp__verdict' }, core.verdictText( res ) )
		);
	}

	/** One check: points, message, and a way to the place it is about. */
	function checkItem( c, act ) {
		var action = act ? core.CHECK_ACTIONS[ c.id ] : null;
		if ( action && action.skipWhenOwned && core.cfg.ownsTitle ) {
			action = null;
		}
		return el(
			'li',
			{ key: c.id, className: 'mwseo-' + c.status },
			el( 'span', { className: 'mwseo-pts' }, c.na ? t.na : c.points + '/' + c.max ),
			' ' + c.message + ' ',
			action ? el( Button, { variant: 'link', className: 'mwseo-cmp__go', onClick: function () {
				act( action );
			} }, t.jump + ' ' + ( t[ action.label ] || '' ) ) : null
		);
	}

	/** The checks about one field, directly under it. */
	function FieldChecks( props ) {
		var list = ( props.res && props.res.checks || [] ).filter( function ( c ) {
			return c.message && props.ids.indexOf( c.id ) >= 0;
		} );
		if ( ! list.length ) {
			return null;
		}
		return el( 'ul', { className: 'mwseo-cmp__checks mwseo-cmp__checks--field' }, list.map( function ( c ) { return checkItem( c, null ); } ) );
	}

	/** Fields bind to core/editor metadata; mounting never creates edits. */
	function useMeta() {
		return useSelect( function ( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'meta' );
		}, [] );
	}
	function textField( meta, key, label, help, multiline ) {
		return el( multiline ? wp.components.TextareaControl : wp.components.TextControl, {
			id: 'mwseo_' + key, label: label, value: core.value( meta, key ) || '',
			help: help, onChange: function ( next ) { core.edit( key, next ); }
		} );
	}

	function FocusTab() {
		var meta = useMeta();
		// Trends and the Search Console suggestions follow the keyphrase after a pause, not per key.
		var settledFocus = useSettled( meta ? core.value( meta, 'focus' ) || '' : '' );
		if ( ! meta ) { return el( 'p', null, t.loading ); }
		var related = core.value( meta, 'related' );
		function relatedField( index ) {
			return el( wp.components.TextControl, {
				id: 'mwseo_related_' + index, label: index ? t.relatedTwo : t.relatedOne,
				value: related[ index ] || '', onChange: function ( next ) {
					var updated = [ related[ 0 ] || '', related[ 1 ] || '' ];
					updated[ index ] = next;
					core.edit( 'related', updated );
				}
			} );
		}
		return el( Fragment, null,
			textField( meta, 'focus', t.keyphrase, t.matching ),
			el( Trends, { phrase: settledFocus } ),
			relatedField( 0 ), relatedField( 1 ),
			el( 'h4', { className: 'mwseo-cmp__group' }, t.gsc ),
			el( GSC, { related: related, focus: settledFocus } )
		);
	}

	/**
	 * The post's URL slug, edited in place, with the same behaviour as WordPress's own URL panel
	 * (PostURL in the editor package): one value in the editor store (editPost({ slug })), shown decoded,
	 * no local copy that could outlive a newer value. On leaving the field it is cleaned with cleanForSlug
	 * only when what the field holds is exactly what the writer last typed in it: a value that arrived from
	 * elsewhere meanwhile (a save, another control) is left alone. Editable under the same rule as
	 * WordPress's panel: an editable permalink and the right to publish. Mounting, focusing and leaving
	 * without typing write nothing.
	 *
	 * Unlike WordPress's panel it shows the post's own slug, not the one WordPress would generate: a draft
	 * without a slug stays empty (WordPress's guess as a placeholder), so the field agrees with the slug
	 * checks, which treat a missing slug as not available (Amendment 4).
	 */
	function SlugField( props ) {
		var post = useSelect( function ( select ) {
			var ed      = select( 'core/editor' );
			var current = ed.getCurrentPost() || {};
			var type    = select( 'core' ) && select( 'core' ).getPostType ? select( 'core' ).getPostType( ed.getCurrentPostType() ) : null;
			var guess   = String( ed.getEditedPostSlug ? ed.getEditedPostSlug() || '' : '' );
			return {
				raw: ed.getEditedPostAttribute( 'slug' ) || '',
				slug: wp.url.safeDecodeURIComponent( ed.getEditedPostAttribute( 'slug' ) || '' ),
				saving: !! ( ed.isSavingPost && ed.isSavingPost() ),
				// Only a real suggestion: WordPress 6.4 falls back to the (numeric) post ID here.
				suggested: guess && guess !== String( current.id ) ? wp.url.safeDecodeURIComponent( guess ) : '',
				// Wait for the post type, as WordPress's panel does, instead of guessing.
				typeKnown: !! type,
				visible: !! ( type && type.viewable && current.link && ed.getPermalinkParts && ed.getPermalinkParts() ),
				editable: !! ( ed.isPermalinkEditable && ed.isPermalinkEditable() && current._links && current._links[ 'wp:action-publish' ] ),
				// WordPress keeps old slugs (and redirects them) only for published posts of non-hierarchical
				// types; not for private posts, pages or other hierarchical types.
				status: ed.getEditedPostAttribute( 'status' ),
				hierarchical: !! ( type && type.hierarchical )
			};
		}, [] );
		// What the writer last typed here, waiting to be cleaned on leaving. Any other change to the stored
		// slug (a save, which may store it percent-encoded; another control; an undo) cancels that, even
		// when the text shown afterwards looks the same.
		var typed  = useRef( null );
		useEffect( function () {
			if ( null !== typed.current && ( post.saving || post.raw !== typed.current ) ) {
				typed.current = null;
			}
		}, [ post.raw, post.saving ] );
		var checks = el( FieldChecks, { res: props.res, ids: FIELD_CHECKS.slug } );
		if ( ! post.typeKnown ) {
			return checks;
		}
		if ( ! post.visible || ! post.editable ) {
			// The checks stay visible even when the field is not offered.
			return el( Fragment, null, el( 'p', { className: 'mwseo-cmp__note' }, t.slugNotEditable ), checks );
		}
		function write( value ) {
			wp.data.dispatch( 'core/editor' ).editPost( { slug: value } );
		}
		var help;
		if ( 'publish' === post.status && ! post.hierarchical ) {
			help = t.slugPublished;
		} else if ( 'publish' === post.status || 'private' === post.status ) {
			help = t.slugPublishedNoRedirect;
		} else if ( ! post.slug ) {
			help = t.slugSuggested;
		}
		return el( Fragment, null,
			el( wp.components.TextControl, {
				id: 'mwseo_slug',
				label: t.slugLabel,
				value: post.slug,
				placeholder: post.slug ? undefined : post.suggested || undefined,
				help: help,
				autoComplete: 'off',
				spellCheck: false,
				onChange: function ( next ) {
					typed.current = next;
					write( next );
				},
				onBlur: function () {
					// Clean only the writer's own typing, still unsaved and unchanged in the store; leave a
					// value that came from elsewhere (or from a save) untouched. The store check is the
					// guard: the input shows the value decoded, so pasted escapes (Final%20Recap) differ
					// from it on screen. Like WordPress's panel, clean what is shown.
					var ed = wp.data.select( 'core/editor' );
					if ( null !== typed.current && ed.getEditedPostAttribute( 'slug' ) === typed.current && ! ed.isSavingPost() ) {
						var clean = wp.url.cleanForSlug( wp.url.safeDecodeURIComponent( typed.current ) );
						if ( clean !== typed.current ) {
							write( clean );
						}
					}
					typed.current = null;
				}
			} ),
			checks
		);
	}

	/**
	 * Snippet: the fields first, so the preview below cannot push the field being edited down. The
	 * preview comes from the server (MWSEO_Head::preview(), the code that prints the real tags) with the
	 * score, after the same pause in typing.
	 */
	function SnippetTab( props ) {
		var meta = useMeta();
		var link = useSettled( useSelect( function ( select ) {
			var ed = select( 'core/editor' );
			return ed.getPermalink ? ed.getPermalink() || '' : '';
		}, [] ) );
		if ( ! meta ) { return el( 'p', null, t.loading ); }
		if ( core.cfg.ownsTitle ) {
			return el( Fragment, null,
				el( 'p', null, t.ownedElsewhere ),
				el( SlugField, { res: props.res } )
			);
		}
		var preview = props.res && props.res.preview;
		return el( Fragment, null,
			textField( meta, 'title', t.seoTitle, t.titleHelp ),
			el( FieldChecks, { res: props.res, ids: FIELD_CHECKS.title } ),
			textField( meta, 'desc', t.metaDesc, t.descHelp, true ),
			el( FieldChecks, { res: props.res, ids: FIELD_CHECKS.desc } ),
			el( SlugField, { res: props.res } ),
			el( 'h4', { className: 'mwseo-cmp__group' }, t.snippetLabel ),
			preview ? el( Fragment, null,
				el( 'div', { className: 'mwseo-cmp__snippet', role: 'group', 'aria-label': t.snippetLabel },
					el( 'span', { className: 'mwseo-cmp__snippet-url' }, link ),
					el( 'span', { className: 'mwseo-cmp__snippet-title' }, preview.title ),
					el( 'span', { className: 'mwseo-cmp__snippet-desc' }, preview.desc || t.noDescription )
				),
				el( 'p', { className: 'mwseo-cmp__snippet-count' },
					t.titleLength.replace( '%d', String( preview.title.length ) ) + ' · ' + t.descLength.replace( '%d', String( preview.desc.length ) ) )
			) : el( 'p', { className: 'mwseo-cmp__empty' }, t.analysing )
		);
	}

	function AdvancedTab() {
		var meta = useMeta();
		if ( ! meta ) { return el( 'p', null, t.loading ); }
		return el( Fragment, null,
			[ 'noindex', 'nofollow', 'cornerstone' ].map( function ( key ) {
				return el( wp.components.CheckboxControl, { key: key, id: 'mwseo_' + key, label: t[ key ],
					help: 'cornerstone' === key ? t.cornerstoneHelp : undefined,
					checked: !! core.value( meta, key ), onChange: function ( next ) { core.edit( key, next ); } } );
			} )
		);
	}

	function Trends( props ) {
		var pair = useState( null ), result = pair[ 0 ], setResult = pair[ 1 ];
		useEffect( function () {
			// The line keeps its place; a score is only shown for the keyphrase it belongs to.
			if ( ! core.cfg.ajax || ! props.phrase.trim() ) { setResult( null ); return; }
			var active = true, controller = new window.AbortController();
			var timer = setTimeout( function () {
				var ajax = core.cfg.ajax;
				var body = new window.URLSearchParams( { action: ajax.action, nonce: ajax.nonce, keyphrase: props.phrase.trim() } );
				window.fetch( ajax.url, { method: 'POST', body: body, signal: controller.signal } )
					.then( function ( response ) { return response.json(); } )
					.then( function ( response ) {
						if ( ! active ) {
							return; // An older request after cleanup: leave the line alone.
						}
						setResult( response && response.success && response.data ? { phrase: props.phrase, data: response.data } : null );
					} ).catch( function () { if ( active ) { setResult( null ); } } );
			}, 0 );
			return function () { active = false; clearTimeout( timer ); controller.abort(); };
		}, [ props.phrase ] );
		if ( ! core.cfg.ajax ) {
			return null;
		}
		// The line keeps its place while there is no score, so nothing below it jumps when one arrives.
		var current = result && result.phrase === props.phrase ? result.data : null;
		return el( 'p', { className: 'mwseo-trends' }, current ? t.trends + ': ' + t.average + ' ' + current.average + '/100' : '\u00a0' );
	}

	// Search Console rows for this post, kept while the editor is open so switching tabs does not ask again.
	var gscRows = null;
	function GSC( props ) {
		var pair = useState( gscRows ), rows = pair[ 0 ], setRows = pair[ 1 ];
		var errorPair = useState( '' ), error = errorPair[ 0 ], setError = errorPair[ 1 ];
		var showPair = useState( false ), show = showPair[ 0 ], setShow = showPair[ 1 ];
		useEffect( function () {
			if ( ! core.cfg.hasGsc || gscRows ) { return; }
			var active = true;
			wp.apiFetch( { path: '/mwseo/v1/gsc/' + core.cfg.postId } ).then( function ( result ) {
				gscRows = result.rows || [];
				if ( active ) { setRows( gscRows ); }
			} ).catch( function ( err ) { if ( active ) { setError( err.message || t.error ); } } );
			return function () { active = false; };
		}, [] );
		function useQuery( query ) {
			var related = [ props.related[ 0 ] || '', props.related[ 1 ] || '' ];
			related[ related[ 0 ] ? 1 : 0 ] = query;
			core.edit( 'related', related );
		}
		var suggestions = ( rows || [] ).filter( function ( row ) { return row.query.toLowerCase() !== props.focus.toLowerCase(); } ).slice( 0, 6 );
		// One state line, and the only live region here: not connected, error, loading or no data.
		var state = ! core.cfg.hasGsc ? t.notConnected : error || ( rows === null ? t.analysing : ( ! rows.length ? t.noData : '' ) );
		return el( Fragment, null,
			el( Button, { className: 'mwseo-cmp__gsc-suggest', variant: 'secondary', 'aria-expanded': show, onClick: function () { setShow( ! show ); } }, t.suggest ),
			el( 'p', { className: 'mwseo-cmp__gsc-state', role: 'status' }, state ),
			show && rows && rows.length ? ( suggestions.length
				? el( 'ul', { className: 'mwseo-cmp__suggestions' }, suggestions.map( function ( row ) { return el( 'li', { key: row.query }, row.query + ' (' + row.impressions + ') ',
					el( Button, { variant: 'link', 'aria-label': t.useQuery.replace( '%s', row.query ), onClick: function () { useQuery( row.query ); } }, t.use ) ); } ) )
				: el( 'p', null, t.noSuggestions ) ) : null,
			! rows || ! rows.length ? null :
					el( 'table', { className: 'mwseo-cmp__queries' },
						el( 'thead', null, el( 'tr', null, [ t.query, t.clicks, t.impressions, t.position ].map( function ( label ) { return el( 'th', { key: label }, label ); } ) ) ),
						el( 'tbody', null, rows.slice( 0, 10 ).map( function ( row ) { return el( 'tr', { key: row.query },
							[ row.query, row.clicks, row.impressions, row.position ].map( function ( cell, index ) { return el( 'td', { key: index }, cell ); } ) ); } ) )
					)
		);
	}

	function Companion() {
		var _res    = useState( core.latest() );
		var res     = _res[ 0 ];
		var setRes  = _res[ 1 ];
		var _msg    = useState( '' );
		var msg     = _msg[ 0 ];
		var setMsg  = _msg[ 1 ];
		var listRef = useRef( null );
		var overviewRef = useRef( null );
		// The tab only changes when the writer chooses one (a tab, or a "Go to" link); never by itself.
		var tabPair = useState( savedTab ), tab = tabPair[ 0 ], setTab = tabPair[ 1 ];
		// Bumped when a link (not the tab list) switches tabs, so the tab list remounts on that tab.
		var jumpPair = useState( 0 ), jumps = jumpPair[ 0 ], setJumps = jumpPair[ 1 ];

		useEffect( function () {
			setRes( core.latest() );
			return core.onScore( setRes );
		}, [] );

		// Headings and their count follow the text after a pause in typing, like the score.
		var signature = useSettled( useSelect( headingSignature, [] ) );
		var hidden    = useSelect( distractionFree, [] );
		var headings  = JSON.parse( signature );

		// Cleared first, so the same message is announced again when the same thing happens twice.
		function say( key ) {
			setMsg( '' );
			if ( key ) {
				window.requestAnimationFrame( function () { setMsg( t[ key ] || '' ); } );
			}
		}

		// The overview sticks just below WordPress's own sidebar header (which is sticky too), and the
		// sidebar's scroll area keeps both heights free when it scrolls a focused control into view,
		// so neither can cover it.
		useEffect( function () {
			var node = overviewRef.current;
			var sidebar = node && node.closest( '.interface-complementary-area' );
			if ( ! sidebar || ! window.ResizeObserver ) {
				return;
			}
			// The element that scrolls differs per WordPress version (the sidebar itself, or its wrapper in 6.4).
			var area = sidebar;
			for ( var el2 = node.parentElement; el2 && el2 !== document.body; el2 = el2.parentElement ) {
				if ( /auto|scroll/.test( window.getComputedStyle( el2 ).overflowY ) && el2.scrollHeight > el2.clientHeight ) {
					area = el2;
					break;
				}
			}
			var header = sidebar.querySelector( '.interface-complementary-area-header' );
			// The overview only grows while the editor is open, never shrinks back: a shorter verdict after
			// the next pause leaves the tabs where they are.
			var tallest = 0;
			function update() {
				var top = header ? header.offsetHeight : 0;
				node.style.top = top + 'px';
				node.style.minHeight = '';
				tallest = Math.max( tallest, node.offsetHeight );
				node.style.minHeight = tallest + 'px';
				var sticky = window.getComputedStyle( node ).position === 'sticky';
				area.style.scrollPaddingTop = sticky ? ( top + node.offsetHeight ) + 'px' : '';
			}
			var observer = new window.ResizeObserver( update );
			observer.observe( node );
			if ( header ) {
				observer.observe( header );
			}
			// A new window size (or zoom) starts over: the reserved height belongs to the old layout.
			function resized() {
				tallest = 0;
				update();
			}
			window.addEventListener( 'resize', resized );
			update();
			return function () {
				observer.disconnect();
				window.removeEventListener( 'resize', resized );
				node.style.minHeight = '';
				area.style.scrollPaddingTop = '';
			};
		}, [ hidden ] );

		function choose( name ) {
			setTab( name );
			saveTab( name );
		}
		function jumpTo( name, then ) {
			choose( name );
			setJumps( function ( n ) { return n + 1; } );
			// Two frames: one for the tab list to remount, one for the panel to render.
			window.requestAnimationFrame( function () { window.requestAnimationFrame( then ); } );
		}

		function field( id ) {
			jumpTo( FIELD_TAB[ id ] || 'focus', function () { say( core.focusField( id ) ); } );
		}

		function intro() {
			var id = firstParagraphId();
			if ( id ) {
				say( '' );
				goToBlock( id );
			} else {
				say( 'noIntro' );
			}
		}

		function showHeadings() {
			say( '' );
			jumpTo( 'headings', function () {
				// The first heading, or the "no headings yet" line when there is none, so focus is never lost.
				var target = listRef.current && ( listRef.current.querySelector( 'button' ) || listRef.current.querySelector( '.mwseo-cmp__empty' ) );
				if ( target ) {
					target.focus();
				}
			} );
		}

		function act( action ) {
			if ( action.type === 'field' ) {
				field( action.id );
			} else if ( action.type === 'intro' ) {
				intro();
			} else if ( action.type === 'headings' ) {
				showHeadings();
			}
		}

		if ( hidden ) {
			return null;
		}

		// Group H3 under the H2 before it. An H3 with no H2 before it stays top level.
		var tree = [];
		var count = { 2: 0, 3: 0 };
		headings.forEach( function ( h ) {
			var node = { id: h[ 0 ], level: h[ 1 ], text: h[ 2 ], children: [] };
			count[ node.level === 3 ? 3 : 2 ]++;
			if ( node.level === 3 && tree.length ) {
				tree[ tree.length - 1 ].children.push( node );
			} else {
				tree.push( node );
			}
		} );

		function headingItem( n ) {
			var label = t.goToHeading.replace( '%1$s', n.level === 3 ? t.level3 : t.level2 ).replace( '%2$s', n.text || t.untitled );
			return el(
				'li',
				{ key: n.id, className: 'mwseo-cmp__heading mwseo-cmp__heading--h' + n.level },
				el(
					Button,
					{ className: 'mwseo-cmp__heading-btn', variant: 'tertiary', 'aria-label': label, onClick: function () {
						say( '' );
						goToBlock( n.id );
					} },
					el( 'span', { className: 'mwseo-cmp__level', 'aria-hidden': 'true' }, n.level === 3 ? t.level3 : t.level2 ),
					el( 'span', { className: 'mwseo-cmp__heading-text' }, n.text || t.untitled )
				),
				n.children.length ? el( 'ul', { className: 'mwseo-cmp__sub' }, n.children.map( headingItem ) ) : null
			);
		}

		// The Checks tab holds the checks about the text itself; field checks sit under their field.
		// With another SEO plugin in charge there are no title and description fields here, so their checks
		// stay in this list: every check that counts towards the score can be read somewhere.
		var fieldIds = core.cfg.ownsTitle ? FIELD_CHECKS.slug : FIELD_CHECK_IDS;
		var textChecks = ( res && res.checks ? res.checks : [] ).filter( function ( c ) {
			return c.message && fieldIds.indexOf( c.id ) < 0;
		} );

		function panel( name ) {
			if ( 'focus' === name ) {
				return el( FocusTab );
			}
			if ( 'headings' === name ) {
				return el( 'div', { ref: listRef },
					tree.length
						? el( 'ul', { className: 'mwseo-cmp__headings' }, tree.map( headingItem ) )
						: el( 'p', { className: 'mwseo-cmp__empty', tabIndex: -1 }, t.noHeadings )
				);
			}
			if ( 'checks' === name ) {
				return el( Fragment, null,
					el( 'p', { className: 'mwseo-cmp__note' }, t.scoreNote ),
					el( 'ul', { className: 'mwseo-cmp__checks' }, textChecks.map( function ( c ) { return checkItem( c, act ); } ) ),
					( res && res.notices || [] ).length
						? el( 'ul', { className: 'mwseo-cmp__notices' }, res.notices.map( function ( notice, index ) { return el( 'li', { key: index }, notice ); } ) )
						: null
				);
			}
			if ( 'snippet' === name ) {
				return el( SnippetTab, { res: res, say: say } );
			}
			return el( AdvancedTab );
		}

		// Always the same labels in the same place (dashes until the first result), so the tabs below
		// do not move when a result arrives.
		var labels = core.cfg.sectionLabels || {};
		var sections = Object.keys( labels ).map( function ( key ) {
			var section = res && res.sections && res.sections[ key ];
			return labels[ key ] + ' ' + ( ! section ? '–' : section.na ? t.na : section.points + '/' + section.max );
		} ).join( ' · ' );

		return el(
			'div',
			{ className: 'mwseo-cmp' },
			el( 'div', { className: 'mwseo-cmp__overview', ref: overviewRef },
				el( Ring, { res: res } ),
				el( 'p', { className: 'mwseo-cmp__sections' }, sections ),
				el( 'p', { className: 'mwseo-cmp__summary' },
					t.headingCount.replace( '%1$d', String( count[ 2 ] ) ).replace( '%2$d', String( count[ 3 ] ) ) + ' · ',
					el( Button, { variant: 'link', className: 'mwseo-cmp__to-checks', onClick: function () { jumpTo( 'checks', function () {} ); } }, t.viewChecks )
				)
			),
			el( wp.components.TabPanel, {
				key: 'tabs-' + jumps,
				className: 'mwseo-cmp__tabs',
				initialTabName: tab,
				onSelect: function ( name ) {
					if ( name !== tab ) {
						choose( name );
					}
				},
				tabs: [
					{ name: 'focus', title: t.tabFocus },
					{ name: 'headings', title: t.tabHeadings },
					{ name: 'checks', title: t.tabChecks },
					{ name: 'snippet', title: t.tabSnippet },
					{ name: 'advanced', title: t.tabAdvanced }
				]
			}, function ( selected ) {
				return el( 'div', { className: 'mwseo-cmp__panel' }, panel( selected.name ) );
			} ),
			el( 'p', { className: 'mwseo-cmp__status', role: 'status' }, msg )
		);
	}

	function Plugin() {
		return el(
			Fragment,
			null,
			PluginSidebarMoreMenuItem ? el( PluginSidebarMoreMenuItem, { target: NAME, icon: icon }, t.title ) : null,
			el( PluginSidebar, { name: NAME, title: t.title, icon: icon, className: 'mwseo-cmp-sidebar' }, el( Companion ) )
		);
	}

	wp.plugins.registerPlugin( NAME, { render: Plugin, icon: icon } );
} )( window.wp, window.mwseoCompanion );
