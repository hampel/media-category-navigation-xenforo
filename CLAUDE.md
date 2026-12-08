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

`Seed/GalleryTreeSeeder.php` builds a gallery too large to show as one tree, for a forum with
`Hampel/Seeder` installed: 3,346 categories under regions and parents, one parent with 900
children, titles that need folding, and category permissions that give guests, members and a
seeded group three different views. Run it in a sandbox, never on a shared forum, then drain the
job queue so the permission cache is rebuilt:

```bash
php cmd.php seeder:run Hampel/MediaCategoryNav:GalleryTree --batch=mcnav-tree
php cmd.php xf:run-jobs
php cmd.php seeder:clean mcnav-tree --force
```

`-p containers=0` makes the regions and parents media categories that hold nothing, as a gallery
upgraded from XenForo 1 has them. The docblock lists the other parameters. `build.json` removes
`Seed/` from the release.

