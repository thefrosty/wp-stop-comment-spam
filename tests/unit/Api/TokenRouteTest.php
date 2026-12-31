<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpStopCommentSpam\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpStopCommentSpam\TestCase;
use TheFrosty\WpStopCommentSpam\Api\TokenRoute;
use TheFrosty\WpStopCommentSpam\Token;
use WP_Http;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use function rest_get_server;
use function time;
use const DAY_IN_SECONDS;

/**
 * Class TokenRouteTest
 * The plugin's own route, which the test suite's bootstrap adds.
 * @package TheFrosty\Tests\WpStopCommentSpam\Api
 */
#[CoversClass(TokenRoute::class)]
#[UsesClass(Token::class)]
class TokenRouteTest extends TestCase
{

    private const string PATH = '/wp-stop-comment-spam/v1/token';

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        global $wp_rest_server;
        $wp_rest_server = null;
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        global $wp_rest_server;
        $wp_rest_server = null;
        parent::tearDown();
    }

    /**
     * The class adds its hook.
     */
    public function testAddHooks(): void
    {
        $this->assertAddsHooks(new TokenRoute(new Token()), ['rest_api_init']);
    }

    /**
     * The route only takes POST, which caches leave alone.
     */
    public function testRoute(): void
    {
        $routes = rest_get_server()->get_routes();

        $this->assertArrayHasKey(self::PATH, $routes);
        $this->assertSame([WP_REST_Server::CREATABLE => true], $routes[self::PATH][0]['methods']);
        $this->assertStringEndsWith(self::PATH, TokenRoute::getUrl());
    }

    /**
     * Anybody gets a token for a post that takes comments, and it's not to be stored.
     */
    public function testRespond(): void
    {
        $post_id = $this->createPost();
        $response = $this->request(['post' => $post_id]);
        $data = $response->get_data();

        $this->assertSame(WP_Http::OK, $response->get_status());
        $this->assertSame(['expires', 'token', 'wait'], array_keys($data));
        $this->assertSame(DAY_IN_SECONDS, $data['expires']);
        $this->assertSame(3, $data['wait']);
        $this->assertSame('no-store', $response->get_headers()['Cache-Control']);
        $this->assertSame('noindex', $response->get_headers()['X-Robots-Tag']);
        $this->assertNull(new Token()->verify($data['token'], $post_id, time() + 3));
    }

    /**
     * There's no token for a post that doesn't take comments, or that doesn't exist.
     */
    public function testRespondClosed(): void
    {
        $closed = $this->request(['post' => $this->createPost(['comment_status' => 'closed'])]);
        $missing = $this->request(['post' => PHP_INT_MAX]);

        $this->assertSame(WP_Http::NOT_FOUND, $closed->get_status());
        $this->assertSame(TokenRoute::ERROR_CODE, $closed->get_data()['code']);
        $this->assertSame($closed->get_data(), $missing->get_data());
    }

    /**
     * The post is required, and has to be an ID.
     */
    public function testRespondWithoutPost(): void
    {
        $this->assertSame(WP_Http::BAD_REQUEST, $this->request([])->get_status());
        $this->assertSame(WP_Http::BAD_REQUEST, $this->request(['post' => 'one'])->get_status());
        $this->assertSame(WP_Http::BAD_REQUEST, $this->request(['post' => 0])->get_status());
    }

    /**
     * @param array<string, mixed> $params
     * @return WP_REST_Response
     */
    private function request(array $params): WP_REST_Response
    {
        $request = new WP_REST_Request(WP_REST_Server::CREATABLE, self::PATH);
        $request->set_body_params($params);

        return rest_get_server()->dispatch($request);
    }
}
