NAME = "privacy.html"
TITLE = "DeltaMove privacy"
DESC = "This website sets no cookies and runs no tracking. The DeltaMove plugin collects no user data and talks only to sites you connect."
BODY = f'''
<section class="band pagehead"><div class="wrap"><h1>Privacy</h1><p>Short version: no cookies, no tracking, no data collected.</p></div></section>
<section class="band"><div class="wrap doc" style="grid-template-columns:minmax(0,1fr)"><article>
<h2>This website</h2>
<p>This site is a set of static pages. It sets no cookies, runs no analytics or advertising scripts, and loads its fonts and images from its own server. The host that serves the pages may keep standard access logs, such as IP addresses and the pages requested, for security and reliability.</p>
<p>Links to WordPress.org and GitHub take you to those sites, whose own privacy policies apply.</p>
<h2>The DeltaMove plugin</h2>
<ul>
<li>DeltaMove collects no user data and sends nothing to its author or to any third-party service.</li>
<li>Push and pull talk only to the sites you connect yourself, by pasting their connection key.</li>
<li>Backups, connection keys and transfer records stay on your own sites, in <code>wp-content/uploads/deltamove-backups</code>.</li>
<li>The one exception is your choice: if you tick "Show missing media from the other site" on a pull, your visitors' browsers load missing images from that site's uploads folder until you click Stop.</li>
</ul>
<h2>Contact</h2>
<p>Questions about privacy can go to the <a href="{SUPPORT}">support forum</a> or to the author through <a href="https://tawfiq.me">tawfiq.me</a>.</p>
</article></div></section>
'''
