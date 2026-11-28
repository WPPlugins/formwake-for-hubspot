<?php
/**
 * Options service: defaults, validation and access to the plugin settings.
 *
 * @package FormWakeForHubSpot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for all plugin settings.
 *
 * Every value is validated on save (via the Settings API sanitize_callback)
 * and again on read, so tampered database values never reach the frontend.
 */
class FormWake_Options {

	const REGIONS     = array( 'na1', 'na2', 'eu1' );
	const EMBED_TYPES = array( 'frame', 'html' );

	const PATTERN_PORTAL_ID   = '/^\d{1,12}$/D';
	const PATTERN_ROOT_MARGIN = '/^\d{1,4}px$/D';
	const PATTERN_EVENT_NAME  = '/^[a-zA-Z0-9_\-]{1,64}$/D';

	/**
	 * Name of the single option row.
	 *
	 * @return string
	 */
	public static function option_name() {
		return FORMWAKE_PREFIX . 'settings';
	}

	/**
	 * Default values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'portal_id'     => '',
			'region'        => 'eu1',
			'embed_type'    => 'frame',
			'lazy_load'     => true,
			'root_margin'   => '200px',
			'event_ready'   => 'hubspot_form_ready',
			'event_submit'  => 'hubspot_form_submit',
			'event_error'   => 'hubspot_form_error',
			'event_meeting' => 'hubspot_meeting_booked',
			'debug'         => false,
		);
	}

	/**
	 * All settings, validated and merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function all() {
		$stored = get_option( self::option_name(), array() );
		return self::validate( is_array( $stored ) ? $stored : array(), self::defaults() );
	}

	/**
	 * A single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed|null Null for unknown keys.
	 */
	public function get( $key ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Whether the minimum configuration (portal ID) is present.
	 *
	 * @return bool
	 */
	public function is_configured() {
		return '' !== $this->get( 'portal_id' );
	}

	/**
	 * Settings API sanitize_callback. Invalid values keep the previously saved value.
	 *
	 * @param mixed $input Raw form input.
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ) {
		$previous = $this->all();
		$on_error = static function ( $key, $message ) {
			add_settings_error( self::option_name(), 'formwake_invalid_' . $key, $message, 'error' );
		};
		return self::validate( is_array( $input ) ? $input : array(), $previous, $on_error, true );
	}

	/**
	 * Validates raw values against the whitelists/patterns.
	 *
	 * Pure function (apart from the optional error callback) so it can be tested in isolation.
	 *
	 * @param array<string, mixed> $input           Raw values.
	 * @param array<string, mixed> $fallback        Values used when an input is missing or invalid.
	 * @param callable|null        $on_error        Called as ( $key, $message ) for each rejected value.
	 * @param bool                 $missing_is_off  Treat missing checkboxes as "off" (form submission semantics).
	 * @return array<string, mixed>
	 */
	public static function validate( array $input, array $fallback, $on_error = null, $missing_is_off = false ) {
		$out    = array();
		$reject = static function ( $key, $message ) use ( $on_error, $fallback, &$out ) {
			$out[ $key ] = $fallback[ $key ];
			if ( is_callable( $on_error ) ) {
				call_user_func( $on_error, $key, $message );
			}
		};

		// Portal ID: digits only; empty is allowed (plugin not configured yet).
		$portal_id = isset( $input['portal_id'] ) ? trim( self::scalar( $input['portal_id'] ) ) : $fallback['portal_id'];
		if ( '' === $portal_id || preg_match( self::PATTERN_PORTAL_ID, $portal_id ) ) {
			$out['portal_id'] = $portal_id;
		} else {
			$reject( 'portal_id', __( 'The HubSpot portal ID may only contain digits.', 'formwake-for-hubspot' ) );
		}

		// Region and embed type: strict whitelists.
		$whitelists = array(
			'region'     => array( self::REGIONS, __( 'Unknown HubSpot region.', 'formwake-for-hubspot' ) ),
			'embed_type' => array( self::EMBED_TYPES, __( 'Unknown embed type.', 'formwake-for-hubspot' ) ),
		);
		foreach ( $whitelists as $key => $rule ) {
			$value = isset( $input[ $key ] ) ? self::scalar( $input[ $key ] ) : $fallback[ $key ];
			if ( in_array( $value, $rule[0], true ) ) {
				$out[ $key ] = $value;
			} else {
				$reject( $key, $rule[1] );
			}
		}

		// Checkboxes.
		foreach ( array( 'lazy_load', 'debug' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = (bool) $input[ $key ];
			} else {
				$out[ $key ] = $missing_is_off ? false : (bool) $fallback[ $key ];
			}
		}

		// IntersectionObserver rootMargin, e.g. "200px".
		$root_margin = isset( $input['root_margin'] ) ? trim( self::scalar( $input['root_margin'] ) ) : $fallback['root_margin'];
		if ( preg_match( self::PATTERN_ROOT_MARGIN, $root_margin ) ) {
			$out['root_margin'] = $root_margin;
		} else {
			$reject( 'root_margin', __( 'The root margin must be a pixel value between 0px and 9999px, e.g. "200px".', 'formwake-for-hubspot' ) );
		}

		// dataLayer event names.
		foreach ( array( 'event_ready', 'event_submit', 'event_error', 'event_meeting' ) as $key ) {
			$value = isset( $input[ $key ] ) ? trim( self::scalar( $input[ $key ] ) ) : $fallback[ $key ];
			if ( preg_match( self::PATTERN_EVENT_NAME, $value ) ) {
				$out[ $key ] = $value;
			} else {
				$reject( $key, __( 'Event names may only contain letters, digits, "_" and "-" (max. 64 characters).', 'formwake-for-hubspot' ) );
			}
		}

		return $out;
	}

	/**
	 * Casts a raw value to string; arrays/objects become an (invalid) empty marker.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function scalar( $value ) {
		return is_scalar( $value ) ? (string) $value : "\0";
	}
}
