# Changelog

## 1.0.1

- Changed: `TokenRoute::NAMESPACE` is now `TokenRoute::ROUTE_NAMESPACE`, because PHP 8.6 deprecates class constants with
  the old name.

## 1.0.0

A rewrite. Before, the plugin only changed the comment form's address with JavaScript, and nothing on the server checked
a comment.

- Added: a comment from the form needs a signed token for its post. A browser gets the token from the REST API when
  somebody starts to use the form. It can't be used in its first 3 seconds, after a day, or twice.
- Added: a honeypot field that people can't see.
- Added: trackbacks are refused, unless the `wp_stop_comment_spam_allow_trackbacks` filter allows them.
- Added: the `wp_stop_comment_spam_blocked` action, and filters for the checks, the message and the token's ages.
- Changed: the fields come from the `comment_form` action, so they're in every form that `comment_form()` makes, such
  as Blocksy's, the Comments Form block's and WooCommerce's reviews.
- Changed: requires PHP 8.4, WordPress 7.0 and `thefrosty/wp-utilities` 4. It's only installed with Composer.
- Removed: the `wp_stop_comment_spam_comment_form_ids` filter, which isn't needed: the script finds the form itself.
- Removed: the empty form `action`, which lost the comment of anybody without JavaScript without telling them.
