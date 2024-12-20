<?php
/**
 * Plugin Name: Stop Comment Spam
 * Description: The easiest way to prevent comment spam in the WordPress.
 * Author: Austin Passy
 * Author URI: https://austin.passy.co/
 * Version: 0.1.0
 * Requires at least: 6.6
 * Tested up to: 6.7.1
 * Requires PHP: 8.1
 * Plugin URI: https://github.com/thefrosty/wp-stop-comment-spam
 * GitHub Plugin URI: https://github.com/thefrosty/wp-stop-comment-spam
 * Primary Branch: main
 * Release Asset: true
 */

namespace TheFrosty\WpStopCommentSpam;

defined('ABSPATH') || exit;

use TheFrosty\WpStopCommentSpam\Comments\CommentForm;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
use function add_action;
use function comments_open;
use function defined;
use function is_admin;
use function is_readable;
use function is_singular;

if (is_readable(__DIR__ . '/vendor/autoload.php')) {
    include_once __DIR__ . '/vendor/autoload.php';
}

$plugin = PluginFactory::create('stop-comment-spam');
$plugin->addOnCondition(CommentForm::class, static fn(): bool => is_singular() && comments_open());

if (is_admin()) {
    $plugin->add(new DisablePluginUpdateCheck());
}

add_action('plugins_loaded', static function () use ($plugin): void {
    $plugin->initialize();
});
