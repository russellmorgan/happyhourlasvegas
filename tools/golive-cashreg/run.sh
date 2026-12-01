#!/bin/bash
# GO LIVE: cash register v1 (prepared 2026-11-29, NOT run; needs Andrew's OK and the Stripe test-mode check first).
#   ssh greengeeks 'bash ~/tmp/golive-cashreg/run.sh'        (copy tools/golive-cashreg/* to ~/tmp/golive-cashreg/ first)
# What goes live: theme 0.2.23+ (Featured model of 2026-11-30: $500/month, 1st/15th billing, Go live today, upgrade checkout; grid order, sponsor/Placements link, admin emails, claim button + claim page, venue
# account pages, Request a change, Advertise page, no-cache headers), plugins Claim Listings, Pricing Manager, GetPaid,
# GetPaid Stripe, UsersWP (exact staging copies), their settings, pages, packages and redirects (golive-cashreg-config.php).
# NOT live: Location Manager (stays off until the happyhourguide.com city pages are designed), AyeCode Connect (Andrew
# connects live later for updates), the Test Gateway (off on live). Stripe LIVE keys: Andrew connects right after the run.
# Order: 0 staging test data deleted -> 1 preflight (+ staging vs live content compare) -> 2 backups -> 3 grid order "before" -> 4 theme + grid dates + grid
# check -> 5 plugins -> 6 settings (VERIFY) -> 7 page + header + redirect checks -> 7b look check (style fingerprint
# before vs after: card colors/backgrounds, brand colors, fonts) -> 8 Cloudflare purge -> 9 to-do list.
# Any failed check restores the theme, the database and the plugin folders (restore_all). Location Manager is never touched.
set -u
TS=$(date +%Y%m%d-%H%M%S); L=~/public_html; S=~/public_html/staging; G=~/tmp/golive-cashreg; B=~/backups
T=$L/wp-content/themes/hhv-placeholder; ST=$S/wp-content/themes/hhv-placeholder
DB=$B/LIVE-before-cashreg-$TS.sql; TH=$B/LIVE-theme-before-cashreg-$TS.tar; SDB=$B/staging-before-cleanup-cashreg-$TS.sql
LOG=$G/live-$TS.log; PLUG_BAK=$B/LIVE-cashreg-plugins-removed-$TS
PLUGINS="invoicing getpaid-stripe-payments userswp geodir_payment_manager geodir_claim_listing"   # activation order
H=https://happyhourvegas.com; P=$H/places
say() { echo "[$(date +%H:%M:%S)] $*" | tee -a $LOG; }
pages="$H/ $P/the-steakhouse-circus-circus-happy-hour/ $P/hanks-fine-steaks-martinis-happy-hour-henderson/ $P/yard-house-happy-hour-red-rock-casino/ $P/top-golf-happy-hour/ $H/downtown-las-vegas-happy-hour/ $H/blog/ $H/advertise/ $H/claim-your-listing/ $H/venue-signup/ $H/login/ $H/gp-checkout/ $H/advertiser-terms/"
pages_ok() { local bad=0 c u; for u in $1; do c=$(curl -s -o $G/gl.html -w "%{http_code}" "$u?nc=$TS$RANDOM"); grep -q "critical error" $G/gl.html && c="$c+critical"; [ "$c" = "200" ] || { say "  PROBLEM $u -> $c"; bad=1; }; done; rm -f $G/gl.html; return $bad; }
restore_all() {
	say "!! ROLLING BACK"
	cd $L && for p in $PLUGINS; do wp plugin deactivate $p --quiet 2>/dev/null; done
	mkdir -p $PLUG_BAK; for p in $PLUGINS; do [ -d $L/wp-content/plugins/$p ] && mv $L/wp-content/plugins/$p $PLUG_BAK/; done; say "plugin folders moved to $PLUG_BAK"
	(cd $L/wp-content/themes && rm -rf hhv-placeholder && tar -xf $TH) && say "theme restored: $(grep -m1 Version $T/style.css)"
	(cd $L && wp db import $DB >/dev/null) && say "database restored"
	# Tables the new plugins created are not in the backup, so the import leaves them (with e.g. the new package): remove them.
	(cd $L && grep -o "^CREATE TABLE \`[^\`]*\`" $DB | cut -d'`' -f2 | sort > $G/tables-backup-$TS.txt && wp db tables --all-tables | sort | comm -13 $G/tables-backup-$TS.txt - > $G/tables-new-$TS.txt
	 if [ -s $G/tables-new-$TS.txt ]; then wp db export $B/LIVE-cashreg-new-tables-$TS.sql --tables=$(paste -sd, $G/tables-new-$TS.txt) --quiet; for t in $(cat $G/tables-new-$TS.txt); do wp db query "DROP TABLE \`$t\`"; done; say "new tables removed: $(paste -sd' ' $G/tables-new-$TS.txt) (copy $B/LIVE-cashreg-new-tables-$TS.sql)"; fi)
	cd $L && wp cache flush >/dev/null; wp eval '(new \CF\WordPress\Hooks())->purgeCacheEverything();' >/dev/null 2>&1; say "rollback done"
}
stop() { say "STOP: $*"; [ "${STARTED:-0}" = 1 ] && restore_all; exit 1; }

say "0. staging: delete all test data (backup first)"
cd $S || exit 1
wp db export $SDB --quiet && tail -c 300 $SDB | grep -q "Dump completed" || stop "staging backup failed"
wp eval-file - < $G/staging-cleanup.php > $G/cleanup-$TS.txt 2>&1
if ! grep -q "^CLEAN" $G/cleanup-$TS.txt; then
	HHV_DELETE=1 wp eval-file - < $G/staging-cleanup.php >> $LOG 2>&1
	wp eval-file - < $G/staging-cleanup.php > $G/cleanup-$TS.txt 2>&1
	grep -q "^CLEAN" $G/cleanup-$TS.txt || { cat $G/cleanup-$TS.txt; stop "staging test data still there"; }
fi
say "   staging CLEAN (backup $SDB)"

say "1. preflight"
cd $L || exit 1
grep -q "^Version: 0.2.11$" $T/style.css || stop "live theme is $(grep -m1 Version $T/style.css), expected 0.2.11 (tonight's go-live)"
grep -q "^Version: 0.2.\(3[5-9]\|[4-9][0-9]\)$" $ST/style.css || stop "staging theme is $(grep -m1 Version $ST/style.css), expected 0.2.35+ (Featured model, listing buttons, renewal fixes)"
for f in $(cd $ST && find . -name "*.php"); do php -l $ST/$f >/dev/null 2>&1 || stop "syntax error in staging theme $f"; done
for f in $G/*.php; do php -l $f >/dev/null 2>&1 || stop "syntax error in $f"; done
for p in $PLUGINS; do [ -d $S/wp-content/plugins/$p ] || stop "staging has no $p"; [ -e $L/wp-content/plugins/$p ] && stop "live already has $p"; done
wp plugin is-active geodir_location_manager 2>/dev/null && stop "Location Manager is active on live"
# Staging-only email files (mail logger, email blocker) must never be on live (Andrew 2026-12-01).
for m in hhv-test-mail-log.php hhv-staging-no-email.php; do [ -e $L/wp-content/mu-plugins/$m ] && stop "staging-only $m is on live"; done
grep -rqs "hhv-test-mail-log\|hhv_mail_log" $ST --include=*.php && stop "staging theme contains the mail logger"
# Advertiser Terms page content: copied from staging's page (the config script creates the live page from this file).
(cd $S && wp post list --post_type=page --name=advertiser-terms --post_status=publish --field=post_content > $G/advertiser-terms-page.html) && [ -s $G/advertiser-terms-page.html ] || stop "staging has no published advertiser-terms page"
HHV_CHECK_ONLY=1 wp --user=2 eval-file - < $G/golive-cashreg-config.php > $G/precheck-$TS.txt 2>&1
grep -q "^VERIFY OK" $G/precheck-$TS.txt || { cat $G/precheck-$TS.txt; stop "live before-checks failed"; }
say "   live 0.2.11, staging $(grep -m1 Version $ST/style.css | cut -d' ' -f2), syntax OK, before-checks OK"
# Staging vs live content, compared NOW (not when the files were built): anything changed on staging but not on live
# (like Eataly's tagline on 2026-11-29) shows here. The run only goes on when HHV_ACCEPT_DIFF = the code printed for
# this exact list, i.e. after someone has read it: HHV_ACCEPT_DIFF=<code> bash ~/tmp/golive-cashreg/run.sh
(cd $S && wp eval-file - < $G/site-fingerprint.php > $G/fp-staging-$TS.tsv 2>/dev/null) && (cd $L && wp eval-file - < $G/site-fingerprint.php > $G/fp-live-$TS.tsv 2>/dev/null) || stop "site fingerprint failed"
php $G/site-compare.php $G/fp-staging-$TS.tsv $G/fp-live-$TS.tsv > $G/sites-$TS.txt
if ! grep -q "^SITES MATCH" $G/sites-$TS.txt; then
	CODE=$(md5sum < $G/sites-$TS.txt | cut -c1-8)
	if [ "${HHV_ACCEPT_DIFF:-}" != "$CODE" ]; then
		cat $G/sites-$TS.txt
		stop "staging and live differ (list above, saved in $G/sites-$TS.txt). Copy anything that should go live first, or, if every line is fine, run again with HHV_ACCEPT_DIFF=$CODE"
	fi
	say "   staging vs live: $(tail -1 $G/sites-$TS.txt), accepted with code $CODE"
else
	say "   staging vs live: content matches"
fi

say "2. backups"
wp db export $DB --quiet && tail -c 300 $DB | grep -q "Dump completed" || stop "live database backup failed"
tar -cf $TH -C $L/wp-content/themes hhv-placeholder || stop "live theme backup failed"
wp plugin list --fields=name,status,version > $B/LIVE-plugins-before-cashreg-$TS.txt
say "   $DB"; say "   $TH"; STARTED=1

say "3. grid order before (old theme)"
wp eval-file - < $G/grid-order-snapshot.php > $G/grid-before-$TS.tsv 2>/dev/null; say "   $(wc -l < $G/grid-before-$TS.tsv) lists"
# Look check (Andrew 2026-11-30): card colors, card backgrounds, brand colors and fonts must stay exactly as on live.
wp eval-file - < $G/style-fingerprint.php > $G/style-before-$TS.txt 2>/dev/null
grep -q "^STYLE FINGERPRINT [0-9]" $G/style-before-$TS.txt || stop "style fingerprint (before) failed: $(tail -n 3 $G/style-before-$TS.txt)"
say "   look before: $(tail -n 1 $G/style-before-$TS.txt)"

say "4. theme $(grep -m1 Version $ST/style.css | cut -d' ' -f2) + grid dates"
(cd $ST && tar -cf - .) | (cd $T && tar -xf -) || stop "theme copy failed"
say "   live theme now $(grep -m1 Version $T/style.css)"
wp eval 'echo "   grid dates seeded: " . hhv_grid_date_seed() . "\n";' | tee -a $LOG
wp cache flush >/dev/null
pages_ok "$H/ $P/the-steakhouse-circus-circus-happy-hour/ $H/downtown-las-vegas-happy-hour/ $H/blog/" || stop "page check after theme"
wp eval-file - < $G/grid-order-snapshot.php > $G/grid-after-$TS.tsv 2>/dev/null
SNAP_A=$G/grid-before-$TS.tsv SNAP_B=$G/grid-after-$TS.tsv wp eval-file - < $G/grid-compare.php 2>/dev/null | tee -a $LOG
SNAP_A=$G/grid-before-$TS.tsv SNAP_B=$G/grid-after-$TS.tsv wp eval-file - < $G/grid-compare.php 2>/dev/null | grep -q "^GRID OK" || stop "grid order changed beyond same-edit-time ties"

say "5. plugins (copied from staging, then switched on)"
for p in $PLUGINS; do cp -a $S/wp-content/plugins/$p $L/wp-content/plugins/ || stop "copy $p failed"; done
for p in $PLUGINS; do wp plugin activate $p --quiet || stop "activate $p failed"; done
wp --user=2 --context=admin eval 'GeoDir_Pricing_Admin_Install::check_version(); GeoDir_Claim_Admin_Install::check_version();' >> $LOG 2>&1
# GetPaid as the Pricing Manager cart, in its OWN step: Pricing picks its cart code once at start-up, so setting it inside the
# settings script left that run on the plain cart (no GetPaid product for the package, fatal sync_item_to_package; 2026-12-01).
wp eval 'geodir_update_option( "pm_cart", "invoicing" );'
c=$(wp eval 'global $geodir_pricing_manager, $wpdb; echo get_class( $geodir_pricing_manager->cart ) . " | pricing db " . get_option( "geodir_pricing_db_version" ) . " | claim db " . get_option( "geodir_claim_db_version" ) . " | tables " . count( $wpdb->get_col( "SHOW TABLES LIKE \"{$wpdb->prefix}geodir_price%\"" ) ) . "+" . count( $wpdb->get_col( "SHOW TABLES LIKE \"{$wpdb->prefix}geodir_claim%\"" ) );' 2>/dev/null)
say "   $c"
echo "$c" | grep -q "^GeoDir_Pricing_Cart_GetPaid | pricing db 2\.[0-9.]* | claim db 2\.[0-9.]* | tables [1-9][0-9]*+[1-9]" || stop "Pricing cart / plugin tables not ready: $c"
wp plugin list --fields=name,status,version | grep -E "$(echo $PLUGINS | tr ' ' '|')|location" | tee -a $LOG
pages_ok "$H/ $P/the-steakhouse-circus-circus-happy-hour/ $H/blog/" || stop "page check after plugins"

say "6. settings, pages, packages, redirects"
wp --user=2 eval-file - < $G/golive-cashreg-config.php >> $LOG 2>&1
grep -E "^(SKIP|SUMMARY|VERIFY|   )" $LOG | tail -n 12
tail -n 3 $LOG | grep -q "^VERIFY OK" || stop "settings verify failed (log $LOG)"
say "6b. Instagram cleanup (clears only @happyhourvegas and non-profile links; casino/shared accounts are only listed)"
HHV_APPLY=1 wp eval-file - < $G/instagram-cleanup.php > $G/instagram-$TS.txt 2>&1
tail -n 2 $G/instagram-$TS.txt | tee -a $LOG; grep -q "^VERIFY OK" $G/instagram-$TS.txt || stop "Instagram cleanup failed (log $G/instagram-$TS.txt)"
wp rewrite flush --quiet; wp cache flush >/dev/null; wp transient delete --all >/dev/null; wp rankmath sitemap generate >/dev/null 2>&1

say "7. checks (logged out)"
pages_ok "$pages" || stop "page check"
for u in happy-hour-advertise happy-hour-marketing advertise-with-happy-hour-vegas account; do
	r=$(curl -s -o /dev/null -w "%{http_code} %{redirect_url}" "$H/$u/?nc=$TS"); say "   /$u/ -> $r"
	case "$r" in "301 $H/advertise/"*) ;; *) stop "/$u/ does not 301 to /advertise/";; esac
done
for u in claim-your-listing venue-signup login gp-checkout; do
	h=$(curl -s -D - -o /dev/null "$H/$u/?nc=$TS$RANDOM"); echo "$h" | grep -qi "^cf-edge-cache: no-cache" || stop "/$u/ is missing the no-cache header"
	curl -s "$H/$u/?nc=$TS$RANDOM" | grep -q 'content="noindex\|content="follow, noindex\|noindex' || stop "/$u/ is not noindex"
done
say "   venue pages: no-cache + noindex OK"
curl -s -o /dev/null -w "%{http_code} %{redirect_url}" "$H/venue-account/?nc=$TS" | grep -q "^302 $H/login/" || stop "/venue-account/ does not send logged-out visitors to login"
c=$(curl -s "$P/the-steakhouse-circus-circus-happy-hour/?nc=$TS" | grep -c 'class="hhv-claim-line">Own this spot?'); say "   claim line (below the map) on THE Steakhouse: $c"; [ "$c" = 1 ] || stop "claim line missing"
c=$(curl -s "$H/claim-your-listing/?q=yard+house&nc=$TS" | grep -c "<li><span><strong>Yard House"); say "   claim search 'yard house': $c results"; [ "$c" -ge 1 ] || stop "claim search"
c=$(curl -s "$H/advertise/?nc=$TS" | grep -c 'data-hhv-talk='); say "   advertise contact buttons: $c"; [ "$c" = 2 ] || stop "advertise page buttons"
c=$(curl -s "$H/advertise/?nc=$TS" | grep -c "href=\"$H/advertiser-terms/\">Advertiser Terms</a>"); say "   Advertiser Terms link in the Advertise FAQ: $c"; [ "$c" -ge 1 ] || stop "terms link in the FAQ"
c=$(curl -s "$H/?nc=$TS" | grep -c 'advertiser-terms/">Advertiser Terms</a>'); say "   Advertiser Terms link in the footer: $c"; [ "$c" = 1 ] || stop "terms link in the footer"
for m in hhv-test-mail-log.php hhv-staging-no-email.php; do [ -e $L/wp-content/mu-plugins/$m ] && stop "staging-only $m is on live"; done; say "   no staging email files on live"
# Listing buttons (0.2.30): a listing with both links shows Instagram + Reservations, labelled for stats; one with neither shows none.
h=$(curl -s "$P/butcher-thief-happy-hour/?nc=$TS"); c=$(echo "$h" | grep -o 'data-hhv-link="\(instagram\|reservations\)"' | sort -u | wc -l)
say "   Butcher & Thief Instagram + Reservations buttons: $c of 2"; [ "$c" = 2 ] || stop "listing buttons missing"
c=$(curl -s "$P/harvest-happy-hour/?nc=$TS" | grep -c 'data-hhv-link="\(instagram\|reservations\)"'); [ "$c" = 0 ] || say "   note: Harvest now has Instagram/Reservations links ($c), fine if filled since"

say "7b. look check: cards, colors, fonts vs before"
wp cache flush >/dev/null
wp eval-file - < $G/style-fingerprint.php > $G/style-after-$TS.txt 2>/dev/null
grep -q "^STYLE FINGERPRINT [0-9]" $G/style-after-$TS.txt || stop "style fingerprint (after) failed: $(tail -n 3 $G/style-after-$TS.txt)"
if ! diff $G/style-before-$TS.txt $G/style-after-$TS.txt > $G/style-diff-$TS.txt; then
	head -n 40 $G/style-diff-$TS.txt | tee -a $LOG
	stop "the look changed (cards, colors or fonts); differences in $G/style-diff-$TS.txt"
fi
say "   look unchanged: $(tail -n 1 $G/style-after-$TS.txt)"

say "8. Cloudflare purge"
wp eval '(new \CF\WordPress\Hooks())->purgeCacheEverything(); echo "purge requested\n";'
sleep 5; say "   homepage: $(curl -sI $H/ | grep -i cf-cache-status | tr -d '\r')"

say "DONE (log $LOG). Andrew, next by hand:"
say "  a. GetPaid > Settings > Payment Gateways > Stripe: connect LIVE mode, then one real purchase test (refund it after)."
say "  b. Cloudflare Cache Rules (WHERE-WE-LEFT-OFF.md), then Purge Everything."
say "  c. Optional: AyeCode Connect on live (updates), with your AyeCode login."
