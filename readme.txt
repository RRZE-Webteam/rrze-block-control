=== Plugin Name: RRZE Block Control ===
Version: 1.1.0
Plugin URI:
GitHub Issue URL:
Author: RRZE-Webteam <webmaster@fau.de>
Author URI: https://www.wp.rrze.fau.de
Licence: GNU General Public License v3
Licence URI: http://www.gnu.org/licenses/gpl-3.0.html
Requires at least: 6.7
Tested up to: 7.0
Requires PHP: 8.2
Text Domain: rrze-block-control
Tags: blocks, block editor, gutenberg, user roles, permissions

Control which blocks are available per user role in the WordPress block editor.

== Description ==

RRZE Block Control lets administrators define which Gutenberg blocks are available for each user role. Blocks can be restricted on a per-role basis via a dedicated settings page under Settings → RRZE Block Control.

**Features:**

* Role-based block restrictions
* Supports all registered blocks, grouped by category
* Parent–child block relationships are respected
* Administrators are always exempt from restrictions
* Lightweight — no external dependencies

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate the plugin in the WordPress admin under **Plugins**.
3. Go to **Settings → RRZE Block Control** and configure the restrictions per role.

== Frequently Asked Questions ==

= Can administrators be restricted too? =

No. Administrators are always exempt from block restrictions.

= Does this work with custom roles? =

Yes. All roles registered in WordPress are listed on the settings page.

== Changelog ==

= 1.1.0 =
* Code quality improvements: input sanitization, redirect-after-POST, recursion guards
* Fixed: option initialization moved to activation hook
* Fixed: `wp_safe_redirect()` now runs before HTML output

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 1.1.0 =
Code quality and stability improvements. Update recommended.