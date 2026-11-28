<?php
/**
 * Removes all plugin data on uninstall.
 *
 * The main plugin file is not loaded here, so the option name is a literal.
 *
 * @package FormWakeForHubSpot
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $formwake_site_id ) {
		switch_to_blog( $formwake_site_id );
		delete_option( 'formwake_settings' );
		restore_current_blog();
	}
} else {
	delete_option( 'formwake_settings' );
}
