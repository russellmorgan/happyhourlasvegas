<?php
/**
 * GO LIVE data steps for the description pilot (prepared 2026-11-28, NOT RUN YET).
 * Run on LIVE only after Andrew's OK and after the theme 0.2.9 upload:
 *   cd ~/public_html && wp eval-file - < golive-descriptions-data.php
 * Every GeoDirectory change checks the current live value first and SKIPS (with a message) if it changed since 2026-11-28.
 * Description texts come from tools/description-pilot.py (loaded separately by the description loader).
 */
global $wpdb;
$t   = $wpdb->prefix . 'geodir_gd_place_detail';
$log = function ( $msg ) { echo $msg . "\n"; };
$set = function ( $id, $col, $old, $new ) use ( $wpdb, $t, $log ) {
	$cur = $wpdb->get_var( $wpdb->prepare( "SELECT `$col` FROM $t WHERE post_id = %d", $id ) );
	if ( (string) $cur === (string) $new ) {
		$log( "  same    $id $col" );
	} elseif ( (string) $cur !== (string) $old ) {
		$log( "  SKIP    $id $col (live value changed: " . $cur . ')' );
	} else {
		$wpdb->update( $t, array( $col => $new ), array( 'post_id' => $id ) );
		$log( "  changed $id $col: $old -> $new" );
	}
};
$hours = fn( $days, $range ) => '[' . implode( ',', array_map( fn( $d ) => "\"$d $range\"", $days ) ) . '],["UTC":"-8","Timezone":"America/Vancouver"]';
$wk    = array( 'Mo', 'Tu', 'We', 'Th', 'Fr' );

$log( 'Mon Ami Gabi 8673' );
$set( 8673, 'price_1', '$10.95-$12-95', '$10.95 to $12.95' );
$set( 8673, 'price_2', '$10.95-$12-95', '$10.95 to $12.95' );

$log( 'Herbs & Rye 1469' );
$set( 1469, 'description_7', '9 oz', '8 oz' );

$log( 'Weera Thai 7096' );
$set( 7096, 'business_hours', $hours( $wk, '16:00-19:00' ), $hours( $wk, '15:30-18:00' ) );
$weera = array( // slot => [ old name, old price, new name, new price ]
	1 => array( 'Beef Salad', '$9', 'Saucy Crispy Wontons', '$7' ),
	2 => array( 'Fresh Spring Roll Tofu', '$9', 'Egg Rolls', '$7' ),
	3 => array( 'Tofu Carpaccio', '$9', 'Chicken Pot Stickers', '$7' ),
	4 => array( 'Fried Pork Belly', '$9', 'Fried Pork Belly', '$8' ),
	5 => array( 'Egg Roll', '$9', 'Chicken Wings', '$8' ),
	6 => array( 'Dynamite Chicken Wing', '$9', 'Crab Rangoon', '$9' ),
	9 => array( '', '', 'Papaya Salad', '$9' ),
	10 => array( '', '', 'Fried Calamari', '$9' ),
); // Slots 7 (House Wine $8) and 8 (Beer $5) stay: drink prices need a call.
foreach ( $weera as $i => $r ) {
	$set( 7096, "name_$i", $r[0], $r[2] );
	$set( 7096, "price_$i", $r[1], $r[3] );
}

$log( 'Hearthstone 8403: remove Downtown Summerlin (term 116)' );
if ( has_term( 116, 'gd_placecategory', 8403 ) ) {
	wp_remove_object_terms( 8403, 116, 'gd_placecategory' );
	$log( '  removed term 116' );
}
$set( 8403, 'post_category', ',148,116,84,', ',148,84,' );

$log( 'Honey Salt 4131' );
$set( 4131, 'slogan', 'Honey Salt Happy Hour in Summerlin Mon-Fri 3-6 PM. 10 under $10 Happy hour menu including $9 cocktails, $8 Shawarma skewers and more really, really good stuff.', 'Honey Salt happy hour in Summerlin, Monday to Friday 3 to 6 pm: $8 well cocktails, $7 mules, $7 hummus and $9 turkey meatballs.' );

$log( "Oscar's 849" );
$set( 849, 'business_hours', '["Mo 17:00-22:00","Tu 17:00-22:00","We 17:00-22:00","Th 17:00-22:00","Fr 17:00-19:00","Sa 17:00-19:00","Su 17:00-19:00"],["UTC":"-8","Timezone":"America/Vancouver"]', $hours( array( 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su' ), '17:00-19:00' ) );
$set( 849, 'slogan', "Oscar's Steakhouse: extended all-day happy hour Mon-Thu 5-10 PM through Aug 27, glass-dome views on Fremont St.", "Oscar's Steakhouse happy hour at the Plaza, daily 5 to 7 pm in the bar and lounge: shrimp cocktail at $3 per shrimp, $3 oysters and $8 well drinks." );
$set( 849, 'price_5', '$3', '$3 each' );

$log( 'Pizza Rock 6516' );
$set( 6516, 'price_1', '$9', '$10' );
$set( 6516, 'price_3', '$2 off / $5 for 24 oz PBR', '$2 off / $5 for 25 oz PBR' );
$set( 6516, 'price_4', '$7', '$7.50 to $8.50' );
$set( 6516, 'price_6', '$7.50', '$9' );
$set( 6516, 'price_7', '$8', '$8.50' );
$set( 6516, 'price_8', '$9', '$9.50' );
$set( 6516, 'price_9', '$8 - $9', '$8 to $9.75' );
$set( 6516, 'name_10', 'Personal Size Pizza Super', 'Pepperoni or One Topping Pizza' );
if ( 'Pepperoni or One Topping Pizza' === $wpdb->get_var( "SELECT name_10 FROM $t WHERE post_id = 6516" ) && 0 === strpos( (string) $wpdb->get_var( "SELECT description_10 FROM $t WHERE post_id = 6516" ), 'River City Ranch' ) ) {
	$wpdb->update( $t, array( 'description_10' => '' ), array( 'post_id' => 6516 ) ); // Specialty pizza names had no official price.
	$log( '  changed 6516 description_10: specialty list -> empty' );
}
$set( 6516, 'slogan', '$5 PBR, $9 cocktails, pizzas from $8 at Pizza Rock Downtown. Weekday happy hour, Mon–Thu 3–6PM.', '$5 PBR, $10 cocktails and personal pizzas from $8 at Pizza Rock in the Downtown Grand, Monday to Thursday 3 to 6 pm.' );

$log( 'Borracha 3783: menu note + Disputed (fact status set by the description loader)' );
update_post_meta( 3783, 'hhv_menu_note', 'Another official source lists $7 margaritas, well drinks and wine, and $5 draft beer. Call ahead to confirm.' );
update_post_meta( 3783, '_hhv_menu_note', 'field_hhv_menu_note' );

wp_cache_flush();
$log( 'done' );
