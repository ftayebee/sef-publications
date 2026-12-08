# Coming Soon — SEF Publications

A single-page, production-ready "coming soon" site. Static HTML, CSS and vanilla
JavaScript. No build step, no npm, no PHP, no database.

```
index.html
css/style.css
js/main.js
assets/logo.svg          placeholder wordmark
assets/favicon.svg       placeholder favicon
assets/og-image.svg      placeholder social card
```

---

## 1. Configure

Everything you normally need to change lives at the top of `js/main.js`:

```js
const CONFIG = {
  brandName: "SEF Publications",       // footer copyright
  launchDate: "2026-12-31T00:00:00",   // countdown target (visitor's local time)
  notificationEnabled: true,           // false removes the email capture entirely
  formEndpoint: ""                     // optional POST url — see section 3
};
```

The countdown reads `launchDate` directly. Once it passes, the numbers stop at
zero and the label becomes "Launch window open".

Two things live in `index.html` because search engines and social networks read
them before any JavaScript runs — update them by hand:

- `<title>`, `<meta name="description">`, and the Open Graph / Twitter tags in `<head>`
- the `aria-label` on the logo link

---

## 2. Brand it

| What | Where |
| --- | --- |
| Logo | Replace `assets/logo.svg` (keep roughly 128×24; the markup sets `height`, width is auto) |
| Favicon | Replace `assets/favicon.svg` |
| Social card | Replace `assets/og-image.svg` — for best support export a **1200×630 JPG or PNG**, save it as `assets/og-image.jpg`, and update the two `og:image` / `twitter:image` tags |
| Accent colour | `--accent` in `css/style.css` (used sparingly on purpose) |
| Base colours | `--bg`, `--bg-2`, `--bg-3`, `--fg*` tokens at the top of `css/style.css` |
| Copy | `index.html` — headline, eyebrow, lede, tagline, timeline stages |
| Timeline stage | Move the `is-done` / `is-active` classes in the `.track` list, and change `.track__fill { width }` in the CSS to match |

The typeface is Inter, loaded from Google Fonts with a full system fallback
stack. To self-host or swap it, change the `<link>` in `index.html` and `--font`
in the CSS.

---

## 3. Email capture

Out of the box the form validates the address and shows a confirmation, but
sends nothing anywhere — there is no backend.

To collect addresses, point `CONFIG.formEndpoint` at any service that accepts a
JSON `POST` (Formspree, Getform, Basin, Buttondown, a Mailchimp proxy, your own
endpoint). The payload is `{ "email": "..." }`. Failures show an inline error and
let the visitor retry.

To remove the capture completely, set `notificationEnabled: false`.

---

## 4. Deploy

Upload the four items — `index.html`, `css/`, `js/`, `assets/` — into
`public_html/` (or the subfolder you want to serve from). That's it.

Works as-is on cPanel, Hostinger, Namecheap, or any Apache/Nginx shared host.
No Node, no PHP, no database, no server-side rendering, no build.

To preview locally, open `index.html` through a small static server rather than
double-clicking it, so the relative CSS/JS paths resolve:

```bash
python -m http.server 8000
```

Do not upload `.claude/` or `README.md` — they are development-only.

---

## 5. What's in the page

- Asymmetric composition: brand top-left, system status top-right, hero pushed left of centre
- Oversized outline "SOON" set diagonally and clipped by the viewport
- A rotating wireframe structure drawn on `<canvas>` — no images, no libraries — that
  leans toward the cursor and eases back to neutral when it leaves
- Cursor-reactive grid drift and a small coordinate readout (pointer devices only)
- Editorial countdown with hairline separators instead of boxed digits
- Launch timeline with the active stage highlighted
- Staged reveal on load: background → grid → logo → metadata → headline lines →
  ghost type → structure → countdown → footer

## 6. Performance & accessibility notes

- Zero JavaScript dependencies; ~10 KB of JS, ~14 KB of CSS, both uncompressed
- The canvas pauses when the tab is hidden and uses lighter geometry below 720px
- Reveal waits on `document.fonts.ready` (900 ms cap) so the headline never reflows —
  no layout shift
- `prefers-reduced-motion: reduce` disables the loop, the drift, the pulses and the
  reveal; the structure renders one static frame
- Semantic landmarks, one `h1`, visible focus rings, 44px touch targets, and a
  screen-reader countdown summary that updates once a minute instead of every second
- Muted text tokens are tuned to stay legible on the near-black background

## 7. Tested

Verified with no overflow, clipping, or overlap at 1920×1080, 1440×900, 1366×768,
1024×768, 768×1024, 390×844 and 375×812. Desktop and tablet fit in one screen;
mobile fits within the viewport at both phone sizes.
