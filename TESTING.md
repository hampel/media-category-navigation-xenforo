# Testing Media Category Navigation

What the add-on touches, what can break without an error, what the suites settle, and what still
needs a person. `DESIGN.md` explains why each piece is built the way it is.

## Surfaces

| what | where | for |
|---|---|---|
| class extension `XFMG\ControllerPlugin\MediaList` | `ShortCategoryList` trait | above the threshold, the category list data every gallery and category page reads, built from the map rather than the whole tree |
| class extension `XFMG\ControllerPlugin\AlbumList` | `ShortCategoryList` trait | the same for the album pages |
| class extension `XFMG\Pub\Controller\Media` | `actionAdd()` | above the threshold, the add-media chooser with the search in place of the tree; below it, stock |
| class extension `XFMG\Entity\Category` | `_preSave()`, `getStructure()` | keeps the folded title in step with the title |
| template modification `hampel_mcn_sidebar_search` | `public:xfmg_gallery_wrapper` | the search box above the side navigation |
| template modification `hampel_mcn_sidebar_more` | `public:xfmg_gallery_wrapper` | the count of categories the short navigation leaves out |
| template modifications `hampel_mcn_container_child_pages`, `hampel_mcn_view_child_pages` | `public:xfmg_category_container`, `public:xfmg_category_view` | page through a category's own subcategories |
| template modifications `hampel_mcn_container_media_pages`, `hampel_mcn_container_media_pages_bottom`, `hampel_mcn_view_media_pages` | the same two templates | keep the subcategory page when the media is paged |
| template modification `hampel_mcn_rebuild_folded_titles` | `admin:tools_rebuild` | the rebuild for folded titles |
| templates `hampel_mcn_category_search`, `hampel_mcn_add_media_chooser` | public | the page of search results; the add-media chooser |
| route `media/hampel-mcn-category-search`, at `media/category-search/` | public | the type-ahead's JSON endpoint and the results page |
| code event `hampel_media_category_search_terms` | fired by `Search\CategorySearch` | the extension point other add-ons answer; a public contract |
| listener `hampel_admin_api_redaction` | — | declares no secrets to the Admin API; idle without it |
| column `hampel_mcn_title_folded` | `xf_mg_category` | the folded title the search matches; added on install, dropped on uninstall |
| job `Job\FoldTitles` | the admin rebuild page | refills that column |
| options `hampelMcnThreshold`, `hampelMcnListCap`, `hampelMcnChildrenPerPage`, `hampelMcnSearchResults` | group `hampelMcn` | when the add-on takes over; how much it lists; how many results |

**Nothing changes below the threshold.** Every page and the add-media chooser call XFMG's own code
then, so a gallery under it runs stock. A threshold of 0 applies the add-on to every gallery.

## Fragile points

- **The add-media chooser replaces XFMG's `actionAdd()` above the threshold rather than extending
  it**, because the parent builds the whole tree before anything can intervene. The album half is
  copied from XFMG, so a change XFMG makes there has to be copied too, and another add-on extending
  `actionAdd()` earlier in the chain is not reached above the threshold.
- **The template modifications match XFMG's markup.** Each matches as often on XFMG 2.3.0 Patch 2
  as on 2.3.13; three match two or four times by design, one for each page navigation. An XFMG
  change to `xfmg_gallery_wrapper`, `xfmg_category_view` or `xfmg_category_container` is the
  likeliest way for one to stop applying, which the admin panel's list of template modifications
  then shows.
- **`getCategoryListData()` callers read more than the tree**: the viewable ids, the album
  categories and a container's descendants feed their media and album queries. `DESIGN.md` lists
  them; a new XFMG caller needs checking against the same list.
- **Uninstalling the add-on deletes every other add-on's listener to its event**, because XenForo
  deletes an event's listeners with the event. Reinstalling does not restore them;
  `xf:addon-rebuild` on the listening add-on does.
- **A page holds the visitor's whole permission map.** On a gallery of about 3,300 categories that
  is tens of megabytes, which is why the suite needs a raised memory limit there.

## Automated

Run from the add-on directory:

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse                        # level max
vendor/bin/phpstan analyse -c phpstan.floor.neon  # syntax at the PHP 7.2 floor
```

- **PHPUnit, 70 tests.** Unit tests cover the category map and the word splitting. Feature tests
  run in rolled-back transactions on the forum's own tables:
  - the list data against what stock XFMG would build, paging, and permissions;
  - the search's matching, folding and ranking, on a column with `xf_mg_category.title`'s
    collation, and the search-terms event;
  - the addable categories and their cap;
  - the folded column on save and through the rebuild job;
  - the secrets declaration.

  `RoutesTest` dispatches the category page, the search endpoint and the add-media page through
  XenForo's router, above and below the threshold. Bypassing the plugin extension or the
  add-media replacement fails it. It passes in random order and file by file.
- **The suite also runs on a disposable forum seeded with a gallery of thousands of categories**,
  with the working copy mounted read-only. There it needs `-d memory_limit=1G` and a
  `--cache-directory` outside the mount, and has passed with nothing skipped, as it does on a
  development forum. `CLAUDE.md`, *A gallery at scale*, has the seeding command.
- **The release zip has run on XenForo and XFMG 2.3.0 Patch 2, the declared floor**, on PHP 8.1,
  for 1.0.0a2 on 2026-12-08: installed from the zip with development mode off, then the gallery
  seeded, every page above loaded as a guest and as a member, the search, adding media, the
  rebuild, both sides of the threshold, the seeding cleaned and the add-on uninstalled, with the
  column dropped and the error log empty throughout. Repeat it for a release that changes a
  template modification or the replaced `actionAdd()`.
- **The template modifications' find strings**, counted against `templates.xml` in each XFMG
  release zip from 2.1.9 to 2.3.13, match the same number of times from 2.3.0 Patch 2 on.

## Needs a human

- **The type-ahead in a browser.** The box uses XenForo's own search auto-complete. Typing should
  list matches with each category's parents, the arrow keys and Enter should choose one, and
  Enter without choosing should open the page of results. Check the same with JavaScript off.
- **How the pages look on a real style**: the short navigation and its "more" counts, the paged
  subcategory list beside paged media, and the add-media chooser with its album choices.
- **A gallery upgraded from XenForo 1**, whose parent categories are media categories rather than
  containers. The README says what the add-on does there; seed one with
  `-p parent_type=media` and look at a parent's page.
