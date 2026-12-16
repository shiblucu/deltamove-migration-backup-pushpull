#!/usr/bin/env python3
"""Builds the DeltaMove site: python3 _build/build.py  (writes the .html files one folder up).
Set SITE to the final address before building, so canonical links, the sitemap and social previews are right."""
import pathlib, datetime
SITE = "https://shiblucu.github.io/deltamove-migration-backup-pushpull"   # change to the real domain, no trailing slash
ROOT = pathlib.Path(__file__).resolve().parent.parent
SRC = pathlib.Path(__file__).resolve().parent / "pages"
WPORG = "https://wordpress.org/plugins/deltamove-migration-backup-pushpull/"
ZIP = "https://downloads.wordpress.org/plugin/deltamove-migration-backup-pushpull.latest-stable.zip"
SUPPORT = "https://wordpress.org/support/plugin/deltamove-migration-backup-pushpull/"
GITHUB = "https://github.com/shiblucu/deltamove-migration-backup-pushpull"
VERSION = "1.0.2"

NAV = [("index.html#features","Features"),("index.html#how","How it works"),("tutorial.html","Tutorial"),("docs.html","Docs"),("changelog.html","Changelog"),(GITHUB,"GitHub")]

def header(cur):
    links = "".join(f'<a href="{h}"{" aria-current=page" if h==cur else ""}>{t}</a>' for h,t in NAV)
    return f'''<a class="skip" href="#main">Skip to content</a>
<header class="top"><div class="wrap">
<a class="brand" href="index.html"><img src="assets/img/icon-256.png" alt="" width="32" height="32"><span>Delta<b>Move</b></span></a>
<button type="button" class="menu" id="menu" aria-expanded="false" aria-controls="nav" aria-label="Menu"><span></span><span></span><span></span></button>
<nav class="links" id="nav" aria-label="Main">{links}<a class="btn primary small" href="{WPORG}">Download free</a></nav>
</div></header>'''

FOOTER = f'''<footer class="band"><div class="wrap">
<div><a class="brand" href="index.html"><img src="assets/img/icon-256.png" alt="" width="32" height="32"><span>Delta<b>Move</b></span></a>
<p>Free WordPress migration, backup and push/pull. GPLv2 or later. Version {VERSION}.</p></div>
<div><h3>Plugin</h3><a href="{WPORG}">WordPress.org page</a><a href="{ZIP}">Download zip</a><a href="changelog.html">Changelog</a></div>
<div><h3>Help</h3><a href="tutorial.html">Tutorial</a><a href="docs.html">Documentation</a><a href="docs.html#troubleshooting">Troubleshooting</a><a href="{SUPPORT}">Support forum</a></div>
<div><h3>Project</h3><a href="{GITHUB}">Source on GitHub</a><a href="{GITHUB}/issues">Report an issue</a><a href="privacy.html">Privacy</a></div>
<p class="legal">Made by <a style="display:inline" href="https://tawfiq.me">Tawfiqur Rahman</a>. WordPress is a trademark of the WordPress Foundation; DeltaMove is not affiliated with or endorsed by it.</p>
</div></footer>'''

COPY_JS = '''<script>{for(const b of document.querySelectorAll('.cmd button')){b.addEventListener('click',async()=>{const t=b.previousElementSibling.textContent;try{await navigator.clipboard.writeText(t);b.textContent='Copied'}catch(e){b.textContent='Select and copy'}setTimeout(()=>b.textContent='Copy',1800)})}}</script>'''

def page(name, title, desc, body, cur="", extra_head=""):
    base = f'<base href="{SITE}/">\n' if name=="404.html" else ""
    url = SITE + "/" + ("" if name=="index.html" else name)
    return f'''<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
{base}<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title}</title>
<meta name="claude:search" content="Website for DeltaMove, a free WordPress plugin that migrates, backs up and pushes or pulls whole sites between local and live servers. Deep blue hero with an illustration of a laptop and a server swapping only changed files, feature sections, screenshots, docs, FAQ and changelog. A plugin landing page and documentation site.">
<meta name="description" content="{desc}">
<link rel="canonical" href="{url}">
<meta name="theme-color" content="#0c1f3d">
<meta property="og:type" content="website"><meta property="og:site_name" content="DeltaMove">
<meta property="og:title" content="{title}"><meta property="og:description" content="{desc}">
<meta property="og:url" content="{url}"><meta property="og:image" content="{SITE}/assets/img/og-image.jpg">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" type="image/png" href="assets/img/favicon-64.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link rel="preload" href="assets/fonts/inter-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/style.css">
{extra_head}</head>
<body>
{header(cur)}
<main id="main">
{body}
</main>
{FOOTER}
<script src="assets/site.js"></script>
</body>
</html>
'''

def cmd(c): return f'<div class="cmd"><code>{c}</code><button type="button">Copy</button></div>'

import importlib.util
ctx = dict(WPORG=WPORG, ZIP=ZIP, SUPPORT=SUPPORT, GITHUB=GITHUB, VERSION=VERSION, SITE=SITE, cmd=cmd)
pages = []
for f in sorted(SRC.glob("*.py")):
    spec = importlib.util.spec_from_file_location(f.stem, f); m = importlib.util.module_from_spec(spec)
    m.__dict__.update(ctx); spec.loader.exec_module(m)
    out = page(m.NAME, m.TITLE, m.DESC, m.BODY, m.NAME, getattr(m, "HEAD", ""))
    (ROOT / m.NAME).write_text(out, encoding="utf-8"); pages.append(m.NAME)
today = datetime.date.today().isoformat()
urls = "".join(f"<url><loc>{SITE}/{'' if p=='index.html' else p}</loc><lastmod>{today}</lastmod></url>" for p in pages if p!="404.html")
(ROOT/"sitemap.xml").write_text(f'<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">{urls}</urlset>\n')
(ROOT/"robots.txt").write_text(f"User-agent: *\nAllow: /\nDisallow: /_build/\nSitemap: {SITE}/sitemap.xml\n")
print("built", pages)
