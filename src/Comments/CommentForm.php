<?php

declare(strict_types=1);

namespace TheFrosty\WpStopCommentSpam\Comments;

use TheFrosty\WpStopCommentSpam\Api\TokenRoute;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use function esc_attr;
use function esc_html__;
use function esc_url;
use function get_the_ID;
use function printf;
use function wp_enqueue_script;
use function wp_register_script;

/**
 * Class CommentForm
 * Adds the plugin's fields to the comment form: one that people can't see and have to leave empty, and one for the
 * token, which the script fills in. Both come from the `comment_form` action, which runs inside every form that
 * `comment_form()` makes, whatever the theme does to the form's own fields. That covers Blocksy, which rebuilds and
 * reorders the fields, the Comments Form block and WooCommerce's reviews.
 * @package TheFrosty\WpStopCommentSpam\Comments
 */
final class CommentForm extends AbstractHookProvider
{

    public const string DATA_ENDPOINT = 'data-wscs-endpoint';
    public const string DATA_POST = 'data-wscs-post';
    public const string FIELD_HONEYPOT = 'wscs_website';
    public const string FIELD_TOKEN = 'wscs_token';
    public const string HANDLE = 'wp-stop-comment-spam';

    /**
     * Out of sight without `display: none`, which some bots look for, and out of a grid or flex form's flow.
     */
    private const string STYLE_HIDDEN = 'position:absolute;width:1px;height:1px;margin:-1px;padding:0;border:0;'
    . 'overflow:hidden;clip-path:inset(50%);white-space:nowrap';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('comment_form', [$this, 'renderFields']);
        $this->addAction('wp_enqueue_scripts', [$this, 'registerScript']);
    }

    /**
     * Register the script. It's only loaded on a page that has a comment form.
     */
    protected function registerScript(): void
    {
        wp_register_script(
            self::HANDLE,
            $this->getPlugin()->getUrl('assets/js/comment-form.js'),
            [],
            $this->getPlugin()->getFileTime('assets/js/comment-form.js'),
            ['in_footer' => true, 'strategy' => 'defer']
        );
    }

    /**
     * Print the fields at the end of the comment form, and load the script.
     * @param mixed $post_id The ID of the form's post.
     */
    protected function renderFields(mixed $post_id): void
    {
        $post_id = (int)$post_id ?: (int)get_the_ID();
        $honeypot_id = self::FIELD_HONEYPOT . '-' . $post_id;

        printf(
            '<p class="%1$s-field" style="%2$s" aria-hidden="true"><label for="%3$s">%4$s</label>'
            . '<input type="text" name="%5$s" id="%3$s" value="" tabindex="-1" autocomplete="off"></p>',
            esc_attr(self::HANDLE),
            esc_attr(self::STYLE_HIDDEN),
            esc_attr($honeypot_id),
            esc_html__('Leave this field empty', 'wp-stop-comment-spam'),
            esc_attr(self::FIELD_HONEYPOT)
        );
        printf(
            '<input type="hidden" name="%1$s" value="" %2$s="%3$s" %4$s="%5$d">',
            esc_attr(self::FIELD_TOKEN),
            esc_attr(self::DATA_ENDPOINT),
            esc_url(TokenRoute::getUrl()),
            esc_attr(self::DATA_POST),
            $post_id
        );
        printf(
            '<noscript><p class="%1$s-noscript">%2$s</p></noscript>',
            esc_attr(self::HANDLE),
            esc_html__('JavaScript is required to comment.', 'wp-stop-comment-spam')
        );

        wp_enqueue_script(self::HANDLE);
    }
}
