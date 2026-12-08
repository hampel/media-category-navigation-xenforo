# Design: Media Category Navigation

How this add-on replaces the full category tree on XenForo Media Gallery pages, and the contract
of its extension point. Written for the sessions building it and for anyone writing an add-on that
supplies extra search terms; the extension point's section is the one an integrating add-on needs.

**Status: draft, 2026-12-08, written before any code.** Two things are still open and change the
build: where the cost of the stock tree actually sits (loading, permission checks or rendering),
which a measurement on a large gallery is to settle, and the open questions at the end.

## The problem

**Stock XFMG loads and prints every category the visitor can see, on every gallery page.** That is
harmless at a few dozen categories. At a few thousand it dominates the page: on one gallery of
3,343 categories, measured on XF 2.3.14 on 2026-12-08, a category page took about 375 ms and 65 MB
and produced 1.3 MB of HTML while spending under 16 ms in the database. The add-media page was a
4.0 MB page. Members find the same tree too long to browse, so the cost buys nothing.

The categories themselves are not the problem and are left alone. The fix is to navigation.

## Where stock XFMG loads the whole tree

**`XFMG\ControllerPlugin\AbstractList::getCategoryListData()` is the main path.** It calls
`getViewableCategories()`, which fetches every category joined to the visitor's permission cache
and filters it, builds a `Tree`, and computes `getCategoryListExtras()` over all of it. The
`xfmg_gallery_wrapper` template then renders that tree in the side navigation of every gallery page.

| caller | page | first release |
|---|---|---|
| `Pub\Controller\Media::actionIndex()` | gallery index | yes |
| `Pub\Controller\Category` (four actions) | category pages | yes |
| `Pub\Controller\Album` (two actions) | album index and lists | yes |
| `XF\Pub\Controller\Watched` (three actions) | watched media, albums, categories | yes, through the same plugin |
| `Pub\Controller\Media::actionAdd()` | add-media chooser | yes, separately |
| move choosers, search forms, widgets, activity summary | moderator and option pages | no |

**`getCategoryListData()` returns more than the tree, and callers depend on the rest.** The
gallery index passes `viewableCategories->keys()` to the newest-media query, and a container
category page passes `descendents->keys()` to its media and album queries. Those keys must stay
correct whatever happens to the tree.

**View permission cascades down the tree**, so a viewable category's ancestors are always viewable.
`XFMG\Permission\CategoryPermissions` sets a child's `view` to `deny` when its parent's is denied.
The search and the neighbourhood both rely on this: neither has to walk ancestors to check them.

## A small tree in the same shape as the full one

**Below a category-count threshold the add-on does nothing**, so a small gallery keeps stock
behaviour. Above it, `getCategoryListData()` returns the same keys with a much smaller
`categoryTree`, and the stock templates render it unchanged.

- **XenForo cannot extend an abstract class**, because a class extension applies to the class name
  that is resolved. So the add-on extends `XFMG\ControllerPlugin\MediaList` and `AlbumList`, the
  two concrete plugins, with one shared trait.
- **The tree is a real `XF\Tree` of the categories shown**, so `simple_category_list`,
  `getPathTo()` and the selected state all work without a template modification.
- **`descendents` comes from a subtree query**, `getViewableCategories($category)`, rather than from
  filtering every category. Its keys are unchanged.

### The neighbourhood

On a category page: the chain of ancestors, the current category's siblings, and its children.
On the gallery index: the top-level categories. Each list is capped by an option, the current
category is always in it, and a capped list ends in a row that points at the search.

### `viewableCategories` is the part the measurement decides

**The gallery index needs the id of every category the visitor may view**, and that is the cost
the smaller tree does not remove. Three ways to get it, in order of preference:

1. **ids alone, without hydrating entities** — read the visitor's permission combination's
   category rows and keep the ids whose `view` is granted;
2. **cache those ids per permission combination**, invalidated when categories or permissions
   change;
3. **change the newest-media query itself**, which is the fourth surface below.

Which is needed depends on whether the 65 MB is entities, permission checks or rendering. The
measurement is due from the session with the large gallery, and this section will be rewritten when
it arrives.

## Type-ahead category search

**One endpoint, two modes.** `view` returns categories the visitor may view; `add` returns those
they may add media to. The query is trimmed and must be at least two characters.

- **Matching is on the title**, prefix matches ranked above matches inside a word. A candidate set
  larger than the result limit is fetched with the visitor's permission cache joined, filtered by
  `canView()` or `canAddMedia()`, and cut to the limit. A visitor who can see few of the matches
  may get fewer results than the limit; that is accepted rather than paged.
- **Each result carries its breadcrumb**, from the category's cached `breadcrumb_data`, so two
  categories with the same title can be told apart. A result found through an extra term shows
  that term.
- **The front end is core's `XF.SearchAutoComplete`**, which posts its form to a URL and opens the
  chosen result's link. If it holds on the 2.3.0 floor, the add-on ships no JavaScript of its own.
- **It appears in two places:** above the category list in the gallery side navigation, by a
  template modification on `xfmg_gallery_wrapper`, and on the add-media page.

## The extension point: extra search terms from another add-on

**A code event, fired once per search, lets another add-on match the query against its own names
for categories.** The add-on works with nothing answering it; then only titles are searched.

Proposed name `hampel_media_category_search_terms`, with this signature:

```php
public static function searchTerms(string $query, int $limit, array &$matches): void
```

- **`$query`** is what the visitor typed, trimmed, at least two characters. Match it however suits
  the data; a case-insensitive prefix or substring match is what the title search does.
- **`$limit`** is the most matches the add-on will use. Add no more than that.
- **`$matches`** is keyed by category id. Add `$matches[$categoryId] = 'the name that matched'`.
  A category already present keeps its first entry, so a listener need not check.

What a listener may rely on, and what it must not do:

- **Do not check permissions.** This add-on loads every returned id with the visitor's permission
  cache and drops what they may not see or add to. An id that does not exist is dropped silently.
- **Keep it cheap.** It runs on every search request, which the front end sends as the visitor
  types. An indexed lookup on a terms table is the expected shape; a scan is not.
- **Return names, not markup.** The name is escaped when it is shown.
- **Answer for categories, not for other content.** Mapping one's own records to categories is the
  listener's job, since only it knows which category owns what.

**Query time was chosen over a terms table this add-on would own.** A table filled by other add-ons
would make one query of every search, but each of them would then have to keep it in step through
every rename and delete, and it would need a rebuild job. A query-time event leaves each add-on's
names in its own tables. If a listener proves too slow on the hot path, the table is the fallback.

## The add-media page

**Above the threshold, `Media::actionAdd()` is replaced rather than extended.** The parent builds
the full tree with add permissions before anything can intervene, so calling it would keep the
cost this add-on exists to remove. That is a departure from the resource standards' "call the
parent", made for that reason. Below the threshold the parent runs as normal.

The replacement keeps the stock album choices — create a personal album, add to an existing one —
and swaps the category list for the type-ahead in `add` mode, whose results link to
`media/categories/<id>/add`. Whether that page also loads the full tree is still to check.

## The gallery index's newest-media query

**Second release, not first.** The stock query is the newest media with `category_id` in every
viewable category, which scans `xf_mg_media_item` on a large gallery. The fix depends on the same
measurement as `viewableCategories`; a cached list of newest media per permission combination is
the likely shape.

## Options

| option | default | does |
|---|---|---|
| category threshold | 100 | below this many categories the add-on leaves pages alone |
| neighbourhood cap | 25 | the most siblings or children listed |
| search results | 10 | the most results the type-ahead returns |

## Not in scope

- thread prefix choosers, which are core XenForo and a different surface;
- anything that restructures, renames or migrates categories;
- the moderator move choosers, search forms, widgets and activity summary options, which keep the
  stock tree in the first release.

## Open questions

- **Where the stock cost sits**, which decides how `viewableCategories` is built.
- **Whether `XF.SearchAutoComplete` exists on 2.3.0**, and its exact result format; to read from
  the 2.3.0 release before relying on it.
- **The threshold's default**, and whether it counts all categories or only those viewable.
- **The event's name.**

## Testing at scale

A sandbox seeded with a few thousand categories under a few hundred parents, some restricted to a
user group, so the search and the neighbourhood are tested against real permission caches. The
measurement against the large gallery that prompted this is repeated there by its own session,
from a build of this add-on.
