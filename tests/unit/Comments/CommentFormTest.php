<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpStopCommentSpam\Comments;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpStopCommentSpam\TestCase;
use TheFrosty\WpStopCommentSpam\Api\TokenRoute;
use TheFrosty\WpStopCommentSpam\Comments\CommentForm;
use function add_filter;
use function comment_form;
use function do_action;
use function esc_url;
use function get_echo;
use function sprintf;
use function strpos;
use function wp_deregister_script;
use function wp_dequeue_script;
use function wp_scripts;
use function wp_script_is;

/**
 * Class CommentFormTest
 * The plugin's own hooks, which the test suite's bootstrap adds.
 * @package TheFrosty\Tests\WpStopCommentSpam\Comments
 */
#[CoversClass(CommentForm::class)]
#[UsesClass(TokenRoute::class)]
class CommentFormTest extends TestCase
{

    private int $post_id;

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->post_id = $this->createPost();
        wp_dequeue_script(CommentForm::HANDLE);
        wp_deregister_script(CommentForm::HANDLE);
    }

    /**
     * The class adds its hooks.
     */
    public function testAddHooks(): void
    {
        $this->assertAddsHooks(new CommentForm(), ['comment_form', 'wp_enqueue_scripts']);
    }

    /**
     * The script is registered for the footer, and only loaded with a form.
     */
    public function testScript(): void
    {
        do_action('wp_enqueue_scripts');
        $script = wp_scripts()->registered[CommentForm::HANDLE];

        $this->assertStringEndsWith('/wp-stop-comment-spam/assets/js/comment-form.js', $script->src);
        $this->assertNotEmpty($script->ver);
        $this->assertSame(1, $script->extra['group']);
        $this->assertSame('defer', $script->extra['strategy']);
        $this->assertFalse(wp_script_is(CommentForm::HANDLE));

        $this->getForm();
        $this->assertTrue(wp_script_is(CommentForm::HANDLE));
    }

    /**
     * The form has both fields, inside it, and a note for browsers without JavaScript.
     */
    public function testFields(): void
    {
        $this->assertFields($this->getForm());
    }

    /**
     * The fields are there without a post ID, as when other code runs the action.
     */
    public function testFieldsWithoutPostId(): void
    {
        $this->go_to(get_permalink($this->post_id));
        $html = get_echo(do_action(...), ['comment_form', null]);

        $this->assertStringContainsString(sprintf('data-wscs-post="%d"', $this->post_id), $html);
    }

    /**
     * The fields survive a theme that rebuilds the form the way Blocksy does: its own textarea and button, the fields
     * made again and put in another order, and the cookies field taken out.
     */
    public function testFieldsWithBlocksy(): void
    {
        add_filter('comment_form_defaults', static function (array $defaults): array {
            $defaults['class_form'] = 'comment-form has-website-field has-labels-inside';
            $defaults['comment_field'] = '<p class="comment-form-field-textarea"><textarea id="comment" name="comment" required="required"></textarea></p>'; // phpcs:ignore Generic.Files.LineLength.TooLong
            $defaults['submit_button'] = '<button type="submit" name="%1$s" id="%2$s" class="%3$s" value="%4$s">%4$s</button>'; // phpcs:ignore Generic.Files.LineLength.TooLong

            return $defaults;
        }, 5);
        add_filter('comment_form_fields', static function (array $fields): array {
            $comment = $fields['comment'];
            unset($fields['comment']);

            return [
                'author' => '<p class="comment-form-field-input-author"><input id="author" name="author" type="text"></p>',
                'email' => '<p class="comment-form-field-input-email"><input id="email" name="email" type="text"></p>',
                'url' => '',
                'cookies' => '',
                'comment' => $comment,
            ];
        });

        $html = $this->getForm();
        $this->assertStringContainsString('has-labels-inside', $html);
        $this->assertStringContainsString('comment-form-field-textarea', $html);
        $this->assertFields($html);
    }

    /**
     * @param string $html
     */
    private function assertFields(string $html): void
    {
        $this->assertStringContainsString(
            sprintf(
                '<input type="hidden" name="wscs_token" value="" data-wscs-endpoint="%s" data-wscs-post="%d">',
                esc_url(TokenRoute::getUrl()),
                $this->post_id
            ),
            $html
        );
        $this->assertMatchesRegularExpression(
            '#<p class="wp-stop-comment-spam-field" style="position:absolute;[^"]+" aria-hidden="true">'
            . '<label for="wscs_website-\d+">Leave this field empty</label>'
            . '<input type="text" name="wscs_website" id="wscs_website-\d+" value="" tabindex="-1" autocomplete="off">'
            . '</p>#',
            $html
        );
        $this->assertStringContainsString('<noscript><p class="wp-stop-comment-spam-noscript">', $html);

        // Inside the form: after its button, before its end.
        $token = strpos($html, 'name="wscs_token"');
        $this->assertGreaterThan(strpos($html, 'name="submit"'), $token);
        $this->assertLessThan(strpos($html, '</form>'), $token);
    }

    /**
     * @return string
     */
    private function getForm(): string
    {
        return get_echo(comment_form(...), [[], $this->post_id]);
    }
}
