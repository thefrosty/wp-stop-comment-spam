<?php

declare(strict_types=1);

namespace TheFrosty\WpStopCommentSpam\Api;

use TheFrosty\WpStopCommentSpam\Token;
use TheFrosty\WpUtilities\RestApi\Http\RegisterPostRoute;
use WP_Error;
use WP_Http;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use function __;
use function comments_open;
use function get_post;
use function is_numeric;
use function rest_url;

/**
 * Class TokenRoute
 * Gives a browser the token for a post's comment form. The form's script asks for it when somebody starts to use the
 * form, which keeps tokens out of the page: a page from a cache has none that could be too old, and code that only
 * reads the page's HTML gets none at all.
 * @package TheFrosty\WpStopCommentSpam\Api
 */
final class TokenRoute extends RegisterPostRoute
{

    public const string ERROR_CODE = 'wp_stop_comment_spam_comments_closed';
    public const string KEY_EXPIRES = 'expires';
    public const string KEY_TOKEN = 'token';
    public const string KEY_WAIT = 'wait';
    public const string PARAM_POST = 'post';
    public const string ROUTE = '/token';
    public const string ROUTE_NAMESPACE = 'wp-stop-comment-spam/v1';

    private const string HEADER_CACHE_CONTROL = 'Cache-Control';
    private const string HEADER_CACHE_CONTROL_VALUE = 'no-store';
    private const string HEADER_ROBOTS = 'X-Robots-Tag';
    private const string HEADER_ROBOTS_VALUE = 'noindex';

    /**
     * TokenRoute constructor.
     * @param Token $token
     */
    public function __construct(private readonly Token $token)
    {
    }

    /**
     * The route's URL.
     * @return string
     */
    public static function getUrl(): string
    {
        return rest_url(self::ROUTE_NAMESPACE . self::ROUTE);
    }

    /**
     * Register the route.
     * @param WP_REST_Server $server
     */
    public function initializeRoute(WP_REST_Server $server): void
    {
        $this->registerRoute(
            self::ROUTE_NAMESPACE,
            self::ROUTE,
            [$this, 'respond'],
            [
                // Anybody who can see the comment form can ask for its token.
                self::ARG_PERMISSION_CALLBACK => '__return_true',
                'args' => [
                    self::PARAM_POST => [
                        'required' => true,
                        'sanitize_callback' => 'absint',
                        'type' => 'integer',
                        'validate_callback' => static fn(mixed $value): bool => is_numeric($value) && $value > 0,
                    ],
                ],
            ]
        );
    }

    /**
     * Answer with a token, when the post takes comments.
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function respond(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $post = get_post((int)$request->get_param(self::PARAM_POST));
        // The same answer for a post that doesn't exist as for one that's closed: nothing to find out.
        if (!$post instanceof WP_Post || !comments_open($post)) {
            return new WP_Error(
                self::ERROR_CODE,
                __('Comments are closed.', 'wp-stop-comment-spam'),
                ['status' => WP_Http::NOT_FOUND]
            );
        }

        $response = new WP_REST_Response([
            self::KEY_EXPIRES => $this->token->getMaxAge(),
            self::KEY_TOKEN => $this->token->create($post->ID),
            self::KEY_WAIT => $this->token->getMinAge(),
        ]);
        $response->header(self::HEADER_CACHE_CONTROL, self::HEADER_CACHE_CONTROL_VALUE);
        $response->header(self::HEADER_ROBOTS, self::HEADER_ROBOTS_VALUE);

        return $response;
    }
}
