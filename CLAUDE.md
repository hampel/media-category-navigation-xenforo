# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this
repository.

Media Category Navigation is a XenForo add-on (`Hampel/MediaCategoryNav`) that replaces XenForo
Media Gallery's full category tree with a neighbourhood list and a type-ahead category search, for
galleries with thousands of categories. The repository root is the add-on directory,
`src/addons/Hampel/MediaCategoryNav/` inside a XenForo install. It requires XFMG.

**Read `DESIGN.md` before changing anything.** It holds where stock XFMG loads the whole tree, the
approach, and the extension point's contract, which another add-on codes against.

## The add-on is generic, and may be published

**Nothing committed names a real forum, site, host or path**, including commit messages. The
gallery that prompted it and the measurements taken there are in `CLAUDE.local.md`, gitignored.
Describe a large gallery by its numbers, never by its name.

## The extension point is a public contract

**Changing the search-terms event's name, signature or meaning breaks every add-on that listens to
it**, and none of them is in this repository to fail a test. Change it only in a version bump that
says so in `CHANGELOG.md`, and update `DESIGN.md` in the same commit.

## Commands

Run from the XenForo install root; `cmd.php` resolves the install from its own location, so a path
to it works from this directory too.

```bash
php cmd.php xf-dev:import --addon=Hampel/MediaCategoryNav       # after hand-editing _output/
php cmd.php xf-dev:lint-templates --addon=Hampel/MediaCategoryNav
php cmd.php xf-addon:export Hampel/MediaCategoryNav             # DB -> _output/, this add-on only
```

**Never run `xf-dev:export`** — its `--addon` defaults to every add-on on the install, and it
overwrites `_output/` from the database.

## Tests

`composer.json` is dev-only; `vendor/` never ships, and `build.json` strips the test and analysis
files from the release.

**`config.platform.php` is 8.3 while the add-on runs on PHP 7.2, and that is deliberate.** The test
framework needs 8.3, and no Composer package ships, so the pin governs only the tools.
`phpstan.floor.neon` is what checks the code itself at 7.2; do not lower the pin to match the floor,
which would fail to resolve, and do not take 8.3 as the add-on's minimum.

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse                        # level max
vendor/bin/phpstan analyse -c phpstan.floor.neon  # syntax at the PHP 7.2 floor
```

**A test of search matching runs on a table column, never on string literals.** A literal takes
the connection's collation, which can fold more than the column's, so a derived table of literals
passes or fails for the wrong reason. `tests/Feature/WordMatchTest.php` builds a temporary table
with the collation of `xf_mg_category.title`.

## A gallery at scale

**`Hampel/Seeder` 1.1.0's `MediaTree` seeder builds a gallery too large to show as one tree**:
3,347 categories under regions and parents, one parent with 900 children, titles that need
folding, and category permissions that give guests, a group denied one parent, and a group with
upload rights on one leaf different views. Run it in a sandbox, never on a shared forum, then drain
the job queue so the permission cache is rebuilt:

```bash
php cmd.php seeder:run MediaTree --batch=mcnav-tree -p top=6 -p parents=140 -p leaves=2300 \
    -p wide=900 -p parent_type=mixed -p stocked=50 -p media=3 -p denied=1 -p upload_only=1 -p guests=1
php cmd.php xf:run-jobs
php cmd.php seeder:clean mcnav-tree --force
```

`-p parent_type=media` makes the regions and parents media categories that hold nothing, as a
gallery upgraded from XenForo 1 has them. **Making or cleaning its user groups empties the forum's
cached CSS**, which is harmless in a sandbox. This add-on had a seeder of its own until Seeder
could nest categories and set their permissions.

## No `config` or `validate` command

**Decided at the first audit, 2026-12-08: the add-on has nothing for either to report.** Its four
options are counts and a threshold, shown together on one options page; nothing runs unattended,
since the folded titles are kept in step on every save and rebuilt only when an admin asks. Revisit
if it gains a credential, a cron entry, or a setting whose effect cannot be seen on that page.
