"""Fill the BigMailer Wednesday blocks.
Usage: python3 newsletter_top3.py top3-YYYY-MM-DD.txt [out.html]
  "Best Happy Hour, voted by you" (last week's ONE winner) + "Vote for this week's 7-7-7" button.
  top3-YYYY-MM-DD.txt = output of trending-top3.php (line "TOP3 "). Writes newsletter-top3-<list>.html next to this script.
Usage: python3 newsletter_top3.py intro rank-YYYY-MM-DD.txt deals-YYYY-MM-DD.csv [out.html]
  First edition (no winner yet): "Introducing the 7-7-7" + how the vote works, with #1 to #3 teasers. rank file = trending-rank.php output
  (line "RESULT "), deals = listing_id,deal (the hand written deal lines). Writes newsletter-intro-<date>.html.
Paste the result into a BigMailer HTML block."""
import html, json, os, re, sys
from urllib.parse import urlencode, urlsplit, urlunsplit

import csv
here = os.path.dirname(os.path.abspath(__file__))
TRENDING = 'https://happyhourvegas.com/trending-happy-hours-las-vegas/'
if sys.argv[1] == 'intro':
    r = json.loads(next(l for l in open(sys.argv[2], encoding='utf-8') if l.startswith('RESULT '))[7:])
    deals = {int(c[0]): c[1] for c in csv.reader(open(sys.argv[3], encoding='utf-8')) if c and c[0].isdigit()}
    date = re.search(r'(\d{4}-\d{2}-\d{2})', os.path.basename(sys.argv[2])).group(1)
    top = [dict(rank=n + 1, name=x['name'], area=' · '.join(p for p in (x['spot'], x['area']) if p), deal=deals[x['id']], photo=x['photo'].replace('http://', 'https://', 1), url=x['url'])
           for n, x in enumerate(r['top7'][:3])]
    data = dict(list=date, top3=top, trending_url=TRENDING, instagram='https://www.instagram.com/happyhourvegas/', handle='happyhourvegas')
    tplname, outname, args = 'newsletter-top7-intro-template.html', 'newsletter-intro-%s.html' % date, sys.argv[4:]
else:
    line = next(l for l in open(sys.argv[1], encoding='utf-8') if l.startswith('TOP3 '))
    data = json.loads(line[5:])
    tplname, outname, args = 'newsletter-top3-template.html', 'newsletter-top3-%s.html' % data['list'], sys.argv[2:]
tpl = open(os.path.join(here, tplname), encoding='utf-8').read()
tpl = re.sub(r'\A<!--.*?-->\s*', '', tpl, flags=re.S)  # drop the instructions comment

def utm(url):
    p = urlsplit(url)
    q = (p.query + '&' if p.query else '') + urlencode({'utm_source': 'newsletter', 'utm_medium': 'email', 'utm_campaign': ('top7-' if tplname.startswith('newsletter-top7') else 'top3-') + data['list']})
    return urlunsplit((p.scheme, p.netloc, p.path, q, p.fragment))

e = lambda s: html.escape(str(s), quote=True)
block = re.search(r'<!--WINNER-->\n(.*?)<!--/WINNER-->\n', tpl, re.S)
rows = []
for w in data['top3'][:1 if tplname == 'newsletter-top3-template.html' else 3]:
    r = block.group(1)
    if w.get('credit'):
        r = r.replace('<!--CREDIT-->\n', '').replace('<!--/CREDIT-->\n', '').replace('{{CREDIT}}', e(w['credit']))
    else:
        r = re.sub(r'<!--CREDIT-->\n.*?<!--/CREDIT-->\n', '', r, flags=re.S)
    for k, v in {'RANK': w.get('rank', 1), 'PHOTO': w['photo'], 'NAME': w['name'], 'AREA': w['area'], 'DEAL': w['deal'], 'URL': utm(w['url'])}.items():
        r = r.replace('{{%s}}' % k, e(v))
    rows.append(r)
out = tpl[:block.start()] + ''.join(rows) + tpl[block.end():]
out = out.replace('{{TRENDING_URL}}', e(utm(data['trending_url']))).replace('{{INSTAGRAM_URL}}', e(data['instagram'])).replace('{{HANDLE}}', e(data['handle']))
assert '{{' not in out, 'placeholder left'
dest = args[0] if args else os.path.join(here, outname)
open(dest, 'w', encoding='utf-8').write(out)
print('wrote', dest)
for w in data['top3']:
    print(' ', w['rank'], w['name'], '|', w.get('votes', '-'), 'votes', '| credit:', w.get('credit') or '-')
