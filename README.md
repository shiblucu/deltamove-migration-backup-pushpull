# DeltaMove – Migration, Backup & Push/Pull

[![WordPress.org version](https://img.shields.io/wordpress/plugin/v/deltamove-migration-backup-pushpull?label=WordPress.org)](https://wordpress.org/plugins/deltamove-migration-backup-pushpull/)
[![Active installs](https://img.shields.io/wordpress/plugin/installs/deltamove-migration-backup-pushpull)](https://wordpress.org/plugins/deltamove-migration-backup-pushpull/)
[![Rating](https://img.shields.io/wordpress/plugin/rating/deltamove-migration-backup-pushpull)](https://wordpress.org/plugins/deltamove-migration-backup-pushpull/#reviews)
[![Tested up to](https://img.shields.io/wordpress/plugin/tested/deltamove-migration-backup-pushpull)](https://wordpress.org/plugins/deltamove-migration-backup-pushpull/)
[![PHP](https://img.shields.io/wordpress/plugin/required-php/deltamove-migration-backup-pushpull)](https://wordpress.org/plugins/deltamove-migration-backup-pushpull/)
[![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](LICENSE)

**Website, tutorial with videos and docs:** https://deltamove.tawfiq.me

Move or back up a whole WordPress site between LocalWP, Docker, MAMP or XAMPP and a live host, or between two live sites. Push, pull, or use one backup file. No size limit and nothing to buy.

- **Backup and restore:** the database and all of `wp-content` in one checksummed `.deltamove` file.
- **Push and pull:** connect two sites once with a key, then copy one over the other. The local site always starts the transfer, so no tunnel is needed.
- **Only what changed:** repeat transfers skip files that are already the same on both sites.
- **Choose what to move:** database, media, plugins, themes, other files, plus a skip list.
- **Undo:** the replaced database and files are kept for a day.
- **Load media from the live site:** pull without your uploads folder and see the live images locally.
- **Safe address replacement:** serialized and JSON data are handled without breaking them.
- **Command line:** `wp deltamove export`, `import`, `push`, `pull`, `undo` and more.

Requires WordPress 5.6+, PHP 7.4+ and a MySQL or MariaDB database. Single-site installs only for now.

## Install

In WordPress, go to **Plugins → Add New**, search for **DeltaMove** and click **Install Now**, or get it from the [WordPress.org plugin page](https://wordpress.org/plugins/deltamove-migration-backup-pushpull/).

To install by hand, download the zip from [Releases](../../releases) (or build it with `bin/build-zip.sh`), then go to **Plugins → Add New → Upload Plugin**.

## Support

- **Questions and help:** the [WordPress.org support forum](https://wordpress.org/support/plugin/deltamove-migration-backup-pushpull/).
- **Bug reports and pull requests:** [GitHub Issues](../../issues) and pull requests here. See [CONTRIBUTING.md](CONTRIBUTING.md).
- **Reviews:** if DeltaMove saved you time, a [review on WordPress.org](https://wordpress.org/support/plugin/deltamove-migration-backup-pushpull/reviews/#new-post) helps others find it.

## Develop

```
composer global require wp-coding-standards/wpcs phpcompatibility/phpcompatibility-wp dealerdirect/phpcodesniffer-composer-installer
phpcs
bin/build-zip.sh
```

Source layout: `includes/` classes (`DeltaMove_*`), `assets/` admin script and styles, `languages/` translation template, `.wordpress-org/` directory banners, icons and screenshots.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
