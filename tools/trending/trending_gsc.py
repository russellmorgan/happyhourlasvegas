#!/usr/bin/env python3
"""Read only. Google clicks per listing page for the trending ranking.
python3 trending_gsc.py THIS_START THIS_END LAST_START LAST_END OUT.csv
First line of OUT: "#days,THIS_DAYS,LAST_DAYS" (days with Google data in each window; Google lags about 2 days)."""
import sys, os, csv, datetime, urllib.parse
sys.path.insert(0, os.path.expanduser('~/hhv/search-console'))
from gsc_compare import token, api
tok, _ = token(); S = 'sc-domain:happyhourvegas.com'; D = datetime.date.fromisoformat
t0, t1, l0, l1, out = sys.argv[1:6]
def q(a, b, dims, filters=()):
    body = {'startDate': a, 'endDate': b, 'dimensions': dims, 'rowLimit': 25000}
    if filters: body['dimensionFilterGroups'] = [{'filters': [{'dimension': d, 'operator': o, 'expression': e} for d, o, e in filters]}]
    return api(tok, f"sites/{urllib.parse.quote(S, safe='')}/searchAnalytics/query", body).get('rows', [])
days = {x['keys'][0] for x in q(l0, t1, ['date'])}
nd = lambda a, b: sum(1 for d in days if a <= d <= b)
F = [('page', 'contains', '/places/')]
cur = {x['keys'][0].rstrip('/').split('/')[-1]: int(x['clicks']) for x in q(t0, t1, ['page'], F)}
prev = {x['keys'][0].rstrip('/').split('/')[-1]: int(x['clicks']) for x in q(l0, l1, ['page'], F)}
with open(out, 'w', newline='') as f:
    f.write(f'#days,{nd(t0, t1)},{nd(l0, l1)}\n')
    c = csv.writer(f); c.writerow(['slug', 'clicks_this', 'clicks_last'])
    for s in sorted(set(cur) | set(prev)): c.writerow([s, cur.get(s, 0), prev.get(s, 0)])
print(f'Google days: this week {nd(t0, t1)}, last week {nd(l0, l1)}; pages {len(cur)} / {len(prev)} -> {out}')
