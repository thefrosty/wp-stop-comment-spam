<?php

declare(strict_types=1);

namespace TheFrosty\WpStopCommentSpam\Comments;

use TheFrosty\WpUtilities\Plugin\HooksTrait;
use TheFrosty\WpUtilities\Plugin\WpHooksInterface;
use function add_query_arg;
use function comments_open;
use function is_singular;
use function TheFrosty\WpUtilities\wp_enqueue_script;
use function TheFrosty\WpUtilities\wp_register_script;
use function wp_add_inline_script;

/**
 * Class CommentForm
 * @package TheFrosty\WpStopCommentSpam\Comments
 */
class CommentForm implements WpHooksInterface
{

    use HooksTrait;

    protected final const HANDLE = 'wp-stop-comment-spam';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addFilter('comment_form_defaults', [$this, 'commentFormDefaults']);
        $this->addAction('wp_enqueue_scripts', [$this, 'enqueueScripts']);
    }

    /**
     * Filter the default form attributes.
     * @param array $defaults
     * @return array
     */
    protected function commentFormDefaults(array $defaults): array
    {
        $defaults['action'] = '';
        return $defaults;
    }

    /**
     * Enqueue inline JS script.
     */
    protected function enqueueScripts(): void
    {
        // Null script for inline script to come afterward.
        wp_register_script(self::HANDLE, false, [], null, true);

        wp_add_inline_script(self::HANDLE, $this->addInlineScript());
        if (is_singular() && comments_open()) {
            wp_enqueue_script(self::HANDLE);
        }
    }

    /**
     * Add our inline script.
     * @return string
     */
    private function addInlineScript(): string
    {
        $action = add_query_arg('__wscp', '1234', wp_make_link_relative(get_site_url(path: 'wp-comments-post.php')));
        $formIds = implode(
            ',',
            array_map(
                static fn(string $id): string => $id,
                (array) apply_filters('wp_stop_comment_spam_comment_form_ids', ['#commentform'])
            )
        );

        return <<<JS
(function() {
  const commentAction = () => {
    const commentForm = document.querySelector('$formIds');
    if (commentForm.length) {
      commentForm.action = '$action'
    }
  }
  document.addEventListener('DOMContentLoaded', commentAction, { once: true })
}())
JS;
    }
}
