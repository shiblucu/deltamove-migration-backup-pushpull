import pathlib
NAME = "tutorial.html"
TITLE = "DeltaMove tutorial: move, back up, push and pull a WordPress site"
DESC = "A step-by-step DeltaMove tutorial: install, back up and restore, connect a local and a live site, pull, push only what changed, undo, resume a paused transfer, WP-CLI and fixes for common problems."
BODY = (pathlib.Path(__file__).parent / "tutorial.main.html").read_text(encoding="utf-8")
