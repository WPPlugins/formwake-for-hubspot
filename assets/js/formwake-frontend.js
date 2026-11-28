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

	var nodes = d.querySelectorAll( '.formwake-form[data-formwake-form-id]' );

	function load() {
		if ( loaded ) {
			return;
		}
		loaded = true;

		// Only ever load from HubSpot's embed hosts.
		if ( ! /^https:\/\/js(-[a-z0-9]+)?\.hsforms\.net\/forms\/embed\//.test( c.scriptUrl || '' ) ) {
			log( 'Bad script URL' );
			return;
		}

		var cls = c.embedType === 'html' ? 'hs-form-html' : 'hs-form-frame';
		for ( var i = 0; i < nodes.length; i++ ) {
			var el = d.createElement( 'div' );
			el.className = cls;
			el.setAttribute( 'data-region', c.region );
			el.setAttribute( 'data-form-id', nodes[ i ].getAttribute( 'data-formwake-form-id' ) );
			el.setAttribute( 'data-portal-id', c.portalId );
			nodes[ i ].appendChild( el );
		}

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

	if ( ! nodes.length ) {
		return;
	}
	if ( ! c.lazy || ! ( 'IntersectionObserver' in w ) ) {
		load();
		return;
	}

	var io = new w.IntersectionObserver(
		function ( entries ) {
			for ( var i = 0; i < entries.length; i++ ) {
				if ( entries[ i ].isIntersecting ) {
					io.disconnect();
					load();
					return;
				}
			}
		},
		{ rootMargin: c.rootMargin }
	);
	for ( var j = 0; j < nodes.length; j++ ) {
		io.observe( nodes[ j ] );
	}
	log( 'Waiting for viewport' );
} )( window, document );
