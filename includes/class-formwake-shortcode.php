<?php
/**
 * Shortcodes [formwake] (forms) and [formwake_meeting] (HubSpot Meetings scheduler).
 *
 * @package FormWakeForHubSpot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders lazy-loading placeholders for HubSpot forms and meeting schedulers.
 */
class FormWake_Shortcode {

	const TAG                        = 'formwake';
	const TAG_MEETING                = 'formwake_meeting';
	const PATTERN_FORM_ID            = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';
	const PATTERN_MEETING_HOST       = '/^meetings(-[a-z0-9]+)?\.hubspot\.com$/D';
	const PATTERN_MEETING_PATH       = '/^\/[A-Za-z0-9._~\/-]{1,200}$/D';
	const PATTERN_MEETING_PARAM      = '/^[A-Za-z0-9_.-]{1,64}$/D';
	const MAX_MEETING_PARAMS         = 10;
	const DEFAULT_MIN_HEIGHT         = 400;
	const DEFAULT_MEETING_MIN_HEIGHT = 700;
	const MAX_MIN_HEIGHT             = 3000;

	/**
	 * Options service.
	 *
	 * @var FormWake_Options
	 */
	private $options;

	/**
	 * Assets component.
	 *
	 * @var FormWake_Assets
	 */
	private $assets;

	/**
	 * Constructor.
	 *
	 * @param FormWake_Options $options Options service.
	 * @param FormWake_Assets  $assets  Assets component.
	 */
	public function __construct( FormWake_Options $options, FormWake_Assets $assets ) {
		$this->options = $options;
		$this->assets  = $assets;
	}

	/**
	 * Registers the shortcode.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_shortcode( self::TAG, array( $this, 'handle' ) );
		add_shortcode( self::TAG_MEETING, array( $this, 'handle_meeting' ) );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function handle( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'         => '',
				'min_height' => self::DEFAULT_MIN_HEIGHT,
			),
			$atts,
			self::TAG
		);
		return $this->render_form( $atts['id'], $atts['min_height'] );
	}

	/**
	 * Meeting shortcode callback.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function handle_meeting( $atts ) {
		$atts = shortcode_atts(
			array(
				'url'        => '',
				'min_height' => self::DEFAULT_MEETING_MIN_HEIGHT,
			),
			$atts,
			self::TAG_MEETING
		);
		return $this->render_meeting( $atts['url'], $atts['min_height'] );
	}

	/**
	 * Renders a meeting scheduler placeholder. Shared entry point for shortcode and future blocks/modules.
	 * Needs no portal ID: the meeting link already identifies the HubSpot user.
	 *
	 * @param mixed $url        Raw meeting link, e.g. https://meetings-eu1.hubspot.com/jane.
	 * @param mixed $min_height Raw minimum height in px.
	 * @return string HTML.
	 */
	public function render_meeting( $url, $min_height ) {
		$url = self::validate_meeting_url( $url );
		if ( '' === $url ) {
			return $this->editor_notice( __( 'FormWake: the meeting link is missing or not a HubSpot meeting link (https://meetings.hubspot.com/… or https://meetings-eu1.hubspot.com/…).', 'formwake-for-hubspot' ) );
		}

		$min_height = self::validate_min_height( $min_height );
		$this->assets->enqueue();

		$style = $min_height > 0 ? 'min-height:' . $min_height . 'px' : '';

		return sprintf(
			'<div class="formwake-meeting" data-formwake-meeting-url="%1$s"%2$s></div>',
			esc_url( $url ),
			'' !== $style ? ' style="' . esc_attr( $style ) . '"' : ''
		);
	}

	/**
	 * Returns a normalized HubSpot meeting link (https, HubSpot meetings host, plain path), otherwise an empty string.
	 *
	 * Query parameters from HubSpot's embed code (e.g. prefilled properties like ?interesse_an=…) are kept:
	 * each name must be a plain identifier, each value is re-encoded. "embed" is dropped (the frontend adds it),
	 * the fragment is dropped.
	 *
	 * @param mixed $url Raw value.
	 * @return string
	 */
	public static function validate_meeting_url( $url ) {
		if ( ! is_scalar( $url ) ) {
			return '';
		}
		$parts = wp_parse_url( trim( (string) $url ) );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'], $parts['path'] )
			|| 'https' !== strtolower( $parts['scheme'] )
			|| isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) ) {
			return '';
		}
		$host = strtolower( $parts['host'] );
		$path = rtrim( $parts['path'], '/' );
		if ( ! preg_match( self::PATTERN_MEETING_HOST, $host ) || ! preg_match( self::PATTERN_MEETING_PATH, $path )
			|| false !== strpos( $path, '..' ) ) {
			return '';
		}
		return 'https://' . $host . $path . self::meeting_query( isset( $parts['query'] ) ? $parts['query'] : '' );
	}

	/**
	 * Rebuilds a meeting link query string from validated, re-encoded parameters.
	 *
	 * @param string $query Raw query string without "?".
	 * @return string "" or "?name=value&…".
	 */
	private static function meeting_query( $query ) {
		$pairs = array();
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair || count( $pairs ) >= self::MAX_MEETING_PARAMS ) {
				continue;
			}
			$kv    = explode( '=', $pair, 2 );
			$name  = rawurldecode( $kv[0] );
			$value = isset( $kv[1] ) ? rawurldecode( str_replace( '+', ' ', $kv[1] ) ) : '';
			if ( 'embed' === strtolower( $name ) || ! preg_match( self::PATTERN_MEETING_PARAM, $name )
				|| strlen( $value ) > 200 || preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
				continue;
			}
			$pairs[] = rawurlencode( $name ) . '=' . rawurlencode( $value );
		}
		return $pairs ? '?' . implode( '&', $pairs ) : '';
	}

	/**
	 * Renders the placeholder. Shared entry point for shortcode and future blocks/modules.
	 *
	 * @param mixed $form_id    Raw form ID.
	 * @param mixed $min_height Raw minimum height in px.
	 * @return string HTML.
	 */
	public function render_form( $form_id, $min_height ) {
		$form_id = self::validate_form_id( $form_id );
		if ( '' === $form_id ) {
			return $this->editor_notice( __( 'FormWake: the form ID is missing or not a valid HubSpot form ID (UUID).', 'formwake-for-hubspot' ) );
		}
		if ( ! $this->options->is_configured() ) {
			return $this->editor_notice( __( 'FormWake: please enter your HubSpot portal ID under Settings → FormWake.', 'formwake-for-hubspot' ) );
		}

		$min_height = self::validate_min_height( $min_height );
		$this->assets->enqueue();

		$style = $min_height > 0 ? 'min-height:' . $min_height . 'px' : '';

		return sprintf(
			'<div class="formwake-form" data-formwake-form-id="%1$s"%2$s></div>',
			esc_attr( $form_id ),
			'' !== $style ? ' style="' . esc_attr( $style ) . '"' : ''
		);
	}

	/**
	 * Returns the lowercased form ID if it is a UUID, otherwise an empty string.
	 *
	 * @param mixed $form_id Raw value.
	 * @return string
	 */
	public static function validate_form_id( $form_id ) {
		$form_id = is_scalar( $form_id ) ? strtolower( trim( (string) $form_id ) ) : '';
		return preg_match( self::PATTERN_FORM_ID, $form_id ) ? $form_id : '';
	}

	/**
	 * Clamps the minimum height to 0..MAX_MIN_HEIGHT.
	 *
	 * @param mixed $min_height Raw value.
	 * @return int
	 */
	public static function validate_min_height( $min_height ) {
		return min( absint( is_scalar( $min_height ) ? $min_height : 0 ), self::MAX_MIN_HEIGHT );
	}

	/**
	 * A configuration hint visible only to users who can edit content; empty for visitors.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private function editor_notice( $message ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return '<div class="formwake-notice" style="padding:1em;border:2px dashed #d63638;color:#d63638;">'
			. esc_html( $message )
			. '</div>';
	}
}
