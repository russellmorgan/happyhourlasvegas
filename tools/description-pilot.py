import csv, re, itertools
D = "2026-11-28"
cur = {r[0]: r for r in csv.reader(open('/tmp/claude-1000/-home-andrew-hhv/ee79ac7c-559a-495a-8912-e64020dc2395/scratchpad/pilot/current.csv', encoding='utf-8'))}
RES, GUEST = "From our research. We haven't sipped here yet.", "From our research and guest reviews. We haven't sipped here yet."
# id: (part1, part2, part3, label, borrowed, status, sources)
P = {
'8673': ("Oysters at $2.50 each kick off Mon Ami Gabi's happy hour, a French bistro break inside Paris Las Vegas. Add a croque monsieur for $5.95 and you have a proper French snack. Save it for locals who want a taste of France without the airfare.",
 "Mon Ami Gabi is a French bistro on the Strip, and its open air patio looks out on the Bellagio fountains. The happy hour, called L'Apéro, is Monday to Thursday, 3 to 5 pm, in the Pavilion and Pavilion Bar only. Other picks include prime cheeseburger sliders with frites for $13.95 and an Aperol Spritz for $10.95.",
 "Tartines are $5.95 each, or $20.95 for all four.", RES, "Y (fountain view, patio)", "waiting on fix (menu price typo)", "https://www.monamigabi.com/las-vegas/menus/ ; https://www.caesars.com/paris-las-vegas/restaurants/mon-ami-gabi"),
'2142': ("Toca Madera's happy hour turns one of the Strip's most dramatic dining rooms into an $8 cocktail hangout. Pair that drink with a bite from the $5 end of the menu. Bring a date who likes fancy on a budget.",
 "Toca Madera is a Mexican restaurant inside The Shops at Crystals, a few steps from ARIA. The deal hours are Monday to Friday, 4 to 6 pm, at the bar top only. The room comes from the Noble 33 restaurant group, and its entrance is easy to walk past if you don't know where to look.",
 "Bar seats are the only happy hour seats, so arrive close to 4 pm.", RES, "Y (dramatic room)", "waiting on fix (item prices need a call)", "https://tocamadera.com/locations/las-vegas"),
'1469': ("A $29 New York strip from the discounted steak list makes Herbs & Rye a happy hour steak stop on West Sahara. It's a 12 ounce cut, so come hungry. Ideal for steak fans who would rather skip the white tablecloth.",
 "Herbs & Rye is a speakeasy style cocktail bar and steakhouse tucked into a plain strip mall on West Sahara Avenue. Inside, burgundy velvet walls, candlelight and oak booths set the mood, and the cocktail list is arranged by historical era. It's open Monday to Saturday, 5 pm to 3 am. The menu marks its discounted items but doesn't say when they apply, so call ahead. That list also has an 8 ounce filet for $35 and a 16 ounce ribeye for $46.",
 "Guest reviews and local guides keep circling back to those steak prices.", GUEST, "Y (velvet walls, booths, candlelight, cocktail eras)", "waiting on fix (times need a call, filet size)", "https://www.herbsandrye.com/ ; https://www.herbsandrye.com/menu ; https://wanderlog.com/place/details/116775 ; https://frankiapp.com/business/herbs-rye-9393.md ; https://www.timeout.com/las-vegas/bars/herbs-rye ; https://theinfatuation.com/las-vegas/reviews/herbs-rye"),
'7096': ("Every bite on Weera Thai's Chinatown happy hour menu costs $7, $8 or $9. Start with fried pork belly for $8 and crab rangoon for $9. Gather a crew that likes to share plates and split the bill.",
 "Weera Thai Kitchen is a Thai restaurant in Shanghai Plaza on Spring Mountain Road, in the middle of Chinatown. Specials are served Monday to Friday, 3:30 to 6 pm, for dine in guests only. The $7 tier includes egg rolls and chicken pot stickers, and the $9 tier adds papaya salad and fried calamari.",
 "Cocktail fans can buy two and get one free, Monday to Thursday, 4 to 9:30 pm.", RES, "Y (Shanghai Plaza)", "waiting on fix (menu prices; drink prices need a call)", "https://weerathai.com/images/happy_hour_chinatown.pdf ; https://weerathai.com/hours-and-locations"),
'8403': ("Two wood burning ovens fire up the food at Hearthstone's happy hour inside Red Rock Resort, where every bite is $12. Go for the half dozen oysters and a $9 draft beer. Summerlin locals who want an early dinner without the full dinner bill, this one's yours.",
 "Hearthstone Kitchen & Cellar is a restaurant inside Red Rock Resort on West Charleston Boulevard in Summerlin, with a patio for nice weather. Happy hour runs Monday to Thursday, 4 to 6 pm. The $12 list also covers crispy cauliflower, roasted garlic hummus and a mini charcuterie board, while $9 buys a well cocktail, draft wine or draft beer.",
 "Come back Wednesday for $1 oysters from 4 to 9 pm, or Monday for $7 martinis from 4 pm.", RES, "Y (patio)", "waiting on fix (category)", "https://www.redrockresort.com/dining/hearthstone/ ; https://www.hearthstonelv.com/menus/ ; https://www.hearthstonelv.com/oyster-wednesdays/"),
'4131': ("Honey Salt's happy hour on Rampart Boulevard spreads across the bar, lounge and patio, so there's room to linger. Order Grandma Rosie's turkey meatballs for $9 with a $7 Moscow mule. Perfect for after work catch ups with friends who never want to leave early.",
 "Honey Salt is a farm to table restaurant from restaurateur Elizabeth Blau and Chef Kim Canteenwalla, set on Rampart Boulevard in Summerlin. Its weekday window runs Monday to Friday, 3 to 6 pm. Other highlights include mac and cheese for $9, roasted chickpea hummus for $7 and well cocktails for $8.",
 "Weekends are brunch and dinner only, so plan this one for a weekday.", RES, "Y (founders, farm to table)", "waiting on fix (menu additions, tagline)", "https://honeysalt.com/wp-content/uploads/2026/06/HSV-HH-6.19.26.pdf ; https://honeysalt.com/menus/"),
'4723': ("Henderson gets two shots at Gaetano's happy hour every day, one before dinner and one late. Order the filet mignon meatballs and a glass of wine. Couples and families who love old school Italian will feel right at home.",
 "Gaetano's Ristorante is an Italian restaurant on South Eastern Avenue in Henderson, opened in 2002 and now run by the second generation of the family, with a Wine Spectator award to its name. Happy hour runs daily, 4 to 6 pm and again 8 to 9 pm. The bar opens at 4 pm and the dining room at 5 pm, and the meatballs blend filet mignon, veal and pork.",
 "The 8 pm window is the late round, so save it for after the dinner rush.", RES, "Y (2002, second generation, Wine Spectator, meatball recipe)", "needs a call (prices, 50% off)", "https://gaetanoslasvegas.com/ ; https://www.winespectator.com/restaurant-awards/detail/240200/name/gaetanos-ristorante"),
'3783': ("Skulls on the walls and a deep tequila list set the scene for Borracha's happy hour inside Green Valley Ranch. Every bite on the happy hour menu is $9, so start with the carne asada sliders. Plan it as a Henderson casino night that starts with sliders and ends with one more round of tacos.",
 "Borracha Mexican Cantina is a festive cantina inside Green Valley Ranch Resort in Henderson. You can catch it Monday to Friday, 4 to 6 pm, when street food prices drop. That $9 list also includes street tacos, chicken taquitos and nacho curly fries, and drinks are $10.",
 "Tuesday nights bring an all you can eat tacos and tequila deal, too.", RES, "Y (skulls, tequila list)", "waiting on fix (drink prices disputed: publishing $10 from the newer official source)", "https://greenvalleyranch.com/dining-promotions/borracha-happy-hour/ ; https://www.borrachavegas.com/menus ; https://www.borrachavegas.com/"),
'849': ("Shrimp cocktail at $3 per shrimp is the opening line at Oscar's happy hour, a steakhouse bar inside the Plaza downtown. Add a $5 domestic beer and call it round one. A smart move for visitors who want a classy drink before the Fremont Street circus.",
 "Oscar's Steakhouse sits inside the Plaza Hotel & Casino at the west end of Fremont Street and is named for former mayor Oscar Goodman, with memorabilia to prove it. Happy hour is daily, 5 to 7 pm, in the bar and lounge only, and it skips holidays. Other picks include No Nose's meatballs for $12, seasonal oysters at $3 each and a rotating bartender cocktail called Pour Decisions for $12.",
 "Wine drinkers get house red, white or sparkling for $9 a glass.", RES, "Y (Oscar Goodman, memorabilia)", "waiting on fix (times, tagline)", "https://www.plazahotelcasino.com/dining/oscars-steakhouse/menu/"),
'6516': ("Four different ovens back up Pizza Rock's happy hour at the Downtown Grand, where a 25 ounce PBR costs $5. Pair it with the meatballs, $8.50 for three. Think of it as the pregame before a night on Fremont Street.",
 "Pizza Rock is a pizza restaurant and bar inside the Downtown Grand on North 3rd Street, baking Neapolitan, Sicilian, Roman and classic American pies. The discounts land Monday to Thursday, 3 to 6 pm, except holidays and special event days. Personal pizzas start at $8 for cheese, and house cocktails like the Jameson Mule are $10.",
 "The pint and shot combos run $15.50 each.", RES, "Y (four ovens, pizza styles)", "waiting on fix (menu prices, tagline)", "https://pizzarocklasvegas.com/event/happy-hour/"),
}
order = ['8673','2142','1469','7096','8403','4131','4723','3783','849','6516']
probs, rows, starts = [], [], []
def grams(t, n=4):
    w = re.findall(r"[a-z$0-9'.]+", t.lower()); return {' '.join(w[i:i+n]) for i in range(len(w)-n+1)}
for i in order:
    p1, p2, p3, label, borrowed, status, src = P[i]
    text = " ".join(x for x in (p1, p2, p3) if x)
    first = re.split(r'(?<=[.!?])\s', p1)[0]
    wc, fw = len(text.split()), len(first.split())
    c = cur[i]
    if not 100 <= wc <= 160: probs.append(f"{c[1]}: {wc} words")
    if fw > 22: probs.append(f"{c[1]}: card line {fw} words")
    if re.search(r'[-–—]', text): probs.append(f"{c[1]}: hyphen or dash")
    if 'happy hour' not in first.lower(): probs.append(f"{c[1]}: card line lacks happy hour")
    if re.search(r'p\.m\.|a\.m\.|\d{3}[ .]\d{3}[ .]\d{4}|snack stop', text): probs.append(f"{c[1]}: banned time/phone/phrase format")
    starts.append(" ".join(first.split()[:2]))
    t_over = grams(text) & grams(c[4])
    if t_over: probs.append(f"{c[1]}: shares tagline wording {t_over}")
    rows.append([c[1], c[2], c[5], text, first, label, wc, c[3], borrowed, status, src])
SCHED = set("monday tuesday wednesday thursday friday saturday sunday to and pm am 1 2 3 4 5 6 7 8 9 10 3:30 9:30 6 pm. pm, am,".split())
generic = lambda g: g.startswith(("s happy hour",)) or "check price" in g or all(t.strip(".,") in SCHED or t.strip(".,").isdigit() for t in g.split()) or g in {"monday through thursday from","monday through friday from","through thursday from 4","through friday from 4","it's best for a","from 4 to 6","4 to 6 p.m."}
for a, b in itertools.combinations(rows, 2):
    s = {g for g in grams(a[3]) & grams(b[3]) if not generic(g)}
    if s: probs.append(f"repeat {a[0][:14]} / {b[0][:14]}: {sorted(s)[:4]}")
with open('/home/andrew/hhv/description-pilot.csv', 'w', newline='', encoding='utf-8') as f:
    w = csv.writer(f); w.writerow(["Listing","Link","Current description","New description","Card line","Label","Word count","Last updated","Borrowed from current text (Y/N)","Status","Sources"]); w.writerows(rows)
print("openings:", starts)
for r in rows: print(f"{r[6]:>3} words | card line {len(r[4].split()):>2} | {r[0]}")
print("PROBLEMS:", "\n".join(probs) or "none")
