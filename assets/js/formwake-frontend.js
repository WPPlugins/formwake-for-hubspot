/* FormWake for HubSpot frontend loader. See README.md. */
( function ( w, d ) {
	'use strict';

	var c = w.formwakeConfig;
	if ( ! c || w.formwakeStarted ) {
		return;
	}
	w.formwakeStarted = true;

	var loaded = false;

	function log() {
		if ( c.debug ) {
			w.console.log.apply( w.console, [ '[FormWake]' ].concat( [].slice.call( arguments ) ) );
		}
	}

	function call( form, method ) {
		try {
			return ( form && form[ method ]() ) || '';
		} catch ( err ) {
			return '';
		}
	}

	function push( eventName, e, withConversion ) {
		var detail = e.detail || {};
		var form;
		try {
			form = w.HubSpotFormsV4.getFormFromEvent( e );
		} catch ( err ) {}

		var data = {
			event: eventName,
			form_id: String( detail.formId || call( form, 'getFormId' ) ),
			instance_id: String( detail.instanceId || call( form, 'getInstanceId' ) ),
			// No query string (may hold PII).
			page_path: w.location.pathname
		};
		if ( withConversion ) {
			var conversionId = call( form, 'getConversionId' );
			if ( conversionId ) {
				data.conversion_id = String( conversionId );
			}
		}

		w.dataLayer = w.dataLayer || [];
		w.dataLayer.push( data );
		log( 'dataLayer.push', data );
	}

	function listen( suffix, eventName, withConversion ) {
		w.addEventListener( 'hs-form-event:' + suffix, function ( e ) {
			push( eventName, e, withConversion );
		} );
	}

	listen( 'on-ready', c.events.ready, false );
	listen( 'on-submission:success', c.events.submit, true );
	listen( 'on-submission:failed', c.events.error, false );

	var SELECTOR = '.formwake-form[data-formwake-form-id]';
	// "mounted" is an attribute so cloned markup (sliders, builders) is not mounted twice;
	// "waiting" is a property, so a clone of a waiting form is registered on its own.
	var MARK = 'data-formwake-mounted';

	// Only ever load from HubSpot's embed hosts.
	var urlOk = /^https:\/\/js(-[a-z0-9]+)?\.hsforms\.net\/forms\/embed\//.test( c.scriptUrl || '' );
	if ( ! urlOk ) {
		log( 'Bad script URL' );
	}

	function loadScript() {
		if ( loaded ) {
			return;
		}
		loaded = true;

		var s = d.createElement( 'script' );
		var attr = c.scriptAttr || {};
		// Plain JSON object from PHP: no inherited keys.
		for ( var name in attr ) {
			s.setAttribute( name, attr[ name ] );
		}
		s.src = c.scriptUrl;
		s.defer = true;
		d.head.appendChild( s );
		log( 'Loading', c.scriptUrl );
	}

	// Inserts the HubSpot container for one form. HubSpot also renders containers added after its
	// script has loaded (verified), so each form is mounted only when it is needed.
	function mount( node ) {
		if ( ! urlOk || node.hasAttribute( MARK ) ) {
			return;
		}
		node.setAttribute( MARK, '' );

		var el = d.createElement( 'div' );
		el.className = c.embedType === 'html' ? 'hs-form-html' : 'hs-form-frame';
		el.setAttribute( 'data-region', c.region );
		el.setAttribute( 'data-form-id', node.getAttribute( 'data-formwake-form-id' ) );
		el.setAttribute( 'data-portal-id', c.portalId );
		node.appendChild( el );
		log( 'Mounting form', el.getAttribute( 'data-form-id' ) );

		loadScript();
	}

	// Hidden forms (closed popup, inactive tab) do not intersect, so they load when they are shown.
	var io =
		c.lazy && 'IntersectionObserver' in w
			? new w.IntersectionObserver(
					function ( entries ) {
						for ( var i = 0; i < entries.length; i++ ) {
							if ( entries[ i ].isIntersecting ) {
								io.unobserve( entries[ i ].target );
								mount( entries[ i ].target );
							}
						}
					},
					{ rootMargin: c.rootMargin }
			  )
			: null;

	function register( node ) {
		if ( node.formwakeWaiting || node.hasAttribute( MARK ) ) {
			return;
		}
		if ( io ) {
			node.formwakeWaiting = true;
			io.observe( node );
		} else {
			mount( node );
		}
	}

	// Registers all forms inside root (default: whole document) that are not known yet.
	function scan( root ) {
		root = root || d;
		if ( root.nodeType === 1 && root.matches( SELECTOR ) ) {
			register( root );
		}
		var nodes = root.querySelectorAll ? root.querySelectorAll( SELECTOR ) : [];
		for ( var i = 0; i < nodes.length; i++ ) {
			register( nodes[ i ] );
		}
	}

	/**
	 * Public API for themes and page builders that insert forms via JavaScript:
	 * window.formwake.scan( element ) registers forms inside element.
	 */
	w.formwake = { scan: scan };

	scan( d );

	// Forms inserted later (AJAX content, page builders).
	if ( 'MutationObserver' in w && d.body ) {
		new w.MutationObserver( function ( records ) {
			for ( var i = 0; i < records.length; i++ ) {
				var added = records[ i ].addedNodes;
				for ( var j = 0; j < added.length; j++ ) {
					if ( added[ j ].nodeType === 1 ) {
						scan( added[ j ] );
					}
				}
			}
		} ).observe( d.body, { childList: true, subtree: true } );
	}
	log( io ? 'Waiting for forms to come close' : 'Lazy loading off' );
} )( window, document );
