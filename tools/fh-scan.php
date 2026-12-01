<?php
// Read-only: the two pages, their redirects, and every place linking to them.
global $wpdb;
$slugs = array( 'newsletter-sponsors', 'featured-happy-hours-las-vegas' );
foreach ( $slugs as $s ) {
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_status, post_title, post_parent FROM {$wpdb->posts} WHERE post_name = %s AND post_type NOT IN ('revision')", $s ) ) as $p ) {
		echo "PAGE $s: ID {$p->ID} {$p->post_type} {$p->post_status} \"{$p->post_title}\" parent {$p->post_parent} url " . get_permalink( $p->ID ) . "\n";
	}
	foreach ( $wpdb->get_results( "SELECT id, status, header_code, url_to, sources FROM {$wpdb->prefix}rank_math_redirections WHERE sources LIKE '%" . esc_sql( $s ) . "%' OR url_to LIKE '%" . esc_sql( $s ) . "%'" ) as $r ) {
		$src = implode( ',', wp_list_pluck( (array) maybe_unserialize( $r->sources ), 'pattern' ) );
		echo "REDIRECT #{$r->id} [{$r->status} {$r->header_code}] from $src -> {$r->url_to}\n";
	}
	foreach ( $wpdb->get_results( "SELECT ID, post_type, post_status, post_title FROM {$wpdb->posts} WHERE post_type NOT IN ('revision') AND post_status NOT IN ('trash','auto-draft') AND ( post_content LIKE '%/" . esc_sql( $s ) . "%' OR post_excerpt LIKE '%/" . esc_sql( $s ) . "%' )" ) as $p ) {
		echo "LINK-IN-CONTENT $s: ID {$p->ID} {$p->post_type} {$p->post_status} \"" . substr( $p->post_title, 0, 50 ) . "\"\n";
	}
	foreach ( $wpdb->get_results( "SELECT m.post_id, m.meta_key, p.post_type, p.post_status FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_value LIKE '%/" . esc_sql( $s ) . "%' AND p.post_type NOT IN ('revision')" ) as $m ) {
		echo "LINK-IN-META $s: post {$m->post_id} ({$m->post_type} {$m->post_status}) key {$m->meta_key}\n";
	}
	foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_value LIKE '%/" . esc_sql( $s ) . "%' AND option_name NOT LIKE '\\_transient%' AND option_name NOT LIKE '\\_site\\_transient%'" ) as $o ) {
		echo "LINK-IN-OPTION $s: $o\n";
	}
	foreach ( $wpdb->get_results( "SELECT term_id, taxonomy FROM {$wpdb->term_taxonomy} WHERE description LIKE '%/" . esc_sql( $s ) . "%'" ) as $t ) {
		echo "LINK-IN-TERM $s: term {$t->term_id} {$t->taxonomy}\n";
	}
}
$sm = get_option( 'rank-math-options-sitemap' );
echo 'sitemap exclude_posts: ' . ( $sm['exclude_posts'] ?? '' ) . "\n";
