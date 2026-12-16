NAME = "index.html"
TITLE = "DeltaMove – WordPress migration, backup and push/pull"
DESC = "Free WordPress plugin to push or pull a whole site between local and live in one click, or move it with one backup file. Only changed files are sent, transfers resume, and every restore can be undone for 24 hours."

HERO_SVG = '''<svg viewBox="0 0 640 440" role="img" aria-label="A local laptop and a live server. Push sends the local site up, pull brings the live site down, and only changed files travel.">
<defs>
<linearGradient id="scr" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1f5d9e"/><stop offset="1" stop-color="#143e6e"/></linearGradient>
<linearGradient id="srv" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#e9f2fc"/><stop offset="1" stop-color="#c3d6ec"/></linearGradient>
</defs>
<!-- shadows -->
<ellipse cx="140" cy="372" rx="128" ry="14" fill="#04122a" opacity=".45"/>
<ellipse cx="510" cy="390" rx="100" ry="13" fill="#04122a" opacity=".45"/>
<!-- laptop -->
<rect x="38" y="150" width="204" height="138" rx="10" fill="#0a1a33" stroke="#9fc3ea" stroke-opacity=".5" stroke-width="2"/>
<rect x="48" y="160" width="184" height="118" rx="4" fill="url(#scr)"/>
<rect x="48" y="160" width="184" height="16" fill="#0e2a4f"/>
<circle cx="57" cy="168" r="3" fill="#ff7a6b"/><circle cx="67" cy="168" r="3" fill="#fcc63f"/><circle cx="77" cy="168" r="3" fill="#53d99b"/>
<rect x="88" y="164" width="92" height="8" rx="4" fill="#244d7c"/>
<text x="134" y="171.5" font-size="7" fill="#cfe6ff" text-anchor="middle" font-family="Inter,sans-serif">mysite.local</text>
<rect x="60" y="188" width="70" height="8" rx="4" fill="#cfe6ff" opacity=".9"/>
<rect x="60" y="202" width="150" height="5" rx="2.5" fill="#cfe6ff" opacity=".45"/>
<rect x="60" y="212" width="130" height="5" rx="2.5" fill="#cfe6ff" opacity=".45"/>
<rect x="60" y="228" width="72" height="38" rx="4" fill="#7cd3fb" opacity=".55"/>
<rect x="140" y="228" width="72" height="38" rx="4" fill="#cfe6ff" opacity=".25"/>
<path d="M18 290h244l-14 22H32z" fill="#b7cbe3"/>
<path d="M18 290h244l-3 4H21z" fill="#e8f1fb"/>
<rect x="118" y="292" width="44" height="4" rx="2" fill="#8ba6c6"/>
<text x="140" y="342" font-size="15" font-weight="700" fill="#ffffff" text-anchor="middle" font-family="Inter,sans-serif">Local site</text>
<text x="140" y="360" font-size="12" fill="#a9c2e2" text-anchor="middle" font-family="Inter,sans-serif">LocalWP · Docker · MAMP · XAMPP</text>
<!-- server -->
<g>
<rect x="430" y="118" width="160" height="230" rx="12" fill="url(#srv)"/>
<rect x="430" y="118" width="14" height="230" rx="6" fill="#ffffff" opacity=".55"/>
<g fill="#0f2c52">
<rect x="446" y="136" width="128" height="52" rx="6"/><rect x="446" y="200" width="128" height="52" rx="6"/><rect x="446" y="264" width="128" height="52" rx="6"/>
</g>
<g fill="#53d99b"><circle cx="460" cy="162" r="4"/><circle cx="460" cy="226" r="4"/><circle cx="460" cy="290" r="4"/></g>
<g fill="#3c679a"><rect x="474" y="158" width="84" height="7" rx="3.5"/><rect x="474" y="222" width="84" height="7" rx="3.5"/><rect x="474" y="286" width="84" height="7" rx="3.5"/></g>
<rect x="436" y="348" width="148" height="10" rx="3" fill="#8aa6c8"/>
</g>
<text x="510" y="388" font-size="15" font-weight="700" fill="#ffffff" text-anchor="middle" font-family="Inter,sans-serif" dy="28">Live site</text>
<text x="510" y="96" font-size="12" fill="#a9c2e2" text-anchor="middle" font-family="Inter,sans-serif">https://example.com</text>
<!-- push arrow -->
<path class="flow" d="M262 176 C 320 120, 370 120, 420 160" fill="none" stroke="#fcc63f" stroke-width="5" stroke-linecap="round"/>
<path d="M408 146 l16 16 -22 4" fill="none" stroke="#fcc63f" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
<text x="340" y="118" font-size="15" font-weight="800" fill="#fcc63f" text-anchor="middle" font-family="Inter,sans-serif">Push</text>
<!-- pull arrow -->
<path class="flow" d="M420 300 C 370 340, 320 340, 262 296" fill="none" stroke="#53d99b" stroke-width="5" stroke-linecap="round"/>
<path d="M276 314 l-16 -16 22 -4" fill="none" stroke="#53d99b" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
<text x="340" y="362" font-size="15" font-weight="800" fill="#53d99b" text-anchor="middle" font-family="Inter,sans-serif">Pull</text>
<!-- file chips -->
<g font-family="ui-monospace,Menlo,Consolas,monospace" font-size="10.5">
<rect x="282" y="182" width="118" height="24" rx="6" fill="#fcc63f"/><text x="292" y="198" fill="#3b2a00">style.css  changed</text>
<rect x="282" y="212" width="118" height="24" rx="6" fill="#ffffff" fill-opacity=".1" stroke="#ffffff" stroke-opacity=".25"/><text x="292" y="228" fill="#a9c2e2">photo.jpg  same</text>
<rect x="282" y="242" width="118" height="24" rx="6" fill="#ffffff" fill-opacity=".1" stroke="#ffffff" stroke-opacity=".25"/><text x="292" y="258" fill="#a9c2e2">plugin.php same</text>
</g>
<text x="341" y="282" font-size="11" fill="#cfe0f5" text-anchor="middle" font-family="Inter,sans-serif">Only what changed is sent</text>
</svg>'''

def icon(path, color="currentColor"):
    return f'<svg viewBox="0 0 44 44" aria-hidden="true"><rect width="44" height="44" rx="11" fill="{color}" opacity=".13"/><g fill="none" stroke="{color}" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">{path}</g></svg>'

FEATS = [
 ("Push and pull in one click", "Connect two sites once with a key, then copy one over the other. No downloads, no uploads, no upload size limit.", '<path d="M12 17h18l-4-4M32 27H14l4 4"/>'),
 ("Only changed files travel", "After the first transfer, files that are the same on both sites are skipped, so pushing a multi-GB site again takes a fraction of the time.", '<path d="M22 11l11 20H11z"/>'),
 ("Built for big sites", "Work runs in short resumable steps and uploads go in pieces, so PHP time limits and upload limits never get in the way.", '<rect x="12" y="12" width="20" height="7" rx="2"/><rect x="12" y="25" width="20" height="7" rx="2"/>'),
 ("Undo for 24 hours", "After a restore, push or pull, the replaced database and files are kept for a day. One click puts the site back.", '<path d="M15 18h12a6 6 0 010 12h-6M15 18l4-4M15 18l4 4"/>'),
 ("Checked before it changes anything", "Every piece of a backup has its own checksum, and the whole file is verified first. A damaged backup is refused, never half-restored.", '<path d="M22 11l9 4v7c0 6-4 9-9 11-5-2-9-5-9-11v-7z"/><path d="M18 22l3 3 5-6"/>'),
 ("Move only what you need", "Pick the database, media, plugins, themes or other files, and list anything to skip. Pull just the live database, or push only your theme.", '<path d="M13 15h18M13 22h12M13 29h7"/>'),
]

GAL = [
 ("screenshot-1", "Back up the site, upload a backup, and choose what to include."),
 ("screenshot-2", "Connect a live site with its key, then push or pull with one click."),
 ("screenshot-3", "Progress while pushing a site to another server."),
 ("screenshot-4", "A transfer paused by a lost connection can be resumed or cleaned up."),
 ("screenshot-5", "A finished push, with a link to the other site and how to undo it."),
]

FAQ = [
 ("Is there a size limit or a paid version?", "No. DeltaMove works in short steps and sends files in pieces, so sites of many gigabytes move the same way as small ones. There is no paid version and no feature is held back."),
 ("Do both sites need DeltaMove?", "Yes. Install it on the site you copy from and the site you copy to. For push and pull, the live site shows a connection key that you paste into your local site."),
 ("My local site isn't reachable from the internet. Can I still push?", "Yes. The local site always starts the transfer, so it works from behind a home router or a local-only address. No tunnel is needed."),
 ("What isn't included in a backup?", "wp-config.php and WordPress core files, which the destination keeps. Also caches, other backup plugins' archives, <code>.git</code> and <code>node_modules</code> folders, files hosts add themselves, and DeltaMove itself. You can add your own under Skip files."),
 ("What happens if my internet drops mid-transfer?", "DeltaMove keeps trying for 5 minutes with a countdown. If the connection comes back, the transfer carries on. If not, it pauses with nothing on the site being replaced changed yet, and you can Resume or Clean up later."),
 ("Does DeltaMove send data anywhere?", "Only to sites you connect yourself. Nothing goes to any third-party service and the plugin collects no user data."),
 ("Does it support multisite or SQLite?", "Not yet. DeltaMove works with single-site installs on MySQL or MariaDB, which nearly every host uses. On SQLite it says so and keeps backups, push and pull off."),
 ("Does it make scheduled backups?", "Not yet. Backups are made when you click Create backup or run <code>wp deltamove export</code>, which you can schedule with your host's cron jobs."),
]

TESTED = [("WooCommerce","11.3"),("Elementor","4.4"),("Yoast SEO","28.9"),("Advanced Custom Fields","6.8"),("Gutenberg","24.5"),("Redirection","5.10"),("WP Super Cache","3.1"),("Two Factor","0.17"),("Akismet","5.7"),("Twenty Twenty-Five",""),("Twenty Twenty-Four",""),("Twenty Twenty-Three","")]

HEAD = f'''<script type="application/ld+json">{{"@context":"https://schema.org","@type":"SoftwareApplication","name":"DeltaMove – Migration, Backup & Push/Pull","applicationCategory":"DeveloperApplication","operatingSystem":"WordPress 5.6 or later, PHP 7.4 or later","softwareVersion":"{VERSION}","license":"https://www.gnu.org/licenses/gpl-2.0.html","downloadUrl":"{ZIP}","url":"{SITE}/","offers":{{"@type":"Offer","price":"0","priceCurrency":"USD"}},"author":{{"@type":"Person","name":"Tawfiqur Rahman","url":"https://tawfiq.me"}}}}</script>
'''

BODY = f'''
<section class="hero band"><div class="wrap">
<div>
<h1>Move WordPress sites between local and live in one click</h1>
<p class="lead">DeltaMove pushes or pulls a whole site, database and wp-content, between your local setup and a live server. Only changed files are sent, a dropped connection pauses instead of breaking, and any restore can be undone for a day.</p>
<div class="cta"><a class="btn primary" href="{WPORG}">Get it on WordPress.org</a><a class="btn ghost" href="#how">See how it works</a></div>
<ul class="facts"><li>Free, no paid version</li><li>No size limit</li><li>Open source, GPL</li></ul>
</div>
{HERO_SVG}
</div></section>

<section class="band" id="features"><div class="wrap">
<h2>Everything a site move needs, nothing to buy</h2>
<p class="lead">A complete migration and backup plugin for local development with LocalWP, Docker, MAMP, XAMPP or WAMP, and for copying one live site over another.</p>
<div class="grid3">{"".join(f'<div class="feat">{icon(p)}<h3>{t}</h3><p>{d}</p></div>' for t,d,p in FEATS)}</div>
</div></section>

<section class="band alt" id="delta"><div class="wrap grid2">
<div>
<h2>Send only what changed</h2>
<p class="lead">Before a push or pull, the receiving site sends a short fingerprint of each file it has, made from its path, size and modification date. Matching files are left out.</p>
<p>DeltaMove keeps the original modification date on every file it copies, so a file only counts as changed when it was really edited. Files that exist only on the receiving site are left alone. The database is always sent in full, and you can untick "Send only files that changed" to send everything.</p>
<div class="bars" aria-label="Illustration, not a measurement">
<div class="bar"><span>First push: every file</span><i><b style="width:100%"></b></i></div>
<div class="bar"><span>Next push after editing a theme: only the edited files, plus the database</span><i><b style="width:12%;background:var(--push)"></b></i></div>
</div>
<p style="font-size:14px;color:var(--mute);margin-top:10px">Illustration. The saving depends on how much changed.</p>
</div>
<ul class="files" aria-label="Example of files on a push">
<li><span class="p">File</span><span>On push</span></li>
<li><span class="p">themes/mytheme/style.css</span><span class="s send">Sent, edited</span></li>
<li><span class="p">themes/mytheme/footer.php</span><span class="s send">Sent, edited</span></li>
<li><span class="p">uploads/2026/11/hero.jpg</span><span class="s same">Skipped, same</span></li>
<li><span class="p">plugins/woocommerce/…</span><span class="s same">Skipped, same</span></li>
<li><span class="p">uploads/2025/ (4,812 files)</span><span class="s same">Skipped, same</span></li>
<li><span class="p">Database</span><span class="s send">Always sent</span></li>
</ul>
</div></section>

<section class="band" id="how"><div class="wrap">
<h2>Push and pull in four steps</h2>
<p class="lead">Connect once, then copy in either direction whenever you like. Two live sites can push to and pull from each other the same way, for example to copy staging over production.</p>
<ol class="steps">
<li><h3>Install on both sites</h3><p>Add DeltaMove to your local site and your live site from Plugins, Add New.</p></li>
<li><h3>Copy the live key</h3><p>On the live site, open DeltaMove and copy the key under This site's connection key.</p></li>
<li><h3>Connect from local</h3><p>On the local site, paste it under Connect a site. The key never travels; every request is signed with it.</p></li>
<li><h3>Push or pull</h3><p>Push replaces the live site with your local one. Pull does the reverse. Undo is one click for a day.</p></li>
</ol>
<div class="gal" id="gal" tabindex="0" aria-label="Screenshots">
{"".join(f'<figure><img src="assets/img/{f}.webp" width="1280" height="860" loading="lazy" alt="DeltaMove admin screen: {c}"><figcaption>{c}</figcaption></figure>' for f,c in GAL)}
</div>
<div class="galnav"><button type="button" id="prev" aria-label="Previous screenshot">‹</button><button type="button" id="next" aria-label="Next screenshot">›</button></div>
</div></section>

<section class="band alt" id="reliable"><div class="wrap grid2" style="align-items:start">
<div>
<h2>Your live site keeps running until the very end</h2>
<p class="lead">The new database is built in temporary tables and new files wait in a holding folder. Both are switched in together, and if putting files in place fails, the old ones go back.</p>
</div>
<ul class="checks">
<li>Free disk space and the PHP and WordPress versions of both sites are checked before anything changes.</li>
<li>Old addresses and server paths are replaced everywhere, including serialized and JSON data, without breaking it. <code>example.com</code> never changes <code>example.com.au</code>.</li>
<li>Elementor, Divi and Beaver Builder CSS and page caches such as WP Rocket, LiteSpeed and W3 Total Cache are cleared after a restore.</li>
<li>A live site that allows search engines keeps allowing them, even when the copy came from a local site that hides from them.</li>
<li>Different table prefixes and MySQL 8 versus MariaDB collations are handled.</li>
<li>Only one restore, push or pull runs at a time, so two can never overwrite each other.</li>
<li>Requests between sites are signed, expire after ten minutes and can't be replayed. Live sites must use https.</li>
</ul>
</div></section>

<section class="band" id="tested"><div class="wrap">
<h2>Tested with the plugins and hosts you use</h2>
<p class="lead">Each was moved with a backup and restore, a push and a pull between two sites at different addresses, then an undo, and checked on the receiving site.</p>
<ul class="chips">{"".join(f'<li>{n}{f"<small>{v}</small>" if v else ""}</li>' for n,v in TESTED)}</ul>
<p style="margin-top:24px;color:var(--mute)">WordPress 7.1 on PHP 8.3 with MariaDB 10.11, plus WP Engine and Hostinger Cloud hosting. Requires WordPress 5.6+, PHP 7.4+ and MySQL or MariaDB.</p>
</div></section>

<section class="band alt" id="cli"><div class="wrap grid2">
<div>
<h2>Also on the command line</h2>
<p class="lead">Every action has a WP-CLI command, so you can script backups with cron or push from a deploy step.</p>
<p><a href="docs.html#cli">See all commands</a></p>
</div>
<div>
{cmd("wp deltamove export --only=database,media")}
{cmd("wp deltamove push https://example.com")}
{cmd("wp deltamove pull https://example.com")}
{cmd("wp deltamove undo")}
</div>
</div></section>

<section class="band" id="faq"><div class="wrap" style="max-width:860px">
<h2>Questions</h2>
{"".join(f'<details><summary>{q}</summary><div><p>{a}</p></div></details>' for q,a in FAQ)}
<p style="margin-top:24px">More answers in the <a href="docs.html#troubleshooting">troubleshooting guide</a>.</p>
</div></section>

<section class="band ctaband"><div class="wrap">
<h2>Move your next site with DeltaMove</h2>
<p>Free on WordPress.org. Install it on both sites and you're ready.</p>
<div class="cta"><a class="btn primary" href="{WPORG}">Get DeltaMove free</a><a class="btn ghost" href="{GITHUB}">View the source</a></div>
</div></section>

<script>{{const g=document.getElementById('gal');const step=d=>{{const f=g.querySelector('figure');g.scrollBy({{left:d*(f.offsetWidth+20),behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'}})}};document.getElementById('prev').addEventListener('click',()=>step(-1));document.getElementById('next').addEventListener('click',()=>step(1));g.addEventListener('keydown',e=>{{if(e.key==='ArrowRight'){{e.preventDefault();step(1)}}if(e.key==='ArrowLeft'){{e.preventDefault();step(-1)}}}})}}</script>
'''
