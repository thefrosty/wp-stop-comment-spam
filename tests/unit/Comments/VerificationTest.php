<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpStopCommentSpam\Comments;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpStopCommentSpam\TestCase;
use TheFrosty\WpStopCommentSpam\Comments\CommentForm;
use TheFrosty\WpStopCommentSpam\Comments\Reason;
use TheFrosty\WpStopCommentSpam\Comments\Verification;
use TheFrosty\WpStopCommentSpam\Token;
use WP_Comment;
use WP_Error;
use WP_Http;
use WPDieException;
use function add_action;
use function add_filter;
use function get_comments;
use function wp_handle_comment_submission;
use function wp_new_comment;

/**
 * Class VerificationTest
 * The plugin's own hooks, which the test suite's bootstrap adds.
 * @package TheFrosty\Tests\WpStopCommentSpam\Comments
 */
#[CoversClass(Verification::class)]
#[UsesClass(Token::class)]
class VerificationTest extends TestCase
{

    private const string MESSAGE = 'Your comment could not be verified.';

    private int $post_id;

    /** @var array<int, array{Reason, int}> What the "blocked" action got. */
    private array $blocked = [];

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->post_id = $this->createPost();
        add_action(Verification::ACTION_BLOCKED, function (Reason $reason, int $post_id): void {
            $this->blocked[] = [$reason, $post_id];
        }, 10, 2);
    }

    /**
     * The class adds its hooks.
     */
    public function testAddHooks(): void
    {
        $this->assertAddsHooks(new Verification(new Token()), ['pre_comment_on_post', 'pre_comment_approved']);
    }

    /**
     * A comment with a good token is saved.
     */
    public function testComment(): void
    {
        $comment = $this->submit([CommentForm::FIELD_TOKEN => $this->createToken($this->post_id)]);

        $this->assertInstanceOf(WP_Comment::class, $comment);
        $this->assertSame([], $this->blocked);
        $this->assertCount(1, get_comments(['post_id' => $this->post_id]));
    }

    /**
     * A token only works once.
     */
    public function testCommentWithUsedToken(): void
    {
        $token = $this->createToken($this->post_id);
        $this->submit([CommentForm::FIELD_TOKEN => $token]);

        $this->assertBlocked(Reason::TokenUsed, [CommentForm::FIELD_TOKEN => $token, 'comment' => 'Another comment.']);
        $this->assertCount(1, get_comments(['post_id' => $this->post_id]));
    }

    /**
     * A comment without a token didn't come from the form in a browser.
     */
    public function testCommentWithoutToken(): void
    {
        $this->assertBlocked(Reason::TokenMissing, []);
        $this->assertBlocked(Reason::TokenMissing, [CommentForm::FIELD_TOKEN => '']);
        $this->assertCount(0, get_comments(['post_id' => $this->post_id]));
    }

    /**
     * A token that isn't one, is for another post, or is too new, is refused.
     */
    public function testCommentWithBadToken(): void
    {
        $this->assertBlocked(Reason::TokenInvalid, [CommentForm::FIELD_TOKEN => 'token']);
        $this->assertBlocked(Reason::TokenInvalid, [CommentForm::FIELD_TOKEN => ['token']]);
        $this->assertBlocked(Reason::TokenInvalid, [CommentForm::FIELD_TOKEN => $this->createToken($this->createPost())]);
        $this->assertBlocked(Reason::TokenTooFast, [CommentForm::FIELD_TOKEN => new Token()->create($this->post_id)]);
        $this->assertCount(0, get_comments(['post_id' => $this->post_id]));
    }

    /**
     * A value in the field that people can't see is a bot's, even with a good token, which stays unused.
     */
    public function testCommentWithHoneypot(): void
    {
        $token = $this->createToken($this->post_id);

        $this->assertBlocked(Reason::Honeypot, [CommentForm::FIELD_TOKEN => $token, CommentForm::FIELD_HONEYPOT => 'https://example.com']);
        $this->assertBlocked(Reason::Honeypot, [CommentForm::FIELD_TOKEN => $token, CommentForm::FIELD_HONEYPOT => ['']]);
        $this->assertFalse(new Token()->isUsed($token));
        $this->assertInstanceOf(
            WP_Comment::class,
            $this->submit([CommentForm::FIELD_TOKEN => $token, CommentForm::FIELD_HONEYPOT => ''])
        );
    }

    /**
     * The checks can be turned off, and the message changed.
     */
    public function testFilters(): void
    {
        add_filter(
            Verification::FILTER_MESSAGE,
            static fn(string $message, Reason $reason): string => "Refused: $reason->value",
            10,
            2
        );
        $this->assertBlocked(Reason::TokenMissing, [], 'Refused: token_missing');

        add_filter(
            Verification::FILTER_VERIFY,
            fn(bool $verify, int $post_id): bool => $post_id !== $this->post_id,
            10,
            2
        );
        $this->assertInstanceOf(WP_Comment::class, $this->submit([]));
    }

    /**
     * Comments that don't come from the form aren't checked, such as a reply from the admin.
     */
    public function testCommentFromCode(): void
    {
        $comment_id = wp_new_comment($this->getCommentData(), true);

        $this->assertIsInt($comment_id);
        $this->assertSame([], $this->blocked);
    }

    /**
     * Trackbacks are refused, unless a site wants them. Pingbacks aren't touched.
     */
    public function testTrackbacks(): void
    {
        add_filter('comment_flood_filter', '__return_false', 20);
        $error = wp_new_comment($this->getCommentData('trackback'), true);

        $this->assertInstanceOf(WP_Error::class, $error);
        $this->assertSame(Verification::ERROR_CODE, $error->get_error_code());
        $this->assertSame('Trackbacks are not accepted.', $error->get_error_message());
        $this->assertSame(WP_Http::FORBIDDEN, $error->get_error_data());
        $this->assertSame([[Reason::Trackback, $this->post_id]], $this->blocked);
        $this->assertIsInt(wp_new_comment($this->getCommentData('pingback'), true));

        add_filter(Verification::FILTER_ALLOW_TRACKBACKS, '__return_true');
        $this->assertIsInt(wp_new_comment($this->getCommentData('trackback'), true));
        $this->assertCount(1, $this->blocked);
    }

    /**
     * Assert that a comment from the form is refused, for a reason.
     * @param Reason $reason
     * @param array<string, mixed> $fields
     * @param string $message
     */
    private function assertBlocked(Reason $reason, array $fields, string $message = self::MESSAGE): void
    {
        $this->blocked = [];
        try {
            $this->submit($fields);
            $this->fail("The comment wasn't refused.");
        } catch (WPDieException $exception) {
            $this->assertStringStartsWith($message, $exception->getMessage());
        }

        $this->assertSame([[$reason, $this->post_id]], $this->blocked);
    }

    /**
     * @param string $type
     * @return array<string, mixed>
     */
    private function getCommentData(string $type = 'comment'): array
    {
        return [
            'comment_author' => 'Somebody',
            'comment_author_email' => 'somebody@example.com',
            'comment_author_url' => 'https://example.com',
            'comment_content' => "A $type.",
            'comment_post_ID' => $this->post_id,
            'comment_type' => $type,
        ];
    }

    /**
     * Send the comment form.
     * @param array<string, mixed> $fields
     * @return WP_Comment|WP_Error
     */
    private function submit(array $fields): WP_Comment|WP_Error
    {
        $_POST = $fields + [
            'author' => 'Somebody',
            'comment' => 'A comment.',
            'comment_post_ID' => (string)$this->post_id,
            'email' => 'somebody@example.com',
        ];

        return wp_handle_comment_submission($_POST);
    }
}
