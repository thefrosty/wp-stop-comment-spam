# AGENTS.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Package Overview

Stop Comment Spam is a WordPress plugin that refuses comments that don't come from the comment form in a browser. It has
no settings, no CAPTCHA and no outside service.

It's only installed with Composer: there's no bundled `vendor/`, release ZIP or update checker.

## Development Commands

```bash
# Run all tests (PHP_CodeSniffer + PHPUnit)
composer tests

# Run PHP_CodeSniffer only
composer phpcs

# Run PHP Code Beautifier and Fixer only
composer phpcs:fix

# Run PHPUnit only
composer phpunit

# Run PHPUnit with HTML coverage report (90% of lines required)
composer phpunit:coverage
```

PHPUnit needs a MySQL or MariaDB database. `tests/wp-tests-config.php` reads `WORDPRESS_DB_NAME`, `WORDPRESS_DB_USER`,
`WORDPRESS_DB_PASS` and `WORDPRESS_DB_HOST`.

## Architecture Overview

- `wp-stop-comment-spam.php` - Main plugin file, bootstraps the plugin using `PluginFactory`.
- `assets/js/comment-form.js` - Gets the token when somebody starts to use the form, and holds a submit back until the
  token is there and old enough. No dependencies, no build step.

| Component               | Path                            | Purpose                                                        |
|-------------------------|---------------------------------|----------------------------------------------------------------|
| `Api\TokenRoute`        | `src/Api/TokenRoute.php`        | `POST wp-stop-comment-spam/v1/token`: a token for a post       |
| `Comments\CommentForm`  | `src/Comments/CommentForm.php`  | The honeypot and token fields, and the script                  |
| `Comments\Reason`       | `src/Comments/Reason.php`       | Enum: why a comment was blocked                                |
| `Comments\Verification` | `src/Comments/Verification.php` | Refuses comments from the form, and trackbacks                 |
| `Token`                 | `src/Token.php`                 | Makes, signs and verifies tokens; remembers the ones that were used |

- The token isn't in the page's HTML on purpose: a page from a cache would have one that's too old, and a bot that only
  reads the page would get one. Don't print it with the form.
- The fields come from the `comment_form` action, not from the `comment_form_fields` or `comment_form_defaults` filters:
  themes such as Blocksy rebuild what those filters return.
- `Verification` uses `pre_comment_on_post`, which only runs for `wp-comments-post.php`. Don't move the checks to
  `preprocess_comment` or `pre_comment_approved`: replies from the admin and comments from other code have no token.
- A refused comment gets one message, whatever the reason. Keep it that way: the reason is for the
  `wp_stop_comment_spam_blocked` action, not for a bot.
- The token route takes POST, so that caches leave it alone, and answers with `Cache-Control: no-store`.

## Coding Standards

- PHP 8.4+ with strict types
- Rules come from the shared `TheFrostyCodingStandard` ([thefrosty/coding-standard](https://github.com/thefrosty/coding-standard))
- No magic strings or numbers where a class constant exists; constants are in alphabetical order
- Don't require a package that `thefrosty/wp-utilities` already brings

## Release Process

1. Set the new version in `wp-stop-comment-spam.php`, and add it to `CHANGELOG.md`.
2. Push the version's tag, such as `1.2.3`, for a version that's on `main`. Or make the change in a branch named
   `release/1.2.3`: merging it makes the tag too.

`.github/workflows/publish.yml` then publishes the GitHub release with GitHub's notes, and updates the download on the
store (with the `EDD_STORE_USER` and `EDD_STORE_APPLICATION_PASSWORD` secrets). It fails when the tag isn't the version in
the plugin's header. A version with letters, such as `1.2.3-RC1`, is a pre-release, which the store doesn't get. There's
no ZIP.
