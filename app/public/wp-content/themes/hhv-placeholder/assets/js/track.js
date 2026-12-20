// Listing stats (inc/tracking.php): card views, card clicks, listing page views and outside-link clicks, sent as one
// small batch per page view with navigator.sendBeacon (works with Cloudflare page caching). GA4 (if gtag is on the page)
// gets the outside-link clicks and the listing view as events. No cookies.
( function () {
	var cfg = window.hhvTrack;
	if ( ! cfg || ! cfg.url || ! navigator.sendBeacon ) {
		return;
	}
	var fresh = function () {
		return { p: 0, c: [], k: [], o: [], e: [], v: null, s: 0, a: { v: [], c: [], p: 0, b: [], l: [] } };
	};
	var batch = fresh();
	var seen = {};

	// Sponsored Listings (0.2.62, inc/ads.php): each spot carries up to 3 sponsor cards (+ maybe a fallback venue card).
	// Show one per visit, taking turns (a counter in localStorage), and only cards inside their dates (Las Vegas day).
	var today = '';
	try {
		today = new Intl.DateTimeFormat( 'en-CA', { timeZone: 'America/Los_Angeles' } ).format( new Date() );
	} catch ( err ) {}
	var turn = 0;
	try {
		turn = ( parseInt( window.localStorage.getItem( 'hhv_ad_turn' ), 10 ) || 0 ) + 1;
		window.localStorage.setItem( 'hhv_ad_turn', String( turn % 1000 ) );
	} catch ( err ) {}
	document.querySelectorAll( '[data-hhv-adslot]' ).forEach( function ( slot, i ) {
		var ads = Array.prototype.slice.call( slot.querySelectorAll( '[data-hhv-ad]' ) );
		var ok = ads.filter( function ( el ) {
			return ! today || ( el.getAttribute( 'data-start' ) <= today && today <= el.getAttribute( 'data-end' ) );
		} );
		var best = Math.min.apply( null, ok.map( function ( el ) {
			return parseInt( el.getAttribute( 'data-tier' ), 10 ) || 2;
		} ).concat( [ 9 ] ) );
		ok = ok.filter( function ( el ) { // targeted sponsors (tier 1) win; Run of Network fills in
			return ( parseInt( el.getAttribute( 'data-tier' ), 10 ) || 2 ) === best;
		} );
		var pick = ok.length ? ok[ ( turn + i ) % ok.length ] : null;
		ads.forEach( function ( el ) {
			el.hidden = el !== pick;
		} );
		var fb = slot.querySelector( '[data-hhv-fallback]' );
		if ( fb ) {
			fb.hidden = !! pick;
		}
	} );
	var adPage = document.querySelector( '[data-hhv-ad-page]' );
	if ( adPage ) {
		batch.a.p = parseInt( adPage.getAttribute( 'data-hhv-ad-page' ), 10 ) || 0;
	}
	var ga = function ( name, params ) {
		if ( typeof window.gtag === 'function' ) {
			window.gtag( 'event', name, params );
		}
	};

	// Listing page view.
	var page = document.querySelector( '[data-hhv-listing]' );
	var listing = page ? parseInt( page.getAttribute( 'data-hhv-listing' ), 10 ) || 0 : 0;
	if ( listing ) {
		batch.p = listing; // Counted once (the batch is emptied after sending).
		ga( 'hhv_listing_view', { listing_id: listing } );
	}

	// 7-7-7 scorecard (0.2.58): a visit to the Trending page, Best page or weekly post + where it came from.
	var store = function ( k, v ) {
		try {
			return undefined === v ? window.sessionStorage.getItem( k ) : ( null === v ? window.sessionStorage.removeItem( k ) : window.sessionStorage.setItem( k, v ) );
		} catch ( err ) {
			return null;
		}
	};
	if ( cfg.page ) {
		var utm = ( new URLSearchParams( window.location.search ).get( 'utm_source' ) || '' ).toLowerCase();
		var ref = '';
		try {
			ref = document.referrer ? new URL( document.referrer ).hostname.toLowerCase() : '';
		} catch ( err ) {}
		var src = /instagram|^ig$/.test( utm ) ? 'instagram' : /newsletter|bigmailer|email/.test( utm ) ? 'newsletter' : /google/.test( utm ) ? 'google'
			: 'strip' === store( 'hhv_from' ) ? 'strip' : /(^|\.)google\./.test( ref ) ? 'google' : /(^|\.)instagram\.com$/.test( ref ) ? 'instagram' : 'other';
		store( 'hhv_from', null );
		batch.v = [ cfg.page, src ];
	}
	// Homepage strip clicks; a click to the Trending page marks that visit as "from the strip".
	document.addEventListener( 'click', function ( e ) {
		var a = e.target.closest && e.target.closest( '.hhv-trend-strip a' );
		if ( a ) {
			batch.s += 1;
			if ( /trending-happy-hours-las-vegas/.test( a.getAttribute( 'href' ) || '' ) ) {
				store( 'hhv_from', 'strip' );
			}
			send();
		}
	}, true );

	// Card views: at least half of the card on screen (sponsored cards: only the one shown).
	if ( 'IntersectionObserver' in window ) {
		var io = new IntersectionObserver( function ( entries ) {
			entries.forEach( function ( e ) {
				if ( e.isIntersecting && e.target.hasAttribute( 'data-hhv-ad' ) ) {
					var ad = parseInt( e.target.getAttribute( 'data-hhv-ad' ), 10 );
					var where = e.target.getAttribute( 'data-hhv-slot' );
					if ( ad && ! seen[ 'ad' + ad + where ] ) {
						seen[ 'ad' + ad + where ] = true;
						batch.a.v.push( [ ad, where ] );
					}
					io.unobserve( e.target );
				} else if ( e.isIntersecting ) {
					var id = parseInt( e.target.getAttribute( 'data-hhv-card' ), 10 );
					if ( id && ! seen[ id ] ) {
						seen[ id ] = true;
						batch.c.push( id );
					}
					io.unobserve( e.target );
				}
			} );
		}, { threshold: 0.5 } );
		document.querySelectorAll( '[data-hhv-card]:not([hidden]), [data-hhv-ad]:not([hidden])' ).forEach( function ( el ) {
			io.observe( el );
		} );
	}

	// Booking sites (same list as inc/tracking.php hhv_stats_link_type()).
	var RESERVE = /^https?:\/\/([a-z0-9-]+\.)*(opentable\.com|resy\.com|sevenrooms\.com|exploretock\.com|tock\.com|toasttab\.com|tablein\.com|bookatable\.com|wisely\.io|yelp\.com\/reservations)/;

	// What kind of outside link is this?
	var linkType = function ( a ) {
		var t = a.getAttribute( 'data-hhv-link' );
		if ( t ) {
			return t;
		}
		var href = ( a.getAttribute( 'href' ) || '' ).toLowerCase();
		if ( href.indexOf( 'tel:' ) === 0 ) {
			return 'phone';
		}
		if ( /^https?:\/\/([a-z0-9-]+\.)?(instagram\.com|instagr\.am)(\/|$)/.test( href ) ) {
			return 'instagram';
		}
		if ( /(google\.[a-z.]+\/maps|maps\.google|goo\.gl\/maps|maps\.app\.goo\.gl|maps\.apple\.com)/.test( href ) ) {
			return 'directions';
		}
		if ( RESERVE.test( href ) || /\breserv|\bbook a table\b/i.test( a.textContent ) ) {
			return 'reservations';
		}
		if ( a.host && a.host !== location.host ) {
			return 'other';
		}
		return '';
	};

	document.addEventListener( 'click', function ( ev ) {
		var a = ev.target.closest ? ev.target.closest( 'a' ) : null;
		if ( ! a ) {
			return;
		}
		var adCard = a.closest( '[data-hhv-ad]' );
		if ( adCard ) { // sponsored card -> the sponsor page
			batch.a.c.push( [ parseInt( adCard.getAttribute( 'data-hhv-ad' ), 10 ) || 0, adCard.getAttribute( 'data-hhv-slot' ) ] );
			send();
			return;
		}
		if ( a.hasAttribute( 'data-hhv-ad-button' ) || a.hasAttribute( 'data-hhv-ad-link' ) ) { // sponsor page outside links
			batch.a[ a.hasAttribute( 'data-hhv-ad-button' ) ? 'b' : 'l' ].push( parseInt( a.getAttribute( 'data-hhv-ad-button' ) || a.getAttribute( 'data-hhv-ad-link' ), 10 ) || 0 );
			send();
			return;
		}
		var card = a.closest( '[data-hhv-card]' ) || ( a.hasAttribute( 'data-hhv-card' ) ? a : null );
		if ( card ) {
			batch.k.push( parseInt( card.getAttribute( 'data-hhv-card' ), 10 ) || 0 );
			send(); // The next page is about to load.
			return;
		}
		if ( ! listing ) {
			return; // Outside links only count on a listing page.
		}
		// Only the listing's own links: never the site's header / footer (our own Instagram, Facebook, YouTube) or the
		// breadcrumbs. Not every <header>: the listing's top section (phone, website, Instagram, reservations, address) is
		// a <header> too, and skipping it lost those clicks from Nov 30 to Dec 9 2026 (fixed in 0.2.49).
		if ( ! a.closest( 'main' ) || a.closest( '.hhv-header, .hhv-footer, footer, nav' ) ) {
			return;
		}
		var type = linkType( a );
		if ( type ) {
			batch.o.push( [ listing, type ] );
			ga( 'hhv_outbound_click', { listing_id: listing, link_type: type, link_domain: a.host || '' } );
			send();
		}
	}, true );

	// Top 7 page events (assets/js/trending.js): our own stats + a GA4 event ("hhv_" + type).
	window.hhvTrackEvent = function ( id, type, params ) {
		batch.e.push( [ id, type ] );
		ga( 'hhv_' + type, Object.assign( { listing_id: id }, params || {} ) );
		send();
	};

	function send() {
		var ad = batch.a;
		if ( ! batch.p && ! batch.c.length && ! batch.k.length && ! batch.o.length && ! batch.e.length && ! batch.v && ! batch.s && ! ad.p && ! ad.v.length && ! ad.c.length && ! ad.b.length && ! ad.l.length ) {
			return;
		}
		var body = JSON.stringify( batch );
		var blob = new Blob( [ body ], { type: 'application/json' } );
		if ( navigator.sendBeacon( cfg.url, blob ) ) {
			// Each view / click is sent once: what's left in the queue goes next time.
			batch = fresh();
		}
	}

	// Send when the visitor leaves or hides the page, and once after 5 seconds (most card views happen early).
	document.addEventListener( 'visibilitychange', function () {
		if ( document.visibilityState === 'hidden' ) {
			send();
		}
	} );
	window.addEventListener( 'pagehide', send );
	setTimeout( send, 5000 );
}() );
