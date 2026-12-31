<?php

declare(strict_types=1);

namespace TheFrosty\WpStopCommentSpam\Comments;

use TheFrosty\WpStopCommentSpam\Token;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use WP_Error;
use WP_Http;
use function __;
use function is_array;
use function is_string;
use function TheFrosty\WpUtilities\getRequest;
use function wp_die;

/**
 * Class Verification
 * Refuses a comment that didn't come from the comment form in a browser, before WordPress does anything with it.
 * Comments that don't come through `wp-comments-post.php` aren't checked: replies from the admin, the REST API (which
 * needs a logged-in user unless a site changed that) and code that inserts comments.
 * @package TheFrosty\WpStopCommentSpam\Comments
 */
final class Verification extends AbstractHookProvider
{

    public const string ACTION_BLOCKED = 'wp_stop_comment_spam_blocked';
    public const string ERROR_CODE = 'wp_stop_comment_spam';
    public const string FILTER_ALLOW_TRACKBACKS = 'wp_stop_comment_spam_allow_trackbacks';
    public const string FILTER_MESSAGE = 'wp_stop_comment_spam_message';
    public const string FILTER_VERIFY = 'wp_stop_comment_spam_verify';

    private const string COMMENT_TYPE = 'comment_type';
    private const string COMMENT_TYPE_TRACKBACK = 'trackback';

    /** Stands in for a posted value that isn't a string: it's not empty, and not a token. */
    private const string NOT_A_STRING = 'array';

    /**
     * Verification constructor.
     * @param Token $token
     */
    public function __construct(private readonly Token $token)
    {
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        // Before other plugins do their work on a comment that's going to be refused.
        $this->addAction('pre_comment_on_post', [$this, 'verify'], 1);
        $this->addFilter('pre_comment_approved', [$this, 'refuseTrackbacks'], 10, 2);
    }

    /**
     * Refuse a comment from the form that has a value in the honeypot, or no token that's good for this post.
     * @param mixed $post_id The ID of the post that the comment is for.
     */
    protected function verify(mixed $post_id): void
    {
        $post_id = (int)$post_id;

        /**
         * Filters whether a comment from the form is checked, e.g. for an app that posts to `wp-comments-post.php`.
         * @param bool $verify
         * @param int $post_id
         */
        if ($this->applyFilters(self::FILTER_VERIFY, true, $post_id) !== true) {
            return;
        }

        $token = $this->getField(CommentForm::FIELD_TOKEN);
        $reason = $this->getField(CommentForm::FIELD_HONEYPOT) !== '' ?
            Reason::Honeypot :
            $this->token->verify($token, $post_id);

        if ($reason === null) {
            // Now, and not once the comment is saved: fewer requests get in with the same token at the same time.
            $this->token->setUsed($token);

            return;
        }

        $this->blocked($reason, $post_id);
        wp_die(
            $this->getMessage($reason),
            __('Comment Submission Failure'), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress' own.
            ['back_link' => true, 'response' => WP_Http::FORBIDDEN]
        );
    }

    /**
     * Refuse trackbacks: nothing checks who sent one, so nearly all of them are spam. Pingbacks, which WordPress
     * verifies, aren't touched.
     * @param mixed $approved 1, 0, "spam", "trash" or a WP_Error.
     * @param mixed $commentdata
     * @return mixed
     */
    protected function refuseTrackbacks(mixed $approved, mixed $commentdata): mixed
    {
        if (
            !is_array($commentdata) ||
            ($commentdata[self::COMMENT_TYPE] ?? '') !== self::COMMENT_TYPE_TRACKBACK
        ) {
            return $approved;
        }

        $post_id = (int)($commentdata['comment_post_ID'] ?? 0);

        /**
         * Filters whether trackbacks are allowed.
         * @param bool $allow
         * @param int $post_id
         */
        if ($this->applyFilters(self::FILTER_ALLOW_TRACKBACKS, false, $post_id) === true) {
            return $approved;
        }

        $this->blocked(Reason::Trackback, $post_id);

        return new WP_Error(self::ERROR_CODE, $this->getMessage(Reason::Trackback), WP_Http::FORBIDDEN);
    }

    /**
     * Tell other code that a comment was blocked, e.g. to count or log it.
     * @param Reason $reason
     * @param int $post_id
     */
    private function blocked(Reason $reason, int $post_id): void
    {
        /**
         * Fires when a comment is blocked.
         * @param Reason $reason
         * @param int $post_id
         */
        $this->doAction(self::ACTION_BLOCKED, $reason, $post_id);
    }

    /**
     * A posted field's value. One that isn't a string, such as an array, is never empty and never a good token.
     * @param string $name
     * @return string
     */
    private function getField(string $name): string
    {
        $value = getRequest()->request->all()[$name] ?? '';

        return is_string($value) ? $value : self::NOT_A_STRING;
    }

    /**
     * What somebody sees when their comment is refused. It doesn't say which check failed.
     * @param Reason $reason
     * @return string
     */
    private function getMessage(Reason $reason): string
    {
        $message = $reason === Reason::Trackback ?
            __('Trackbacks are not accepted.', 'wp-stop-comment-spam') :
            __(
                'Your comment could not be verified. Please go back, reload the page and try again. JavaScript has to be on.', // phpcs:ignore Generic.Files.LineLength.TooLong
                'wp-stop-comment-spam'
            );

        /**
         * Filters what somebody sees when their comment is refused.
         * @param string $message
         * @param Reason $reason
         */
        return (string)$this->applyFilters(self::FILTER_MESSAGE, $message, $reason);
    }
}
