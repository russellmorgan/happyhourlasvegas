# How to add a sponsor (Sponsored Listings)

Sponsored Listings are ads for brands and events (not venues). Each sponsor gets:
- a **sponsor page** at `happyhourvegas.com/sponsored/<name>/` (hidden from Google), and
- **sponsored cards** (cream "Sponsored" pill, dashed frame) in open ad spots.

This is not the same thing as **Featured** (gold tag), which is for venues and is set in a venue's "Placements" box.

## Where the cards show

| Spot | Who shows there |
|---|---|
| Category pages (areas, vibes, menus) | 1 card in the grid, after the 3rd venue |
| Venue pages, "Next round" | the 2nd of the 3 cards (never on Featured or paused venue pages) |
| Top Shelf posts | 1 card before "More from Top Shelf" (not the weekly 7-7-7 post) |
| Homepage | **Bundle sponsors only**, under Top Shelf |

Never on: Trending / voting, the Best page, Advertise, checkout or account pages.

- **Targeted sponsors** (Target pages filled in) win on those pages and on the venue pages those pages list.
- **Run of Network** sponsors (Target pages empty) fill every other open spot.
- Up to **3 sponsors per spot** take turns: one per visit, chosen in the visitor's browser.
- A 4th sponsor waits for a free place. First come, first served by start date.

## Add a sponsor

1. In wp-admin, go to **Sponsored > Add sponsored listing**.
2. **Title**: the sponsor's name. It becomes the page address, e.g. "Sample Brand" gives /sponsored/sample-brand/.
3. Fill in the **"Sponsor page and card"** box:
   - Sponsor name: shown as "Paid ad from [name]".
   - Logo.
   - Headline: about 45 characters at most.
   - Offer line: optional, about 80 characters. HHV style: no dashes, "3 to 6 pm".
   - Short description.
   - Hero photo: landscape, at least 1200 px wide.
   - Promo code: optional.
   - Main button text and link: the sponsor's site.
   - Video link: optional, YouTube or Vimeo.
   - Gallery: up to 6 photos.
   - Social links.
   - **Fine print** (required lines; check they are there before publishing):
     - 21+ for alcohol;
     - sportsbooks and casinos: responsible gaming line + problem gambling help line;
     - cannabis: Nevada cannabis rules;
     - the offer's terms.
4. Fill in the **"Sponsored placement (admin only)"** box (right side):
   - **Package**: Website campaign, Run of Network ($500), or Bundle ($1,000: adds the homepage).
   - **Starts** and **Ends**: Las Vegas dates; both days count.
   - **Target pages**: optional, free. Pick area, vibe or menu pages. Leave empty for Run of Network.
5. Click **Publish**.
6. **Purge Cloudflare** (Caching > Configuration > Purge Everything), so cached pages pick up the new card.
   - If the start date is within the next 31 days, the card is already in the pages and switches itself on that morning.
   - A start date further out: purge again on the start day.

Check it: open the sponsor page and one category page in a private window. The card may be in another sponsor's turn, so reload a few times.

## Change the creative (photo, headline, offer)

1. Edit the sponsor in **Sponsored > All sponsored listings** and click **Update**.
2. Purge Cloudflare.

## End a campaign

- **Normal end:** nothing to do. The card disappears by itself the day after "Ends", even in cached pages.
  - The sponsor page then says "This sponsored campaign has ended." Keep it; don't delete it, so the numbers stay.
- **End early / pause:** tick **Paused** (or move "Ends" to yesterday), click Update, then **purge Cloudflare**.
- **Renewal (month to month):** move "Ends" one month later and click Update. No purge needed.

The list in **Sponsored > All sponsored listings** shows each sponsor's package, status ("Running to Jan 31", "Starts Feb 1", "Ended…") and where it shows.

## Numbers and the monthly report

- **Quick look:** each sponsor's edit screen has a **Stats** box with the last 7 and 30 days:
  - card views and card clicks;
  - sponsor page views;
  - main button clicks and other link clicks.
- **Monthly report**, on the Chromebook:
  - Unlock the SSH key first, as usual.
  - Run: `python3 ~/hhv/sponsored/sponsor-report.py all 2027-01`
  - Or one sponsor: `python3 ~/hhv/sponsored/sponsor-report.py sample-brand 2027-01`
  - It reads the live site's numbers (read only) and makes one page per sponsor in `~/hhv/sponsored/reports/` (HTML + PDF to send).
- **Newsletter and partner numbers** go in by hand:
  - Make `~/hhv/sponsored/manual-2027-01.csv` (or give Claude the numbers in chat), then run the report again.

  ```
  sponsor,channel,date,reach,opens,clicks
  sample-brand,HHV newsletter,2027-01-13,4200,1900,85
  sample-brand,LVA,2027-01-20,12000,,140
  ```

  - Until a Bundle sponsor has rows, its page says "Waiting for newsletter and partner numbers" with blank lines.
