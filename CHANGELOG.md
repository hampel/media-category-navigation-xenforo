# CHANGELOG

## 1.0.0 (unreleased)

- first release, in development
- above a category threshold, gallery pages read one map of the visitor's viewable categories
  instead of creating every category, and list a neighbourhood in the side navigation
- a category's own list of subcategories is paged, separately from its media
- a type-ahead category search above the side navigation, matching the start of any word of a
  title, with letters such as `ø`, `æ`, `ł` and `ß` found by their plain spellings, and a page of
  results for a search submitted without choosing one
- the `hampel_media_category_search_terms` code event, for another add-on to supply more names
  for categories, and `Search\WordMatch`, its helper for matching them as titles are matched
- the add-media page offers the category search, limited to categories the member may add to,
  in place of the whole category tree, and lists them when there are only a few
- options: category threshold, categories listed per level, subcategories per page, category
  search results
- declares to the Admin API add-on, where installed, that none of its settings is a secret, so
  that add-on can show their values
