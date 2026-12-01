#!/bin/bash
# GO LIVE theme 0.2.37 (prepared 2026-12-01, needs Andrew's OK): venue page colors (GetPaid invoice list + subscriptions,
# UsersWP account section, receipt button), sponsor fixes (drop to Free never publishes a draft; refunds end placements for
# every listing). Copies ONLY style.css, assets/css/venue.css, inc/sponsor.php from staging.
#   ssh greengeeks 'bash ~/tmp/golive-0237/run.sh'
# Checks: live 0.2.36 + staging 0.2.37; no other theme file differs; PHP syntax; pages 200; main look (cards, colors, fonts)
# unchanged; venue look on live = approved staging. Any failure: theme files restored + Cloudflare purge.
set -u
TS=$(date +%Y%m%d-%H%M%S); L=~/public_html; S=~/public_html/staging; G=~/tmp/golive-0237; F=~/tmp/golive-cashreg/style-fingerprint.php
T=$L/wp-content/themes/hhv-placeholder; ST=$S/wp-content/themes/hhv-placeholder; TH=~/backups/LIVE-theme-before-0237-$TS.tar
FILES="style.css assets/css/venue.css inc/sponsor.php"; H=https://happyhourvegas.com; LOG=$G/live-$TS.log
mkdir -p $G; say() { echo "[$(date +%H:%M:%S)] $*" | tee -a $LOG; }
stop() { say "STOP: $*"; if [ "${STARTED:-0}" = 1 ]; then (cd $L/wp-content/themes && rm -rf hhv-placeholder && tar -xf $TH) && say "theme restored: $(grep -m1 Version $T/style.css)"; cd $L && wp eval '(new \CF\WordPress\Hooks())->purgeCacheEverything();' >/dev/null 2>&1; fi; exit 1; }
say "1. preflight"
grep -q "^Version: 0.2.36$" $T/style.css || stop "live theme is $(grep -m1 Version $T/style.css), expected 0.2.36"
grep -q "^Version: 0.2.37$" $ST/style.css || stop "staging theme is $(grep -m1 Version $ST/style.css), expected 0.2.37"
d=$(diff -rq $T $ST | sed "s#$T/##; s#$ST/##"); want="Files style.css and style.css differ
Files assets/css/venue.css and assets/css/venue.css differ
Files inc/sponsor.php and inc/sponsor.php differ"
[ "$(echo "$d" | sort)" = "$(echo "$want" | sort)" ] || stop "staging and live themes differ in more than the 3 files: $d"
php -l $ST/inc/sponsor.php >/dev/null || stop "syntax error in staging inc/sponsor.php"
say "   live 0.2.36, staging 0.2.37, only the 3 files differ, syntax OK"
say "2. backup + look before"
tar -cf $TH -C $L/wp-content/themes hhv-placeholder || stop "theme backup failed"; say "   $TH"; STARTED=1
cd $L; wp eval-file - < $F > $G/main-before-$TS.txt 2>/dev/null; grep -q "^STYLE FINGERPRINT [0-9]" $G/main-before-$TS.txt || stop "look before failed"
(cd $S && HHV_STYLE_SET=venue wp eval-file - < $F > $G/venue-staging-$TS.txt 2>/dev/null); grep -q "^STYLE FINGERPRINT [0-9]" $G/venue-staging-$TS.txt || stop "staging venue look failed"
say "3. copy the 3 files"
for f in $FILES; do cp $ST/$f $T/$f || stop "copy $f failed"; done; say "   live theme now $(grep -m1 Version $T/style.css)"
wp cache flush >/dev/null
say "4. checks"
for u in / /places/the-steakhouse-circus-circus-happy-hour/ /downtown-las-vegas-happy-hour/ /blog/ /advertise/ /claim-your-listing/ /login/ /venue-signup/ /gp-checkout/ /gp-subscriptions/ /gp-invoices/ /advertiser-terms/; do
	c=$(curl -s -o $G/p.html -w "%{http_code}" "$H$u?nc=$TS$RANDOM"); grep -q "critical error" $G/p.html && c="$c+critical"; [ "$c" = 200 ] || stop "$u -> $c"; done; say "   12 pages 200"
wp eval-file - < $F > $G/main-after-$TS.txt 2>/dev/null
diff $G/main-before-$TS.txt $G/main-after-$TS.txt > /dev/null || stop "main look changed (cards, colors, fonts): diff $G/main-before-$TS.txt $G/main-after-$TS.txt"
say "   main look unchanged: $(tail -1 $G/main-after-$TS.txt)"
HHV_STYLE_SET=venue wp eval-file - < $F > $G/venue-live-$TS.txt 2>/dev/null
diff $G/venue-staging-$TS.txt $G/venue-live-$TS.txt > $G/venue-diff-$TS.txt || stop "venue look on live differs from staging ($(grep -c '^[<>]' $G/venue-diff-$TS.txt) lines, $G/venue-diff-$TS.txt)"
say "   venue look on live = staging: $(tail -1 $G/venue-live-$TS.txt)"
say "5. Cloudflare purge"; wp eval '(new \CF\WordPress\Hooks())->purgeCacheEverything();' >/dev/null 2>&1; sleep 3; say "   homepage: $(curl -sI $H/ | grep -i cf-cache-status | tr -d '\r')"
say "DONE (log $LOG, theme backup $TH)"
