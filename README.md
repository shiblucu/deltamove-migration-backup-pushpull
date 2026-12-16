# DeltaMove website

Static site for the DeltaMove WordPress plugin. No build tools or server code are needed to host it: upload everything except `_build/` and this README to any static host.

Pages: `index.html` (home), `docs.html`, `changelog.html`, `privacy.html`, `404.html`, plus `sitemap.xml` and `robots.txt`.

## Before going live

1. Open `_build/build.py`, set `SITE` to the real address (currently https://deltamove.tawfiq.me; no trailing slash). The CNAME file tells GitHub Pages which domain to serve.
2. Run `python3 _build/build.py` (Python 3.8+, nothing to install). It rewrites the HTML pages, `sitemap.xml` and `robots.txt` with the right canonical links and social preview address.

Page text lives in `_build/pages/*.py`; the shared header, footer and links (WordPress.org, GitHub, support) are at the top of `_build/build.py`. Styles are in `assets/style.css`. After a plugin release, update `VERSION` in `build.py` and add the entry in `_build/pages/c_changelog.py`, then rebuild.

## Hosting

Any of these serve a static site free with https: GitHub Pages (from the plugin repo or a separate one), Cloudflare Pages, or Netlify. Point the domain's DNS at the host and set `404.html` as the not-found page if the host asks.
