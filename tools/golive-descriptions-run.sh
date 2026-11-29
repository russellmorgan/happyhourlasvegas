#!/bin/bash
# GO LIVE runner for theme 0.2.9 + description pilot. Run on the server: bash ~/tmp/golive-029/run.sh
# Needs ~/tmp/golive-029/{theme/,golive-descriptions-data.php,golive-descriptions-text.php} staged beforehand.
set -u
TS=$(date +%Y%m%d-%H%M%S); L=~/public_html; T=$L/wp-content/themes/hhv-placeholder; G=~/tmp/golive-029; B=~/backups
DB=$B/LIVE-before-descriptions-$TS.sql; TH=$B/LIVE-theme-before-descriptions-$TS.tar
say() { echo "[$(date +%H:%M:%S)] $*"; }
pages="https://happyhourvegas.com/ https://happyhourvegas.com/places/mon-ami-gabi-happy-hour/ https://happyhourvegas.com/places/toca-madera-happy-hour-las-vegas/ https://happyhourvegas.com/places/herbs-rye-happy-hour/ https://happyhourvegas.com/places/weera-thai-happy-hour-2/ https://happyhourvegas.com/places/hearthstone-happy-hour/ https://happyhourvegas.com/places/honey-salt-happy-hour/ https://happyhourvegas.com/places/gaetanos-happy-hour-henderson/ https://happyhourvegas.com/places/borracha-mexican-cantina-happy-hour/ https://happyhourvegas.com/places/oscars-steakhouse-happy-hour/ https://happyhourvegas.com/places/pizza-rock-happy-hour/ https://happyhourvegas.com/places/butcher-thief-happy-hour/"
pages_ok() { local bad=0 c; for u in $pages; do c=$(curl -s -o ~/tmp/gl.html -w "%{http_code}" "$u?nc=$TS$RANDOM"); grep -q "critical error" ~/tmp/gl.html && c="$c+critical"; [ "$c" = "200" ] || { say "  PROBLEM $u -> $c"; bad=1; }; done; rm -f ~/tmp/gl.html; return $bad; }
restore_all() { say "!! ROLLING BACK"; (cd $L/wp-content/themes && tar -xf $TH) && say "theme restored: $(grep -m1 Version $T/style.css)"; (cd $L && wp db import $DB >/dev/null) && say "database restored"; cd $L && wp cache flush >/dev/null; wp eval '(new \CF\WordPress\Hooks())->purgeCacheEverything();' >/dev/null 2>&1; say "rollback done"; }

cd $L || exit 1
say "1. backups"
wp db export $DB --quiet && tail -c 300 $DB | grep -q "Dump completed" || { say "STOP: database backup failed"; exit 1; }
tar -cf $TH -C $L/wp-content/themes hhv-placeholder || { say "STOP: theme backup failed"; exit 1; }
say "   $DB"; say "   $TH"
say "2. syntax check"
for f in $(cd $G/theme && find . -name "*.php") $G/golive-descriptions-data.php $G/golive-descriptions-text.php; do [ -f "$f" ] || f=$G/theme/$f; php -l "$f" >/dev/null 2>&1 || { say "STOP: syntax error in $f"; exit 1; }; done
say "3. theme 0.2.9"
(cd $G/theme && tar -cf - .) | (cd $T && tar -xf -) && say "   $(grep -m1 Version $T/style.css)"
wp cache flush >/dev/null
if ! pages_ok; then restore_all; exit 1; fi
say "4. data fixes"
wp eval-file - < $G/golive-descriptions-data.php
say "5. descriptions, card lines, labels, fact statuses"
wp eval-file - < $G/golive-descriptions-text.php  # by stdin: run by path this file printed and changed nothing on live (2026-11-28)
wp cache flush >/dev/null; wp transient delete --all >/dev/null
if ! pages_ok; then restore_all; exit 1; fi
say "6. Cloudflare purge"
wp eval '(new \CF\WordPress\Hooks())->purgeCacheEverything(); echo "purge requested\n";'
sleep 5; say "   homepage: $(curl -sI https://happyhourvegas.com/ | grep -i cf-cache-status | tr -d '\r')"
say "DONE"
