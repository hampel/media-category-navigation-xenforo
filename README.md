# Category navigation for large XenForo Media Galleries

A XenForo add-on for a Media Gallery with more categories than anyone can browse as a tree. Instead
of loading and printing every category on every gallery page, it shows the current category's
neighbourhood and a type-ahead search over category titles, and uses the same search to choose a
category when adding media.

**Not yet released.** The design is in `DESIGN.md`.

## Requirements

- XenForo 2.3.0 or later
- XenForo Media Gallery 2.3.0 or later

## What it changes

**Nothing, until the gallery has more categories than the threshold.** Above it:

- **The side navigation lists a neighbourhood**: the top level, the current category's parents,
  its siblings and its subcategories, each list cut to a run around the current category, with a
  count of the rest linking to their parent.
- **A category's own list of subcategories is paged**, separately from the media below it.
- **Neither is built from every category.** The pages read one list of category ids and counts and
  create only the categories they display, which is where most of the time went.

The *Display category list* style property still decides whether a category page lists its
subcategories at all.

## Options

Under *Media category navigation* in the control panel's options:

| option | default | |
|---|---|---|
| Category threshold | 100 | with fewer categories than this, pages keep the full tree; 0 always shortens it |
| Categories listed per level | 25 | the most siblings, or subcategories, in the navigation |
| Subcategories per page | 50 | the most subcategories a category page lists at once |

## A gallery upgraded from XenForo 1

**Make the parents that hold nothing containers.** XFMG's upgrade from 1.x turns most parent
categories into media categories, and a media category's page shows only its own media, so a
parent holding none is an empty page whose subcategories are reachable only from the navigation.
A container's page lists its subcategories and the media below them.

## Extra search terms

Another add-on can supply additional names for a category — an old name, an alternative spelling —
by listening to a code event. `DESIGN.md` describes the contract.

## Licence

MIT. See `LICENSE.md`.
