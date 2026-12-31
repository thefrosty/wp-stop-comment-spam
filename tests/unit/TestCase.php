<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpStopCommentSpam;

use TheFrosty\WpStopCommentSpam\Token;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use TheFrosty\WpUtilities\Plugin\WpHooksInterface;
use function array_map;
use function has_filter;
use function remove_all_filters;
use function time;
use function wp_set_current_user;

/**
 * Class TestCase
 * @package TheFrosty\Tests\WpStopCommentSpam
 */
class TestCase extends \WP_UnitTestCase
{

    /** Seconds ago that a token was made, when it has to be old enough for a comment. */
    protected const int TOKEN_AGE = 60;

    /**
     * @internal Workaround to allow the tests to run on PHPUnit 10.
     * @link https://core.trac.wordpress.org/ticket/59486
     */
    public function expectDeprecated(): void
    {
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        $_GET = [];
        $_POST = [];
        $_REQUEST = [];
        wp_set_current_user(0);
        parent::tearDown();
    }

    /**
     * Fix for PHPUnit >= 11. No #[Override]: the latest WordPress test suite no longer has this method.
     */
    protected function checkRequirements(): void
    {
    }

    /**
     * Assert that a class adds something to each of its hooks, and not only the plugin's own copy of it, which the
     * bootstrap makes. WordPress' test case puts the hooks back.
     * @param WpHooksInterface $provider
     * @param string[] $hooks
     */
    protected function assertAddsHooks(WpHooksInterface $provider, array $hooks): void
    {
        array_map(remove_all_filters(...), $hooks);
        $provider->addHooks();
        foreach ($hooks as $hook) {
            $this->assertTrue(has_filter($hook), $hook);
        }
    }

    /**
     * Create a post that takes comments.
     * @param array<string, string> $args
     * @return int
     */
    protected function createPost(array $args = []): int
    {
        return self::factory()->post->create($args);
    }

    /**
     * Create a token that's old enough for a comment.
     * @param int $post_id
     * @return string
     */
    protected function createToken(int $post_id): string
    {
        return new Token()->create($post_id, time() - self::TOKEN_AGE);
    }
}
