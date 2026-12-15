"""Fill the BigMailer "This week's Top 3" block from the Tuesday Top 3 result.
Usage: python3 newsletter_top3.py top3-YYYY-MM-DD.txt [out.html]
  top3-YYYY-MM-DD.txt = output of trending-top3.php (the line starting "TOP3 ").
Writes newsletter-top3-YYYY-MM-DD.html next to this script (paste it into a BigMailer HTML block)."""
import html, json, os, re, sys
from urllib.parse import urlencode, urlsplit, urlunsplit

here = os.path.dirname(os.path.abspath(__file__))
line = next(l for l in open(sys.argv[1], encoding='utf-8') if l.startswith('TOP3 '))
data = json.loads(line[5:])
tpl = open(os.path.join(here, 'newsletter-top3-template.html'), encoding='utf-8').read()
tpl = re.sub(r'\A<!--.*?-->\s*', '', tpl, flags=re.S)  # drop the instructions comment

def utm(url):
    p = urlsplit(url)
    q = (p.query + '&' if p.query else '') + urlencode({'utm_source': 'newsletter', 'utm_medium': 'email', 'utm_campaign': 'top3-' + data['list']})
    return urlunsplit((p.scheme, p.netloc, p.path, q, p.fragment))

e = lambda s: html.escape(str(s), quote=True)
block = re.search(r'<!--WINNER-->\n(.*?)<!--/WINNER-->\n', tpl, re.S)
rows = []
for w in data['top3']:
    r = block.group(1)
    if w.get('credit'):
        r = r.replace('<!--CREDIT-->\n', '').replace('<!--/CREDIT-->\n', '').replace('{{CREDIT}}', e(w['credit']))
    else:
        r = re.sub(r'<!--CREDIT-->\n.*?<!--/CREDIT-->\n', '', r, flags=re.S)
    for k, v in {'RANK': w['rank'], 'PHOTO': w['photo'], 'NAME': w['name'], 'AREA': w['area'], 'DEAL': w['deal'], 'URL': utm(w['url'])}.items():
        r = r.replace('{{%s}}' % k, e(v))
    rows.append(r)
out = tpl[:block.start()] + ''.join(rows) + tpl[block.end():]
out = out.replace('{{TRENDING_URL}}', e(utm(data['trending_url']))).replace('{{INSTAGRAM_URL}}', e(data['instagram'])).replace('{{HANDLE}}', e(data['handle']))
assert '{{' not in out, 'placeholder left'
dest = sys.argv[2] if len(sys.argv) > 2 else os.path.join(here, 'newsletter-top3-%s.html' % data['list'])
open(dest, 'w', encoding='utf-8').write(out)
print('wrote', dest)
for w in data['top3']:
    print(' ', w['rank'], w['name'], '|', w['votes'], 'votes', '| credit:', w.get('credit') or '-')
