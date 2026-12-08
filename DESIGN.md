# Design: Media Category Navigation

How this add-on replaces the full category tree on XenForo Media Gallery pages, and the contract
of its extension point. Written for the sessions building it and for anyone writing an add-on that
supplies extra search terms; *The extension point* is the section an integrating add-on needs.

**Status, 2026-12-08: the design is settled against a measurement, and the extension point's
contract is final.** The category map, the side navigation, the paged subcategory list, the
type-ahead search, the extension point and the add-media page are built; the gallery index's
count query is for a later release. The questions still open are at the end, and none of them
changes the extension point.

## The problem

**Stock XFMG loads and prints every category the visitor can see, on every gallery page.** That is
harmless at a few dozen categories. At a few thousand it dominates the page and members cannot
browse the tree anyway, so the cost buys nothing. The categories themselves are left alone; the fix
is to navigation.

## Where the cost is

**Measured on 2026-12-08 on a gallery of 3,343 categories and about 830,000 media items, XF and
XFMG 2.3.14**, guest, median of five warm runs, with a throwaway add-on that switched the stock
paths off one at a time:

| page | stock | tree loaded, not printed | neighbourhood only |
|---|---|---|---|
| a leaf category | 382 ms, 64.9 MB, 1,418 KB | 224 ms, 61.6 MB, 101 KB | 49 ms, 5.5 MB, 103 KB |
| a parent of 919 categories | 367 ms, 64.9 MB | 208 ms, 61.6 MB | 122 ms, 21.7 MB, 400 KB |
| the same, children not listed | | | 24 ms, 4.1 MB |
| gallery index | 832 ms, 64.9 MB | 668 ms | 527 ms, 14.7 MB |
| add media | 668 ms, 76.5 MB, 4,021 KB | 239 ms | 34 ms, 4.9 MB |

**About half the cost is creating entities and half is printing them.** On the leaf category page,
fetching every category took 117 ms and 52 MB, of which the SQL was 5 ms and the rest PHP building
objects. Printing the side navigation took 158 ms and 1.3 MB of HTML. Permission checks were
12 ms, building the tree 4 ms and rolling counts up the tree 20 ms.

**So not printing the tree is not enough; the entities must not be created.** The ids of every
viewable category, read in one query with no entities, took 22 ms.

**The gallery index's remaining cost is not the newest-media fetch, which takes 3 ms.** It is the
`SELECT COUNT(*)` that `Finder::total()` runs for page navigation, a full scan of the media table:
470 ms for a guest, 550 ms for a member.

## Where stock XFMG loads the whole tree

**`XFMG\ControllerPlugin\AbstractList::getCategoryListData()` is the main path.** It calls
`getViewableCategories()`, which fetches every category with the visitor's permission cache and
creates an entity for each, builds a `Tree`, and computes `getCategoryListExtras()` over all of it.
The `xfmg_gallery_wrapper` template renders that tree in the side navigation of every gallery page.

| caller | page | first release |
|---|---|---|
| `Pub\Controller\Media::actionIndex()`, `actionUsers()` | gallery index, a member's media | yes |
| `Pub\Controller\Category` actions | category pages | yes |
| `Pub\Controller\Album` actions | album lists | yes |
| `XF\Pub\Controller\Watched` (XFMG's extension) | watched media, albums, categories | yes, through the plugin |
| `Pub\Controller\Media::actionAdd()` | add-media chooser | yes, separately |

**What `getCategoryListData()` returns besides the tree, callers depend on.** The gallery index and
watched media pass `viewableCategories->keys()` to their media queries, and the album index and
watched albums pass `albumCategories->keys()` and read `hasAlbumCategories`. A container category
page passes `descendents->keys()` — every viewable descendant, not only children — to its media and
album queries, and reads `primaryType`, worked out from the descendants' types. All of these must
stay correct.

**View permission cascades down the tree.** `XFMG\Permission\CategoryPermissions` denies a child's
`view` when its parent's is denied, and the permission cache holds the final, cascaded value. So a
viewable category's ancestors are viewable, and one category's cached `view` is enough to decide it.

### Known and deferred: the other places that load every category

These also call `getViewableCategories()` or build the full tree. They are not on the pages the
first release fixes, and keep stock behaviour:

- the media and album move choosers, and inline moderation's move;
- the media and album search forms;
- the media and album slider widgets;
- **`XFMG\Listener::appPubStartEnd()`**, which loads every viewable category on any forum page for a
  member, at most once every five minutes per session, when the `xfmgUnviewedCounter` option is on.
  It needs only the ids, so it is the cheapest of these to fix later and worth doing second.

## A category map without entities

**Above a category-count threshold, the add-on reads one lightweight map of every category instead
of creating entities.** It is a single query over `xf_mg_category` — id, parent, `lft`, `rgt`,
type and the three counts, as plain arrays — joined to the visitor's rows in
`xf_permission_cache_content`, whose JSON is decoded to keep the categories with `view` granted.
That is the 22 ms query above, with a few more columns.

Everything the pages need that is not a displayed category comes from the map:

- **`viewableCategories`** and **`albumCategories`**, for the media and album queries: the viewable
  ids of media and album categories, and of album categories alone;
- **`descendents`**, for a container's media query: viewable ids between its `lft` and `rgt`;
- **`primaryType`**: the descendants' types, counted as stock counts them;
- **counts rolled up to a parent**: summed over its viewable descendants, as
  `getCategoryListExtras()` does. Without this a parent in a partial tree shows only its own count,
  which for a container is 0.

**`categories`, `descendents`, `viewableCategories` and `albumCategories` stay `ArrayCollection`s
keyed by category id, as stock passes them, but hold the map's rows rather than entities.** Every
caller in XFMG 2.3.14 reads only `keys()` of the last three, nothing in XFMG reads `categories`,
and no XFMG template reads any of them. An add-on that reads entity
properties from them would break above the threshold; that is accepted and recorded here.

**Entities are created only for the categories that are displayed**, at most a few dozen. The
map's query reads every category's permissions, viewable or not, and hands them to XenForo's
permission cache, so those entities' permission checks ask the database nothing more. Caching
the map per permission combination is the next step if the 22 ms matters; it would have to be
invalidated on any category or permission change, so it is not in the first release.

## The side navigation: a small tree in the same shape as the full one

**Below the threshold the add-on does nothing**, so a small gallery keeps stock behaviour. Above
it, `getCategoryListData()` returns the same keys with a small `categoryTree`, and the stock
templates render it unchanged.

- **XenForo cannot extend an abstract class**, because a class extension applies to the class name
  that is resolved. The add-on extends `XFMG\ControllerPlugin\MediaList` and `AlbumList`, the two
  concrete plugins, with one shared trait.
- **The tree is a real `XF\Tree` of the categories shown**, so `simple_category_list`,
  `getPathTo()` and the selected state all work without a template modification.
- **The extras for the categories shown come from the map**, so their counts are rolled up.

**What is shown:** on the gallery index, the top-level categories. On a category page, the top
level, its ancestors, its siblings and its children. The top level stays so that every other
branch is one click away; without it a category page offered only the way back up its own branch.
**Each of those lists is capped**, by an option defaulting to 25, because a parent of 919
categories still cost 122 ms and 400 KB with only its children listed. A capped list is a run of
that many around the current category, so the current category is always shown.

**Each capped list is followed by a row giving the number not shown, linking to the parent**,
whose own page lists all of its children, paged; a capped top level links to the gallery index.
The rows come after the whole tree, not inside it, because `simple_category_list` cannot be given
an extra item without modifying the macro; one template modification of `xfmg_gallery_wrapper`
adds them. The type-ahead search becomes the other way to the rest once it is built.

### A container page's own list of children is paginated

**The body of a container category page lists its subcategories** (`descendentTree`), and stock
lists all of them, nested. Above the threshold the add-on pages that list instead: one page of
direct children, 50 by default, in display order, with page navigation of its own. Simon decided on
2026-12-08, since a container such as a country can hold hundreds; capping it would hide most of
the page a member opens to browse that container, and leaving it complete keeps its cost.

- **It pages separately from the media below it**, through a parameter of its own,
  `category_page`, so moving through the list keeps the media page and the reverse. Core's
  `<xf:pagenav>` takes a `pageparam` attribute for exactly this, in 2.3.0 Patch 2 as in 2.3.14.
  Each navigation's links carry the other's current page.
- **Only direct children are listed**, each with its counts rolled up from the map. Stock nests
  grandchildren under them; with paging the nesting is dropped, and a child that is itself a
  parent is opened to see its own.
- **The page is cut from the map, not from SQL.** Paging rows with `LIMIT` and `OFFSET` and then
  filtering by permission would give short and uneven pages. The map already holds the viewable
  children in order, so a page is a slice of their ids, and only that slice becomes entities. The
  total for the navigation is the count of viewable children.
- **The *Display category list* style property still decides whether the list is shown at all**:
  under *never* nothing is listed and there is nothing to page.
- **The canonical-URL check leaves the parameter alone.** The container action asserts a canonical
  link built with `page` alone, but `Controller::assertCanonicalUrl()` compares only the path, and
  when it does redirect it carries the request's query string over. Read in XF 2.3.14.

What the property does, read from XFMG 2.3.14's templates, since its labels do not say:

| page | always | container list only | never |
|---|---|---|---|
| a container category | listed | listed | hidden |
| a media or album category with subcategories | listed | hidden | hidden |
| the gallery index | listed | hidden | hidden |

It never touches the side navigation, which XFMG shows on every gallery page whatever it is set to.

### A gallery upgraded from XenForo 1 may have no containers

**XFMG's upgrade from 1.x makes a category a container only if it had no upload user groups**
(`XFMG\Setup::upgrade902000010Step3()`). Every other parent becomes a *media* category, and a media
category page lists only its own media, with its subcategories hidden under the default property.
So on such a gallery a parent that holds nothing itself shows an empty page, and the side navigation
is the only way to its children — the navigation this add-on shortens.

One gallery of 3,343 categories, measured on 2026-12-08, had 150 parents, all media, 149 of them
holding no media. **The fix is to convert them to containers, which is the forum's to do and not
this add-on's**: the README should say so, and the add-on does not treat a media parent as a
container. Converting moves the cost too: a container page counts and lists media across all its
descendants, which for a parent of hundreds of categories is the same shape as the gallery index's
slow count, and is to be measured before it is relied on.

## Type-ahead category search

**One endpoint, `media/category-search`, two modes.** `view` returns categories the visitor may
view; `add` returns those they may add media to, never a container, and nothing to a guest.
Results carry the title, the breadcrumb from the category's cached `breadcrumb_data` so that two
categories with the same title can be told apart, the name that matched where it was not the
title, and the link: the category in `view` mode, `media/categories/<id>/add` in `add` mode.

### Matching is by the start of any word, in SQL

**Each word of the query must match the start of some word in the name, in any order.** `safari`
finds *San Diego Zoo Safari Park*, as does `zoo saf`; `afari` does not. A query is trimmed, split
on whitespace, and must have at least two characters.

**The test runs in SQL.** For each query word the condition is the column beginning with the word,
or containing it straight after a word separator: a space, a hyphen, an opening parenthesis, a
slash, a full stop, a comma, a semicolon, a straight or curly apostrophe, or a double quote. A word
after any other punctuation is not found; that is accepted.

### Letters the collation leaves alone are folded, and stored folded

**`kobenhavn` finds *København*, `lodz` finds *Łódź*, and `strasse` finds *Straße*.** Without that a
title is unreachable to anyone without the letter on their keyboard. Simon asked for it on
2026-12-08, before the first release fixed the rule in practice.

**The collation does most of it and is left to.** Tested on MariaDB 11.8 with `utf8mb4_general_ci`,
the collation of XenForo's tables, on 2026-12-08:

| folded by the collation | not folded by it |
|---|---|
| case, in every script tested; accents that decompose to a base letter and a mark (`ó`, `é`, `ü`, `ç`, `ş`, `ž`); `ß` as a single `s`; dotless `ı` as `i`; `Ё` as `Е` | `ø`, `æ`, `œ`, `ł`, `ŀ`, `đ`, `ð`, `þ`, `ħ`, `ŧ`, `ŋ`, `ĳ`, `ƒ`, `ǥ`, `ɨ` |

**`WordMatch::fold()` maps the right-hand column to the letters a visitor would type instead**:
`ø` to `o`, `æ` to `ae`, `œ` to `oe`, `ß` to `ss`, `þ` to `th`, and so on, after lower-casing.
Nothing else changes, so non-Latin scripts are left as they are and the collation still handles
their case. `WordMatch::foldSql()` is the same mapping as a SQL expression, and a test holds the two
to the same output for every name in its fixture.

**Each query word is matched both as typed and folded**, so a folded column is found by `kobenhavn`
and by `københavn`, and a column that is not folded still matches everything it matched before.

**Titles are stored folded, in a column of this add-on's on `xf_mg_category`.** Folding on the fly
costs too much for a search sent on every keystroke. Measured over 5,000 names on 2026-12-08:

| the names searched | per search |
|---|---|
| a stored folded column | about 3 ms |
| `foldSql()` in a derived table the optimiser does not merge | about 8 ms |
| `foldSql()` merged into the outer query, re-evaluated for every `LIKE` | 40 to 50 ms |

The column, `hampel_mcn_title_folded`, is set from the title when a category is saved, by an
extension of `XFMG\Entity\Category`, filled for every category by the second install step rather
than a queued job, so search works the moment the add-on is installed, and rebuilt by the job
`Hampel\MediaCategoryNav:FoldTitles`, offered under *Rebuild caches*. Uninstall drops it. It is
wider than the title, 200 characters to the title's 100, since `æ` becomes two letters.

**Collating the column differently was considered and rejected.** `utf8mb4_unicode_520_ci` folds
`ø`, `ł` and `đ`, but not the letters that expand — `æ`, `ß`, `œ`, `þ` — and it stops `stasfurt`
finding *Staßfurt*, which `general_ci` allows. Measured on 2026-12-08.

**It is the column's collation that counts, not the connection's.** A string literal takes the
connection's collation, and on MariaDB 11.8 that defaults to `utf8mb4_uca1400_ai_ci`, which folds
more. Compared with a column, the column's collation wins, so the search is right; but a test
written against literals in a derived table would test the wrong thing, and this add-on's own tests
use a temporary table with the title column's collation for that reason.

**The search reads permissions with the titles.** Matching titles are read in ranking order with
the visitor's permission cache row joined, in batches of three times the result limit, until the
limit is filled with ones the visitor may view; a gallery whose best matches are mostly hidden
costs another batch, not a wrong answer. The categories kept are then loaded as entities and
checked with `canView()`, or `canAddMedia()` in `add` mode, which also catches an album category
the visitor may not create albums in. On the seeded gallery of 3,347 categories, a two-letter
query matching hundreds of titles took 4 to 7 ms for the whole request, median of five, on
2026-12-08.

### Ranking

**Names that begin with the query come first, then other word matches; within each, the shorter
name first, then alphabetically.** A category found by its title and by a listener is shown once,
as the title match. The add-on ranks the merged set itself, comparing `fold()` forms in PHP; a
disagreement with the collation there changes only the order of results, never which are found.

**For titles, this is a scan, and that is fine at this scale.** A gallery with tens of thousands of
categories would want a word table, which is not built until one exists.

### The front end

**Core's `XF.SearchAutoComplete`**, which posts its form to a URL and opens the chosen result's
link, so the add-on ships no JavaScript of its own. It is in 2.3.0 Patch 2, the oldest 2.3 release
archived here, and its code is identical there and in 2.3.14 (checked 2026-12-08). The endpoint
answers as core's search does: `results`, each with `id`, `type`, `text`, `url`, `iconHtml` and
`desc`, and `q`. The breadcrumb, and the name that matched where it was not the title, go in
`desc`, and the category's parents go in `type`, where core puts the content type, which would
say *Category* on every row; a top-level category shows *Category* there. The handler highlights
the start of each typed word itself. It appears above the category list in the gallery side
navigation, by a template modification on `xfmg_gallery_wrapper`, wherever the shortened
navigation does, and on the add-media page in `add` mode.

**The script posts the form with the visitor's CSRF token, as core's search does, and a JSON
request without one is refused.** The same form submitted by pressing Enter, with no result
chosen, is a `GET` and renders a page of results, which is also what a visitor without
JavaScript gets.

## The extension point: extra search terms from another add-on

**A code event, fired once per search, lets another add-on match the query against its own names
for categories** — a former name, an alternative spelling. With nothing answering it, only titles
are searched.

The event is `hampel_media_category_search_terms`, with no hint. A listener has this signature:

```php
public static function searchTerms(string $query, array $words, int $limit, array &$matches): void
```

- **`$query`** is what the visitor typed, trimmed, at least two characters.
- **`$words`** is the query split on whitespace, each word lower-cased, in the visitor's order.
  Match these, not `$query`.
- **`$limit`** is the most matches the add-on will use. Add no more than that.
- **`$matches`** is keyed by category id, and **starts empty**: title matches are kept apart and
  merged over it afterwards. Add an entry only where `$matches[$categoryId]` is not already set,
  so that when two listeners name the same category the first one's name stands. The examples
  test with `isset()` rather than `??=`, which needs PHP 7.4, above XenForo 2.3's floor of 7.2.

### A listener matches with the add-on's own helper

**`Hampel\MediaCategoryNav\Search\WordMatch` builds the SQL that title search uses, and is part of
the contract**, so a listener finds and orders names exactly as titles are found and ordered:

```php
use Hampel\MediaCategoryNav\Search\WordMatch;

public static function searchTerms(string $query, array $words, int $limit, array &$matches): void
{
    $rows = \XF::db()->fetchAll('
        SELECT category_id, name
        FROM xf_vendor_names
        WHERE ' . WordMatch::condition('name', $words) . '
        ORDER BY ' . WordMatch::order('name', $query) . '
        LIMIT ' . (int) $limit
    );

    foreach ($rows AS $row)
    {
        if (!isset($matches[$row['category_id']]))
        {
            $matches[$row['category_id']] = $row['name'];
        }
    }
}
```

- **`WordMatch::condition(string $column, array $words): string`** returns a `WHERE` fragment
  requiring every word to start a word in `$column`, each word matching as typed or folded. The
  words are escaped for `LIKE` and quoted inside it. With no words it matches nothing.
- **`WordMatch::order(string $column, string $query): string`** returns an `ORDER BY` fragment in
  the ranking order above, so that the `$limit` a listener keeps are the ones the add-on would
  have ranked highest.
- **`WordMatch::fold(string $text): string`** gives the folded form of a name, to store beside it.
- **`WordMatch::foldSql(string $column): string`** gives the same as a SQL expression.
- **`$column` is written into the SQL as given.** Pass a column name or `foldSql()` of one, from
  your own code, never anything from the request.

**To be found by a word typed without `ø`, `æ`, `ß` and the rest, search folded names**, as titles
are. Store `fold($name)` in a column of its own and pass that column, which is what the example's
`name` would become. For a few thousand names, `foldSql('name')` in a derived table the optimiser
does not merge also works, at the cost measured above. A listener that searches its names unfolded
still finds everything it found before folding existed; it only misses the folded spellings.

**Calling it needs no dependency.** The event fires only when this add-on is installed, so code
inside the listener can use its classes without the listening add-on requiring it.

**Keep the names on the same collation as `xf_mg_category.title`**, `utf8mb4_general_ci` on a
standard install, so that the two sources fold alike.

**At scale the condition is a scan.** It is a millisecond or two at a few thousand names. Past
tens of thousands, keep a table of `(word, category_id, name)`, one row per word of each name, and
search it with `word LIKE 'w%'` on an index; the condition is then not needed. **A `FULLTEXT`
index is not recommended**, though it looks like the obvious tool: InnoDB ignores words shorter
than its minimum token size, three characters by default, and drops stopwords, so short words and
common words would not match the way titles do.

### What a listener may rely on, and must not do

- **Do not check permissions.** The add-on loads every returned id with the visitor's permission
  cache and drops what they may not view, or in `add` mode may not add to. An id that does not
  exist is dropped silently.
- **Keep it cheap.** It runs on every search request, which the front end sends as the visitor
  types.
- **Return names, not markup.** The name is escaped when it is shown.
- **Answer for categories.** Mapping one's own records to categories is the listener's job, since
  only it knows which category owns what.

**Uninstalling this add-on deletes every listener to the event, whoever owns it.**
`XF\Entity\CodeEvent::_postDelete()` deletes the event's rows from `xf_code_event_listener`, so a
listening add-on keeps its listener only in its own files until it is rebuilt or re-imported. An
upgrade does not delete the event. Found on 2026-12-08, when an uninstall and reinstall on a
development forum removed a listening add-on's listener.

**Query time was chosen over a terms table this add-on would own.** A shared table would make one
query of every search, but each add-on filling it would have to keep it in step through every
rename and delete, and it would need a rebuild job. A query-time event leaves each add-on's names
in its own tables. If a listener proves too slow, the table is the fallback.

**The name, signature, matching rule and the four `WordMatch` methods are a public contract.**
Changing any of them is a breaking change, made only in a version bump that says so in
`CHANGELOG.md`.

**`WordMatch` has a twin in Prefix Type-Ahead** (`Hampel\PrefixTypeAhead\Search\WordMatch`), copied
so that a member gets the same matching in both add-ons without either depending on the other. Its
`FOLD` and `SEPARATORS` tables are identical to these, and that add-on's tests pin them and run this
add-on's fixture unchanged. **A change to the matching rule here is a change to raise there**, and
the reverse.

## The add-media page

**Above the threshold, `Media::actionAdd()` is replaced rather than extended.** The parent loads
every category before anything can intervene, and prints the tree twice — in the side navigation
and in the chooser — so calling it would keep the cost this add-on exists to remove. That departs
from the resource standards' "call the parent", for that reason. Below the threshold the parent
runs as normal.

The replacement keeps the stock album choices — create a personal album, add to an existing one —
gives the side navigation the gallery index's small tree, and swaps the category chooser for the
type-ahead in `add` mode. Whether a visitor may add to any category at all, which stock decides by
filtering the whole tree, comes from the map and the permission cache instead.

**The permission cache decides the candidates and the entity decides the answer.** A category is
a candidate when it is not a container and the visitor's cache grants `add`. Stock's
`canAddMedia()` asks more than that — an allowed media type, and album permissions in an album
category — so candidates are loaded and asked, a list-cap's worth at a time, stopping at the first
that passes. When there are no more candidates than the list cap, all of them are loaded, and
those that pass are listed under the search box with their parents, so a member who may add to a
handful of categories picks one without typing. A guest is offered no category, as stock's
`canAddMedia()` requires a member.

On the seeded gallery of 3,347 categories, as an administrator who may add to most of them, on
2026-12-08, median of five warm runs: stock 138 ms and 5.1 MB of HTML, the add-on 33 ms and
53 KB.

## The gallery index's count query

**Second release, not first.** The fix is to the `COUNT(*)` behind page navigation, not to the id
list. Measured in SQL alone on the same gallery:

| change | count query |
|---|---|
| none | 470 ms |
| `category_id > 0` in place of the list of 3,342 ids | about 340 ms |
| XFMG's own `xfmgMediaIndexLimit` at 30 days, with `category_id > 0` | 7 ms |

**Dropping the id list is exact only for a visitor who can view every category**, which the map
answers cheaply; for anyone else it is the list or nothing. The candidates are that substitution,
caching the total per permission combination for a few minutes, and paging without a total. An
index has not been tested. `xfmgMediaIndexLimit` is a stock option an administrator can set today,
and the README should say so.

## Options

| option | default | does |
|---|---|---|
| category threshold, `hampelMcnThreshold` | 100 | below this many categories the add-on leaves pages alone; 0 always applies it |
| list cap, `hampelMcnListCap` | 25 | the most categories listed at each level of the side navigation |
| search results, `hampelMcnSearchResults` | 10 | the most results the type-ahead returns |
| subcategories per page, `hampelMcnChildrenPerPage` | 50 | the most children a container page lists on one page |

## Not in scope

- thread prefix choosers, which are core XenForo and a different surface;
- anything that restructures, renames or migrates categories;
- the places listed under *Known and deferred*, in the first release.

## Open questions

- **What a converted container page with hundreds of descendants costs**, and so whether the count
  fix planned for the gallery index has to cover container pages in the first release.
- **The threshold's default.** It counts every category, viewable or not, with one
  `COUNT(*)` a request: that is decided, because a count of the viewable ones would need the map
  the threshold exists to avoid.

## Testing at scale

A sandbox seeded with a few thousand categories under a few hundred parents, one parent with
several hundred children, and some categories restricted to a user group, so the map, the search
and the neighbourhood are tested against real permission caches. The measurement on the large
gallery that prompted this is repeated there by its own session, from a build of this add-on.

`Hampel/Seeder`'s `MediaTree` seeder builds such a gallery; `CLAUDE.md` has the command. With
3,347 categories, one parent of 900 and its permission rules, guests view 2,928 categories, the
group denied a parent 3,329, and everyone else all of them; only the uploading group may add to
its leaf. Each combination's map was checked against those rules, and both groups' members were
checked logged in on rendered pages. On it, on 2026-12-08, with XenForo 2.3.14, XFMG 2.3.13 and
PHP 8.3, median of five warm runs, as a guest except where marked:

| page | stock | with the add-on |
|---|---|---|
| gallery index | 81 ms, 1,235 KB | 37 ms, 88 KB |
| a region, a container | 127 ms, 1,262 KB | 64 ms, 124 KB |
| the parent of 900 | 132 ms, 2,180 KB | 64 ms, 107 KB |
| a leaf under it | 77 ms, 1,176 KB | 36 ms, 40 KB |
| adding media, as an uploader | 129 ms, 4,295 KB | 33 ms, 43 KB |

**Memory falls too, though the map is not small.** The parent of 900 used 50 MB against stock's
63 MB. Of that, about 37 MB is the map: almost all of it each category's permissions, decoded and
handed to XenForo's permission cache, where they stay for the request. A process that loads
several combinations' maps, such as a script, holds each one.

That forum holds 150 media items, so its index has none of the slow count, and the machine is
faster than production. The large gallery's own measurement is the one that decides anything.

**The suite holds the add-on to stock XFMG.** `tests/Feature/CategoryListDataTest.php` builds a
small tree in a transaction, hides a branch from the visitor, and compares the viewable ids, the
descendants, the primary type and every rolled-up count with what XFMG's own repository computes.
It loads XFMG as well as this add-on, because XFMG's extension of `XF\Entity\User` is what answers
stock's permission checks.
