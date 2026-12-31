# Stop Comment Spam

![Build Status](https://github.com/thefrosty/wp-stop-comment-spam/actions/workflows/main.yml/badge.svg)

Stops comment spam in WordPress without a CAPTCHA, an account or an outside service. There's nothing to set up.

A comment from the comment form is only accepted when it:

- has a **signed token** for its post. A browser gets the token from the REST API when somebody starts to use the form,
  so code that only reads the page, or that posts straight to `wp-comments-post.php`, has none.
- comes **at least 3 seconds** after its token, and within a day. The script waits when somebody is faster than that.
- uses a token that **wasn't used before**.
- leaves the **honeypot** field, which people can't see, empty.

Trackbacks are refused too: nothing checks who sent one. Pingbacks, which WordPress verifies, still work.

A refused comment gets a "403 Forbidden" page that asks to go back and try again, before WordPress, or a plugin such as
Akismet, does anything with it. The page doesn't say which check failed.

## What it doesn't do

It stops bots, not people: spam that somebody types by hand, or that a bot in a real browser sends, gets through to
WordPress' own moderation and to plugins such as Akismet, which it works alongside.

Only comments from the form are checked. Replies from the admin, comments over the REST API (which needs a logged-in user
unless a site changed that) and comments that code inserts aren't touched.

Commenting needs JavaScript. Without it, the form says so.

## Requirements

- PHP 8.4+
- WordPress 7.0+
- The REST API has to be reachable for visitors: the token comes from `POST /wp-json/wp-stop-comment-spam/v1/token`.
  Its answer is never to be cached (`Cache-Control: no-store`); pages with a comment form can be.

## Installation

It's only installed with [Composer](https://getcomposer.org/), on a site that loads Composer's autoloader. The
repository is private, so Composer has to be told where it is, and needs a GitHub token that can read it:

```shell
composer config repositories.wp-stop-comment-spam vcs https://github.com/thefrosty/wp-stop-comment-spam
composer require thefrosty/wp-stop-comment-spam
```

## Themes

The fields are added with the `comment_form` action, at the end of every form that `comment_form()` makes. A theme can
change the form's fields, ID, classes and button as it likes. That covers:

- [Blocksy](https://wordpress.org/themes/blocksy/), which rebuilds and reorders the fields and has its own button
- block themes, with the Comments Form block
- WooCommerce's product reviews

A form that isn't made by `comment_form()` has to run the action itself, inside the `<form>`:

```php
do_action('comment_form', get_the_ID());
```

## Hooks

| Hook                                    | Type   | What it's for                                                                      |
|-----------------------------------------|--------|------------------------------------------------------------------------------------|
| `wp_stop_comment_spam_blocked`          | Action | A comment was blocked. Gets the `Reason` and the post's ID.                        |
| `wp_stop_comment_spam_verify`           | Filter | Return `false` to skip the checks for a comment from the form. Gets the post's ID. |
| `wp_stop_comment_spam_allow_trackbacks` | Filter | Return `true` to accept trackbacks. Gets the post's ID.                            |
| `wp_stop_comment_spam_message`          | Filter | What somebody sees when their comment is refused. Gets the `Reason`.               |
| `wp_stop_comment_spam_token_min_age`    | Filter | Seconds between a token and its comment (3). `0` turns the wait off.               |
| `wp_stop_comment_spam_token_max_age`    | Filter | Seconds a token can be used for (a day).                                           |

Each has a class constant, such as `Verification::ACTION_BLOCKED`.

```php
use TheFrosty\WpStopCommentSpam\Comments\Reason;
use TheFrosty\WpStopCommentSpam\Comments\Verification;

add_action(Verification::ACTION_BLOCKED, static function (Reason $reason, int $post_id): void {
    error_log("Blocked a comment on post $post_id: $reason->value");
}, 10, 2);
```

The reasons are `honeypot`, `token_missing`, `token_invalid`, `token_too_fast`, `token_expired`, `token_used` and
`trackback`.

## Development

```shell
composer install
composer tests
```

PHPUnit needs a MySQL or MariaDB database; see `AGENTS.md`.

## License

MIT. See `LICENSE`.
