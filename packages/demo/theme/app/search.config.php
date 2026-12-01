<?php

declare(strict_types=1);

use Studiometa\Foehn\Search\Config\SearchConfig;

/**
 * The search of the site, with studiometa/foehn-search. The documents are the classes
 * of `app/Search/`.
 *
 * The default fields, with the fields that `ProjectDocument` and `PlaceDocument` add: a
 * match in an earlier field ranks higher. A document reads only the fields it has: a
 * journal post has no `client`, a project has no `city`.
 *
 * The indexes are in `storage/search/`, beside the web root. Run
 * `wp foehn-search reindex` after a change to this file or to a document class.
 */
return new SearchConfig(searchableAttributes: [
    'title',
    'client',
    'location',
    'city',
    'terms',
    'address',
    'country',
    'excerpt',
    'content',
    'opening_hours',
]);
