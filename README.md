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
- **A search box above the navigation finds a category as you type.** Each word typed must start
  a word of the title, in any order, so `zoo saf` finds *San Diego Zoo Safari Park*. Letters such
  as `ø`, `æ`, `ł` and `ß` are found by their plain spellings, `kobenhavn` finding *København*.
  Results show each category's parents, so two categories with one title can be told apart, and
  only categories the visitor may view are listed. Pressing Enter without choosing a result opens
  a page of results, which also works without JavaScript.
- **A category's own list of subcategories is paged**, separately from the media below it.
- **Adding media starts from the same search.** The page that asks where to add offers the search,
  limited to categories the member may add to, in place of the whole tree; a member who may add
  to only a few sees them listed. The album choices are unchanged. Above the threshold this page
  is the add-on's own rather than XFMG's, so another add-on that changes XFMG's add-media page does
  not change it there.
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
| Category search results | 10 | the most categories the search box lists |

## Rebuilding the search

**Search matches a copy of each title kept in its own column**, set whenever a category is saved.
If titles are ever changed directly in the database, rebuild it with *Media category folded
titles* under *Tools > Rebuild caches*.

## A gallery upgraded from XenForo 1

**Make the parents that hold nothing containers.** XFMG's upgrade from 1.x turns most parent
categories into media categories, and a media category's page shows only its own media, so a
parent holding none is an empty page whose subcategories are reachable only from the navigation.
A container's page lists its subcategories and the media below them.

## Extra search terms

**Another add-on can supply more names for a category**, such as a former name or another
spelling, by listening to the `hampel_media_category_search_terms` code event. It fires once a
search:

```php
public static function searchTerms(string $query, array $words, int $limit, array &$matches): void
```

- Add at most `$limit` entries to `$matches`, keyed by category id, each with the name that
  matched, and keep any already there: set `$matches[$categoryId]` only if `isset()` says it is
  not.
- Match `$words` with `Hampel\MediaCategoryNav\Search\WordMatch::condition($column, $words)` and
  order with `WordMatch::order($column, $query)`, so names are found and ranked as titles are.
- Do not check permissions. Categories the visitor may not view are dropped afterwards.

**Uninstalling this add-on removes every add-on's listener to the event**, because XenForo
deletes an event's listeners with the event. After reinstalling it, rebuild each add-on that
listens, from *Add-ons* in the control panel. An upgrade keeps them.

The event's description in the control panel has a complete example. `DESIGN.md`, in the source
repository rather than the release, has the full contract and the reasoning behind it.

## Licence

MIT. See `LICENSE.md`.
