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
$slot = function ( $id, $i, $old, $name, $price, $desc ) use ( $wpdb, $t, $log ) {
	$cur = (string) $wpdb->get_var( $wpdb->prepare( "SELECT name_$i FROM $t WHERE post_id = %d", $id ) );
	if ( $cur === $name ) {
		$wpdb->update( $t, array( "price_$i" => $price, "description_$i" => $desc ), array( 'post_id' => $id ) );
		$log( "  same    $id slot $i ($name), price/description set" );
	} elseif ( $cur !== $old ) {
		$log( "  SKIP    $id slot $i (live name is now: $cur)" );
	} else {
		$wpdb->update( $t, array( "name_$i" => $name, "price_$i" => $price, "description_$i" => $desc ), array( 'post_id' => $id ) );
		$log( "  changed $id slot $i: " . ( '' === $old ? '(empty)' : $old ) . " -> $name $price" );
	}
};
$menu = function ( $id, $rows ) use ( $slot ) {
	foreach ( $rows as $i => $r ) {
		$slot( $id, $i, $r[0], $r[1], $r[2], $r[3] );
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
// Weera Thai: only items on the official happy hour menu (PDF 2026-11-12). House Wine $8 and Beer $5 are not on it.
$menu( 7096, array( // slot => [ old live name, new name, price, description ]
	1  => array( 'Beef Salad', 'Saucy Crispy Wontons', '$7', 'Pad Thai style sauce, scallions' ),
	2  => array( 'Fresh Spring Roll Tofu', 'Egg Rolls', '$7', 'Mixed vegetable rolls, sweet and sour sauce' ),
	3  => array( 'Tofu Carpaccio', 'Chicken Pot Stickers', '$7', 'Gyoza sauce' ),
	4  => array( 'Fried Pork Belly', 'Fried Pork Belly', '$8', 'Thai roasted chili dip' ),
	5  => array( 'Egg Roll', 'Fried Tofu', '$8', 'Thai sweet sauce, crushed peanuts' ),
	6  => array( 'Dynamite Chicken Wing', 'Chicken Wings', '$8', 'Spicy sauce' ),
	7  => array( 'House Wine', 'Fish Cake', '$8', 'Thai curry fish cakes, cucumber sauce, peanuts' ),
	8  => array( 'Beer', 'Crab Rangoon', '$9', 'Cream cheese and crab, Thai sweet sauce' ),
	9  => array( '', 'Papaya Salad', '$9', 'Green beans, tomatoes, peanuts, lime, Thai chilies' ),
	10 => array( '', 'Fried Calamari', '$9', 'Thai sweet sauce, spicy seafood sauce' ),
) );

$log( 'Hearthstone 8403: remove Downtown Summerlin (term 116)' );
if ( has_term( 116, 'gd_placecategory', 8403 ) ) {
	wp_remove_object_terms( 8403, 116, 'gd_placecategory' );
	$log( '  removed term 116' );
}
$set( 8403, 'post_category', ',148,116,84,', ',148,84,' );

$log( 'Honey Salt 4131' );
$set( 4131, 'slogan', 'Honey Salt Happy Hour in Summerlin Mon-Fri 3-6 PM. 10 under $10 Happy hour menu including $9 cocktails, $8 Shawarma skewers and more really, really good stuff.', 'Honey Salt happy hour in Summerlin, Monday to Friday 3 to 6 pm: $8 well cocktails, $7 mules, $7 hummus and $9 turkey meatballs.' );

// Honey Salt: all 10 were current; keep the 10 best deals (official PDF 6.19.26). Out: wings $18, burger $18 (burger stays in the $28 combo).
$menu( 4131, array(
	4  => array( 'Roasted Chickpea Hummus', 'Choose Your Own Mule', '$7', 'Kentucky, Moscow or Mexican' ),
	5  => array( 'Signature Chicken Wings', 'Roasted Chickpea Hummus', '$7', 'Sumac, olive oil, papadum' ),
	9  => array( 'Backyard Favorite Burger', 'Turkey Meatball Sub', '$15', 'Caramelized onions, mozzarella and parmesan, house chips' ),
) );

$log( "Oscar's 849" );
$set( 849, 'business_hours', '["Mo 17:00-22:00","Tu 17:00-22:00","We 17:00-22:00","Th 17:00-22:00","Fr 17:00-19:00","Sa 17:00-19:00","Su 17:00-19:00"],["UTC":"-8","Timezone":"America/Vancouver"]', $hours( array( 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su' ), '17:00-19:00' ) );
$set( 849, 'slogan', "Oscar's Steakhouse: extended all-day happy hour Mon-Thu 5-10 PM through Aug 27, glass-dome views on Fremont St.", "Oscar's Steakhouse happy hour at the Plaza, daily 5 to 7 pm in the bar and lounge: shrimp cocktail at $3 per shrimp, $3 oysters and $8 well drinks." );
$set( 849, 'price_5', '$3', '$3 each' );
// Oscar's: all 10 were current; keep the 10 best deals. Out: Oscar's Famous Burger $19, Skirt Steak 6oz $25.
$menu( 849, array(
	9  => array( "Oscar's Famous Burger", 'Pour Decisions', '$12', 'Rotating bartender cocktail' ),
	10 => array( 'Skirt Steak 6oz', "Oscar's Chopped Salad", '$8', '' ),
) );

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
