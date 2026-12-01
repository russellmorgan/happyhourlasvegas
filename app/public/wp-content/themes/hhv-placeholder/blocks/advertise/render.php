<?php
/**
 * Advertise page (/advertise/, templates/page-advertise.html). Copy as written in ~/hhv/hhv-advertise-page-copy.md v2.1.
 * Buttons: claim = /claim-your-listing/, featured = the same with Featured Happy Hour preselected,
 * "Let's talk" / "Book a round" = the contact dialog (inc/advertise.php; without JavaScript: the contact page).
 */
$claim    = function_exists( 'hhv_claim_url' ) && hhv_claim_url() ? hhv_claim_url() : home_url( '/claim-your-listing/' );
$featured = add_query_arg( 'package', hhv_advertise_featured_package(), $claim );
$talk     = home_url( '/contact-happy-hour-vegas/' );
$btn      = fn( $label, $url, $class = '' ) => sprintf( '<a class="hhv-btn%s" href="%s">%s</a>', $class ? ' ' . $class : '', esc_url( $url ), esc_html( $label ) );
$talk_btn = fn( $label, $topic, $class = '' ) => sprintf( '<a class="hhv-btn%s" href="%s" data-hhv-talk="%s">%s</a>', $class ? ' ' . $class : '', esc_url( $talk ), esc_attr( $topic ), esc_html( $label ) );
$sent     = isset( $_GET['talk'] ) ? sanitize_key( $_GET['talk'] ) : '';
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-adv' ) ); ?>>

	<section class="hhv-adv__hero">
		<div class="hhv-wrap">
			<p class="hhv-eyebrow">Advertise on Happy Hour Vegas</p>
			<h1 class="hhv-display hhv-hero">Fill the bar before the dinner rush.</h1>
			<p class="hhv-adv__lead">Every week, thousands of locals and visitors open Happy Hour Vegas to decide where they're drinking tonight. Put your happy hour at the top of their list.</p>
			<p class="hhv-adv__actions"><?php echo $btn( 'Feature my happy hour', $featured ) . $btn( 'Claim my listing free', $claim, 'hhv-btn--ghost' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
		</div>
	</section>

	<?php if ( 'sent' === $sent ) : ?>
		<div class="hhv-wrap"><p class="hhv-adv__notice" role="status" id="talk-sent"><strong>Thanks! Your message is on its way.</strong> We'll get back to you soon.</p></div>
	<?php elseif ( 'error' === $sent ) : ?>
		<div class="hhv-wrap"><p class="hhv-adv__notice hhv-adv__notice--error" role="alert" id="talk-sent">Sorry, that didn't go through. Please check your email address and try again, or use our <a href="<?php echo esc_url( $talk ); ?>">contact page</a>.</p></div>
	<?php endif; ?>

	<section class="hhv-band hhv-band--cream hhv-adv__ways" aria-labelledby="hhv-adv-ways">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2 hhv-section-head" id="hhv-adv-ways">Three ways in</h2>
			<div class="hhv-adv__cards">
				<article class="hhv-adv__card">
					<h3 class="hhv-display">Claim Your Spot. Free.</h3>
					<p>Your happy hour is probably already on HHV. Claim it, keep your days, times and prices current, and earn the Verified badge. We check every change before it goes live.</p>
					<p class="hhv-adv__card-cta"><?php echo $btn( 'Claim my listing', $claim, 'hhv-btn--teal' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
				</article>
				<article class="hhv-adv__card hhv-adv__card--featured">
					<span class="hhv-adv__tag hhv-label">Featured</span>
					<h3 class="hhv-display">Featured Happy Hour. $500 per month.</h3>
					<p>Be the headliner. We come to your happy hour to capture the experience and publish it at the top of the most relevant location, menu and vibe pages for maximum visibility. Plus, we amplify your story across our newsletter and publisher network to reach thousands of guests planning their next happy hour.</p>
					<p>Month to month, cancel any time. Buy today, go live today.</p>
					<p class="hhv-adv__card-cta"><?php echo $btn( 'Get featured', $featured ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
				</article>
				<article class="hhv-adv__card">
					<h3 class="hhv-display">The Group Tab.</h3>
					<p class="hhv-adv__card-sub hhv-label">For hospitality groups and venues with more than one location.</p>
					<p>Running a few spots, or a whole lineup? Put them all on one tab, with a rate built for your group.</p>
					<p class="hhv-adv__card-cta"><?php echo $talk_btn( "Let's talk", 'The Group Tab', 'hhv-btn--teal' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
				</article>
			</div>
		</div>
	</section>

	<section class="hhv-band hhv-adv__get" aria-labelledby="hhv-adv-get">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2" id="hhv-adv-get">What you get for $500 per month</h2>
			<div class="hhv-adv__perks">
				<div><h3 class="hhv-label">We come to you.</h3><p>Our content studio visits your happy hour to capture real video and photos and write real editorial. It runs on your HHV page, our Top Shelf blog, social media and across our publisher network, and it's yours to use on your own website and socials too. Nobody else in Vegas creates it and gets it seen, all for one price.</p></div>
				<div><h3 class="hhv-label">A listing that sells your happy hour.</h3><p>Everything in the free listing, plus your video, your links and your story, on a page built to turn a browser into a guest.</p></div>
				<div><h3 class="hhv-label">Top of the pages that matter.</h3><p>Your listing is one of just 3 at the top of at least 3 pages picked for you: your neighborhood or casino, your vibe and your menu. These are people already looking for a happy hour like yours.</p></div>
				<div><h3 class="hhv-label">Seen across the site.</h3><p>Your listing shows up in our homepage picks and as the Featured spot on nearby happy hours, right where people are deciding where to go next.</p></div>
				<div><h3 class="hhv-label">Our whole network in your corner.</h3><p>Your happy hour runs in an issue of the weekly HHV newsletter, on our Top Shelf blog and in its own social post, reaching 25,000 happy hour fans who subscribe and follow us. Then it goes out across our publisher network, Food &amp; Loathing, Las Vegas Advisor and Real Vegas Magazine, reaching 250,000 people every week.</p></div>
				<div><h3 class="hhv-label">Real numbers, every month.</h3><p>A simple report shows how many people saw your listing and clicked it. No vanity metrics.</p></div>
			</div>
		</div>
	</section>

	<section class="hhv-band hhv-band--deep hhv-adv__how" aria-labelledby="hhv-adv-how">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2" id="hhv-adv-how">How it works</h2>
			<ol class="hhv-adv__steps">
				<li><strong class="hhv-display">Claim your listing.</strong> It's free and takes a few minutes.</li>
				<li><strong class="hhv-display">Go Featured.</strong> Pay online and we book your content studio visit.</li>
				<li><strong class="hhv-display">Watch it work.</strong> Stay month to month as long as it pays off. A few days before each renewal, you get a report card with your views and clicks.</li>
			</ol>
		</div>
	</section>

	<section class="hhv-band hhv-adv__audience" aria-labelledby="hhv-adv-aud">
		<div class="hhv-wrap">
			<h2 class="screen-reader-text" id="hhv-adv-aud">The audience</h2>
			<ul class="hhv-adv__stats">
				<li><span class="hhv-display">25,000</span> HHV newsletter subscribers and social followers, growing every day</li>
				<li><span class="hhv-display">250,000</span> people every week across our publisher network</li>
			</ul>
		</div>
	</section>

	<section class="hhv-band hhv-band--cream hhv-adv__round" aria-labelledby="hhv-adv-round">
		<div class="hhv-wrap">
			<p class="hhv-eyebrow">For brands and local businesses</p>
			<h2 class="hhv-display hhv-h2 hhv-section-head" id="hhv-adv-round">Buy the Round.</h2>
			<p class="hhv-adv__big">Most advertising interrupts the moment. We put you in the moment.</p>
			<p>Reach people right when they're deciding where to go and what to order. Your brand gets one exclusive spot in our weekly editorial series, with custom writing and art in the middle of the story, not stuck in a banner. It runs in the HHV newsletter, on the Top Shelf blog and across our network. Always clearly labeled as sponsored.</p>
			<p><?php echo $talk_btn( 'Book a round', 'Buy the Round', 'hhv-btn--teal' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
		</div>
	</section>

	<section class="hhv-band hhv-adv__promise" aria-labelledby="hhv-adv-promise">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2" id="hhv-adv-promise">Featured is always labeled. Our picks are never for sale.</h2>
			<p>Paid listings wear a gold Featured tag, every time. Our editors' picks, our descriptions and our fact checks stay ours. That's why readers trust what they find here, and why being Featured on HHV actually works.</p>
		</div>
	</section>

	<section class="hhv-band hhv-band--cream hhv-adv__faq" aria-labelledby="hhv-adv-faq">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2 hhv-section-head" id="hhv-adv-faq">FAQ</h2>
			<?php
			$faq = array(
				'Is my happy hour already on HHV?'           => 'Probably. Search for it, then claim it for free.',
				'Do I need to be Featured to be listed?'     => 'No. Every happy hour we can verify gets a free listing.',
				'Can I pay for a better review?'             => 'No. Featured buys visibility and content, not opinions.',
				'Who owns the photos and video?'             => 'You can use them on your own website, socials and marketing.',
				'What if my happy hour changes?'             => 'Tell us from your venue account. We check it and publish it fast.',
				'Is there a commitment?'                     => 'Nope. It\'s month to month. Cancel any time before your next billing day and you won\'t be charged again. See our Advertiser Terms.',
				'When does my campaign start?'               => 'You pick. Tick "Go live today" and your Featured spots switch on right away. Your first full paid month starts on the next 1st or 15th. Every day before that is a bonus.',
				'I run several venues. Is there a better rate?' => 'Yes. That\'s The Group Tab. Let\'s talk.',
			);
			foreach ( $faq as $q => $a ) {
				$a = esc_html( $a ); // "Advertiser Terms" becomes a link to the terms page.
				$a = str_replace( 'Advertiser Terms.', hhv_advertiser_terms_link() . '.', $a );
				printf( '<details class="hhv-adv__q"><summary>%s</summary><p>%s</p></details>', esc_html( $q ), $a );
			}
			?>
		</div>
	</section>

	<section class="hhv-adv__final" aria-labelledby="hhv-adv-final">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-hero" id="hhv-adv-final">Your next regulars are deciding right now.</h2>
			<p class="hhv-adv__actions"><?php echo $btn( 'Get featured', $featured ) . $btn( 'Claim my listing free', $claim, 'hhv-btn--ghost' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
		</div>
	</section>

	<?php echo hhv_advertise_talk_dialog(); // inc/advertise.php, escaped there. ?>
</div>
