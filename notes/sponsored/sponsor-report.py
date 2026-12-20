#!/usr/bin/env python3
"""Monthly Sponsored Listings report (read only): one plain-English page per sponsor, HTML + PDF, in ~/hhv/sponsored/reports/.

python3 sponsor-report.py [SPONSOR] [MONTH] [--staging]
  SPONSOR  sponsor post ID or its address name (e.g. sample-brand), or "all" (default: every sponsor that ran that month)
  MONTH    YYYY-MM (default: last month)
  --staging  read the staging site instead of live (for tests)

Website numbers are automatic: sponsor-report-data.php is sent over ssh on stdin (one login, writes nothing).
Newsletter and partner numbers are added by hand in manual-YYYY-MM.csv (same folder), one row per placement:
  sponsor,channel,date,reach,opens,clicks
  sample-brand,HHV newsletter,2027-01-13,4200,1900,85
  sample-brand,LVA,2027-01-20,12000,,140
(sponsor = ID or address name; leave a number empty when the partner didn't give it). Until a sponsor has rows there,
its page says "Waiting for newsletter and partner numbers" with blank lines to fill in.
"""
import csv, datetime, html, json, os, shutil, subprocess, sys

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(HERE, 'reports')
E = lambda s: html.escape(str(s))
SLOTS = [('grid', 'Category pages (area, vibe and menu grids)'), ('next', 'Venue pages ("Next round")'),
         ('post', 'Top Shelf posts'), ('home', 'Homepage')]

argv = [a for a in sys.argv[1:] if not a.startswith('--')]
staging = '--staging' in sys.argv
who = argv[0] if argv else 'all'
if who and len(who) == 7 and who[4] == '-' and who[:4].isdigit():  # only a month was given
    argv, who = ['all', who], 'all'
month = argv[1] if len(argv) > 1 else (datetime.date.today().replace(day=1) - datetime.timedelta(days=1)).strftime('%Y-%m')

# Website numbers (read only, one ssh login).
site = '~/public_html/staging' if staging else '~/public_html'
WPFIX = 'command -v wp >/dev/null || wp() { php /opt/clwpos/wp-cli "$@"; }; '  # plain wp if it exists, else the long path (2026-12-20)
cmd = WPFIX + f'cd {site} && wp eval-file - month={month}' + (f' sponsor={who}' if who.isdigit() else '')
with open(os.path.join(HERE, 'sponsor-report-data.php'), 'rb') as f:
    run = subprocess.run(['ssh', 'greengeeks', cmd], stdin=f, capture_output=True, text=True)
line = next((l for l in run.stdout.splitlines() if l.startswith('SPONSORREPORT ')), None)
if not line:
    sys.exit('No data from the site. ssh said:\n' + (run.stderr or run.stdout)[-800:])
data = json.loads(line[len('SPONSORREPORT '):])
if data.get('error'):
    sys.exit(data['error'])
sponsors = [s for s in data['sponsors'] if who in ('all', str(s['id']), s['slug'])]
if not sponsors:
    sys.exit(f'No sponsor "{who}" ran in {month}.')

# Hand-entered newsletter / partner numbers.
manual = {}
mfile = os.path.join(HERE, f'manual-{month}.csv')
if os.path.exists(mfile):
    for r in csv.DictReader(open(mfile, encoding='utf-8')):
        manual.setdefault((r.get('sponsor') or '').strip(), []).append(r)

def num(v):
    try:
        return int(str(v).replace(',', '').strip())
    except ValueError:
        return None

def fmt(n):
    return '–' if n is None else f'{n:,}'

def change(a, b):
    if not b:
        return 'new' if a else ''
    d = (a - b) / b * 100
    return f'{"+" if d >= 0 else ""}{d:.0f}%'

def rate(clicks, views):
    return f'{clicks / views * 100:.1f}%' if views else '–'

def day(s):
    return datetime.date.fromisoformat(s).strftime('%b %-d, %Y')

mname = datetime.date.fromisoformat(month + '-01').strftime('%B %Y')
pname = datetime.date.fromisoformat(data['prev_from']).strftime('%B')
partial = data['today'] < data['to']
os.makedirs(OUT, exist_ok=True)
CSS = """body{font:16px/1.5 system-ui,sans-serif;color:#15292d;max-width:760px;margin:32px auto;padding:0 20px}
h1{font-size:28px;margin:0 0 4px}h2{font-size:19px;margin:28px 0 8px;border-bottom:2px solid #c9a034;padding-bottom:4px}
.muted{color:#5b6b6e}table{border-collapse:collapse;width:100%;margin:6px 0}td,th{text-align:left;padding:6px 8px;border-bottom:1px solid #e4dcc3}
td.n,th.n{text-align:right;white-space:nowrap}.big{display:flex;gap:16px;flex-wrap:wrap;margin:16px 0}
.big div{flex:1;min-width:150px;background:#f6efd9;border-radius:10px;padding:12px 14px}.big b{display:block;font-size:28px}
.wait{background:#fff8e1;border:1.5px dashed #c9a034;border-radius:8px;padding:10px 14px}.blank{display:inline-block;min-width:110px;border-bottom:1px solid #15292d}
@media print{body{margin:0}}"""

for s in sponsors:
    T, L = s['this'], s['last']
    tv = sum(T[f'ad_view_{k}'] for k, _ in SLOTS); lv = sum(L[f'ad_view_{k}'] for k, _ in SLOTS)
    tc = sum(T[f'ad_click_{k}'] for k, _ in SLOTS); lc = sum(L[f'ad_click_{k}'] for k, _ in SLOTS)
    rows = manual.get(str(s['id']), []) + manual.get(s['slug'], [])
    m_reach = sum(num(r.get('reach')) or 0 for r in rows)
    m_clicks = sum(num(r.get('clicks')) or 0 for r in rows)
    out_clicks = T['ad_button'] + T['ad_link']
    where = 'Chosen pages: ' + ', '.join(s['targets']) if s['targets'] else 'Run of Network (every open spot)'
    if s['package'] == 'bundle':
        where += ', plus the homepage'
    pkg = 'Bundle ($1,000 a month)' if s['package'] == 'bundle' else 'Website campaign, Run of Network ($500 a month)'
    p = [f'<!doctype html><html><head><meta charset="utf-8"><title>{E(s["name"])}: {mname} report</title><style>{CSS}</style></head><body>',
         f'<h1>{E(s["name"])}: {mname}</h1>',
         f'<p class="muted">Sponsored Listings report from Happy Hour Vegas. {E(pkg)}. Campaign {day(s["start"])} to {day(s["end"])}. '
         f'Where it showed: {E(where)}.' + (' <b>Month still running: numbers so far.</b>' if partial else '') + '</p>',
         '<div class="big">',
         f'<div>Total reach<b>{fmt(tv + m_reach)}</b><span class="muted">website card views' + (' + newsletter and partners' if rows else '') + '</span></div>',
         f'<div>Total clicks<b>{fmt(tc + out_clicks + m_clicks)}</b><span class="muted">all channels</span></div>',
         f'<div>Sponsor page views<b>{fmt(T["ad_page_view"])}</b><span class="muted">{change(T["ad_page_view"], L["ad_page_view"])} vs {pname}</span></div>',
         '</div>',
         '<h2>Website (counted automatically)</h2>',
         f'<table><tr><th>Where</th><th class="n">Card views</th><th class="n">Card clicks</th><th class="n">Click rate</th><th class="n">{E(pname)} views</th></tr>']
    for k, label in SLOTS:
        if k == 'home' and s['package'] != 'bundle' and not T['ad_view_home']:
            continue
        v, c = T[f'ad_view_{k}'], T[f'ad_click_{k}']
        p.append(f'<tr><td>{E(label)}</td><td class="n">{fmt(v)}</td><td class="n">{fmt(c)}</td><td class="n">{rate(c, v)}</td><td class="n">{fmt(L[f"ad_view_{k}"])}</td></tr>')
    p.append(f'<tr><th>All website spots</th><th class="n">{fmt(tv)}</th><th class="n">{fmt(tc)}</th><th class="n">{rate(tc, tv)}</th><th class="n">{fmt(lv)} ({change(tv, lv)})</th></tr></table>')
    p.append('<table><tr><th>On your sponsor page</th><th class="n">This month</th><th class="n">' + E(pname) + '</th></tr>'
             f'<tr><td>Page views</td><td class="n">{fmt(T["ad_page_view"])}</td><td class="n">{fmt(L["ad_page_view"])}</td></tr>'
             f'<tr><td>Main button clicks (to your site)</td><td class="n">{fmt(T["ad_button"])}</td><td class="n">{fmt(L["ad_button"])}</td></tr>'
             f'<tr><td>Other link clicks (social links)</td><td class="n">{fmt(T["ad_link"])}</td><td class="n">{fmt(L["ad_link"])}</td></tr></table>')
    p.append('<p class="muted">A card view = the card was at least half on screen. Up to 3 sponsors take turns in each spot, one per visit. '
             'Bots and our own editors are not counted. No cookies and no personal data.</p>')
    p.append('<h2>Newsletter and publisher network</h2>')
    if rows:
        p.append('<table><tr><th>Channel</th><th>Date</th><th class="n">Reach</th><th class="n">Opens</th><th class="n">Clicks</th></tr>')
        for r in rows:
            p.append(f'<tr><td>{E(r.get("channel", ""))}</td><td>{E(r.get("date", ""))}</td><td class="n">{fmt(num(r.get("reach")))}</td>'
                     f'<td class="n">{fmt(num(r.get("opens")))}</td><td class="n">{fmt(num(r.get("clicks")))}</td></tr>')
        p.append('</table>')
    elif s['package'] == 'bundle':
        p.append('<p class="wait">Waiting for newsletter and partner numbers.</p><table>'
                 + ''.join(f'<tr><td>{c}</td><td>Date <span class="blank"></span></td><td>Reach <span class="blank"></span></td><td>Clicks <span class="blank"></span></td></tr>'
                           for c in ('HHV newsletter', 'Publisher network partner'))
                 + '</table>')
    else:
        p.append('<p class="muted">Not part of the website campaign package.</p>')
    p.append('<p class="muted">Happy Hour Vegas chooses its happy hours, Top 7 and Best winners on its own; sponsors can\'t buy them.</p></body></html>')
    base = os.path.join(OUT, f'{s["slug"] or s["id"]}-{month}')
    open(base + '.html', 'w', encoding='utf-8').write('\n'.join(p))
    chrome = shutil.which('chromium') or shutil.which('chromium-browser')
    if chrome:
        subprocess.run([chrome, '--headless=new', '--no-sandbox', '--no-pdf-header-footer', f'--print-to-pdf={base}.pdf', 'file://' + base + '.html'],
                       capture_output=True)
    print(f'{s["name"]}: {base}.html' + (' + .pdf' if chrome and os.path.exists(base + '.pdf') else '')
          + ('' if rows or s['package'] != 'bundle' else '  (newsletter/partner numbers still blank)'))
