<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Search\Rest;

use Studiometa\Foehn\Attributes\AsRestRoute;
use Studiometa\Foehn\Search\Config\SearchConfig;
use Studiometa\Foehn\Search\Languages;
use Studiometa\Foehn\Search\SearchDocuments;
use Studiometa\Foehn\Search\SearchIndex;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET /wp-json/foehn-search/v1/suggestions?q=…&lang=…&post_type=…`: the best matches of
 * what a visitor types, in the language of the page, of one post type or of all.
 *
 * The response depends on the URL only, so a shared cache keys it on the URL.
 */
final readonly class SuggestionsEndpoint
{
    /**
     * The filter that gives the suggestions URL of one post type, or null.
     *
     * A package that must not require this one reads the URL through it:
     * `apply_filters('foehn/search/suggestions_url', null, 'place')`. Without this
     * package, or when the post type has no search document, the value stays null.
     */
    public const string URL_FILTER = 'foehn/search/suggestions_url';

    public function __construct(
        private SearchIndex $index,
        private Languages $languages,
        private SearchConfig $config,
        private SearchDocuments $documents,
    ) {}

    #[AsRestRoute(namespace: 'foehn-search/v1', route: '/suggestions', permission: 'public', args: [
        'q' => ['type' => 'string', 'required' => true],
        'lang' => ['type' => 'string'],
        'post_type' => ['type' => 'string'],
    ])]
    public function suggestions(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postType = (string) $request->get_param('post_type');

        // Not a fallback to all the post types: the caller asked for one kind of result.
        if ($postType !== '' && !$this->documents->has($postType)) {
            return new WP_Error('rest_invalid_param', sprintf('"%s" is not a searchable post type.', $postType), [
                'status' => 400,
            ]);
        }

        $language = (string) $request->get_param('lang');

        if (!$this->languages->has($language)) {
            $language = $this->languages->current();
        }

        $suggestions = array_map(
            static fn(array $hit): array => [
                'id' => $hit['id'],
                'title' => $hit['title'],
                'type' => $hit['post_type'],
                'url' => (string) get_permalink($hit['id']),
            ],
            $this->index->suggest(
                $language,
                (string) $request->get_param('q'),
                $this->config->suggestions,
                $postType === '' ? null : $postType,
            ),
        );

        $response = new WP_REST_Response($suggestions);
        // Short: a suggestion follows the index, which changes with every save.
        $response->header('Cache-Control', 'public, max-age=' . $this->config->suggestionsMaxAge);

        return $response;
    }

    /**
     * The URL of the suggestions of one post type, in the current language. Null when
     * the post type has no search document.
     *
     * The language is in the URL, so a shared cache never gives the suggestions of one
     * language to a page of another.
     */
    public function url(string $postType): ?string
    {
        if (!$this->documents->has($postType)) {
            return null;
        }

        return add_query_arg([
            'post_type' => $postType,
            'lang' => $this->languages->current(),
        ], rest_url('foehn-search/v1/suggestions'));
    }
}
