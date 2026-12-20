#!/usr/bin/env python3
"""Weekly 7-7-7 scorecard (read only): one plain-English HTML page per week in ~/hhv/trending/scorecards/.
python3 scorecard.py [LIST_DATE]      LIST_DATE = the Tuesday the 7 went live (default: newest week in winners.csv)
Reads: live site numbers over ssh (scorecard-data.php, counts only), Google Search Console (read-only key, as usual),
winners.csv (each week's 7), ig-votes-LIST_DATE.csv (Instagram comment votes: number 1 to 7 or listing id, votes) and
ig-weekly.csv (week,reach,saves,shares,comments,new_followers). Each number shows last week's and the change."""
import csv, datetime, html, json, os, subprocess, sys, urllib.parse
sys.path.insert(0, os.path.expanduser('~/hhv/search-console'))
HERE = os.path.dirname(os.path.abspath(__file__))
D = datetime.date.fromisoformat
E = lambda s: html.escape(str(s))

weeks = {}
for r in csv.DictReader(open(os.path.join(HERE, 'winners.csv'), encoding='utf-8')):
    weeks.setdefault(r['week'], []).append((int(r['rank']), int(r['listing_id'])))
lists = sorted(weeks)
LIST = sys.argv[1] if len(sys.argv) > 1 else lists[-1]
PREV = max([w for w in lists if w < LIST], default='')
ids = [i for _, i in sorted(weeks[LIST])]
pids = [i for _, i in sorted(weeks.get(PREV, []))]

# Live numbers (read only).
WPFIX = 'command -v wp >/dev/null || wp() { php /opt/clwpos/wp-cli "$@"; }; '  # plain wp if it exists, else the long path (2026-12-20)
cmd = WPFIX + f"cd ~/public_html && wp eval-file - list={LIST} ids={','.join(map(str, ids))}" + (f" prev={PREV} previds={','.join(map(str, pids))}" if PREV else '')
out = subprocess.run(['ssh', 'greengeeks', cmd + ' < ~/hhv-trending/scorecard-data.php'], capture_output=True, text=True).stdout
data = json.loads(next(l for l in out.splitlines() if l.startswith('SCORECARD '))[10:])
T, L = data['this'], data['last']
today = D(data['today'])
partial = today < D(T['to'])

# Google (read only). Data runs about 2 days behind.
def gsc(a, b):
    from gsc_compare import token, api
    tok, _ = token(); site = urllib.parse.quote('sc-domain:happyhourvegas.com', safe='')
    def q(dims, filters):
        body = {'startDate': a, 'endDate': b, 'dimensions': dims, 'rowLimit': 10,
                'dimensionFilterGroups': [{'filters': [{'dimension': d, 'operator': 'equals', 'expression': e} for d, e in filters]}]}
        rows = api(tok, f'sites/{site}/searchAnalytics/query', body).get('rows', [])
        if not rows: return {'impressions': 0, 'clicks': 0, 'position': None}
        imp = sum(r['impressions'] for r in rows)
        return {'impressions': int(imp), 'clicks': int(sum(r['clicks'] for r in rows)),
                'position': round(sum(r['position'] * r['impressions'] for r in rows) / imp, 1) if imp else None}
    res = {}
    for k in ('best', 'trending'):
        u = data['urls'].get(k) or ('https://happyhourvegas.com/best-las-vegas-happy-hours/' if k == 'best' else '')
        res[k] = q(['page'], [('page', u)]) if u else None
    for qq in ('best happy hours las vegas', 'best happy hour las vegas'):
        res[qq] = q(['query'], [('query', qq)])
    return res
end = lambda w: min(D(w['to']), today).isoformat()
G = gsc(T['from'], end(T))
GL = gsc(L['from'], end(L)) if L else None

def chg(a, b, lower_better=False):
    if b is None or a is None: return '<span class="na">no last week</span>' if b is None else '&mdash;'
    if a == b: return '<span class="same">same</span>'
    if b == 0: return '<span class="up">new</span>'
    d = a - b; up = (d < 0) if lower_better else (d > 0)
    txt = (f'{abs(d):.1f} places ' + ('better' if up else 'worse')) if lower_better else f'{d:+,} ({d / b:+.0%})'
    return f'<span class="{"up" if up else "down"}">{txt}</span>'
summary = []
def row(label, a, b, lower_better=False, track=True):
    if track and b not in (None,) and a is not None and a != b:
        better = (a < b) if lower_better else (a > b)
        summary.append((better, label))
    f = lambda x: '&mdash;' if x is None else (f'{x:,}' if isinstance(x, int) else x)
    return f'<tr><td>{E(label)}</td><td class="n">{f(a)}</td><td class="n">{f(b)}</td><td>{chg(a, b, lower_better)}</td></tr>'
def table(rows):
    return '<table><thead><tr><th></th><th>This week</th><th>Last week</th><th>Change</th></tr></thead><tbody>' + ''.join(rows) + '</tbody></table>'

S = []
# Visits
names = {'trending': 'Trending page', 'best': 'Best page', 'post': 'Weekly post'}
srcs = [('google', 'Google'), ('instagram', 'Instagram'), ('newsletter', 'Newsletter'), ('strip', 'Homepage strip'), ('other', 'Other')]
if T['visits'] is None:
    S.append('<h2>Visits</h2><p class="wait">Not counted yet. Visit and source counting is built (theme 0.2.58) and starts the day it goes live.</p>')
else:
    tv, lv = T['visits'], (L['visits'] if L else None)
    tot = lambda v, p: None if v is None else sum(v.get(p, {}).values())
    rows = [row(names[p], tot(tv, p), tot(lv, p)) for p in names]
    rows += [row('Homepage strip clicks', T['strip_clicks'], L['strip_clicks'] if L else None)]
    src = [row(f'{n} (all three pages)', sum(tv.get(p, {}).get(k, 0) for p in names), None if lv is None else sum(lv.get(p, {}).get(k, 0) for p in names), track=False) for k, n in srcs]
    since = f' Counting started {T["tracking_since"]}.' if T['tracking_since'] and T['tracking_since'] > T['from'] else ''
    S.append('<h2>Visits</h2>' + table(rows) + '<h3>Where visits came from</h3>' + table(src) + f'<p class="note">Instagram = links tagged utm_source=instagram or coming from instagram.com; newsletter = utm_source=newsletter.{since}</p>')
# Google
def g(k, f, d=None): return (d or {}).get(k, {}).get(f) if d and d.get(k) else None
rows = []
for k, n in (('best', 'Best page'), ('trending', 'Trending page')):
    rows += [row(f'{n}: impressions', g(k, 'impressions', G), g(k, 'impressions', GL)), row(f'{n}: clicks', g(k, 'clicks', G), g(k, 'clicks', GL)),
             row(f'{n}: average position', g(k, 'position', G), g(k, 'position', GL), lower_better=True)]
for qq in ('best happy hours las vegas', 'best happy hour las vegas'):
    rows += [row(f'"{qq}": impressions', g(qq, 'impressions', G), g(qq, 'impressions', GL)), row(f'"{qq}": clicks', g(qq, 'clicks', G), g(qq, 'clicks', GL)),
             row(f'"{qq}": average position', g(qq, 'position', G), g(qq, 'position', GL), lower_better=True)]
S.append('<h2>Google</h2>' + table(rows) + '<p class="note">Google numbers run about 2 days behind. Query rows cover every page on the site.</p>')
# Votes
igv, igfile = {}, os.path.join(HERE, f'ig-votes-{LIST}.csv')
if os.path.exists(igfile):
    for c in csv.reader(open(igfile, encoding='utf-8')):
        if c and c[0].strip().isdigit():
            k = int(c[0]); vid = ids[k - 1] if 1 <= k <= len(ids) else k
            igv[vid] = igv.get(vid, 0) + int(c[1] or 0)
site_total = sum(T['site_votes'].values()); last_site = sum(L['site_votes'].values()) if L else None
rows = [row('Site votes ("My Fave")', site_total, last_site), row('Different site voters', T['site_voters'], L['site_voters'] if L else None),
        row('Instagram comment votes', sum(igv.values()) if igv else None, None, track=False), row('Credit names typed', T['credits'], L['credits'] if L else None, track=False)]
vt = '<table><thead><tr><th>#</th><th>Venue</th><th>Site</th><th>Instagram</th><th>Total</th></tr></thead><tbody>'
for v in sorted(T['venues'], key=lambda v: -(T['site_votes'].get(str(v['id']), 0) + igv.get(v['id'], 0))):
    s_ = T['site_votes'].get(str(v['id']), 0); i_ = igv.get(v['id'])
    vt += f'<tr><td>{v["rank"]}</td><td>{E(v["name"])}</td><td class="n">{s_}</td><td class="n">{"&mdash;" if i_ is None else i_}</td><td class="n">{s_ + (i_ or 0)}</td></tr>'
vt += '</tbody></table>'
S.append('<h2>Votes</h2>' + table(rows) + ('' if igv else '<p class="wait">Waiting for Instagram comment counts.</p>') + '<h3>Per venue</h3>' + vt)
# Shares + Follow
ev = lambda w, k: None if not w else w['events'].get(k, 0)
S.append('<h2>Shares and Follow taps</h2>' + table([row('"Share to your Story" taps', ev(T, 'share_tap'), ev(L, 'share_tap')), row('Shares completed', ev(T, 'share'), ev(L, 'share')),
    row('Image downloads', ev(T, 'download'), ev(L, 'download')), row('Link copies', ev(T, 'copy_link'), ev(L, 'copy_link')), row('Follow @happyhourvegas taps', ev(T, 'follow'), ev(L, 'follow'))]))
# Venue clicks
K = [('click_website', 'Website'), ('click_instagram', 'Instagram'), ('click_reservations', 'Reservations'), ('click_phone', 'Phone'), ('click_directions', 'Directions')]
vsum = lambda w: None if not w else sum(v[k] for v in w['venues'] for k, _ in K)
head = vsum(T)
vc = '<table><thead><tr><th>#</th><th>Venue</th>' + ''.join(f'<th>{n}</th>' for _, n in K) + '<th>Total</th></tr></thead><tbody>'
for v in T['venues']:
    vc += f'<tr><td>{v["rank"]}</td><td>{E(v["name"])}</td>' + ''.join(f'<td class="n">{v[k]}</td>' for k, _ in K) + f'<td class="n"><b>{sum(v[k] for k, _ in K)}</b></td></tr>'
vc += '</tbody></table>'
S.append('<h2>Venue clicks from the 7</h2>' + table([row('Clicks to the 7 venues (website, Instagram, reservations, phone, directions)', head, vsum(L))]) + vc +
         '<p class="note">Outside-link clicks on the 7 venues\' listing pages during the week (last week = last week\'s 7).</p>')
# Instagram
igw = {r['week']: r for r in csv.DictReader(open(os.path.join(HERE, 'ig-weekly.csv'), encoding='utf-8'))} if os.path.exists(os.path.join(HERE, 'ig-weekly.csv')) else {}
if LIST in igw:
    gi = lambda w, k: int(igw[w][k]) if w in igw and igw[w].get(k, '').strip() else None
    S.append('<h2>Instagram</h2>' + table([row(n, gi(LIST, k), gi(PREV, k)) for k, n in (('reach', 'Reach'), ('saves', 'Saves'), ('shares', 'Shares'), ('comments', 'Comments'), ('new_followers', 'New followers'))]))
else:
    S.append('<h2>Instagram</h2><p class="wait">Waiting for Instagram numbers.</p>')

ups = [l for b, l in summary if b]; downs = [l for b, l in summary if not b]
top = 'First week: nothing to compare with yet.' if not L else ('Up: ' + ', '.join(ups[:4]) + '.' if ups else 'Nothing went up.') + ' ' + ('Down: ' + ', '.join(downs[:4]) + '.' if downs else 'Nothing went down.')
wk = f'{D(T["from"]):%b %-d} to {D(T["to"]):%b %-d, %Y}'
page = f'''<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>7-7-7 scorecard, week of {E(wk)}</title><style>
body{{font:16px/1.5 system-ui,Arial,sans-serif;color:#1c363b;background:#f6efd9;margin:0;padding:24px}} main{{max-width:880px;margin:0 auto}}
h1{{font-size:30px;margin:0}} h2{{margin:30px 0 8px;border-bottom:2px solid #c9a034;padding-bottom:4px}} h3{{margin:18px 0 6px;font-size:17px}}
.lead{{font-size:19px;background:#fff;border:2px solid #c9a034;border-radius:8px;padding:12px 16px}} .head{{font-size:15px;color:#585b38}}
table{{border-collapse:collapse;width:100%;background:#fff}} th,td{{padding:6px 10px;border-bottom:1px solid #eadfbf;text-align:left;vertical-align:top}}
th{{font-size:13px;text-transform:uppercase;letter-spacing:.05em;color:#585b38}} td.n{{text-align:right;font-variant-numeric:tabular-nums}}
.up{{color:#2f7d32;font-weight:600}} .down{{color:#b3261e;font-weight:600}} .same,.na{{color:#777}} .note{{font-size:14px;color:#585b38}} .wait{{font-style:italic;color:#8a6d1c}}
.big{{font-size:40px;font-weight:700}}</style></head><body><main>
<h1>7-7-7 scorecard</h1><p class="head">Week of {E(wk)} (list {E(LIST)}){" &middot; <b>partial week</b>, numbers to " + E(data["today"]) if partial else ""} &middot; made {datetime.datetime.now():%b %-d, %-I:%M %p}</p>
<p class="lead">{E(top)}</p>
<p><span class="big">{head:,}</span> click{"" if head == 1 else "s"} to the 7 venues this week (website, Instagram, reservations, phone, directions).</p>
{''.join(S)}
</main></body></html>'''
os.makedirs(os.path.join(HERE, 'scorecards'), exist_ok=True)
dest = os.path.join(HERE, 'scorecards', f'scorecard-{LIST}.html')
open(dest, 'w', encoding='utf-8').write(page)
print('wrote', dest)
print(top)
