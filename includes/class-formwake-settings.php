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
	 * Hook suffix of the settings page (set in add_page()), used to load assets only there.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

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
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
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
		$hook_suffix = add_options_page(
			__( 'FormWake for HubSpot', 'formwake-for-hubspot' ),
			__( 'FormWake', 'formwake-for-hubspot' ),
			self::CAPABILITY,
			$this->page_slug(),
			array( $this, 'render_page' )
		);

		$this->hook_suffix = is_string( $hook_suffix ) ? $hook_suffix : '';
	}

	/**
	 * Loads the admin CSS/JS on the settings page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'formwake-admin', FORMWAKE_URL . 'assets/css/formwake-admin.css', array(), FORMWAKE_VERSION );
		wp_enqueue_script(
			'formwake-admin',
			FORMWAKE_URL . 'assets/js/formwake-admin.js',
			array(),
			FORMWAKE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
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

		// Each section is wrapped in a card (before_section/after_section, WP 6.1+).
		$card = array(
			'before_section' => '<div class="formwake-card">',
			'after_section'  => '</div>',
		);

		add_settings_section( 'formwake_account', __( 'HubSpot account', 'formwake-for-hubspot' ), '__return_null', $page, $card );
		add_settings_section( 'formwake_loading', __( 'Loading', 'formwake-for-hubspot' ), '__return_null', $page, $card );
		add_settings_section( 'formwake_tracking', __( 'GTM dataLayer events', 'formwake-for-hubspot' ), array( $this, 'render_tracking_intro' ), $page, $card );
		add_settings_section( 'formwake_debug', __( 'Debugging', 'formwake-for-hubspot' ), '__return_null', $page, $card );

		$fields = array(
			'portal_id'     => array( 'formwake_account', __( 'Portal ID', 'formwake-for-hubspot' ), 'text', __( 'Your HubSpot account ID (digits only).', 'formwake-for-hubspot' ) ),
			'region'        => array(
				'formwake_account',
				__( 'Region', 'formwake-for-hubspot' ),
				'select',
				__( 'The data center of your HubSpot account (shown in the embed code as data-region).', 'formwake-for-hubspot' ),
				array_combine( FormWake_Options::REGIONS, FormWake_Options::REGIONS ),
			),
			'embed_type'    => array(
				'formwake_account',
				__( 'Embed type', 'formwake-for-hubspot' ),
				'select',
				__( 'The developer embed requires Marketing Hub or Content Hub Professional/Enterprise.', 'formwake-for-hubspot' ),
				$this->embed_type_labels(),
			),
			'lazy_load'     => array( 'formwake_loading', __( 'Lazy loading', 'formwake-for-hubspot' ), 'checkbox', __( 'Load the HubSpot script only when a form comes close to the viewport.', 'formwake-for-hubspot' ) ),
			'root_margin'   => array( 'formwake_loading', __( 'Preload distance', 'formwake-for-hubspot' ), 'text', __( 'How early to start loading before the form becomes visible, e.g. "200px".', 'formwake-for-hubspot' ) ),
			'event_ready'   => array( 'formwake_tracking', __( 'Form ready', 'formwake-for-hubspot' ), 'text', '' ),
			'event_submit'  => array( 'formwake_tracking', __( 'Submission success', 'formwake-for-hubspot' ), 'text', '' ),
			'event_error'   => array( 'formwake_tracking', __( 'Submission failed', 'formwake-for-hubspot' ), 'text', '' ),
			'event_meeting' => array( 'formwake_tracking', __( 'Meeting booked', 'formwake-for-hubspot' ), 'text', '' ),
			'debug'         => array( 'formwake_debug', __( 'Debug mode', 'formwake-for-hubspot' ), 'checkbox', __( 'Log form events to the browser console. Only visible to logged-in administrators.', 'formwake-for-hubspot' ) ),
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
		<div class="wrap formwake-settings">
			<div class="formwake-header">
				<img src="<?php echo esc_url( FORMWAKE_URL . 'assets/images/icon.svg' ); ?>" width="40" height="40" alt="" />
				<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
				<span class="formwake-version"><?php echo esc_html( 'v' . FORMWAKE_VERSION ); ?></span>
			</div>
			<hr class="wp-header-end" />

			<?php $this->render_status(); ?>

			<div class="formwake-layout">
				<form class="formwake-main" action="options.php" method="post">
					<?php
					settings_fields( $this->page_slug() );
					do_settings_sections( $this->page_slug() );
					submit_button();
					?>
				</form>
				<?php $this->render_sidebar(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Labels of the embed types, keyed by option value.
	 *
	 * @return array<string, string>
	 */
	private function embed_type_labels() {
		return array(
			'frame' => __( 'Standard (iframe)', 'formwake-for-hubspot' ),
			'html'  => __( 'Developer embed (no iframe)', 'formwake-for-hubspot' ),
		);
	}

	/**
	 * Status box: shows the saved configuration or what is still missing.
	 *
	 * @return void
	 */
	private function render_status() {
		if ( ! $this->options->is_configured() ) {
			?>
			<div class="formwake-status formwake-status--todo">
				<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
				<p><?php esc_html_e( 'Enter your HubSpot portal ID below to start embedding forms.', 'formwake-for-hubspot' ); ?></p>
			</div>
			<?php
			return;
		}

		$labels     = $this->embed_type_labels();
		$embed_type = (string) $this->options->get( 'embed_type' );
		?>
		<div class="formwake-status formwake-status--ok">
			<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
			<p>
				<?php
				printf(
					/* translators: 1: HubSpot portal ID, 2: region (e.g. eu1), 3: embed type label */
					esc_html__( 'Ready: portal %1$s · region %2$s · %3$s', 'formwake-for-hubspot' ),
					esc_html( (string) $this->options->get( 'portal_id' ) ),
					esc_html( (string) $this->options->get( 'region' ) ),
					esc_html( isset( $labels[ $embed_type ] ) ? $labels[ $embed_type ] : $embed_type )
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Help sidebar: shortcode to copy and short how-tos.
	 *
	 * @return void
	 */
	private function render_sidebar() {
		$shortcode         = '[formwake id="FORM-UUID" min_height="400"]';
		$meeting_shortcode = '[formwake_meeting url="https://meetings-eu1.hubspot.com/your-name"]';
		?>
		<aside class="formwake-sidebar">
			<div class="formwake-card">
				<h2><?php esc_html_e( 'Embed a form or meeting', 'formwake-for-hubspot' ); ?></h2>
				<p><?php esc_html_e( 'Add this shortcode to any page and replace FORM-UUID with the ID of your form:', 'formwake-for-hubspot' ); ?></p>
				<div class="formwake-shortcode">
					<code id="formwake-shortcode"><?php echo esc_html( $shortcode ); ?></code>
					<button type="button" class="button formwake-copy" data-copy-target="formwake-shortcode" data-label-copied="<?php esc_attr_e( 'Copied', 'formwake-for-hubspot' ); ?>">
						<?php esc_html_e( 'Copy', 'formwake-for-hubspot' ); ?>
					</button>
				</div>
				<p class="formwake-copy-status screen-reader-text" aria-live="polite"></p>
				<h3><?php esc_html_e( 'Form ID and region', 'formwake-for-hubspot' ); ?></h3>
				<p><?php esc_html_e( 'In HubSpot, open Marketing → Forms → (your form) → Share → Embed code. The form ID is data-form-id, the region is data-region (eu1 = EU, na1/na2 = US).', 'formwake-for-hubspot' ); ?></p>
				<h3><?php esc_html_e( 'Meeting scheduler', 'formwake-for-hubspot' ); ?></h3>
				<p><?php esc_html_e( 'For a HubSpot meeting scheduler, use your meeting link from HubSpot → Meetings:', 'formwake-for-hubspot' ); ?></p>
				<div class="formwake-shortcode">
					<code id="formwake-shortcode-meeting"><?php echo esc_html( $meeting_shortcode ); ?></code>
					<button type="button" class="button formwake-copy" data-copy-target="formwake-shortcode-meeting" data-label-copied="<?php esc_attr_e( 'Copied', 'formwake-for-hubspot' ); ?>">
						<?php esc_html_e( 'Copy', 'formwake-for-hubspot' ); ?>
					</button>
				</div>
			</div>

			<div class="formwake-card">
				<h2><?php esc_html_e( 'Help', 'formwake-for-hubspot' ); ?></h2>
				<h3><?php esc_html_e( 'Google Tag Manager', 'formwake-for-hubspot' ); ?></h3>
				<p>
					<?php
					printf(
						/* translators: %s: dataLayer event name for successful submissions */
						esc_html__( 'Create a Custom Event trigger with the event name %s. Useful Data Layer Variables: form_id, conversion_id, page_path.', 'formwake-for-hubspot' ),
						'<code>' . esc_html( (string) $this->options->get( 'event_submit' ) ) . '</code>'
					);
					?>
				</p>
				<h3><?php esc_html_e( 'Cookie banner', 'formwake-for-hubspot' ); ?></h3>
				<p>
					<?php
					printf(
						/* translators: %s: filter name */
						esc_html__( 'If your consent tool blocks the form, use the %s filter to mark the scripts as necessary. Examples are in the plugin description.', 'formwake-for-hubspot' ),
						'<code>formwake_script_attributes</code>'
					);
					?>
				</p>
				<p class="formwake-links">
					<a href="<?php echo esc_url( 'https://wordpress.org/plugins/formwake-for-hubspot/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Plugin description', 'formwake-for-hubspot' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'formwake-for-hubspot' ); ?></span></a>
					·
					<a href="<?php echo esc_url( 'https://wordpress.org/support/plugin/formwake-for-hubspot/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support forum', 'formwake-for-hubspot' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'formwake-for-hubspot' ); ?></span></a>
				</p>
			</div>
		</aside>
		<?php
	}
}
