NAME = "docs.html"
TITLE = "DeltaMove documentation"
DESC = "How to back up, restore, push and pull WordPress sites with DeltaMove: setup, choosing parts, undo, media from the live site, WP-CLI commands and troubleshooting."
TOC = [("start","Requirements"),("backup","Backup and restore"),("pushpull","Push and pull"),("parts","Choose what to move"),("undo","Undo"),("media","Media from the live site"),("storage","Storage and disk space"),("security","Security"),("cli","Command line"),("troubleshooting","Troubleshooting"),("movekit","Coming from MoveKit")]
CLI = [
 ("wp deltamove export","Create a backup. Add <code>--only=database,media</code> for some parts and <code>--exclude=\"*.zip,uploads/2019\"</code> to skip files."),
 ("wp deltamove import &lt;file&gt;","Restore a backup, by path or by the name of one in the backups folder. <code>--yes</code> skips the confirmation."),
 ("wp deltamove verify &lt;file&gt;","Check a backup without restoring it."),
 ("wp deltamove list","List backups."),
 ("wp deltamove undo","Undo the last restore, push or pull into this site. <code>--discard</code> keeps the change and frees the space."),
 ("wp deltamove key","Show this site's connection key. <code>--regenerate</code> makes a new one and disconnects sites using the old key."),
 ("wp deltamove connect &lt;key&gt;","Connect another site using its key."),
 ("wp deltamove sites","List connected sites."),
 ("wp deltamove push &lt;site&gt;","Replace a connected site (id or address) with this one. Takes <code>--only</code>, <code>--exclude</code>, <code>--all-files</code> and <code>--yes</code>."),
 ("wp deltamove pull &lt;site&gt;","Replace this site with a connected site. Also takes <code>--remote-media</code> to show left-out media from the other site."),
 ("wp deltamove resume &lt;job&gt;","Continue a push or pull paused by a lost connection."),
 ("wp deltamove discard &lt;job&gt;","Abandon a paused transfer and remove its unfinished work from both sites."),
]
TS = [
 ("Push or pull says the connection key was not accepted", "<p>The message ends with the reason. <strong>signature mismatch</strong> means the key was regenerated on the other site or DeltaMove was reinstalled there: copy the current key and connect again. <strong>request received twice</strong> means a cache in front of the other site answered with an earlier reply: make sure both sites run the same DeltaMove version and ask the host to turn off caching for <code>/wp-json/deltamove/</code>. If it says the signature was removed, ask the host to let requests to <code>/wp-json/deltamove/</code> through unchanged.</p>"),
 ("Connecting says a firewall blocked the request", "<p>A firewall in front of the other site refused the request before WordPress saw it. On Hostinger, open Websites, then Dashboard, Performance, CDN, Manage, and on the Security tab set the level to Medium or Low, or disable the CDN while you transfer. On other hosts, allow requests to <code>/wp-json/deltamove/</code>.</p><p>Security plugins that turn off the REST API for visitors (Wordfence, iThemes, All In One WP Security, Disable REST API and others) don't stop DeltaMove: its site-to-site requests carry their own proof and are let through, while the rest of the REST API stays off.</p>"),
 ("Connecting says the other site does not use https", "<p>Push and pull carry your whole site, so live sites must use https. Turn on SSL for that site (most hosts offer a free certificate), then copy its key again. Local addresses such as .local, .test, localhost and private network addresses may use plain http.</p>"),
 ("The other site uses a self-signed certificate", "<p>Certificates of local addresses are not checked. To skip the check for another site too, add this on the site that starts the transfer:</p>" + '<div class="cmd"><code>add_filter( \'deltamove_sslverify\', \'__return_false\' );</code><button type="button">Copy</button></div>'),
 ("The download finished but the file is smaller than the backup", "<p>Some hosts stop a long request without telling the browser. In Chrome, Edge or Opera, use the Download button: it saves in small pieces and checks the size. Elsewhere, use Copy link with a download manager, or copy the file from <code>wp-content/uploads/deltamove-backups</code> over SFTP. A restore refuses a cut-off file.</p>"),
 ("My download manager only saves a file called admin.php", "<p>The Download button needs you to be logged in, and a download manager isn't. Use Copy link next to the backup: the link works without a login for one hour, so keep it to yourself. Making a new connection key cancels all links.</p>"),
 ("The internet dropped during a push or pull", "<p>DeltaMove keeps trying for 5 minutes with a countdown, then pauses. Nothing on the site being replaced has changed yet. The DeltaMove screen offers Resume and Clean up, even after a reload, or use <code>wp deltamove resume</code> and <code>wp deltamove discard</code>.</p>"),
]
toc = "".join(f'<a href="#{i}">{t}</a>' for i,t in TOC)
BODY = f'''
<section class="band pagehead"><div class="wrap"><h1>Documentation</h1><p>The reference for DeltaMove {VERSION}: requirements, settings, every command, storage, security and fixes. New to DeltaMove? Start with the <a style="color:#8fd3ff" href="tutorial.html">step-by-step tutorial</a>.</p></div></section>
<section class="band"><div class="wrap doc">
<aside aria-label="On this page">{toc}</aside>
<article>
<h2 id="start">Requirements</h2>
<ul><li>WordPress 5.6 or later, PHP 7.4 or later (64-bit).</li><li>A MySQL or MariaDB database. SQLite, as on WordPress Playground, isn't supported.</li><li>Single-site installs. Multisite isn't supported yet.</li><li>DeltaMove installed on both sites. Install it from <a href="{WPORG}">WordPress.org</a> or search for DeltaMove under Plugins, Add New.</li></ul>

<h2 id="backup">Backup and restore</h2>
<p class="note tip">Step by step with a video: <a href="tutorial.html#backup">Tutorial, 3. Move a site with a backup file</a>.</p>
<p>A backup is one <code>.deltamove</code> file holding the database and wp-content. Every piece carries a checksum, and the whole file is verified before a restore changes anything. Uploads go in pieces, so the server's upload limit doesn't matter. wp-config.php and WordPress core files on the destination are kept, and after a restore you log in with the username and password of the site the backup came from.</p>

<h2 id="pushpull">Push and pull</h2>
<p class="note tip">Step by step with videos: <a href="tutorial.html#connect">connect the sites</a>, <a href="tutorial.html#pull">pull</a>, <a href="tutorial.html#push">push</a> and <a href="tutorial.html#livelive">live to live</a>.</p>
<ul><li><strong>Push</strong> replaces the connected site with this one. <strong>Pull</strong> replaces this site with the connected one. Each site keeps its own address.</li><li>The site that starts the transfer, usually your local site, holds the other site's connection key. It always starts the transfer, so it works from behind a home router. Two live sites connect the same way.</li><li>With "Send only files that changed" ticked (the default), the receiving site sends a fingerprint of each file made from its path, size and modification date, and matching files are skipped. Untick it, or use <code>--all-files</code>, to send everything. The database is always sent in full.</li><li>The temporary backups are deleted from both sites as soon as a transfer finishes. The replaced site keeps what it replaced for a day, for undo.</li><li><strong>Live shop or forum?</strong> A push replaces the whole database on the live site, so orders, customers and comments that arrived on the live site after your last pull are replaced by your local copy. To keep them, pull right before you push and put the shop in maintenance mode for those few minutes, or untick Database under What to include and push only your themes, plugins and other files. Undo puts the live site back exactly as it was before the push for 24 hours, but it doesn't merge orders from both sites.</li><li>If the connection drops, DeltaMove retries for 5 minutes, then pauses. See <a href="tutorial.html#paused">When the connection drops</a>.</li></ul>

<h2 id="parts">Choose what to move</h2>
<p class="note tip">Walkthrough with a video: <a href="tutorial.html#parts">Tutorial, 7. Move only some parts</a>.</p>
<p>Before a backup, push or pull, choose the database, media, plugins, themes and other wp-content files. A restore replaces only what the backup includes, and if the database is left out, everyone stays logged in.</p>
<p>Under Skip files, list files and folders to leave out, such as <code>*.zip</code> or <code>uploads/2019</code>. Caches, other backup plugins' archives, <code>.git</code> and <code>node_modules</code> folders, the object-cache.php and advanced-cache.php drop-ins, must-use plugins and files hosts add themselves are always left out.</p>
<p>Every table starting with the site's table prefix is included, with its serialized and JSON data. Tables of another WordPress site in the same database are left out, tables that exist only on the site being replaced are kept, and database views, triggers and stored routines aren't included.</p>

<h2 id="undo">Undo</h2>
<p>The replaced database and files are kept for a day after a restore, push or pull. Undo puts them back, from the DeltaMove screen of the site that was replaced or with <code>wp deltamove undo</code>. Keep the restore, or <code>--discard</code>, frees the space sooner. Video: <a href="tutorial.html#undo">Tutorial, 8. Undo</a>.</p>

<h2 id="media">Media from the live site</h2>
<p>A 20 GB uploads folder doesn't need copying just to work on a theme. Tick "Show missing media from the other site", then pull without Media. When a page asks for an upload that isn't on your local site, its address points at the live site instead. Files that exist locally are used as before, and nothing is written to disk. It's off unless you tick it; stop it any time from the notice on the DeltaMove screen. Video: <a href="tutorial.html#pull">Tutorial, 5. Pull the live site</a>.</p>

<h2 id="storage">Storage and disk space</h2>
<p>Backups live in <code>wp-content/uploads/deltamove-backups</code>, which DeltaMove leaves out of every backup and restore. The folder is protected from web access on Apache and IIS, and file names contain a random part so they can't be guessed on nginx.</p>
<p>Plan for free space of about twice the size of what you move: a restore needs the backup plus a second copy of the files while they wait in a holding folder. DeltaMove checks this before it starts.</p>
<p>Deleting the plugin keeps your backups. To delete them too, add this to wp-config.php first:</p>
{cmd("define( 'DELTAMOVE_DELETE_BACKUPS_ON_UNINSTALL', true );")}

<h2 id="security">Security</h2>
<ul><li>Treat a connection key like a password: anyone with it can replace or copy the site. If it leaks, click Regenerate key and reconnect your other sites.</li><li>The key itself never travels. Requests are signed with it, expire after ten minutes and can't be replayed.</li><li>Only restore backups and connect to sites you trust. A backup contains code and database content, just like installing a plugin from that person.</li><li>DeltaMove talks only to sites you connect and makes no other external requests.</li></ul>

<h2 id="cli">Command line</h2>
<p>Every action is available through WP-CLI. For examples and scheduled backups with cron, see <a href="tutorial.html#cli">Tutorial, 11. Use WP-CLI</a> and <a href="tutorial.html#recipes">Everyday recipes</a>.</p>
{"".join(f'{cmd(c)}<p>{d}</p>' for c,d in CLI)}

<h2 id="troubleshooting">Troubleshooting</h2>
{"".join(f'<details><summary>{q}</summary><div>{a}</div></details>' for q,a in TS)}

<h2 id="movekit">Coming from MoveKit</h2>
<p>Test versions of DeltaMove were called MoveKit. Deactivate and delete MoveKit, then install and activate DeltaMove. It moves MoveKit's backups, connections and settings over the first time it runs, still restores <code>.movekit</code> files and accepts older keys. Install DeltaMove on both sites before the next push or pull.</p>
<p>Still stuck? Ask in the <a href="{SUPPORT}">support forum</a> or <a href="{GITHUB}/issues">open an issue on GitHub</a>.</p>
</article>
</div></section>
'''
