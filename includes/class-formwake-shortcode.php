<?php
/**
 * Shortcode [formwake].
 *
 * @package FormWakeForHubSpot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders a lazy-loading placeholder for a HubSpot form.
 */
class FormWake_Shortcode {

	const TAG                = 'formwake';
	const PATTERN_FORM_ID    = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';
	const DEFAULT_MIN_HEIGHT = 400;
	const MAX_MIN_HEIGHT     = 3000;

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
