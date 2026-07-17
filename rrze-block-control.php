<?php

/*
 * Plugin Name: RRZE Block Control
 * Plugin URL: https://www.rrze.fau.de
 * description: Control which blocks are available per user role in the WordPress block editor.
 * Author: RRZE Webteam
 * Author URI: https://www.rrze.fau.de
 * Version: 1.1.0
 * License: GPL3
 * Text domain: rrze-block-control
 * Domain Path: /languages
 */

namespace RRZE\BlockControl;

defined('ABSPATH') || exit;

const RRZE_BLOCKCONTROL_PHP_VERSION = '8.2';
const RRZE_BLOCKCONTROL_WP_VERSION = '6.7';

// ==================================================
// Actions and Activation / Deactivation Hooks
// ==================================================
add_action('plugins_loaded', __NAMESPACE__ . '\\blockControlInit');
add_action('init', __NAMESPACE__ . '\\blockControlLoadTextdomain');
add_action('wp_initialize_site', __NAMESPACE__ . '\\blockControlInitializeSite');

register_activation_hook(__FILE__, __NAMESPACE__ . '\\blockControlPluginActivation');
register_deactivation_hook(__FILE__, __NAMESPACE__ . '\\blockControlPluginDeactivation');

// ==================================================
// Plugin Initialization, Activation and Deactivation
// ==================================================
/**
 * Initializes the Plugin
 *
 * Runs on plugins_loaded WP action and initializes the Plugin.
 * It might rely on an activation function that could run before this function to Setup the Options.
 * @return void
 */
function blockControlInit(): void
{
    blockControlIncludeAutoloader();
    blockControlEnsureOption(); // idempotent — runs on every request
    new Main();
}

/**
 * Plugin Activation Function
 */
function blockControlPluginActivation(): void
{
    blockControlLoadTextdomain();
    blockControlCheckSystemRequirements();
    blockControlIncludeAutoloader();

    blockControlEnsureOption(); // ← statt inline add_option()

    // Create initial snapshot of all currently registered blocks
    // so that no admin notice is shown on first installation
    $registry = new \RRZE\BlockControl\Blocks\BlockRegistry();
    $registry->markNewBlocksAsSeen();
}

/**
 * Plugin Deactivation Function
 */
function blockControlPluginDeactivation(): void
{
    blockControlIncludeAutoloader();

    // Your required deactivation logic here.
    // For example wiping the wp transients of your plugin if needed
}

// ==================================================
// Helper functions | Autoload | System Check | Textdomain Loading
// ==================================================
/**
 * Include the Composer Autoloader
 *
 * The PSR-4 Autloader in Composer makes it possible to rely on PHP classes
 * inside our includes directory. It is configured in the Composer config file.
 * For now just be aware, that you could also replace the comoposer autoloader with a
 * PSR-4 Autloading-Code-Snippet.
 */
function blockControlIncludeAutoloader(): void
{
    if (file_exists(dirname(__FILE__) . '/vendor/autoload.php')) {
        require_once(dirname(__FILE__) . '/vendor/autoload.php');
    }
}

/**
 * Load the Textdomain for localization (l10n).
 *
 * This is only required, if we host our plugin on GitHub, etc.
 * On the official WordPress Org site is it enough to just define the Textdomain
 * in the Plugin comment at the beginning of this file
 */
function blockControlLoadTextdomain(): void
{
    load_plugin_textdomain('rrze-block-control', false, dirname(plugin_basename(__FILE__)) . '/languages/');
}

/**
 * Checks the System Requirements and deactivates the Plugin in case of violation
 *
 * Checks the System Requirements for in L16,L17 defined WP- and PHP-Version.
 * If the check fails, the Plugin is deactivated network-wide
 * @return void
 */
function blockControlCheckSystemRequirements(): void
{
    $error = '';
    if (version_compare(PHP_VERSION, RRZE_BLOCKCONTROL_PHP_VERSION, '<')) {
        $error = sprintf(__('Your server is running PHP version %2$s. Please upgrade at least to PHP version %s.', 'rrze-block-control'), PHP_VERSION, RRZE_BLOCKCONTROL_PHP_VERSION);
    }

    if (version_compare($GLOBALS['wp_version'], RRZE_BLOCKCONTROL_WP_VERSION, '<')) {
        $error = sprintf(__('Your Wordpress version is %2$s. Please upgrade at least to Wordpress version %s.', 'rrze-block-control'), $GLOBALS['wp_version'], RRZE_BLOCKCONTROL_WP_VERSION);
    }

    if (!empty($error)) {
        deactivate_plugins(plugin_basename(__FILE__), FALSE, TRUE);
        wp_die(esc_html($error));
    }
}

/**
 * Ensures the blacklist option exists for the current site.
 * Safe to call on every request — add_option() does nothing if the option already exists.
 */
function blockControlEnsureOption(): void
{
    add_option('rrze_block_control_blacklist', [
        'pluginVersion' => '1.0.0',
        'userGenerated' => false,
        'blacklist' => [],
    ]);
}

/**
 * Initializes the blacklist option for a newly created site in a multisite network.
 *
 * @param \WP_Site $new_site
 */
function blockControlInitializeSite(\WP_Site $new_site): void
{
    switch_to_blog((int) $new_site->blog_id);
    blockControlEnsureOption();
    restore_current_blog();
}