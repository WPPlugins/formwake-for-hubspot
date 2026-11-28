<?php
/**
 * Plugin orchestrator: wires the components together.
 *
 * @package FormWakeForHubSpot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Boots all components. Contains no business logic of its own.
 */
final class FormWake_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var FormWake_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Shared options service.
	 *
	 * @var FormWake_Options
	 */
	private $options;

	/**
	 * Frontend assets component.
	 *
	 * @var FormWake_Assets
	 */
	private $assets;

	/**
	 * Returns (and on first call creates) the plugin instance.
	 *
	 * @return FormWake_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Private constructor; use instance().
	 */
	private function __construct() {
		$this->options = new FormWake_Options();
		$this->assets  = new FormWake_Assets( $this->options );
	}

	/**
	 * Registers hooks of all components.
	 *
	 * @return void
	 */
	private function boot() {
		$this->assets->register_hooks();
		( new FormWake_Shortcode( $this->options, $this->assets ) )->register_hooks();

		if ( is_admin() ) {
			( new FormWake_Settings( $this->options ) )->register_hooks();
		}

		/**
		 * Fires after the plugin has booted. Extensions (e.g. a Pro add-on) hook in here.
		 *
		 * Public hook names are literal strings on purpose: they are API and must not
		 * change silently when FORMWAKE_PREFIX changes.
		 *
		 * @param FormWake_Plugin $plugin Plugin instance.
		 */
		do_action( 'formwake_loaded', $this );
	}

	/**
	 * Options service accessor for extensions.
	 *
	 * @return FormWake_Options
	 */
	public function options() {
		return $this->options;
	}

	/**
	 * Assets component accessor for extensions.
	 *
	 * @return FormWake_Assets
	 */
	public function assets() {
		return $this->assets;
	}
}
