<?php
/**
 * Advertise page (/advertise/, templates/page-advertise.html). Copy word for word from
 * ~/hhv/HHV Advertise Page Copy Featured Happy Hour.md (Dec 7, 2026), with Andrew's Dec 8 decisions:
 * no "Verified" in the proof strip and FAQ, no "See open categories" button yet (back after the Dec 20 inventory work),
 * Sponsors box instead of the free claim box, no Group Tab / Buy the Round, two FAQ answers kept from the old page.
 * Buttons: "Get Featured" = the claim page with Featured Happy Hour preselected (the existing checkout flow);
 * claim link = /claim-your-listing/; "Become a sponsor" = the "Let's talk" dialog with topic Sponsors UNTIL the
 * Sponsors online setup form exists (then point both buttons there; noted in WHERE-WE-LEFT-OFF.md);
 * "Let's talk" = the contact dialog (inc/advertise.php; without JavaScript: the contact page).
 */
$claim    = function_exists( 'hhv_claim_url' ) && hhv_claim_url() ? hhv_claim_url() : home_url( '/claim-your-listing/' );
$featured = add_query_arg( 'package', hhv_advertise_featured_package(), $claim );
$talk     = home_url( '/contact-happy-hour-vegas/' );
$btn      = fn( $label, $url, $class = '' ) => sprintf( '<a class="hhv-btn%s" href="%s">%s</a>', $class ? ' ' . $class : '', esc_url( $url ), esc_html( $label ) );
$talk_btn = fn( $label, $topic, $class = '' ) => sprintf( '<a class="hhv-btn%s" href="%s" data-hhv-talk="%s">%s</a>', $class ? ' ' . $class : '', esc_url( $talk ), esc_attr( $topic ), esc_html( $label ) );
$talk_lnk = fn( $label, $topic ) => sprintf( '<a href="%s" data-hhv-talk="%s">%s</a>', esc_url( $talk ), esc_attr( $topic ), esc_html( $label ) );
$sponsor  = fn( $class = '' ) => $talk_btn( 'Become a sponsor', 'Sponsors', $class ); // TODO: the Sponsors online setup form, once built.
$sent     = isset( $_GET['talk'] ) ? sanitize_key( $_GET['talk'] ) : '';
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-adv' ) ); ?>>

	<?php $hero = hhv_advertise_hero_image(); // inc/advertise.php: [url, alt] or null. ?>
	<section class="hhv-adv__hero<?php echo $hero ? ' has-photo' : ''; ?>">
		<div class="hhv-wrap hhv-adv__hero-grid">
			<div class="hhv-adv__hero-text">
			<p class="hhv-eyebrow">Featured Happy Hour</p>
			<h1 class="hhv-display hhv-hero">Most advertising interrupts the moment. We put you in the moment.</h1>
			<p class="hhv-adv__lead">Every day, Las Vegas locals open Happy Hour Vegas to plan the best part of their day. Where to meet the crew after work. Where to take a first date. Where to finally catch up with an old friend. Featured Happy Hour puts your venue right at the top, right when they're deciding.</p>
			<p class="hhv-adv__actions"><?php echo $btn( 'Get Featured', $featured ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
			<p class="hhv-adv__fine">Only 3 Featured venues per category. Month to month. Cancel anytime.</p>
			</div>
			<?php if ( $hero ) : ?>
				<div class="hhv-adv__hero-photo"><?php echo hhv_hero_picture( $hero[0], $hero[1] ); // Same as landing heroes: not lazy, srcset + WebP, no phone download. phpcs:ignore WordPress.Security.EscapeOutput ?></div>
			<?php endif; ?>
		</div>
	</section>

	<?php if ( 'sent' === $sent ) : ?>
		<div class="hhv-wrap"><p class="hhv-adv__notice" role="status" id="talk-sent"><strong>Thanks! Your message is on its way.</strong> We'll get back to you soon.</p></div>
	<?php elseif ( 'error' === $sent ) : ?>
		<div class="hhv-wrap"><p class="hhv-adv__notice hhv-adv__notice--error" role="alert" id="talk-sent">Sorry, that didn't go through. Please check your email address and try again, or use our <a href="<?php echo esc_url( $talk ); ?>">contact page</a>.</p></div>
	<?php endif; ?>

	<section class="hhv-band hhv-band--deep hhv-adv__boxes" aria-label="Ways to advertise">
		<div class="hhv-wrap">
			<div class="hhv-adv__boxgrid">
				<article class="hhv-adv__box hhv-adv__box--featured">
					<p class="hhv-eyebrow">For restaurants and bars</p>
					<h2 class="hhv-display">Featured Happy Hour</h2>
					<p>Own the top of the page in the categories your guests use most. Custom photos, video and editorial included. Only 3 per category.</p>
					<p class="hhv-adv__price">$500 a month. Cancel anytime.</p>
					<p class="hhv-adv__box-cta"><?php echo $btn( 'Get Featured', $featured ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
				</article>
				<article class="hhv-adv__box">
					<p class="hhv-eyebrow">For brands, events and venues</p>
					<h2 class="hhv-display">Sponsors</h2>
					<p>Put your story in front of locals and visitors planning their next happy hour. One sponsor a week. Tell us about your campaign and we'll set it up.</p><?php // Back to "Set it up online in minutes." once the Sponsors setup form is live. ?>
					<p class="hhv-adv__price">$500 per one week campaign.</p>
					<p class="hhv-adv__box-cta"><?php echo $sponsor( 'hhv-btn--ghost' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <a class="hhv-adv__small" href="#hhv-adv-sponsors">How it works</a></p>
				</article>
			</div>
			<p class="hhv-adv__claim"><a href="<?php echo esc_url( $claim ); ?>">Already on Happy Hour Vegas? Claim your happy hour listing here.</a></p>
		</div>
	</section>

	<section class="hhv-band hhv-adv__audience" aria-labelledby="hhv-adv-aud">
		<div class="hhv-wrap">
			<h2 class="screen-reader-text" id="hhv-adv-aud">The audience</h2>
			<ul class="hhv-adv__stats">
				<li><span class="hhv-display">500+</span> Las Vegas happy hours</li>
				<li><span class="hhv-display">25,000</span> Newsletter readers and social followers</li>
				<li><span class="hhv-display">250,000</span> Weekly readers across our publisher network</li>
			</ul>
		</div>
	</section>

	<section class="hhv-band hhv-band--cream hhv-adv__ways" aria-labelledby="hhv-adv-ways">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2 hhv-section-head" id="hhv-adv-ways">Three ways Featured Happy Hour fills the room</h2>
			<ol class="hhv-adv__three">
				<li>
					<h3 class="hhv-display">Top of the page</h3>
					<p class="hhv-adv__kicker">More views. More awareness.</p>
					<p>Be the first thing they see. Your venue sits at the very top of the pages locals already use to find their next happy hour. Before they scroll, before they compare, there you are. That's how "I've heard of that place" starts.</p>
				</li>
				<li>
					<h3 class="hhv-display">The right category</h3>
					<p class="hhv-adv__kicker">More relevance. More consideration.</p>
					<p>Sushi lovers find you on the sushi page. Henderson locals find you on the Henderson page. Date night planners find you on the date night page. We put you where your guests are already looking, so you show up as the answer to their question, not an ad in their way.</p>
				</li>
				<li>
					<h3 class="hhv-display">Custom design and editorial</h3>
					<p class="hhv-adv__kicker">More guests. More engagement.</p>
					<p>Our team comes to you, captures your food, drinks and vibe, and tells your story in the Happy Hour Vegas voice. Then we share it in the newsletter, on social and across our publisher network. Real stories are what move people to visit your venue.</p>
				</li>
			</ol>
			<div class="hhv-adv__included">
				<h3 class="hhv-label">Everything in Featured Happy Hour</h3>
				<ul>
					<li>A content visit from our team for photos and video</li>
					<li>Your listing upgraded with video, photos and links</li>
					<li>Top of page placement on 3 categories you choose</li>
					<li>Homepage and "nearby" features</li>
					<li>A feature in our newsletter and on social</li>
					<li>Your story shared across our publisher network</li>
					<li>A gold Featured tag, so readers know you're the real deal</li>
					<li>A monthly report with your views and clicks, plus a quick review to make next month even better</li>
				</ul>
				<p class="hhv-adv__price">$500 a month. Month to month. Cancel anytime.</p>
			</div>
		</div>
	</section>

	<section class="hhv-band hhv-adv__why" aria-labelledby="hhv-adv-why">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2" id="hhv-adv-why">Why venues choose Happy Hour Vegas</h2>
			<div class="hhv-adv__perks">
				<div><h3 class="hhv-label">The publisher network</h3><p>We don't stop at our own site. Your story can run in Food &amp; Loathing, Las Vegas Advisor and Real Vegas Magazine, recognized publishers read by locals and visitors planning their next Vegas happy hour. Your Featured Happy Hour, amplified.</p></div>
				<div><h3 class="hhv-label">Only 3 per category</h3><p>We cap it. Three Featured venues per category, and that's it. No crowd of banner ads, no bidding war, no getting lost on page four. When a category is full, it's full.</p></div>
				<div><h3 class="hhv-label">Easy to manage</h3><p>Buy today, go live today. No long contracts. No agency maze. No 40 page media kit to decode. Your Featured placement goes up the day you sign up, while we schedule your content visit and amplify your story across the publisher network.</p></div>
			</div>
		</div>
	</section>

	<section class="hhv-band hhv-band--deep hhv-adv__moment" aria-labelledby="hhv-adv-moment">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2" id="hhv-adv-moment">It's not about the drink. It's about who's next to you.</h2>
			<p>Happy hour is when Las Vegas comes together. Coworkers turn into friends. First dates turn into second dates. Neighbors finally learn each other's names. It's an easy yes: a quick stop before dinner, smaller plates, smaller prices. Some folks order a martini, some order a mocktail, and some just came for the wings.</p>
			<p>Our readers come to us looking for that moment. Featured Happy Hour makes sure they find it at your place.</p>
		</div>
	</section>

	<section class="hhv-band hhv-adv__how" aria-labelledby="hhv-adv-how">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2" id="hhv-adv-how">Live by happy hour</h2>
			<ol class="hhv-adv__steps">
				<li><strong class="hhv-display">Choose your categories.</strong> See which areas, vibes and menus still have room, and choose the 3 that match your guests.</li>
				<li><strong class="hhv-display">Go live today.</strong> Your top of page placement and gold Featured tag go up the same day.</li>
				<li><strong class="hhv-display">Meet our team.</strong> We schedule your content visit, capture your food, drinks and vibe, and write your story.</li>
				<li><strong class="hhv-display">See the results.</strong> Every month you get a simple report with your views and clicks. Plus, we do a quick review together so we can fine tune and improve next month.</li>
			</ol>
		</div>
	</section>

	<section class="hhv-band hhv-adv__promise" aria-labelledby="hhv-adv-promise">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2" id="hhv-adv-promise">Paid placement. Honest words.</h2>
			<p>Featured venues wear a gold Featured tag, so readers always know. What money can't buy: our opinion. Editorial choices, reviews and fact checks stay with our team. That trust is why readers listen, and it's why your Featured listing works.</p>
		</div>
	</section>

	<section class="hhv-band hhv-adv__sponsors" id="hhv-adv-sponsors" aria-labelledby="hhv-adv-sponsors-h">
		<div class="hhv-wrap">
			<p class="hhv-eyebrow">Sponsors</p>
			<h2 class="hhv-display hhv-h2" id="hhv-adv-sponsors-h">Your story, right in the moment.</h2>
			<p class="hhv-adv__lead">Sponsored stories run as advertorials. That means a real story, written for people planning their next happy hour, not an ad that gets in their way.</p>
			<div class="hhv-adv__sponsor-grid">
				<div>
					<h3 class="hhv-label">What you get</h3>
					<ul class="hhv-adv__ticks">
						<li>Reach locals and visitors planning their next happy hour</li>
						<li>Have the week to yourself: one sponsor per week, no sharing the stage</li>
						<li>Run across the HHV newsletter, the HHV blog and our publisher network</li>
						<li>A clear "Sponsor" label, so readers trust what they read</li>
						<li>An advertorial that sits inside the editorial and puts your story in the moment</li>
						<li>A review by our editors for quality and relevance before you go live</li>
						<li>Your story stays in the blog archives after your week, still picking up visits from search, AI and social</li>
						<li>A campaign report with your views and clicks when it wraps</li>
					</ul>
				</div>
				<div>
					<h3 class="hhv-label">Set it up in minutes</h3>
					<ol class="hhv-adv__mini-steps">
						<li>Choose your start date.</li>
						<li>Upload your photo and write your story.</li>
						<li>Pay online.</li>
						<li>Our editors review it, then you go live.</li>
					</ol>
					<p class="hhv-adv__actions hhv-adv__sponsor-cta"><?php echo $sponsor(); // phpcs:ignore WordPress.Security.EscapeOutput ?> <a class="hhv-adv__small" href="<?php echo esc_url( $talk ); ?>">or contact us to learn more</a></p>
					<p class="hhv-adv__fine">$500 per campaign. One week, one sponsor. Every sponsored story is reviewed by HHV editors and marked "Sponsor." It stays in the blog archives unless you ask us to take it down.</p>
				</div>
			</div>
		</div>
	</section>

	<section class="hhv-band hhv-band--cream hhv-adv__faq" aria-labelledby="hhv-adv-faq">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2 hhv-section-head" id="hhv-adv-faq">Good questions</h2>
			<?php
			// Answers are plain text; {talk} becomes the "Let's talk" dialog link (group rate).
			$faq = array(
				'Is my happy hour already on Happy Hour Vegas?'                      => 'Probably. We list 500+ happy hours across Las Vegas. Search for your venue, or send us a note and we\'ll check.',
				'Do I have to pay to be listed?'                                     => 'Nope. Every happy hour gets a free listing. Featured Happy Hour is for venues that want to be seen first.',
				'Does paying change what you write about me?'                        => 'No. Featured venues get a gold tag and top placement. Our opinions, reviews and fact checks are never for sale.',
				'What does it cost?'                                                 => '$500 a month, month to month. Cancel anytime.',
				'How fast can I go live?'                                            => 'Today. Your placement goes up the day you sign up, and your content visit follows soon after.',
				'What if my category is full?'                                       => 'Tell us anyway. We\'ll help you find another category that fits your guests.',
				'Who owns the photos and video?'                                     => 'You can use them on your own website, socials and marketing.', // Kept from the old page (Andrew).
				'How do I update my hours or menu?'                                  => 'Tell us from your venue account. We check it and publish it fast.', // Kept from the old page (Andrew).
				'I run more than one venue. Is there a group rate?'                  => 'Yes. {talk} and we\'ll build a plan for your whole group.',
				'What\'s the difference between Featured Happy Hour and Sponsors?'   => 'Featured Happy Hour is for restaurants and bars that want the top of the page, month after month. Sponsors get one week as the only sponsor across our newsletter, blog and publisher network, for $500 per campaign.',
			);
			foreach ( $faq as $q => $a ) {
				$a = str_replace( '{talk}', $talk_lnk( "Let's talk", 'Group rate' ), esc_html( $a ) );
				printf( '<details class="hhv-adv__q"><summary>%s</summary><p>%s</p></details>', esc_html( $q ), $a ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			?>
		</div>
	</section>

	<section class="hhv-adv__final" aria-labelledby="hhv-adv-final">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-hero" id="hhv-adv-final">Your next guests are planning happy hour right now.</h2>
			<p class="hhv-adv__lead">Be where they're looking. Only 3 Featured venues per category, so the good ones go fast.</p>
			<p class="hhv-adv__actions"><?php echo $btn( 'Get Featured', $featured ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
			<p class="hhv-adv__question">Questions first? <?php echo $talk_lnk( "Let's talk.", 'Advertising' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
		</div>
	</section>

	<?php echo hhv_advertise_talk_dialog(); // inc/advertise.php, escaped there. ?>
</div>
