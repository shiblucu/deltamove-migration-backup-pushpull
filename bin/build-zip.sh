#!/usr/bin/env bash
# Builds deltamove-migration-backup-pushpull-<version>.zip, the file to upload to
# WordPress.org or install from Plugins > Add New > Upload Plugin.
set -euo pipefail
cd "$(dirname "$0")/.."
version=$(sed -n 's/^ \* Version: *//p' deltamove-migration-backup-pushpull.php | head -1)
out="deltamove-migration-backup-pushpull-${version}.zip"
tmp=$(mktemp -d)
mkdir "$tmp/deltamove-migration-backup-pushpull"
rsync -a --exclude-from=.distignore ./ "$tmp/deltamove-migration-backup-pushpull/"
rm -f "$out"
(cd "$tmp" && zip -qr "$OLDPWD/$out" deltamove-migration-backup-pushpull)
rm -rf "$tmp"
echo "Built $out"
