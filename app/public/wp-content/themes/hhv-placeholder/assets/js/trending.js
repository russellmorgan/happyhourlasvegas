// Top 7 Trending page (blocks/trending, inc/trending.php): one tap "My Fave" votes, live percentages, the box after
// voting and the 1080x1920 share image (drawn in the visitor's browser, never uploaded or stored).
// The page HTML is cached by Cloudflare, so the vote state always loads by fetch (GET /wp-json/hhv/v1/vote, no-store).
( function () {
	var root = document.querySelector( '[data-hhv-trend]' );
	if ( ! root || ! window.fetch ) {
		return;
	}
	var rest = root.getAttribute( 'data-rest' );
	var list = root.getAttribute( 'data-list' );
	var handle = root.getAttribute( 'data-handle' );
	var pageUrl = root.getAttribute( 'data-page' );
	var logoUrl = root.getAttribute( 'data-logo' );
	// Wording (0.2.61): weekly or the Best of YEAR special edition, set by blocks/trending/render.php.
	var closedMsg = root.getAttribute( 'data-closed' ) || 'Voting is closed. The Best Happy Hour of the week is revealed in Wednesday\'s newsletter.';
	var prize = root.getAttribute( 'data-prize' ) || 'Best Happy Hour of the week';
	var shareLabel = root.getAttribute( 'data-label' ) || 'MY FAVE · 7-7-7 TRENDING THIS WEEK';
	var rows = Array.prototype.slice.call( root.querySelectorAll( '[data-hhv-vote]' ) );
	var note = root.querySelector( '[data-hhv-vote-note]' );
	var igvote = root.querySelector( '[data-hhv-igvote]' );
	var box = root.querySelector( '[data-hhv-votebox]' );
	var state = null;
	var shareFile = null;
	var shareUrl = '';

	var track = function ( type, id, params ) {
		if ( window.hhvTrackEvent ) {
			window.hhvTrackEvent( id || 0, type, params ); // Our stats (inc/tracking.php) + GA4 "hhv_<type>".
		} else if ( typeof window.gtag === 'function' ) {
			window.gtag( 'event', 'hhv_' + type, Object.assign( { listing_id: id || 0 }, params || {} ) );
		}
	};
	var btnOf = function ( id ) {
		return root.querySelector( '.hhv-vote__btn[data-id="' + id + '"]' );
	};
	var pct = function ( n ) {
		return state && state.total ? Math.round( 100 * n / state.total ) : 0;
	};
	var resultText = function ( id, name ) {
		var n = ( state.counts && state.counts[ id ] ) || 0;
		if ( state.pick === id ) {
			return n <= 1 && state.total <= 1 ? 'You\'re the first to vote for ' + name + '.' : 'You and ' + pct( n ) + '% of voters chose ' + name + '.';
		}
		return pct( n ) + '% of voters';
	};
	var say = function ( text ) {
		note.textContent = text || '';
		note.hidden = ! text;
	};

	function render() {
		var voted = !! state.pick;
		if ( igvote ) {
			igvote.hidden = ! state.open;
		}
		if ( ! state.open ) {
			say( 'closed' === state.phase ? closedMsg : '' );
			rows.forEach( function ( r ) {
				r.hidden = true;
			} );
			return;
		}
		say( voted ? 'Votes on our site so far' : 'Tap "My Fave" to vote for your favorite happy hour.' ); // percentages = site votes only (Instagram comments are added on Tuesday)
		rows.forEach( function ( r ) {
			var b = r.querySelector( '.hhv-vote__btn' );
			var id = parseInt( b.getAttribute( 'data-id' ), 10 );
			var res = r.querySelector( '.hhv-vote__result' );
			r.hidden = false;
			r.classList.toggle( 'is-voted', voted );
			r.classList.toggle( 'is-pick', state.pick === id );
			b.hidden = voted && state.pick !== id;
			b.disabled = false;
			b.querySelector( '.hhv-vote__label' ).textContent = state.pick === id ? 'Your Fave' : 'My Fave';
			b.setAttribute( 'aria-pressed', state.pick === id ? 'true' : 'false' );
			res.textContent = voted ? resultText( id, b.getAttribute( 'data-name' ) ) : '';
			r.querySelector( '.hhv-vote__bar span' ).style.width = voted ? pct( ( state.counts && state.counts[ id ] ) || 0 ) + '%' : '0';
		} );
	}

	function load() {
		fetch( rest + '?list=' + encodeURIComponent( list ) + '&_=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( s ) {
				state = s;
				render();
			} )
			.catch( function () {} );
	}

	root.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '.hhv-vote__btn' );
		if ( ! b || ! state ) {
			return;
		}
		var id = parseInt( b.getAttribute( 'data-id' ), 10 );
		if ( state.pick ) {
			openBox( btnOf( state.pick ) ); // "Your Fave": open the share box again.
			return;
		}
		rows.forEach( function ( r ) {
			r.querySelector( '.hhv-vote__btn' ).disabled = true;
		} );
		var hp = root.querySelector( '[data-hhv-hp]' );
		fetch( rest, {
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { listing: id, list: list, website: hp ? hp.value : '' } ),
		} )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( s ) {
				state = s;
				render();
				if ( 'ok' === s.code || 'already' === s.code ) {
					if ( 'ok' === s.code && typeof window.gtag === 'function' ) {
						window.gtag( 'event', 'hhv_vote', { listing_id: id, rank: parseInt( b.getAttribute( 'data-rank' ), 10 ) } );
					}
					if ( s.pick ) {
						openBox( btnOf( s.pick ) );
					}
				} else if ( s.message ) {
					say( s.message );
				}
			} )
			.catch( function () {
				say( 'Something went wrong. Please try again.' );
				render();
			} );
	} );

	/* ---------- The box after voting ---------- */

	var q = function ( sel ) {
		return box.querySelector( sel );
	};
	var status = function ( text ) {
		q( '[data-hhv-status]' ).textContent = text || '';
	};

	function openBox( b ) {
		if ( ! box || ! b ) {
			return;
		}
		var id = parseInt( b.getAttribute( 'data-id' ), 10 );
		q( '#hhv-votebox-title' ).textContent = b.getAttribute( 'data-name' );
		q( '[data-hhv-box-result]' ).textContent = resultText( id, b.getAttribute( 'data-name' ) );
		q( '[data-hhv-alt]' ).hidden = true;
		q( '[data-hhv-preview]' ).hidden = true;
		q( '[data-hhv-preview]' ).removeAttribute( 'src' );
		status( '' );
		if ( box.showModal ) {
			box.showModal();
		} else {
			box.setAttribute( 'open', '' );
		}
		shareFile = null;
		makeImage( b ).then( function ( blob ) {
			shareFile = new File( [ blob ], 'my-777-fave.png', { type: 'image/png' } );
			if ( shareUrl ) {
				URL.revokeObjectURL( shareUrl );
			}
			shareUrl = URL.createObjectURL( blob );
			q( '[data-hhv-preview]' ).src = shareUrl;
			q( '[data-hhv-preview]' ).hidden = false; // Show what will be shared.
			q( '[data-hhv-download]' ).href = shareUrl;
		} ).catch( function () {
			status( 'The image couldn\'t be made on this device. You can still copy the link.' );
		} );
	}

	if ( box ) {
		box.addEventListener( 'click', function ( e ) {
			if ( e.target === box || e.target.closest( '[data-hhv-close]' ) ) {
				box.close();
			}
		} );
		q( '[data-hhv-story]' ).addEventListener( 'click', function () {
			var id = state && state.pick;
			track( 'share_tap', id ); // the tap itself; "share" = the share sheet completed
			if ( shareFile && navigator.canShare && navigator.canShare( { files: [ shareFile ] } ) ) {
				navigator.share( { files: [ shareFile ] } ).then( function () {
					track( 'share', id, { method: 'share_sheet' } );
				} ).catch( function () {} );
				return;
			}
			// Desktop, or no file sharing: show the image with Download + Copy link.
			q( '[data-hhv-alt]' ).hidden = false;
			status( shareUrl ? 'Download the image and post it to your Story.' : 'Making your image…' );
		} );
		q( '[data-hhv-download]' ).addEventListener( 'click', function ( e ) {
			if ( ! shareUrl ) {
				e.preventDefault();
				return;
			}
			track( 'download', state && state.pick );
		} );
		q( '[data-hhv-copy]' ).addEventListener( 'click', function () {
			var done = function () {
				status( 'Link copied.' );
				track( 'copy_link', state && state.pick );
			};
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( pageUrl ).then( done, function () {
					window.prompt( 'Copy this link:', pageUrl );
					done();
				} );
			} else {
				window.prompt( 'Copy this link:', pageUrl );
				done();
			}
		} );
		q( '[data-hhv-inbox]' ).addEventListener( 'click', function ( e ) {
			var news = q( '[data-hhv-news]' );
			news.hidden = ! news.hidden;
			e.currentTarget.setAttribute( 'aria-expanded', news.hidden ? 'false' : 'true' );
		} );
		q( '[data-hhv-credit]' ).addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var f = e.currentTarget;
			var credit = f.credit.value.trim();
			if ( ! credit ) {
				status( 'Type a name or @handle first. It\'s optional.' );
				return;
			}
			fetch( rest + '/credit', {
				method: 'POST',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( { credit: credit, website: f.website.value } ),
			} ).then( function ( r ) {
				return r.json();
			} ).then( function ( s ) {
				status( 'ok' === s.code ? 'Saved. If your favorite wins ' + ( /of the week$/.test( prize ) ? 'Best Happy Hour' : prize ) + ', we\'ll credit ' + credit + '.' : 'That didn\'t save. Please try again.' );
			} ).catch( function () {
				status( 'That didn\'t save. Please try again.' );
			} );
		} );
	}

	// Follow / Vote on Instagram clicks anywhere on the page.
	root.addEventListener( 'click', function ( e ) {
		if ( e.target.closest( '[data-hhv-follow]' ) ) {
			track( 'follow', state && state.pick );
		}
	} );

	/* ---------- Share image: 1080x1920, HHV style ---------- */

	function loadImg( src ) {
		return new Promise( function ( ok, fail ) {
			if ( ! src ) {
				fail();
				return;
			}
			var i = new Image();
			i.decoding = 'async';
			i.onload = function () {
				ok( i );
			};
			i.onerror = fail;
			i.src = src;
		} );
	}
	function lines( ctx, text, width, max ) {
		var words = String( text ).split( /\s+/ );
		var out = [];
		var cur = '';
		words.forEach( function ( w ) {
			var t = cur ? cur + ' ' + w : w;
			if ( ctx.measureText( t ).width > width && cur ) {
				out.push( cur );
				cur = w;
			} else {
				cur = t;
			}
		} );
		if ( cur ) {
			out.push( cur );
		}
		return out.length > max ? null : out;
	}
	// Biggest font size (down to min) that fits in max lines.
	function fit( ctx, text, font, size, min, width, max ) {
		for ( var s = size; s >= min; s -= 4 ) {
			ctx.font = font.replace( '%s', s );
			var l = lines( ctx, text, width, max );
			if ( l ) {
				return { size: s, lines: l };
			}
		}
		ctx.font = font.replace( '%s', min );
		return { size: min, lines: ( lines( ctx, text, width, 99 ) || [ text ] ).slice( 0, max ) };
	}
	function round( ctx, x, y, w, h, r ) {
		ctx.beginPath();
		ctx.moveTo( x + r, y );
		ctx.arcTo( x + w, y, x + w, y + h, r );
		ctx.arcTo( x + w, y + h, x, y + h, r );
		ctx.arcTo( x, y + h, x, y, r );
		ctx.arcTo( x, y, x + w, y, r );
		ctx.closePath();
	}

	function makeImage( b ) {
		var d = {
			rank: b.getAttribute( 'data-rank' ),
			name: b.getAttribute( 'data-name' ),
			place: b.getAttribute( 'data-place' ),
			deal: b.getAttribute( 'data-deal' ),
			img: b.getAttribute( 'data-img' ),
		};
		var fonts = document.fonts ? Promise.all( [
			'100px "Bebas Neue"', '600 40px "Barlow Condensed"', '500 40px Barlow', 'italic 40px "Libre Caslon Text"',
		].map( function ( f ) {
			return document.fonts.load( f ).catch( function () {} );
		} ) ) : Promise.resolve();
		return Promise.all( [ fonts, loadImg( d.img ).catch( function () {
			return null;
		} ), loadImg( logoUrl ).catch( function () {
			return null;
		} ) ] ).then( function ( r ) {
			var c = draw( d, r[ 1 ], r[ 2 ] );
			return new Promise( function ( ok, fail ) {
				c.toBlob( function ( blob ) {
					return blob ? ok( blob ) : fail();
				}, 'image/png' );
			} );
		} );
	}

	function draw( d, photo, logo ) {
		var W = 1080, H = 1920, GOLD = '#c9a034', CREAM = '#efe3c4', INK = '#15292d';
		var c = document.createElement( 'canvas' );
		c.width = W;
		c.height = H;
		var ctx = c.getContext( '2d' );
		var bg = ctx.createLinearGradient( 0, 0, 0, H );
		bg.addColorStop( 0, '#1c363b' );
		bg.addColorStop( 1, '#132529' );
		ctx.fillStyle = bg;
		ctx.fillRect( 0, 0, W, H );
		// Gold halftone corner, like the site.
		ctx.fillStyle = 'rgba(162,126,31,.35)';
		for ( var y = 0; y < 300; y += 16 ) {
			for ( var x = W - 300 + y; x < W; x += 16 ) {
				ctx.beginPath();
				ctx.arc( x, y, 2.4, 0, 7 );
				ctx.fill();
			}
		}
		// Frame
		ctx.strokeStyle = GOLD;
		ctx.lineWidth = 4;
		round( ctx, 44, 44, W - 88, H - 88, 28 );
		ctx.stroke();
		ctx.textAlign = 'center';
		ctx.textBaseline = 'alphabetic';

		// Logo (Story top safe area starts ~250px)
		if ( logo ) {
			var lw = 560, lh = logo.naturalWidth ? lw * logo.naturalHeight / logo.naturalWidth : 80;
			ctx.drawImage( logo, ( W - lw ) / 2, 220, lw, lh );
		} else {
			ctx.font = '80px "Bebas Neue"';
			ctx.fillStyle = CREAM;
			ctx.fillText( 'HAPPY HOUR VEGAS', W / 2, 290 );
		}
		// Label
		ctx.font = '600 42px "Barlow Condensed"';
		if ( 'letterSpacing' in ctx ) {
			ctx.letterSpacing = '4px';
		}
		ctx.fillStyle = GOLD;
		ctx.fillText( shareLabel, W / 2, 400 );
		if ( 'letterSpacing' in ctx ) {
			ctx.letterSpacing = '0px';
		}

		// Text first, so the photo can shrink to leave room (long names wrap to 2 lines, deals to 3).
		var n = fit( ctx, String( d.name ).toUpperCase(), '%spx "Bebas Neue"', 150, 84, W - 160, 2 );
		var dl = d.deal ? fit( ctx, d.deal, '500 %spx Barlow', 52, 36, W - 200, 3 ) : null;
		var textH = 150 + ( n.lines.length - 1 ) * n.size * 0.95 + ( d.place ? 78 : 0 ) + ( dl ? 40 + dl.lines.length * dl.size * 1.25 : 0 );
		// Photo (cover crop) with gold outline; the text must end above the footer rule (y 1590)
		var px = 90, py = 450, pw = W - 180, ph = Math.max( 400, Math.min( 640, 1570 - py - textH ) );
		ctx.save();
		round( ctx, px, py, pw, ph, 18 );
		ctx.clip();
		ctx.fillStyle = INK;
		ctx.fillRect( px, py, pw, ph );
		if ( photo ) {
			var s = Math.max( pw / photo.naturalWidth, ph / photo.naturalHeight );
			var sw = pw / s, sh = ph / s;
			ctx.drawImage( photo, ( photo.naturalWidth - sw ) / 2, ( photo.naturalHeight - sh ) / 2, sw, sh, px, py, pw, ph );
			try {
				ctx.getImageData( 0, 0, 1, 1 ); // A photo from another site would block saving: draw without it.
			} catch ( err ) {
				ctx.restore();
				return draw( d, null, logo );
			}
		}
		ctx.restore();
		ctx.strokeStyle = GOLD;
		ctx.lineWidth = 5;
		round( ctx, px, py, pw, ph, 18 );
		ctx.stroke();

		// Rank badge: dark, gold outline, cream number (solid gold means paid on this site)
		ctx.fillStyle = 'rgba(13,13,13,.88)';
		round( ctx, px - 22, py - 30, 150, 150, 10 );
		ctx.fill();
		ctx.strokeStyle = GOLD;
		ctx.lineWidth = 5;
		ctx.stroke();
		ctx.fillStyle = CREAM;
		ctx.font = '130px "Bebas Neue"';
		ctx.fillText( d.rank, px - 22 + 75, py - 30 + 128 );

		// Name
		var y0 = py + ph + 150;
		ctx.font = n.size + 'px "Bebas Neue"';
		ctx.fillStyle = CREAM;
		ctx.shadowColor = '#000';
		ctx.shadowOffsetY = 7;
		n.lines.forEach( function ( l, i ) {
			ctx.fillText( l, W / 2, y0 + i * n.size * 0.95 );
		} );
		ctx.shadowColor = 'transparent';
		ctx.shadowOffsetY = 0;
		var y1 = y0 + ( n.lines.length - 1 ) * n.size * 0.95;

		// Place
		if ( d.place ) {
			var pl = fit( ctx, d.place, 'italic %spx "Libre Caslon Text"', 46, 30, W - 200, 1 ); // long casino + area names shrink to fit
			ctx.font = 'italic ' + pl.size + 'px "Libre Caslon Text"';
			ctx.fillStyle = GOLD;
			y1 += 78;
			ctx.fillText( pl.lines[ 0 ], W / 2, y1 );
		}
		// Deal line
		if ( dl ) {
			ctx.font = '500 ' + dl.size + 'px Barlow';
			ctx.fillStyle = CREAM;
			y1 += 40;
			dl.lines.forEach( function ( l, i ) {
				ctx.fillText( l, W / 2, y1 + ( i + 1 ) * dl.size * 1.25 );
			} );
		}
		// Footer (above the Story bottom safe area)
		ctx.strokeStyle = 'rgba(201,160,52,.5)';
		ctx.lineWidth = 2;
		ctx.beginPath();
		ctx.moveTo( 160, 1606 );
		ctx.lineTo( W - 160, 1606 );
		ctx.stroke();
		var foot = [ 'Help it win ' + prize + '.', 'Vote at happyhourvegas.com · @' + handle ];
		var f0 = fit( ctx, foot[ 0 ], '600 %spx "Barlow Condensed"', 50, 30, W - 180, 1 );
		var f = fit( ctx, foot[ 1 ], '600 %spx "Barlow Condensed"', 50, 30, W - 180, 1 );
		f.size = f0.size = Math.min( f.size, f0.size ); // same size on both lines
		ctx.font = '600 ' + f.size + 'px "Barlow Condensed"';
		ctx.fillStyle = GOLD;
		ctx.fillText( foot[ 0 ], W / 2, 1672 );
		ctx.fillStyle = CREAM;
		ctx.fillText( f.lines[ 0 ], W / 2, 1672 + f.size * 1.25 );
		return c;
	}

	load();
}() );
