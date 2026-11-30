#!/bin/bash
# Manual rollback of the cash register go-live (run.sh rolls back by itself on any failed check; this is for later).
#   ssh greengeeks 'bash ~/tmp/golive-cashreg/rollback.sh <TS>'   TS = the time stamp in the run.sh backup names
# Restores the live theme + database from that run's backups, switches off and moves away the five new plugins.
# Anything venues did after the go-live (accounts, claims, payments) is lost from WordPress: check GetPaid/Stripe first.
set -u
TS=${1:?give the run.sh time stamp, e.g. 20261201-210500}
L=~/public_html; B=~/backups; DB=$B/LIVE-before-cashreg-$TS.sql; TH=$B/LIVE-theme-before-cashreg-$TS.tar
PLUGINS="geodir_claim_listing geodir_payment_manager userswp getpaid-stripe-payments invoicing"
[ -f $DB ] && [ -f $TH ] || { echo "backups for $TS not found"; exit 1; }
cd $L && for p in $PLUGINS; do wp plugin deactivate $p --quiet 2>/dev/null; done
mkdir -p $B/LIVE-cashreg-plugins-removed-$TS-manual; for p in $PLUGINS; do [ -d wp-content/plugins/$p ] && mv wp-content/plugins/$p $B/LIVE-cashreg-plugins-removed-$TS-manual/; done
(cd wp-content/themes && rm -rf hhv-placeholder && tar -xf $TH) && echo "theme: $(grep -m1 Version wp-content/themes/hhv-placeholder/style.css)"
wp db import $DB >/dev/null && echo "database restored"
wp cache flush >/dev/null; wp eval '(new \CF\WordPress\Hooks())->purgeCacheEverything();' >/dev/null 2>&1; echo "Cloudflare purged. Rollback done."
