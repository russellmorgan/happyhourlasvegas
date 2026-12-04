<?php
/**
 * Destination landing pages (template page-landing) and GeoDirectory archives/search in the same look.
 *
 * Blocks: hhv/landing-hero, hhv/landing-picks, hhv/venue-grid (+ hhv/area-directory on GD archives). They all read hhv_landing_context(),
 * which is the landing page's settings (hhv_landing()) or, on a GD category/tag archive or GD search, a stand-in built
 * from the queried term. Data setup: tools/landings-setup.php.
 *
 * Filters use plain GET params (progressive enhancement): pg (page), area (gd_placecategory slug),
 * vibe / menu (slug of a vibe / menu landing page).
 */

// Every landing shows its intro (the page excerpt) in the hero.
add_action( 'init', function () {
	add_post_type_support( 'page', 'excerpt' );
} );

// GD search uses our archive template, not GD's gd-search nor the generic search.html. GD resolves it through both the
// search and the page hierarchy; block template priority goes by a slug's last position, so the others are dropped.
$hhv_gd_search_template = function ( $templates ) {
	if ( function_exists( 'geodir_is_page' ) && geodir_is_page( 'search' ) ) {
		$templates = array( 'gd-archive.php' );
	}
	return $templates;
};
add_filter( 'search_template_hierarchy', $hhv_gd_search_template, 20 );
add_filter( 'page_template_hierarchy', $hhv_gd_search_template, 20 );

/** Main landings of a type: location = the top-level areas only (menu_order < 100, set by tools/landings-setup.php). */
function hhv_main_landings( $type ) {
	static $cache = array();
	if ( ! isset( $cache[ $type ] ) ) {
		$cache[ $type ] = array_values( array_filter( hhv_landings( $type ), fn( $l ) => (int) get_post_field( 'menu_order', $l['id'] ) < 100 ) );
	}
	return $cache[ $type ];
}

/** Landing page URL for a single gd_placecategory term (its own location landing), else the term archive. */
function hhv_area_url( $term ) {
	static $map = null;
	if ( null === $map ) {
		$map = array();
		foreach ( hhv_landings( 'location' ) as $l ) {
			if ( 1 === count( $l['areas'] ) && ! isset( $map[ $l['areas'][0] ] ) ) {
				$map[ $l['areas'][0] ] = $l['url'];
			}
		}
	}
	$term = get_term( $term, 'gd_placecategory' );
	return $map[ $term->term_id ] ?? get_term_link( $term );
}

/** Is this a GD archive/search request (rendered by templates/gd-archive.html)? */
function hhv_is_gd_archive() {
	return function_exists( 'geodir_is_page' ) && ( geodir_is_page( 'search' ) || is_tax( array( 'gd_placecategory', 'gd_place_tags' ) ) || is_post_type_archive( 'gd_place' ) );
}

/**
 * What the landing blocks are showing: a landing (hhv_landing() + 'mode' => 'page' and 'heading') or a stand-in for
 * a GD archive ('mode' => 'term' | 'search' | 'all').
 */
function hhv_landing_context( $block = null ) {
	static $cache = array();
	$id = (int) ( $block->context['postId'] ?? 0 );
	if ( ! $id && is_singular( 'page' ) ) {
		$id = get_queried_object_id();
	}
	if ( ! $id && ! empty( $_GET['post_id'] ) && defined( 'REST_REQUEST' ) ) { // Editor preview (ServerSideRender).
		$id = (int) $_GET['post_id'];
	}
	$key = $id ?: 'archive';
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}

	if ( $id && 'page' === get_post_type( $id ) ) {
		$l            = hhv_landing( $id );
		$l['mode']    = 'page';
		$l['heading'] = trim( preg_replace( '/\s+[-–]\s+(the strip|\d+ verified)$/iu', '', html_entity_decode( $l['title'], ENT_QUOTES ) ) );
		// Intro = the page excerpt. Location intros are off until switched on per page (meta hhv_show_intro = 1,
		// e.g. wp post meta update ID hhv_show_intro 1) after their rewrite (~/hhv/intro-rewrite-list.md). Empty = nothing shown.
		$l['intro']   = 'location' !== $l['type'] || get_post_meta( $id, 'hhv_show_intro', true ) ? get_post_field( 'post_excerpt', $id ) : '';
		$l['term']    = null;
		return $cache[ $key ] = $l;
	}

	$l = array( 'id' => 0, 'url' => '', 'title' => '', 'label' => '', 'type' => 'location', 'areas' => array(), 'tags' => array(), 'featured' => 0, 'image' => 0, 'mode' => 'all', 'intro' => '', 'term' => null );
	$term = is_tax() ? get_queried_object() : null;
	if ( $term instanceof WP_Term ) {
		$l['mode']  = 'term';
		$l['term']  = $term;
		$l['label'] = trim( preg_replace( '/\s*happy\s+hours?\s*/i', ' ', $term->name ) ) ?: $term->name;
		$l['url']   = get_term_link( $term );
		$l['intro'] = wp_strip_all_tags( term_description( $term ) );
		if ( 'gd_placecategory' === $term->taxonomy ) {
			$l['areas'] = array( $term->term_id );
		} else {
			$l['tags'] = array( $term->term_id );
			$l['type'] = 'vibe';
			foreach ( hhv_landings( 'menu' ) as $m ) {
				if ( in_array( $term->term_id, $m['tags'], true ) ) {
					$l['type'] = 'menu';
				}
			}
		}
	} elseif ( function_exists( 'geodir_is_page' ) && geodir_is_page( 'search' ) ) {
		$l['mode']  = 'search';
		$l['label'] = get_search_query() ? sprintf( '“%s”', get_search_query() ) : 'All';
		$l['type']  = 'search';
	} else {
		$l['label'] = 'Las Vegas';
	}
	$l['heading'] = 'search' === $l['mode'] ? 'Happy hours matching ' . $l['label'] : $l['label'] . ' Happy Hours';
	return $cache[ $key ] = $l;
}

/** A landing with neither areas nor tags lists nothing (hhv_landing_query_args() would list every venue). */
function hhv_landing_is_empty( $l ) {
	return 'page' === $l['mode'] && ! $l['areas'] && ! $l['tags'];
}

/** IDs of every venue on a landing (cached per request). */
function hhv_landing_venue_ids( $l ) {
	static $cache = array();
	$key = wp_json_encode( array( $l['areas'], $l['tags'] ) );
	if ( ! isset( $cache[ $key ] ) ) {
		$cache[ $key ] = hhv_landing_is_empty( $l ) ? array() : get_posts( hhv_landing_query_args( $l, array( 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ) ) );
	}
	return $cache[ $key ];
}

/**
 * Facets of a landing's venues: array( 'tags' => [term_id => [post ids]], 'areas' => [term_id => [post ids]] ).
 * Areas include each venue under its own term and under that term's top-level parent.
 */
function hhv_landing_facets( $l ) {
	static $cache = array();
	$ids = hhv_landing_venue_ids( $l );
	$key = md5( implode( ',', $ids ) );
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$out = array( 'tags' => array(), 'areas' => array() );
	if ( $ids ) {
		foreach ( wp_get_object_terms( $ids, array( 'gd_place_tags', 'gd_placecategory' ), array( 'fields' => 'all_with_object_id' ) ) as $t ) {
			if ( 'gd_place_tags' === $t->taxonomy ) {
				$out['tags'][ $t->term_id ][ $t->object_id ] = true;
				continue;
			}
			$out['areas'][ $t->term_id ][ $t->object_id ] = true;
			if ( $t->parent ) {
				$out['areas'][ $t->parent ][ $t->object_id ] = true;
			}
		}
	}
	return $cache[ $key ] = $out;
}

/** Venue IDs in a facet bucket for any of $term_ids. */
function hhv_facet_ids( $bucket, $term_ids ) {
	$ids = array();
	foreach ( $term_ids as $t ) {
		$ids += $bucket[ $t ] ?? array();
	}
	return $ids;
}

/** Top-level areas that have venues on this landing: array of array( term, count ), in main-landing order. */
function hhv_landing_area_options( $l ) {
	$facets = hhv_landing_facets( $l );
	$out    = array();
	$order  = array();
	foreach ( hhv_main_landings( 'location' ) as $m ) {
		$order = array_merge( $order, $m['areas'] );
	}
	// Only the areas of the main location landings (a few casinos are top-level GD terms by mistake).
	foreach ( array_unique( $order ) as $id ) {
		$t = get_term( $id, 'gd_placecategory' );
		if ( ! $t instanceof WP_Term || $t->parent ) {
			continue;
		}
		$n = count( $facets['areas'][ $t->term_id ] ?? array() );
		if ( $n ) {
			$out[] = array( $t, $n );
		}
	}
	return $out;
}

/** Vibe or menu landings that have venues on this landing: array of array( landing, count ). */
function hhv_landing_tag_options( $l, $type ) {
	$facets = hhv_landing_facets( $l );
	$out    = array();
	foreach ( hhv_main_landings( $type ) as $m ) {
		$n = count( hhv_facet_ids( $facets['tags'], $m['tags'] ) );
		if ( $m['tags'] && $n && $m['id'] !== $l['id'] ) {
			$out[] = array( $m, $n );
		}
	}
	return $out;
}

/** Current GET filters, validated: array( 'area' => WP_Term|null, 'vibe' => landing|null, 'menu' => landing|null, 'pg' => int ). */
function hhv_landing_filters() {
	$f    = array( 'area' => null, 'vibe' => null, 'menu' => null, 'pg' => max( 1, (int) ( $_GET['pg'] ?? 1 ) ) );
	$slug = sanitize_title( wp_unslash( $_GET['area'] ?? '' ) );
	if ( $slug ) {
		$f['area'] = get_term_by( 'slug', $slug, 'gd_placecategory' ) ?: null;
	}
	foreach ( array( 'vibe', 'menu' ) as $k ) {
		$slug = sanitize_title( wp_unslash( $_GET[ $k ] ?? '' ) );
		$page = $slug ? get_page_by_path( $slug ) : null;
		if ( $page && get_post_meta( $page->ID, 'landing_type', true ) === $k ) {
			$f[ $k ] = hhv_landing( $page );
		}
	}
	return $f;
}

/**
 * Featured venue for a landing hero: the landing's own hero pick, else the first venue in grid order with a photo that
 * is not in $exclude (the hero skips venues already in the Featured row, so one venue doesn't show three times;
 * on small pages where that leaves none, it may reuse one).
 */
function hhv_landing_featured( $l, $exclude = array() ) {
	if ( $l['featured'] && 'publish' === get_post_status( $l['featured'] ) && hhv_placement_active( $l['featured'] ) ) {
		return $l['featured'];
	}
	foreach ( array_slice( array_values( array_diff( hhv_landing_venue_ids( $l ), $exclude ) ), 0, 20 ) as $id ) {
		$v = hhv_venue( $id );
		if ( $v && $v['image'] ) {
			return $id;
		}
	}
	return $exclude ? hhv_landing_featured( $l ) : 0; // Small pages: a Featured row venue beats no photo.
}

/** Most paid Featured spots on one landing page (the cash register sells at most this many per page). */
const HHV_LANDING_PAID_MAX = 3;

/**
 * Featured row on a landing: up to 3 spots, paid placements first (gold "Featured" tag, max HHV_LANDING_PAID_MAX),
 * then editorial picks fill the empty spots ("Our pick"). Each group in grid order. Expired paid listings drop out.
 * Returns array of array( 'id' => venue ID, 'kind' => 'paid' | 'pick' ).
 *
 * Plug-in points (so later pieces fill this row without redoing it):
 * - hhv_landing_featured_candidates( $ids, $l ): every venue that wants a spot on this page. Today = venues with this page
 *   ticked in "Featured on landing pages" (hhv_picks). The venue checkbox picker (planned by Dec 20: venues choose their
 *   3 pages, sold spots greyed out) writes the same hhv_picks field, so it needs no change here.
 * - hhv_landing_featured_slots( $slots, $l ): the final 3 spots. The run of network slot (planned) fills an empty spot here,
 *   never replacing a page's own paid or editorial spot.
 */
function hhv_landing_featured_slots( $l ) {
	if ( 'page' !== ( $l['mode'] ?? '' ) ) {
		return array();
	}
	$ids = get_posts( hhv_grid_order( array(
		'post_type'      => 'gd_place',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'meta_query'     => array( array( 'key' => 'hhv_picks', 'value' => '"' . $l['id'] . '"', 'compare' => 'LIKE' ) ), // ACF stores a serialized array of string IDs.
		'fields'         => 'ids',
	) ) ); // Grid order (inc/grid-order.php), not the edit date.
	$ids   = array_values( array_filter( array_map( 'intval', (array) apply_filters( 'hhv_landing_featured_candidates', $ids, $l ) ), 'hhv_placement_active' ) );
	$paid  = array_slice( array_values( array_filter( $ids, 'hhv_is_paid' ) ), 0, HHV_LANDING_PAID_MAX );
	$slots = array();
	foreach ( $paid as $id ) {
		$slots[] = array( 'id' => $id, 'kind' => 'paid' );
	}
	foreach ( $ids as $id ) {
		if ( count( $slots ) >= 3 ) {
			break;
		}
		if ( ! hhv_is_paid( $id ) ) {
			$slots[] = array( 'id' => $id, 'kind' => 'pick' );
		}
	}
	return array_slice( (array) apply_filters( 'hhv_landing_featured_slots', $slots, $l ), 0, 3 );
}

/** Venue IDs in a landing's Featured row (see hhv_landing_featured_slots()). */
function hhv_landing_picks( $l ) {
	return wp_list_pluck( hhv_landing_featured_slots( $l ), 'id' );
}

/**
 * When a landing page was last updated (0.2.45, Andrew): the newest of the page's own edit date and, for every listing
 * on it, its edit date and its "Last checked" date (hhv_last_verified, Ymd = that day). Returns a GMT 'Y-m-d H:i:s'
 * ('' when unknown). One date for the hero ("Updated ..."), the page code (dateModified, og:updated_time) and the
 * sitemap lastmod, so all three always match. Never today's date by default.
 */
function hhv_landing_modified_gmt( $l ) {
	static $cache = array();
	$key = $l['id'] ? 'p' . $l['id'] : wp_json_encode( array( $l['areas'], $l['tags'], $l['mode'] ) );
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	global $wpdb;
	$dates = array();
	if ( $l['id'] ) {
		$dates[] = (string) get_post_field( 'post_modified_gmt', $l['id'] );
	}
	$ids = 'search' === $l['mode'] ? array() : hhv_landing_venue_ids( $l );
	if ( $ids ) {
		$in       = implode( ',', array_map( 'intval', $ids ) );
		$dates[]  = (string) $wpdb->get_var( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE ID IN ($in)" );
		$verified = (string) $wpdb->get_var( "SELECT MAX(meta_value) FROM {$wpdb->postmeta} WHERE meta_key = 'hhv_last_verified' AND meta_value REGEXP '^[0-9]{8}$' AND post_id IN ($in)" );
		if ( $verified ) { // A checked day counts from the start of that day, Las Vegas time.
			$dates[] = get_gmt_from_date( substr( $verified, 0, 4 ) . '-' . substr( $verified, 4, 2 ) . '-' . substr( $verified, 6, 2 ) . ' 00:00:00' );
		}
	}
	$dates = array_filter( $dates, fn( $d ) => $d && '0000-00-00 00:00:00' !== $d );
	return $cache[ $key ] = $dates ? max( $dates ) : '';
}

/**
 * Hero stats: array( 'count' => published listings on the landing, 'updated' => 'F j, Y' (site time) of
 * hhv_landing_modified_gmt(), '' when none ).
 */
function hhv_landing_stats( $l ) {
	$ids = 'search' === $l['mode'] ? array() : hhv_landing_venue_ids( $l );
	$out = array( 'count' => count( $ids ), 'updated' => '' );
	if ( ! $ids ) {
		return $out;
	}
	$gmt            = hhv_landing_modified_gmt( $l );
	$out['updated'] = $gmt ? get_date_from_gmt( $gmt, 'F j, Y' ) : '';
	return $out;
}

/** Landing settings + 'mode' => 'page' for a page ID that uses the landing template, else null. */
function hhv_landing_for_page( $id ) {
	if ( ! $id || 'page' !== get_post_type( $id ) || 'page-landing' !== get_page_template_slug( $id ) ) {
		return null;
	}
	$l         = hhv_landing( $id );
	$l['mode'] = 'page';
	return $l;
}

// The same date in the page code: Rank Math's dateModified (schema) and og:updated_time, the hand-written FAQ code's
// dateModified (below, in the_content), and the sitemap lastmod.
add_filter( 'rank_math/json_ld', function ( $data ) {
	$l = hhv_is_landing_page() ? hhv_landing_for_page( get_queried_object_id() ) : null;
	$g = $l ? hhv_landing_modified_gmt( $l ) : '';
	if ( $g ) {
		foreach ( $data as $k => $node ) {
			if ( is_array( $node ) && isset( $node['dateModified'] ) ) {
				$data[ $k ]['dateModified'] = get_date_from_gmt( $g, DATE_W3C );
			}
		}
	}
	return $data;
}, 99 );
add_filter( 'rank_math/opengraph/facebook/og_updated_time', function ( $content ) {
	$l = hhv_is_landing_page() ? hhv_landing_for_page( get_queried_object_id() ) : null;
	$g = $l ? hhv_landing_modified_gmt( $l ) : '';
	return $g ? get_date_from_gmt( $g, DATE_W3C ) : $content;
} );
add_filter( 'rank_math/sitemap/entry', function ( $url, $type, $object ) {
	if ( 'post' === $type && is_object( $object ) && ! empty( $object->ID ) && ( $l = hhv_landing_for_page( (int) $object->ID ) ) ) { // Rank Math passes plain rows, not WP_Post.
		$g = hhv_landing_modified_gmt( $l );
		if ( $g ) {
			$url['mod'] = $g;
		}
	}
	return $url;
}, 10, 3 );
// A listing edit changes its landing pages' date: let Rank Math rebuild the page sitemap (it only rebuilds the
// listings sitemap by itself).
add_action( 'save_post_gd_place', function ( $id ) {
	if ( ! wp_is_post_revision( $id ) && class_exists( '\RankMath\Sitemap\Cache' ) ) {
		\RankMath\Sitemap\Cache::invalidate_storage( 'page' ); // Directly: Rank Math's queued clear only runs where its watcher is loaded.
	}
}, 20 );

/** Chip markup. */
function hhv_chip( $label, $url, $active = false ) {
	return sprintf( '<li><a class="hhv-chip%s" href="%s"%s>%s</a></li>', $active ? ' is-active' : '', esc_url( $url ), $active ? ' aria-current="page"' : '', esc_html( $label ) );
}

/** URL of the current landing/archive with the given GET params (null removes one); always jumps to the grid. */
function hhv_landing_url( $params ) {
	$base = remove_query_arg( array( 'pg', 'paged' ), wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) );
	$base = preg_replace( '#/page/\d+/?#', '/', strtok( $base, '#' ) );
	foreach ( $params as $k => $v ) {
		$base = null === $v || '' === $v ? remove_query_arg( $k, $base ) : add_query_arg( $k, rawurlencode( $v ), $base );
	}
	return $base . '#listings';
}

/* ---------- Landing page content: one FAQ look + live FAQ counts (theme 0.2.40) ---------- */

/** Is this the front end of a landing page (template page-landing)? */
function hhv_is_landing_page() {
	return ! is_admin() && is_singular( 'page' ) && 'page-landing' === get_page_template_slug( get_queried_object_id() );
}

/**
 * [hhv_count noun='happy hour'] = the same live count the landing hero shows, e.g. "44 happy hours" (the noun gets an
 * "s" unless the count is 1). Used inside landing FAQs, both the visible text and the FAQ code (JSON), so the FAQ
 * always matches the hero. Single quotes keep the FAQ code valid JSON.
 * [hhv_count scope='site' noun=''] = all published happy hours on the site (not paused), e.g. "527" (homepage FAQ, 0.2.44).
 * noun='' prints the number only.
 */
add_shortcode( 'hhv_count', function ( $atts ) {
	static $counts = array();
	$atts = shortcode_atts( array( 'noun' => 'happy hour', 'scope' => 'page' ), $atts );
	if ( 'site' === $atts['scope'] ) {
		if ( ! isset( $counts['site'] ) ) {
			$none = get_term_by( 'name', 'No Happy Hour', 'gd_placecategory' );
			$q    = new WP_Query( array(
				'post_type'      => 'gd_place',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'tax_query'      => $none ? array( array( 'taxonomy' => 'gd_placecategory', 'terms' => array( $none->term_id ), 'operator' => 'NOT IN' ) ) : array(),
			) );
			$counts['site'] = (int) $q->found_posts;
		}
		$n = $counts['site'];
	} else {
		$id = (int) get_the_ID();
		if ( ! $id || 'page' !== get_post_type( $id ) ) {
			return '';
		}
		if ( ! isset( $counts[ $id ] ) ) {
			$l             = hhv_landing( $id );
			$l['mode']     = 'page';
			$counts[ $id ] = ( $l['areas'] || $l['tags'] ) ? hhv_landing_stats( $l )['count'] : 0;
		}
		$n = $counts[ $id ];
	}
	if ( '' === $atts['noun'] ) {
		return esc_html( number_format_i18n( $n ) );
	}
	return esc_html( number_format_i18n( $n ) . ' ' . $atts['noun'] . ( 1 === $n ? '' : 's' ) );
} );

/**
 * Landing pages show only their FAQ from the page content (0.2.42, Andrew): the FAQ group (.hhv-faq), Rank Math FAQ
 * blocks (+ a heading right above one), and the FAQ code (Custom HTML blocks with JSON-LD). Guide text between the
 * listings and the FAQ is hidden on the site only; the words stay in the page editor untouched. Runs before do_blocks.
 */
add_filter( 'the_content', function ( $content ) {
	if ( ! hhv_is_landing_page() ) {
		return $content;
	}
	$blocks = array_values( array_filter( parse_blocks( $content ), fn( $b ) => $b['blockName'] ) );
	$keep   = array();
	foreach ( $blocks as $i => $b ) {
		$n    = $b['blockName'];
		$next = $blocks[ $i + 1 ]['blockName'] ?? '';
		if ( ( 'core/group' === $n && false !== strpos( $b['attrs']['className'] ?? '', 'hhv-faq' ) )
			|| 'rank-math/faq-block' === $n
			|| ( 'core/heading' === $n && 'rank-math/faq-block' === $next )
			|| ( 'core/html' === $n && false !== strpos( $b['innerHTML'], 'application/ld+json' ) ) ) {
			$keep[] = $b;
		}
	}
	$out = serialize_blocks( $keep );
	$l   = hhv_landing_for_page( get_the_ID() );
	$g   = $l ? hhv_landing_modified_gmt( $l ) : '';
	if ( $g ) { // Hand-written FAQ code (CollectionPage etc.): same date as the hero.
		$out = preg_replace( '/("dateModified"\s*:\s*")[^"]*(")/', '${1}' . get_date_from_gmt( $g, 'Y-m-d' ) . '${2}', $out );
	}
	return $out;
}, 8 );

// Rank Math FAQ blocks on landings get the same open/close look as the other landing FAQs (the FAQ code Rank Math
// prints in the page head is unchanged).
add_filter( 'render_block_rank-math/faq-block', function ( $html, $block ) {
	if ( ! hhv_is_landing_page() || empty( $block['attrs']['questions'] ) ) {
		return $html;
	}
	$out = '';
	foreach ( $block['attrs']['questions'] as $q ) {
		if ( isset( $q['visible'] ) && ! $q['visible'] ) {
			continue;
		}
		$out .= '<details class="wp-block-details"><summary>' . esc_html( wp_strip_all_tags( $q['title'] ?? '' ) ) . '</summary>'
			. wpautop( wp_kses_post( $q['content'] ?? '' ) ) . '</details>';
	}
	return $out ? '<div class="hhv-faq hhv-faq--rm">' . $out . '</div>' : $html;
}, 10, 2 );

/**
 * Location area buttons (since 0.2.41 under the Featured row, in the same row as the vibe/menu area buttons):
 * children of the landing's area ("Neighborhoods in X"), or for a leaf like a casino its parent + siblings ("More in X"),
 * or for a group page its areas ("Included"). Returns array( 'title' => label, 'terms' => WP_Term[], 'current' => term ID ).
 */
function hhv_landing_area_links( $l ) {
	$out = array( 'title' => '', 'terms' => array(), 'current' => 1 === count( $l['areas'] ) ? $l['areas'][0] : 0 );
	if ( 'location' !== $l['type'] || 'search' === $l['mode'] ) {
		return $out;
	}
	$terms = array_filter( array_map( fn( $id ) => get_term( $id, 'gd_placecategory' ), $l['areas'] ), fn( $t ) => $t instanceof WP_Term );
	if ( 1 === count( $terms ) ) {
		$term = reset( $terms );
		$kids = get_terms( array( 'taxonomy' => 'gd_placecategory', 'parent' => $term->term_id, 'hide_empty' => true ) );
		if ( $kids ) {
			$out['title'] = 'Neighborhoods in ' . $term->name;
			$out['terms'] = $kids;
		} elseif ( $term->parent ) {
			$parent       = get_term( $term->parent, 'gd_placecategory' );
			$out['title'] = 'More in ' . $parent->name;
			$out['terms'] = array_merge( array( $parent ), get_terms( array( 'taxonomy' => 'gd_placecategory', 'parent' => $parent->term_id, 'hide_empty' => true ) ) );
		}
	} elseif ( $terms ) {
		$out['title'] = 'Included';
		$out['terms'] = array_values( $terms );
	}
	return $out;
}

/* ---------- Hero photo: speed + SEO (0.2.42) ---------- */

/** Sizes hint for the hero photo: half the page width on computers, never shown on phones (800px and under). */
const HHV_HERO_SIZES = '(min-width: 1280px) 540px, calc(50vw - 60px)';

/**
 * Right-sized copies of an uploaded photo that already exist on disk (WordPress/GeoDirectory sizes "name-WxH.ext" with
 * the same shape, never bigger than the original) and their WebP twins ("name.webp" or "name.ext.webp").
 * Returns array( 'w', 'h', 'img' => srcset list, 'webp' => srcset list ) or null when the file isn't in uploads.
 */
function hhv_image_sources( $url ) {
	static $cache = array();
	if ( isset( $cache[ $url ] ) ) {
		return $cache[ $url ];
	}
	$up   = wp_get_upload_dir();
	$base = preg_replace( '#^https?:#', '', $up['baseurl'] );
	$rel  = strpos( preg_replace( '#^https?:#', '', $url ), $base ) === 0 ? substr( preg_replace( '#^https?:#', '', $url ), strlen( $base ) ) : '';
	$path = $rel ? $up['basedir'] . $rel : '';
	$size = $path && is_file( $path ) ? @getimagesize( $path ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( ! $size ) {
		return $cache[ $url ] = null;
	}
	list( $w, $h ) = $size;
	$info  = pathinfo( $path );
	$files = array( $w => $path );
	foreach ( (array) glob( $info['dirname'] . '/' . glob_escape( $info['filename'] ) . '-*x*.' . $info['extension'] ) as $f ) {
		if ( preg_match( '/-(\d+)x(\d+)\.[a-z]+$/i', $f, $m ) && (int) $m[1] < $w && (int) $m[1] >= 300 && abs( $m[1] / $m[2] - $w / $h ) < 0.02 ) {
			$files[ (int) $m[1] ] = $f;
		}
	}
	ksort( $files );
	$to_url = fn( $f ) => $up['baseurl'] . substr( $f, strlen( $up['basedir'] ) );
	$img    = array();
	$webp   = array();
	foreach ( $files as $fw => $f ) {
		$img[] = $to_url( $f ) . " {$fw}w";
		$pi    = pathinfo( $f );
		foreach ( array( $pi['dirname'] . '/' . $pi['filename'] . '.webp', $f . '.webp' ) as $wf ) {
			if ( 'webp' !== strtolower( $pi['extension'] ) && is_file( $wf ) ) {
				$webp[] = $to_url( $wf ) . " {$fw}w";
				break;
			}
		}
	}
	return $cache[ $url ] = array( 'w' => $w, 'h' => $h, 'img' => $img, 'webp' => count( $webp ) === count( $img ) ? $webp : array() );
}
if ( ! function_exists( 'glob_escape' ) ) {
	/** Escapes glob wildcards in a file name. */
	function glob_escape( $s ) {
		return preg_replace( '/([*?\[\]])/', '[$1]', $s );
	}
}

/**
 * The hero photo: never lazy (skip-lazy for EWWW), fetchpriority high, srcset/sizes + WebP, width/height set.
 * Phones (800px and under, where the photo is hidden) get a 1px placeholder source, so they never download it.
 */
function hhv_hero_picture( $url, $alt = '', $label = '' ) {
	$src   = hhv_image_sources( $url );
	$blank = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
	$html  = '<picture><source media="(max-width: 800px)" srcset="' . $blank . '">';
	if ( $src && $src['webp'] ) {
		$html .= '<source type="image/webp" srcset="' . esc_attr( implode( ', ', $src['webp'] ) ) . '" sizes="' . esc_attr( HHV_HERO_SIZES ) . '">';
	}
	$html .= sprintf(
		'<img src="%s"%s%s alt="%s" class="skip-lazy" data-skip-lazy="1" fetchpriority="high" decoding="async"></picture>',
		esc_url( $url ),
		$src ? ' srcset="' . esc_attr( implode( ', ', $src['img'] ) ) . '" sizes="' . esc_attr( HHV_HERO_SIZES ) . '"' : '',
		$src ? sprintf( ' width="%d" height="%d"', $src['w'], $src['h'] ) : '',
		esc_attr( $alt )
	);
	return '<span class="hhv-img">' . $html . ( $label ? '<span class="hhv-img__label">' . esc_html( $label ) . '</span>' : '' ) . '</span>';
}

/** Hero photo alt text: "[Venue] happy hour at [casino or area]" from the listing data. */
function hhv_hero_alt( $v ) {
	$place = $v['hood'] ?: $v['area'];
	return html_entity_decode( $v['name'], ENT_QUOTES ) . ' happy hour' . ( $place ? ' at ' . html_entity_decode( $place->name, ENT_QUOTES ) : '' );
}

/** The landing hero's featured venue ID (same pick the hero shows), cached per request. */
function hhv_landing_hero_venue( $l ) {
	static $cache = array();
	$key = $l['id'] ?: 'archive';
	if ( ! array_key_exists( $key, $cache ) ) {
		$cache[ $key ] = 'search' === $l['mode'] ? 0 : hhv_landing_featured( $l, hhv_landing_picks( $l ) );
	}
	return $cache[ $key ];
}

// Preload the hero photo on computers only (phones never show it).
add_action( 'wp_head', function () {
	if ( ! hhv_is_landing_page() ) {
		return;
	}
	$l = hhv_landing_context();
	$v = $l ? hhv_venue( hhv_landing_hero_venue( $l ) ?: 0 ) : null;
	if ( ! $v || ! $v['image'] ) {
		return;
	}
	$src = hhv_image_sources( $v['image'] );
	$set = $src ? ( $src['webp'] ?: $src['img'] ) : array();
	printf(
		'<link rel="preload" as="image" href="%s"%s media="(min-width: 801px)" fetchpriority="high">' . "\n",
		esc_url( $v['image'] ),
		$set ? ' imagesrcset="' . esc_attr( implode( ', ', $set ) ) . '" imagesizes="' . esc_attr( HHV_HERO_SIZES ) . '"' . ( $src['webp'] ? ' type="image/webp"' : '' ) : ''
	);
}, 2 );

/* ---------- "Next round" on landing pages (0.2.42) ---------- */

/**
 * Next round for a landing: two "go next" cards + the Featured card slot, the same component as on listing pages.
 * - Featured slot: the running paid "Listing pages: Featured card" listing (nearest to the page's spots on a location
 *   page, rotating by page on vibe/menu pages); none = "Our pick" from the editorial pool (unpaid Featured-card ticks +
 *   homepage picks), rotating by page. Never a venue already in the hero or the Our picks row.
 * - Location page: the 2 nearest happy hours just OUTSIDE the page (nearest to the middle of its spots), from 2
 *   different places when possible. Link: all happy hours in the first card's place.
 * - Vibe/menu page: the most related other page of the same type (menu -> menu, vibe -> vibe; most spots in common),
 *   its first 2 spots (grid order) that aren't on this page. Link: that page.
 * Placeholder map pins (one point shared by 3+ venues in different areas) are left out of "nearest".
 * Cached 12 hours per page (works on cached pages; Cloudflare purges refresh it).
 * Returns array( 'cards' => ids, 'featured' => id|0, 'link' => array( url, text ) | null ).
 */
function hhv_landing_more( $l ) {
	if ( 'page' !== $l['mode'] || hhv_landing_is_empty( $l ) ) {
		return array( 'cards' => array(), 'featured' => 0, 'link' => null );
	}
	$key = 'hhv_lmore_v3_' . $l['id'];
	$hit = get_transient( $key );
	if ( is_array( $hit ) ) {
		return $hit;
	}
	$in     = hhv_landing_venue_ids( $l );
	$top    = array_filter( array_merge( hhv_landing_picks( $l ), array( (int) hhv_landing_hero_venue( $l ) ) ) );
	$points = array_filter( hhv_venue_points(), fn( $p ) => $p[0] > 35.8 && $p[0] < 36.5 && $p[1] > -115.5 && $p[1] < -114.7 ); // Vegas only (skips placeholder pins).
	// Placeholder pins: one spot shared by 3+ venues in different areas (e.g. 13 venues on one Downtown point) is not real.
	$spots = array();
	foreach ( $points as $id => $p ) {
		$v = hhv_venue( $id );
		$spots[ $p[0] . ',' . $p[1] ][ $id ] = $v && $v['area'] ? $v['area']->term_id : 0;
	}
	foreach ( $spots as $ids ) {
		if ( count( $ids ) >= 3 && count( array_unique( $ids ) ) > 1 ) {
			$points = array_diff_key( $points, $ids );
		}
	}
	$mine   = array_intersect_key( $points, array_flip( $in ) );
	$center = $mine ? array( array_sum( array_column( $mine, 0 ) ) / count( $mine ), array_sum( array_column( $mine, 1 ) ) / count( $mine ) ) : null;
	$near   = function ( $ids ) use ( $points, $center ) {
		$ids = array_values( array_intersect( array_map( 'intval', $ids ), array_keys( $points ) ) );
		if ( ! $center ) {
			return $ids;
		}
		$d = array();
		foreach ( $ids as $id ) {
			$d[ $id ] = ( $points[ $id ][0] - $center[0] ) ** 2 + ( ( $points[ $id ][1] - $center[1] ) * cos( deg2rad( $center[0] ) ) ) ** 2;
		}
		asort( $d );
		return array_keys( $d );
	};

	// Featured slot.
	$ticked = get_posts( array( 'post_type' => 'gd_place', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => 'hhv_sponsor', 'meta_value' => '1' ) );
	$paid   = array_values( array_diff( array_filter( $ticked, 'hhv_sponsor_active' ), $top ) );
	sort( $paid );
	$featured = 0;
	if ( $paid ) {
		$featured = 'location' === $l['type'] ? ( $near( $paid )[0] ?? $paid[0] ) : $paid[ $l['id'] % count( $paid ) ];
	} else {
		$pool = array_values( array_diff( array_unique( array_merge( array_filter( $ticked, fn( $id ) => ! get_post_meta( $id, 'hhv_paid', true ) && ! hhv_is_paused( $id ) ), hhv_home_picks( -1 ) ) ), $top ) );
		sort( $pool );
		$featured = $pool ? $pool[ $l['id'] % count( $pool ) ] : 0;
	}
	$skip = array_merge( $in, $top, array( $featured ) );

	$cards = array();
	$link  = null;
	if ( 'location' === $l['type'] ) {
		$order = array_slice( $near( array_diff( array_keys( $points ), $skip ) ), 0, 12 );
		$place = function ( $id ) {
			$v = hhv_venue( $id );
			return $v ? ( $v['hood'] ?: $v['area'] ) : null;
		};
		if ( $order ) {
			$cards[] = $order[0];
			$p0      = $place( $order[0] );
			foreach ( array_slice( $order, 1 ) as $id ) { // Second card from a different place when one is close by.
				$p = $place( $id );
				if ( ! $p0 || ! $p || $p->term_id !== $p0->term_id ) {
					$cards[] = $id;
					break;
				}
			}
			if ( count( $cards ) < 2 && isset( $order[1] ) ) {
				$cards[] = $order[1];
			}
		}
		foreach ( $cards as $c ) { // Link: all happy hours in the first card's place (else the second's) with 2+ spots.
			$pl = $place( $c );
			if ( ! $pl ) {
				continue;
			}
			$url = hhv_area_url( $pl );
			$n   = count( array_intersect( hhv_place_ids( $pl ), array_keys( hhv_venue_points() ) ) );
			$ph  = hhv_place_phrase( $pl );
			if ( ! is_wp_error( $url ) && $n > 1 ) {
				$link = array( $url, sprintf( 'See all %d happy hours %s %s', $n, $ph[0], $ph[1] ) );
				break;
			}
		}
	} else {
		$best = array();
		foreach ( array_merge( hhv_landings( 'vibe' ), hhv_landings( 'menu' ) ) as $o ) { // Same type first (menu -> menu), then any.
			if ( ! $o || $o['id'] === $l['id'] ) {
				continue;
			}
			$o['mode'] = 'page';
			$ids       = hhv_landing_venue_ids( $o );
			$fresh     = array_values( array_diff( $ids, $skip ) );
			if ( count( $ids ) < 3 || count( $fresh ) < 2 || count( $ids ) > 200 ) {
				continue;
			}
			$score  = count( array_intersect( $ids, $in ) ) / sqrt( count( $ids ) * max( 1, count( $in ) ) ); // Most in common.
			$best[] = array( ( $o['type'] === $l['type'] ? 1 : 0 ), $score, $o, $fresh );
		}
		usort( $best, fn( $a, $b ) => array( $b[0], $b[1] ) <=> array( $a[0], $a[1] ) );
		if ( $best ) {
			list( , , $o, $fresh ) = $best[0];
			$cards = array_slice( $fresh, 0, 2 );
			$link  = array( $o['url'], sprintf( 'See all %s (%d)', html_entity_decode( $o['title'], ENT_QUOTES ), count( hhv_landing_venue_ids( $o ) ) ) );
		}
	}
	$out = array( 'cards' => $cards, 'featured' => (int) $featured, 'link' => $link );
	set_transient( $key, $out, 12 * HOUR_IN_SECONDS );
	return $out;
}

/**
 * Landing pages that show a listing (0.2.45): every location/vibe/menu landing whose areas (with their sub-areas) and
 * tags match the listing's, the same rule hhv_landing_query_args() lists by. Returns page IDs.
 */
function hhv_landings_for_venue( $venue_id, $cats = null, $tags = null ) {
	$cats = null === $cats ? wp_get_object_terms( $venue_id, 'gd_placecategory', array( 'fields' => 'ids' ) ) : $cats;
	$tags = null === $tags ? wp_get_object_terms( $venue_id, 'gd_place_tags', array( 'fields' => 'ids' ) ) : $tags;
	if ( is_wp_error( $cats ) || is_wp_error( $tags ) ) {
		return array();
	}
	$areas = array();
	foreach ( $cats as $c ) { // A landing for "Downtown" also lists venues filed under a Downtown casino.
		$areas = array_merge( $areas, array( (int) $c ), array_map( 'intval', get_ancestors( $c, 'gd_placecategory', 'taxonomy' ) ) );
	}
	$tags = array_map( 'intval', $tags );
	$out  = array();
	foreach ( array( 'location', 'vibe', 'menu' ) as $type ) {
		foreach ( hhv_landings( $type ) as $l ) {
			if ( ! $l || ( ! $l['areas'] && ! $l['tags'] ) ) {
				continue;
			}
			if ( ( ! $l['areas'] || array_intersect( $l['areas'], $areas ) ) && ( ! $l['tags'] || array_intersect( $l['tags'], $tags ) ) ) {
				$out[] = $l['id'];
			}
		}
	}
	return $out;
}

// Cloudflare (APO): when a listing is saved, the Cloudflare plugin refreshes the listing's own page, its category and
// tag pages and feeds. Also refresh every landing page that shows it, so their cards and "Updated" date are current.
add_filter( 'cloudflare_purge_by_url', function ( $urls, $post_id ) {
	if ( 'gd_place' !== get_post_type( $post_id ) ) {
		return $urls;
	}
	$old   = $GLOBALS['hhv_old_terms'][ $post_id ] ?? array(); // Terms removed in this save (0.2.46), see below.
	$pages = hhv_landings_for_venue( $post_id );
	if ( $old ) {
		$pages = array_merge( $pages, hhv_landings_for_venue( $post_id, $old['gd_placecategory'] ?? array(), $old['gd_place_tags'] ?? array() ) );
	}
	foreach ( array_unique( $pages ) as $page ) {
		$urls[] = get_permalink( $page );
	}
	return array_values( array_unique( $urls ) );
}, 10, 2 );

// Remember a listing's categories and tags as they were before this save, so a landing page the listing just left
// (e.g. its area unticked) is refreshed too. First call per request wins: later calls in the same save only see the
// in-between state.
add_action( 'set_object_terms', function ( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
	if ( ! in_array( $taxonomy, array( 'gd_placecategory', 'gd_place_tags' ), true ) || isset( $GLOBALS['hhv_old_terms'][ $object_id ][ $taxonomy ] ) ) {
		return;
	}
	$ids = array();
	foreach ( (array) $old_tt_ids as $tt ) {
		$t = get_term_by( 'term_taxonomy_id', (int) $tt, $taxonomy );
		if ( $t ) {
			$ids[] = (int) $t->term_id;
		}
	}
	$GLOBALS['hhv_old_terms'][ $object_id ][ $taxonomy ] = $ids;
}, 10, 6 );
