#!/bin/bash
# GO LIVE: listing stats tracking only (prepared 2026-11-30, NOT run; Andrew: "tell me before going live").
#   ssh greengeeks 'bash ~/tmp/golive-tracking/run.sh'
# Adds to LIVE's theme (0.2.11): inc/tracking.php + assets/js/track.js (copied from staging, theme 0.2.25+) and the stats
# tags on cards + listing links (patch-live-theme.php: exact edits to live's own inc/venue.php and venue-hero, because
# staging's newer copies need the cash register code). Creates the table {prefix}hhv_stats. Nothing else changes.
# Order: 1 checks -> 2 backups -> 3 files + edits + syntax -> 4 table -> 5 page + tag + endpoint checks -> 6 Cloudflare
# purge (cached pages must pick up the new script). Any failed check restores the theme (the empty table can stay).
set -u
TS=$(date +%Y%m%d-%H%M%S); L=~/public_html; S=~/public_html/staging; G=~/tmp/golive-tracking; B=~/backups
T=$L/wp-content/themes/hhv-placeholder; ST=$S/wp-content/themes/hhv-placeholder; TH=$B/LIVE-theme-before-tracking-$TS.tar
LOG=$G/live-$TS.log; H=https://happyhourvegas.com; P=$H/places
say() { echo "[$(date +%H:%M:%S)] $*" | tee -a $LOG; }
restore() { say "!! ROLLING BACK"; (cd $L/wp-content/themes && rm -rf hhv-placeholder && tar -xf $TH) && say "theme restored"; cd $L && wp cache flush >/dev/null; wp eval '(new \CF\WordPress\Hooks())->purgeCacheEverything();' >/dev/null 2>&1; say "rollback done"; }
stop() { say "STOP: $*"; [ "${STARTED:-0}" = 1 ] && restore; exit 1; }
pages="$H/ $P/the-steakhouse-circus-circus-happy-hour/ $P/eataly-happy-hour/ $H/downtown-las-vegas-happy-hour/ $H/blog/"
pages_ok() { local bad=0 c u; for u in $pages; do c=$(curl -s -o $G/gl.html -w "%{http_code}" "$u?nc=$TS$RANDOM"); grep -q "critical error" $G/gl.html && c="$c+critical"; [ "$c" = "200" ] || { say "  PROBLEM $u -> $c"; bad=1; }; done; rm -f $G/gl.html; return $bad; }

say "1. checks"
cd $L || exit 1
[ -f $ST/inc/tracking.php ] && [ -f $ST/assets/js/track.js ] || stop "staging has no tracking files"
php -l $ST/inc/tracking.php >/dev/null || stop "syntax error in staging inc/tracking.php"
[ -e $T/inc/tracking.php ] && stop "live already has inc/tracking.php"
php $G/patch-live-theme.php $T | tee -a $LOG | grep -q "^PATCH OK" || stop "live theme files are not as expected (patch would not fit)"
say "   live $(grep -m1 Version $T/style.css), patch fits"

say "2. backups"
tar -cf $TH -C $L/wp-content/themes hhv-placeholder || stop "theme backup failed"; say "   $TH"; STARTED=1

say "3. tracking files + tags"
cp $ST/inc/tracking.php $T/inc/tracking.php && cp $ST/assets/js/track.js $T/assets/js/track.js || stop "copy failed"
php $G/patch-live-theme.php $T write | tee -a $LOG | grep -q "^PATCH OK" || stop "patch failed"
for f in inc/tracking.php inc/venue.php blocks/venue-hero/render.php; do php -l $T/$f >/dev/null 2>&1 || stop "syntax error in $f"; done
wp cache flush >/dev/null

say "4. stats table"
wp eval 'hhv_stats_install(); global $wpdb; echo "   table " . $wpdb->get_var( "SHOW TABLES LIKE \"" . hhv_stats_table() . "\"" ) . " (version " . get_option( "hhv_stats_db" ) . ")\n";' | tee -a $LOG
wp eval 'global $wpdb; exit( $wpdb->get_var( "SHOW TABLES LIKE \"" . hhv_stats_table() . "\"" ) ? 0 : 1 );' || stop "stats table missing"

say "5. checks (logged out, fresh copies)"
pages_ok || stop "page check"
h=$(curl -s "$P/the-steakhouse-circus-circus-happy-hour/?nc=$TS");
[ "$(echo "$h" | grep -c 'data-hhv-listing="8629"')" = 1 ] || stop "listing tag missing"
[ "$(echo "$h" | grep -o 'data-hhv-link="[a-z]*"' | sort -u | wc -l)" -ge 2 ] || stop "link tags missing"
echo "$h" | grep -q "js/track.js" || stop "track.js not loaded"
echo "$h" | grep -q "window.hhvTrack" || stop "track.js settings missing"
[ "$(curl -s "$H/?nc=$TS" | grep -c 'data-hhv-card=')" -ge 1 ] || stop "homepage cards not tagged"
c=$(curl -s -o /dev/null -w "%{http_code}" -A "Mozilla/5.0 (Macintosh) Safari/605.1.15" -H "Content-Type: application/json" -X POST "$H/wp-json/hhv/v1/t" --data '{"p":1}')
[ "$c" = "204" ] || stop "stats endpoint answered $c (want 204)"   # listing 1 doesn't exist: nothing is counted
say "   tags, script, settings and endpoint OK"

say "6. Cloudflare purge (cached pages need the new script)"
wp eval '(new \CF\WordPress\Hooks())->purgeCacheEverything(); echo "purge requested\n";'
sleep 5; say "   homepage: $(curl -sI $H/ | grep -i cf-cache-status | tr -d '\r')"
say "DONE (log $LOG). Stats show in the 'Stats' box on each listing's edit screen; GA4 gets hhv_outbound_click + hhv_listing_view."
