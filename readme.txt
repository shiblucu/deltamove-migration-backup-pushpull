=== DeltaMove – Migration, Backup & Push/Pull ===
Contributors: shiblucu
Tags: migration, backup, restore, clone, move
Requires at least: 5.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Push or pull a whole WordPress site between local and live in one click, or use one backup file. Only changed files are sent. Resumable, 24-hour undo.

== Description ==

DeltaMove moves a complete WordPress site, database and wp-content, between a local development setup (LocalWP, Docker, MAMP, XAMPP, WAMP and similar) and a live server, in either direction, or between two live sites. Use a backup file you download and upload, or push and pull straight between sites.

Website, step-by-step tutorial with videos, and documentation: [deltamove.tawfiq.me](https://deltamove.tawfiq.me/).

What sets it apart from other migration and backup plugins:

* **Push and pull in one click.** Connect two sites once with a key, then copy one over the other. No downloads, no uploads, no upload size limit.
* **Only what changed is sent.** After the first transfer, files that are already the same on both sites are skipped, so repeat transfers of a multi-GB site are fast.
* **Built for large sites.** Everything runs in short resumable steps, uploads go in pieces, and a dropped connection pauses the transfer instead of breaking it.
* **Undo for 24 hours.** After a restore, push or pull the replaced database and files are kept, and one click puts the site back.
* **Checked before it changes anything.** Backups carry checksums and are verified before a restore starts.

There is no size limit and nothing to buy: every feature is in this plugin.

= Push and pull =

Connect two sites once, then copy one over the other with a single click, without downloading or uploading files yourself.

* The live site shows a connection key. Paste it into DeltaMove on your local site to connect them.
* Push replaces the live site with your local site. Pull replaces your local site with the live one.
* Only files that changed are sent. Files that are already the same on both sites are left out, so after the first transfer a push or pull of a multi-GB site takes a fraction of the time. Untick "Send only files that changed" to send everything.
* The local site always starts the transfer, so it works from behind a home router or a local-only address.
* Two live sites can push to and pull from each other the same way, for example to copy a staging site over production.
* Every request is signed with the key, which itself never travels over the network. Signed requests expire after ten minutes and cannot be replayed.
* Transfers go in pieces. If the connection drops, DeltaMove keeps trying for 5 minutes with a countdown, then carries on from where it stopped.
* If the connection stays down, the transfer pauses. Resume it later, or click Clean up to remove its unfinished files and database tables from both sites.
* The site being replaced keeps running unchanged until the very end: the new database is built in temporary tables, new files wait in a holding folder, and both are switched in together.

= Skip your media library on local sites =

Pull without Media and, if you tick "Show missing media from the other site" first, DeltaMove shows the live site's images on your local site, straight from the live site. It is off unless you tick it. Nothing is downloaded, so a 20 GB uploads folder never has to be copied just to develop a theme. Missing files only: anything that exists locally is used as before. Stop it any time from the notice at the top of the DeltaMove screen.

= Move only what you need =

Choose what to include before a backup, push or pull: the database, media, plugins, themes, and other wp-content files. For example, pull just the live database to your local site, or push only your theme. A restore replaces only what the backup includes, and if the database is left out, everyone stays logged in.

Under Skip files, list files and folders to leave out, such as `*.zip` or `uploads/2019`. Caches, other backup plugins' archives, `.git` and `node_modules` folders are always left out.

= Built for reliability =

* Every piece of a backup carries its own checksum. The whole file is verified before a restore changes anything, so a damaged or cut-off backup is refused instead of half-restored.
* Before a restore starts, DeltaMove checks the free disk space and compares the PHP and WordPress versions of both sites.
* The restored database is built in temporary tables and restored files wait in a holding folder, so the site keeps running unchanged while the restore works. Both are switched in at the end. If putting the files in place fails, the replaced files are put back.
* Undo restore: for a day after a restore, push or pull, the replaced database and files are kept, and one click puts the site back as it was.
* Only one restore, push or pull runs at a time, so two can never overwrite each other.
* Work happens in short steps, so large sites never hit PHP time limits, and an interrupted backup or restore carries on where it stopped.
* Uploads are sent in pieces, so the server's upload size limit does not matter.

= Moves sites properly =

* Replaces the old site address and server paths everywhere in the database, including inside serialized and JSON data, without breaking it. Only whole addresses are replaced, so `example.com` never changes `example.com.au`.
* Clears page builder CSS (Elementor, Divi, Beaver Builder) and page caches (WP Rocket, LiteSpeed, W3 Total Cache and others) after a restore, so the site doesn't show old addresses.
* A live site that allows search engines keeps allowing them, even when the copy came from a local site that discourages them.
* Handles different table prefixes, and database collation differences between MySQL 8 and MariaDB.
* Keeps the destination's wp-config.php and WordPress core files.

= Also available from the command line =

* `wp deltamove export` creates a backup (add `--only=database,media` to include only some parts, and `--exclude="*.zip,uploads/2019"` to skip files; push and pull take both too)
* `wp deltamove import <file>` restores one
* `wp deltamove undo` undoes the last restore, push or pull into this site (`--discard` keeps it and frees the space)
* `wp deltamove verify <file>` checks a backup without restoring it
* `wp deltamove list` lists backups
* `wp deltamove key` shows this site's connection key (`--regenerate` makes a new one)
* `wp deltamove connect <key>` connects another site, and `wp deltamove sites` lists connected sites
* `wp deltamove push <site>` and `wp deltamove pull <site>` copy this site to a connected site, or the connected site to this one (`--all-files` sends files that are already the same too)

= Tested with =

Each of these was moved with a backup and restore, a push and a pull between two sites at different addresses, then an undo. Pages, links and settings were checked on the receiving site.

* Plugins: WooCommerce 11.3 (products, orders and the order tables), Elementor 4.4 (page content and its generated CSS), Yoast SEO 28.9 (titles and its indexables table), Advanced Custom Fields 6.8, Gutenberg 24.5, Redirection 5.10, WP Super Cache 3.1, Two Factor 0.17 and Akismet 5.7.
* Themes: Twenty Twenty-Five, Twenty Twenty-Four and Twenty Twenty-Three.
* WordPress 7.2 and 7.1 on PHP 8.3 with MariaDB, plus WP Engine and Hostinger Cloud hosting.

== Installation ==

1. Install DeltaMove on both sites: the one you are copying from and the one you are copying to.
2. On the source site, open DeltaMove in the admin menu and click Create backup, then Download.
3. On the destination site, open DeltaMove, click Choose file and upload the backup.
4. Click Restore. When it finishes, log in with the username and password from the source site.

To push and pull instead:

1. Install DeltaMove on both sites.
2. On the live site, open DeltaMove and copy the key under This site's connection key.
3. On the local site, open DeltaMove, paste it under Connect a site and click Connect.
4. Click Push or Pull next to the connected site.

== Frequently Asked Questions ==

= Is there a tutorial? =

Yes. The [DeltaMove tutorial](https://deltamove.tawfiq.me/tutorial.html) walks through every task with a short video: backup and restore, connecting a local and a live site, pull, push, undo and more. The [documentation](https://deltamove.tawfiq.me/docs.html) lists every setting and command.

= I run a WooCommerce store. What happens to new orders during a push? =

A push replaces the whole database on the live site, so orders, customers and comments that arrived on the live site after your last pull are replaced by your local copy. To keep them, pull right before you push and put the shop in maintenance mode for those few minutes, or untick Database under What to include and push only your themes, plugins and other files. Undo puts the live site back exactly as it was before the push for 24 hours, but it doesn't merge orders from both sites.

= Does DeltaMove change links to the new address, or add redirects? =

It changes links. Every copy of the old site address in the database, including inside serialized and JSON data, is replaced with the new one, so `staging.example.com` becomes `example.com` everywhere. It does not create redirects. Redirect rules made with a plugin such as Redirection are in the database, so they move with it.

= What should I check after moving a site to its live domain? =

DeltaMove replaces the addresses in the database and clears page builder CSS and the caches of common caching plugins. Caches outside WordPress are not cleared: purge your host's page cache and your CDN, such as Cloudflare, by hand. Then open a few pages, test a form, and on a shop, test one checkout.

= Can I move only the database, or only my theme? =

Yes. Under What to include, tick only the parts you want: database, media, plugins, themes or other files. For example, pull only the database to get the live content on your local site, or push only themes and plugins to publish code changes without touching the live site's orders, comments and users.

= What is not included in a backup? =

wp-config.php and WordPress core files, which the destination keeps. Also cache and upgrade folders, the object-cache.php and advanced-cache.php drop-ins, other backup plugins' archive folders, `.git` and `node_modules` folders, must-use plugins and files that hosts add themselves (such as WP Engine's mysql.sql and Kinsta's must-use plugin), and DeltaMove itself. You can add your own under Skip files.

= Is there a size limit or a paid version? =

No. DeltaMove works in short steps and sends files in pieces, so sites of many gigabytes move the same way as small ones. There is no paid version and no feature is held back.

= Can I undo a restore? =

Yes, for a day. After a restore or a pull, the DeltaMove screen shows Undo restore, which puts back the database and files the site had before. After a push, the Undo button is on the DeltaMove screen of the site you pushed to. Click Keep the restore to free the space sooner. From the command line, use `wp deltamove undo`.

= Does a push or pull leave files behind? =

The temporary backups are deleted from both sites as soon as a push or pull finishes. The site that was replaced keeps what it replaced for a day, so the transfer can be undone, and DeltaMove then deletes it on its own, along with a few small progress records. Click Keep the restore to free the space sooner. Only backups you create yourself stay until you delete them.

= Does DeltaMove make scheduled backups? =

Not yet. Backups are made when you click Create backup or run `wp deltamove export`, which you can schedule with your host's cron jobs.

= Where are backups stored? =

In DeltaMove's own folder inside the uploads folder, named after the plugin (usually wp-content/uploads/deltamove-migration-backup-pushpull). DeltaMove leaves it out of every backup and restore. A folder of its own keeps backups, connection settings and unfinished transfers out of the media library and out of the database, so a restore never overwrites them and they are easy to find and delete. The folder is protected from direct web access on Apache and IIS, and backup file names contain a random part so they cannot be guessed on nginx.

= Which tables and data are included? =

Every table that starts with this site's table prefix, including the tables of plugins such as WooCommerce, Yoast SEO, WPML and Elementor, and their serialized and JSON data. Tables of another WordPress site in the same database are left out. Tables that exist only on the site being replaced are kept, not deleted. Database views, triggers and stored routines are not included.

= Does it support multisite? =

Not yet. Single-site installs only.

= Does it work with SQLite? =

No. DeltaMove copies MySQL and MariaDB databases, which nearly every host uses. On a site that runs on SQLite, such as WordPress Playground, the DeltaMove screen says so and backups, push and pull stay off.

= What happens to my backups if I delete the plugin? =

They are kept. To delete them along with the plugin, add `define( 'DELTAMOVE_DELETE_BACKUPS_ON_UNINSTALL', true );` to wp-config.php before deleting it.

= Does DeltaMove send data anywhere? =

Only to sites you connect yourself. Push and pull talk directly to the other site whose key you pasted; nothing goes to any third-party service, DeltaMove collects no user data, and it makes no other external requests. The one exception is a choice you make: if you tick "Show missing media from the other site" on a pull, your visitors' browsers load missing images from that site's uploads folder until you click Stop.

= Where is the source code? =

Everything in the plugin is readable source with no build step. The development repository is at https://github.com/shiblucu/deltamove-migration-backup-pushpull, where you can also report issues.

= Is the connection key safe to share? =

Treat it like a password: anyone with the key can replace or copy the site. It is stored in a protected file in the backups folder, not in the database. If it leaks, click Regenerate key, then paste the new key into the sites you connect from.

= Push or pull says the connection key was not accepted =

The message ends with the reason. "signature mismatch" means the key was regenerated on the other site, or DeltaMove was reinstalled there: copy the current key from the other site and connect again. "request received twice" means a cache in front of the other site answered with an earlier reply; make sure both sites run the same DeltaMove version, and ask the host to turn off caching for /wp-json/deltamove/. If the message says the signature was removed, ask the host to let requests to /wp-json/deltamove/ through unchanged.

= Connecting says a firewall blocked the request =

A firewall in front of the other site refused DeltaMove's request before WordPress saw it. On Hostinger, open Websites, then Dashboard, Performance, CDN, Manage, and on the Security tab set the security level to Medium or Low, or disable the CDN while you transfer. On other hosts, allow requests to /wp-json/deltamove/ in the firewall or security plugin.

DeltaMove already avoids what firewalls usually block. Pieces of a backup are sent compressed, so they don't look like code, file patterns are sent encoded, and deletes are sent as ordinary POST requests. Security plugins that turn off the REST API for visitors (Wordfence, iThemes, All In One WP Security, Disable REST API and others) don't stop DeltaMove: its site-to-site requests, restore steps and temporary download links carry their own proof and are let through. Everything else in the REST API stays off.

= I used a test version called MoveKit. What do I do? =

Deactivate and delete MoveKit, then install and activate DeltaMove. DeltaMove moves MoveKit's backups, connections and settings to its own names the first time it runs, and it can still restore .movekit backup files and accept older connection keys. Install DeltaMove on both sites before the next push or pull.

= What happens if my internet drops in the middle of a push or pull? =

DeltaMove keeps trying for 5 minutes and shows a countdown. If the connection comes back, the transfer continues from where it stopped. If not, it pauses, and nothing on the site being replaced has been changed yet. The DeltaMove screen then offers Resume and Clean up, even after a reload. Clean up deletes the unfinished backup files and temporary database tables on both sites. From the command line, use `wp deltamove resume <job>` or `wp deltamove discard <job>`.

= How does DeltaMove show media without copying it? =

After a pull that leaves out Media, DeltaMove remembers the other site's uploads address. When a page asks for an uploaded file that is not on this site, the address in the page is changed to point at the other site. Files that exist locally are never changed, and nothing is written to disk. It only affects pages, not the files on disk, so a backup or push of this site still contains only what is really here.

= The download finished but the file is smaller than the backup =

Some hosts stop a long request without telling the browser. In Chrome, Edge or Opera, use the Download button: it saves in small pieces and checks the size. In other browsers, use "Copy link" with a download manager, or copy the file from wp-content/uploads/deltamove-migration-backup-pushpull with SFTP. A restore refuses a cut-off file and says so.

= My download manager only saves a file called admin.php =

The normal Download button needs you to be logged in, and a download manager is not. Use "Copy link" next to the backup instead. The link works without a login for one hour, so share it only with yourself. Making a new connection key cancels all links.

= Is it safe to restore a backup someone sent me? =

Only restore backups and connect to sites you trust. A backup can contain code (plugins, themes) and database content, and restoring it replaces both, just as installing a plugin from that person would. The same goes for a connection key: anyone who has it can replace or copy your site, so share it only with yourself.

= How does DeltaMove know which files changed? =

Before a push or pull, the receiving site sends a short fingerprint of each file it has, made from the file's path, size and modification date. The sending site leaves out every file whose fingerprint matches. DeltaMove keeps the original modification date on every file it copies, so a file changes its fingerprint only when it is edited on one of the sites. Files that exist only on the receiving site are left alone, as before. The database is always sent in full.

= How much free disk space do I need? =

A restore needs room for the backup file plus a second copy of the files being restored, because new files wait in a holding folder until the switch-over. The replaced database tables are also kept for a day so the restore can be undone. Plan for free space of about twice the size of what you move. DeltaMove checks this before it starts and tells you if there isn't enough.

= Why does connecting say the other site does not use https? =

Push and pull carry your whole site, so DeltaMove only connects to a live site over https, where nobody on the network can read or change the transfer. Turn on SSL for that site (most hosts offer a free certificate), make sure both addresses in Settings, then General, start with https://, then copy its connection key again. Local development sites, such as .local, .test, localhost and private network addresses, may use plain http.

= Push or pull says the request was too large (HTTP 413) =

The other site's web server limits the size of a single request. DeltaMove already sends smaller pieces when it sees this, so the message means the limit is unusually low. Ask that site's host to raise it to 8 MB or more (`client_max_body_size` on nginx, `LimitRequestBody` on Apache, or the upload limit of its firewall or CDN). Until then, make a backup on one site, download it, and restore it on the other.

= A backup or restore says the disk is full =

The message says how much space the server has left, when the host lets PHP see it. Delete old backups on the DeltaMove screen, or ask your host for more space; a restore needs about twice the size of what you move. If the server still has plenty of space, your hosting plan's file count limit (inodes) may be used up, or the folder may not be writable, which your host can check.

= Can I push to a site using a self-signed certificate? =

DeltaMove verifies the certificates of live sites. For local addresses (.local, .test, localhost and private network addresses), whose certificates are usually self-signed, it does not. To skip the check for another site too, add `add_filter( 'deltamove_sslverify', '__return_false' );` on the site that starts the transfer.

== Screenshots ==

1. Back up the site, upload a backup, and choose what to include.
2. Connect a live site with its key, then push or pull with one click.
3. Progress while pushing a site to another server.
4. A transfer paused by a lost connection can be resumed or cleaned up.
5. A finished push, with a link to the other site and how to undo it.

== Changelog ==

= 1.0.3 =
* Push and Pull buttons now have arrow icons and their own colours, so they are easy to tell apart.
* Clearer messages when the disk is full: they say how much space is left and what to do.
* Clearer messages when a firewall, a request size limit (HTTP 413) or a missing site (HTTP 404) stops a push or pull, including the fallback of moving the site with a backup file.
* When this site's own firewall or web server sends back a page instead of DeltaMove's reply, the message now says so instead of a generic error.
* Clearer steps when a site needs https for push and pull.
* Readme: new questions about addresses and redirects, what to check after going live, moving only some parts, HTTP 413 and a full disk. Tested with WordPress 7.2.

= 1.0.2 =
* DeltaMove's folder in uploads is now named after the plugin: wp-content/uploads/deltamove-migration-backup-pushpull. The old deltamove-backups folder, with its backups and connections, is moved there automatically.
* Connection keys are now stored as JSON data files with random names in the protected backups folder. Existing connections are carried over automatically.
* A restore or undo never writes through a symbolic link that leads outside the site's folders.
* Undo never deletes an original file it could not put back: it is kept in an "unrestored-" folder in the backups folder.
* Local files are read through WordPress's file system class.

= 1.0.1 =
* Backups are now kept in the uploads folder (wp-content/uploads/deltamove-backups). Backups made with 1.0.0 are moved there automatically.
* Database work now goes through WordPress's database layer.
* Sites that use SQLite instead of MySQL or MariaDB get a clear message instead of an error.
* Works with a must-use plugins folder in a custom location.

= 1.0.0 =
* First release on WordPress.org.
* Backup, restore, push and pull of whole sites or chosen parts, with changed-file-only transfers, undo for a day, and missing media shown from the live site.
* Earlier test versions were called MoveKit. DeltaMove takes over their settings, backups and connections automatically.

== Upgrade Notice ==

= 1.0.3 =
Push and Pull button icons, and clearer messages for a full disk, firewalls, request size limits and https.

= 1.0.2 =
Safer restore and undo, and connection keys stored as data files. Existing connections keep working.

= 1.0.1 =
Backups move to the uploads folder, and sites on SQLite get a clear message.

= 1.0.0 =
First public release. If you used a MoveKit test version, deactivate and delete it, then activate DeltaMove: your backups, connections and settings are carried over.
