NAME = "changelog.html"
TITLE = "DeltaMove changelog"
DESC = "What changed in each DeltaMove release."
LOG = [
 ("1.0.2","Safer restores and undo, and connection keys move to protected data files.",["Connection keys are now stored as JSON data files with random names in DeltaMove's protected folder. Keys saved by earlier versions are carried over automatically.","A restore no longer writes through a folder link that leads outside the WordPress folders.","If an undo can't put some files back, their old copies are kept so you can try again.","Local files are read with WordPress's file system API."]),
 ("1.0.1","Backups move to the uploads folder, and sites on SQLite get a clear message.",["Backups are now kept in the uploads folder (wp-content/uploads/deltamove-backups). Backups made with 1.0.0 are moved there automatically.","Database work now goes through WordPress's database layer.","Sites that use SQLite instead of MySQL or MariaDB get a clear message instead of an error.","Works with a must-use plugins folder in a custom location."]),
 ("1.0.0","First public release.",["First release on WordPress.org.","Backup, restore, push and pull of whole sites or chosen parts, with changed-file-only transfers, undo for a day, and missing media shown from the live site.","Earlier test versions were called MoveKit. DeltaMove takes over their settings, backups and connections automatically."]),
]
BODY = f'''
<section class="band pagehead"><div class="wrap"><h1>Changelog</h1><p>Every release, newest first. Update from your Plugins screen or <a style="color:#8fd3ff" href="{WPORG}">WordPress.org</a>.</p></div></section>
<section class="band"><div class="wrap log" style="max-width:820px">
{"".join(f'<h2 id="v{v.replace(".","-")}">{v}{"<small>Latest</small>" if i==0 else ""}</h2><p><strong>{s}</strong></p><ul>{"".join(f"<li>{x}</li>" for x in items)}</ul>' for i,(v,s,items) in enumerate(LOG))}
</div></section>
'''
