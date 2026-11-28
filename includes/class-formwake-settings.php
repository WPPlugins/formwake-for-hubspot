<?php
/**
 * Admin settings page (Settings → FormWake).
 *
 * @package FormWakeForHubSpot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the option with the Settings API and renders the settings page.
 */
class FormWake_Settings {

	const CAPABILITY = 'manage_options';

	/**
	 * Options service.
	 *
	 * @var FormWake_Options
	 */
	private $options;

	/**
	 * Constructor.
	 *
	 * @param FormWake_Options $options Options service.
	 */
	public function __construct( FormWake_Options $options ) {
		$this->options = $options;
	}

	/**
	 * Hooks into the admin.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FORMWAKE_FILE ), array( $this, 'action_links' ) );
		// Saving the option requires the same capability as viewing the page.
		add_filter( 'option_page_capability_' . $this->page_slug(), array( $this, 'capability' ) );
	}

	/**
	 * Settings page slug / option group.
	 *
	 * @return string
	 */
	private function page_slug() {
		return FORMWAKE_SLUG;
	}

	/**
	 * Capability required to view and save the settings.
	 *
	 * @return string
	 */
	public function capability() {
		return self::CAPABILITY;
	}

	/**
	 * Adds the page under Settings.
	 *
	 * @return void
	 */
	public function add_page() {
		add_options_page(
			__( 'FormWake for HubSpot', 'formwake-for-hubspot' ),
			__( 'FormWake', 'formwake-for-hubspot' ),
			self::CAPABILITY,
			$this->page_slug(),
			array( $this, 'render_page' )
		);
	}

	/**
	 * Adds a "Settings" link on the plugins screen.
	 *
	 * @param array<string> $links Existing links.
	 * @return array<string>
	 */
	public function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . $this->page_slug() );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'formwake-for-hubspot' ) . '</a>' );
		return $links;
	}

	/**
	 * Registers the option, sections and fields.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			$this->page_slug(),
			FormWake_Options::option_name(),
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this->options, 'sanitize' ),
				'default'           => FormWake_Options::defaults(),
				'show_in_rest'      => false,
			)
		);

		$page = $this->page_slug();

		add_settings_section( 'formwake_account', __( 'HubSpot account', 'formwake-for-hubspot' ), '__return_null', $page );
		add_settings_section( 'formwake_loading', __( 'Loading', 'formwake-for-hubspot' ), '__return_null', $page );
		add_settings_section( 'formwake_tracking', __( 'GTM dataLayer events', 'formwake-for-hubspot' ), array( $this, 'render_tracking_intro' ), $page );
		add_settings_section( 'formwake_debug', __( 'Debugging', 'formwake-for-hubspot' ), '__return_null', $page );

		$fields = array(
			'portal_id'    => array( 'formwake_account', __( 'Portal ID', 'formwake-for-hubspot' ), 'text', __( 'Your HubSpot account ID (digits only).', 'formwake-for-hubspot' ) ),
			'region'       => array(
				'formwake_account',
				__( 'Region', 'formwake-for-hubspot' ),
				'select',
				__( 'The data center of your HubSpot account (shown in the embed code as data-region).', 'formwake-for-hubspot' ),
				array_combine( FormWake_Options::REGIONS, FormWake_Options::REGIONS ),
			),
			'embed_type'   => array(
				'formwake_account',
				__( 'Embed type', 'formwake-for-hubspot' ),
				'select',
				__( 'The developer embed requires Marketing Hub or Content Hub Professional/Enterprise.', 'formwake-for-hubspot' ),
				array(
					'frame' => __( 'Standard (iframe)', 'formwake-for-hubspot' ),
					'html'  => __( 'Developer embed (no iframe)', 'formwake-for-hubspot' ),
				),
			),
			'lazy_load'    => array( 'formwake_loading', __( 'Lazy loading', 'formwake-for-hubspot' ), 'checkbox', __( 'Load the HubSpot script only when a form comes close to the viewport.', 'formwake-for-hubspot' ) ),
			'root_margin'  => array( 'formwake_loading', __( 'Preload distance', 'formwake-for-hubspot' ), 'text', __( 'How early to start loading before the form becomes visible, e.g. "200px".', 'formwake-for-hubspot' ) ),
			'event_ready'  => array( 'formwake_tracking', __( 'Form ready', 'formwake-for-hubspot' ), 'text', '' ),
			'event_submit' => array( 'formwake_tracking', __( 'Submission success', 'formwake-for-hubspot' ), 'text', '' ),
			'event_error'  => array( 'formwake_tracking', __( 'Submission failed', 'formwake-for-hubspot' ), 'text', '' ),
			'debug'        => array( 'formwake_debug', __( 'Debug mode', 'formwake-for-hubspot' ), 'checkbox', __( 'Log form events to the browser console. Only visible to logged-in administrators.', 'formwake-for-hubspot' ) ),
		);

		foreach ( $fields as $key => $field ) {
			add_settings_field(
				'formwake_' . $key,
				$field[1],
				array( $this, 'render_field' ),
				$page,
				$field[0],
				array(
					'key'         => $key,
					'type'        => $field[2],
					'description' => $field[3],
					'choices'     => isset( $field[4] ) ? $field[4] : array(),
					'label_for'   => 'formwake_' . $key,
				)
			);
		}
	}

	/**
	 * Intro text for the tracking section.
	 *
	 * @return void
	 */
	public function render_tracking_intro() {
		echo '<p>' . esc_html__( 'Event names pushed to window.dataLayer. Payload: form_id, instance_id, page_path and (on success) conversion_id. No field values are ever sent.', 'formwake-for-hubspot' ) . '</p>';
	}

	/**
	 * Renders one settings field. All output is escaped.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 * @return void
	 */
	public function render_field( $args ) {
		$key   = $args['key'];
		$value = $this->options->get( $key );
		$id    = 'formwake_' . $key;
		$name  = FormWake_Options::option_name() . '[' . $key . ']';

		switch ( $args['type'] ) {
			case 'checkbox':
				printf(
					'<label><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s /> %4$s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( (bool) $value, true, false ),
					esc_html( $args['description'] )
				);
				return;

			case 'select':
				printf( '<select id="%1$s" name="%2$s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $args['choices'] as $choice_value => $choice_label ) {
					printf(
						'<option value="%1$s" %2$s>%3$s</option>',
						esc_attr( $choice_value ),
						selected( $value, $choice_value, false ),
						esc_html( $choice_label )
					);
				}
				echo '</select>';
				break;

			default:
				printf(
					'<input type="text" class="regular-text" id="%1$s" name="%2$s" value="%3$s" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value )
				);
		}

		if ( '' !== $args['description'] ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	/**
	 * Renders the settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p>
				<?php
				printf(
					/* translators: %s: shortcode example */
					esc_html__( 'Embed a form with the shortcode %s. Find the form ID in HubSpot under Marketing → Forms → (form) → Share/Embed.', 'formwake-for-hubspot' ),
					'<code>' . esc_html( '[formwake id="FORM-UUID" min_height="400"]' ) . '</code>'
				);
				?>
			</p>
			<form action="options.php" method="post">
				<?php
				settings_fields( $this->page_slug() );
				do_settings_sections( $this->page_slug() );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
