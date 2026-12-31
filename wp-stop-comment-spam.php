<?php
/**
 * Plugin Name: Stop Comment Spam
 * Description: Stops comment spam without a CAPTCHA or an outside service: a signed token that only a browser gets, a honeypot and no trackbacks.
 * Author: Austin Passy
 * Author URI: https://austin.passy.co/
 * Version: 1.0.0
 * Requires at least: 7.0
 * Tested up to: 7.2.0
 * Requires PHP: 8.4
 * License: MIT
 * License URI: https://opensource.org/licenses/MIT
 * Text Domain: wp-stop-comment-spam
 * Plugin URI: https://github.com/thefrosty/wp-stop-comment-spam
 * Update URI: https://github.com/thefrosty/wp-stop-comment-spam
 */

namespace TheFrosty\WpStopCommentSpam;

defined('ABSPATH') || exit;

use TheFrosty\WpUtilities\Plugin\PluginFactory;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginAutoUpdates;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
use function defined;

$token = new Token();

PluginFactory::create('wp-stop-comment-spam', __FILE__)
    ->add(new Api\TokenRoute($token))
    ->add(new Comments\CommentForm())
    ->add(new Comments\Verification($token))
    // Composer owns updates, not WordPress.
    ->add(new DisablePluginAutoUpdates())
    ->add(new DisablePluginUpdateCheck())
    ->initialize();
