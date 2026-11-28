<?php
/**
 * Frontend assets: loader script, inline configuration and script attributes.
 *
 * @package FormWakeForHubSpot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the frontend loader and enqueues it only when a form is rendered.
 */
class FormWake_Assets {

	/**
	 * HubSpot Meetings embed script (fixed URL, same for all regions).
	 */
	const MEETINGS_SCRIPT_URL = 'https://static.hsappstatic.net/MeetingsEmbed/ex/MeetingsEmbedCode.js';

	/**
	 * Options service.
	 *
	 * @var FormWake_Options
	 */
	private $options;

	/**
	 * Whether the inline configuration has already been attached.
	 *
	 * @var bool
	 */
	private $config_added = false;

	/**
	 * Constructor.
	 *
	 * @param FormWake_Options $options Options service.
	 */
	public function __construct( FormWake_Options $options ) {
		$this->options = $options;
	}

	/**
	 * Script handle of the frontend loader.
	 *
	 * @return string
	 */
	public static function handle() {
		return str_replace( '_', '-', FORMWAKE_PREFIX ) . 'frontend';
	}

	/**
	 * Hooks into WordPress.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register' ) );
		add_filter( 'script_loader_tag', array( $this, 'filter_script_tag' ), 10, 2 );
	}

	/**
	 * Registers (but does not enqueue) the loader script.
	 *
	 * @return void
	 */
	public function register() {
		if ( wp_script_is( self::handle(), 'registered' ) ) {
			return;
		}
		wp_register_script(
			self::handle(),
			FORMWAKE_URL . 'assets/js/formwake-frontend.js',
			array(),
			FORMWAKE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Enqueues the loader and attaches the configuration once per page.
	 * Called by the shortcode (and later by blocks/modules) when a form is rendered.
	 *
	 * @return void
	 */
	public function enqueue() {
		// Page builders may render shortcodes before wp_enqueue_scripts has fired.
		$this->register();
		wp_enqueue_script( self::handle() );

		if ( $this->config_added ) {
			return;
		}
		$this->config_added = true;

		wp_add_inline_script(
			self::handle(),
			'window.formwakeConfig = ' . wp_json_encode( $this->frontend_config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES ) . ';',
			'before'
		);
	}

	/**
	 * Configuration passed to the frontend script. Built only from validated options.
	 *
	 * @return array<string, mixed>
	 */
	public function frontend_config() {
		$o = $this->options->all();

		$config = array(
			'portalId'          => $o['portal_id'],
			'region'            => $o['region'],
			'embedType'         => $o['embed_type'],
			'scriptUrl'         => self::embed_script_url( $o['portal_id'], $o['region'], $o['embed_type'] ),
			'meetingsScriptUrl' => self::MEETINGS_SCRIPT_URL,
			'lazy'              => (bool) $o['lazy_load'],
			'rootMargin'        => $o['root_margin'],
			'events'            => array(
				'ready'   => $o['event_ready'],
				'submit'  => $o['event_submit'],
				'error'   => $o['event_error'],
				'meeting' => $o['event_meeting'],
			),
			// Debug output only for logged-in administrators.
			'debug'             => $o['debug'] && current_user_can( 'manage_options' ),
			'scriptAttr'        => $this->script_attributes( 'embed' ),
		);

		/**
		 * Filters the configuration passed to the frontend script.
		 *
		 * @param array<string, mixed> $config  Frontend configuration.
		 * @param array<string, mixed> $options Validated plugin options.
		 */
		return apply_filters( 'formwake_frontend_config', $config, $o );
	}

	/**
	 * Builds the HubSpot embed script URL from whitelisted values.
	 *
	 * @param string $portal_id  Portal ID (digits).
	 * @param string $region     One of FormWake_Options::REGIONS.
	 * @param string $embed_type One of FormWake_Options::EMBED_TYPES.
	 * @return string Empty string if the input is invalid.
	 */
	public static function embed_script_url( $portal_id, $region, $embed_type ) {
		if ( ! preg_match( FormWake_Options::PATTERN_PORTAL_ID, (string) $portal_id )
			|| ! in_array( $region, FormWake_Options::REGIONS, true )
			|| ! in_array( $embed_type, FormWake_Options::EMBED_TYPES, true ) ) {
			return '';
		}
		$host = 'na1' === $region ? 'js.hsforms.net' : 'js-' . $region . '.hsforms.net';
		$path = 'html' === $embed_type ? '/forms/embed/developer/' : '/forms/embed/';
		return esc_url_raw( 'https://' . $host . $path . $portal_id . '.js' );
	}

	/**
	 * Extra attributes for script tags, e.g. cookie banner exceptions.
	 *
	 * @param string $context "loader" (this plugin's own script tags) or "embed" (the HubSpot script).
	 * @return array<string, string> Sanitized attribute name => value pairs.
	 */
	public function script_attributes( $context ) {
		/**
		 * Filters extra attributes added to script tags so cookie banners do not block them.
		 *
		 * Example: return array( 'data-cookieconsent' => 'ignore' ); // Cookiebot
		 *
		 * @param array<string, string> $attributes Attribute name => value. Empty value renders as name="".
		 * @param string                $context    "loader" or "embed".
		 */
		$attributes = apply_filters( 'formwake_script_attributes', array(), $context );
		return self::sanitize_attributes( is_array( $attributes ) ? $attributes : array() );
	}

	/**
	 * Drops attribute names that could change script behavior or inject handlers.
	 *
	 * @param array<mixed, mixed> $attributes Raw attributes.
	 * @return array<string, string>
	 */
	public static function sanitize_attributes( array $attributes ) {
		$blocked = array( 'src', 'type', 'id', 'integrity', 'crossorigin', 'nonce', 'srcdoc', 'href' );
		$clean   = array();
		foreach ( $attributes as $name => $value ) {
			$name = strtolower( trim( (string) $name ) );
			if ( ! preg_match( '/^[a-z][a-z0-9_.:-]{0,63}$/D', $name )
				|| 0 === strpos( $name, 'on' )
				|| in_array( $name, $blocked, true )
				|| ! is_scalar( $value ) ) {
				continue;
			}
			$clean[ $name ] = (string) $value;
		}
		return $clean;
	}

	/**
	 * Adds the filtered attributes to this plugin's own <script> tags (file + inline config).
	 *
	 * @param string $tag    Full HTML for the script handle, including inline scripts.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public function filter_script_tag( $tag, $handle ) {
		if ( self::handle() !== $handle ) {
			return $tag;
		}
		$attributes = $this->script_attributes( 'loader' );
		if ( empty( $attributes ) ) {
			return $tag;
		}
		$html = '';
		foreach ( $attributes as $name => $value ) {
			$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		return preg_replace( '/<script\b/i', '<script' . $html, $tag );
	}
}
