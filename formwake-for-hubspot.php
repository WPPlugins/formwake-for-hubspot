<?php
/**
 * Plugin Name:       FormWake for HubSpot
 * Description:       Lazy-loads forms from the new HubSpot form editor, keeps them independent of marketing consent and pushes clean dataLayer events for GTM.
 * Version:           0.1.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Cedric Borkowski
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       formwake-for-hubspot
 * Domain Path:       /languages
 *
 * @package FormWakeForHubSpot
 */

defined( 'ABSPATH' ) || exit;

/*
 * Central identity constants. Option names, script handles and hook names are
 * derived from these. Note: the text domain, class names and function names
 * must remain string literals for WPCS and i18n tooling, so renaming the
 * plugin still requires a search/replace (see CLAUDE.md).
 */
define( 'FORMWAKE_VERSION', '0.1.0' );
define( 'FORMWAKE_NAME', 'FormWake for HubSpot' );
define( 'FORMWAKE_SLUG', 'formwake-for-hubspot' );
define( 'FORMWAKE_PREFIX', 'formwake_' );
define( 'FORMWAKE_FILE', __FILE__ );
define( 'FORMWAKE_PATH', plugin_dir_path( __FILE__ ) );
define( 'FORMWAKE_URL', plugin_dir_url( __FILE__ ) );

require_once FORMWAKE_PATH . 'includes/class-formwake-options.php';
require_once FORMWAKE_PATH . 'includes/class-formwake-settings.php';
require_once FORMWAKE_PATH . 'includes/class-formwake-assets.php';
require_once FORMWAKE_PATH . 'includes/class-formwake-shortcode.php';
require_once FORMWAKE_PATH . 'includes/class-formwake-plugin.php';

add_action( 'plugins_loaded', array( 'FormWake_Plugin', 'instance' ) );

/*
 * Create the option on activation so the first save goes through update_option()
 * (otherwise add_option() runs the sanitize callback twice and shows duplicate errors).
 */
register_activation_hook(
	__FILE__,
	static function () {
		add_option( FormWake_Options::option_name(), FormWake_Options::defaults() );
	}
);
