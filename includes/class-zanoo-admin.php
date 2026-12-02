<?php
/**
 * WooCommerce → Zanoo settings page: connect, status and settings.
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens.
 */
final class Zanoo_Admin {

	const PAGE       = 'zanoo';
	const CAPABILITY = 'manage_woocommerce';
	const GROUP      = 'zanoo_settings_group';

	/** Nonce action for the status flags our own redirects put in the page URL. */
	const FLAGS_NONCE = 'zanoo_page_flags';

	/** Nonce action for dismissing the "connect your store" notice. */
	const DISMISS_NONCE = 'zanoo_dismiss_notice';

	/** User meta set once a user dismisses the "connect your store" notice. */
	const DISMISSED_META = 'zanoo_connect_notice_dismissed';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_zanoo_connect', array( __CLASS__, 'start_connect' ) );
		add_action( 'admin_post_zanoo_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_notices', array( __CLASS__, 'plugins_page_notice' ) );
		add_action( 'wp_ajax_zanoo_dismiss_notice', array( __CLASS__, 'dismiss_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ZANOO_WC_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_dashboard_host' ) );
		// Shop managers can save these settings too (options.php asks for manage_options by default).
		add_filter( 'option_page_capability_' . self::GROUP, array( __CLASS__, 'capability' ) );
	}

	/**
	 * Capability needed to change the settings.
	 *
	 * @return string
	 */
	public static function capability() {
		return self::CAPABILITY;
	}

	/**
	 * Settings page URL.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Settings page URL carrying status flags (zanoo_notice, zanoo_wait), signed with a
	 * nonce so the page only reads flags that our own redirects set.
	 *
	 * @param array $flags Flags.
	 * @return string
	 */
	public static function flag_url( array $flags ) {
		return self::page_url( array_merge( $flags, array( '_zanoo_nonce' => wp_create_nonce( self::FLAGS_NONCE ) ) ) );
	}

	/**
	 * The status flags in the current URL, read only when their nonce is valid.
	 *
	 * @return array{notice: string, waiting: int}
	 */
	private static function page_flags() {
		$flags = array(
			'notice'  => '',
			'waiting' => 0,
		);
		if ( ! isset( $_GET['_zanoo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_zanoo_nonce'] ) ), self::FLAGS_NONCE ) ) {
			return $flags;
		}
		$flags['notice']  = isset( $_GET['zanoo_notice'] ) ? sanitize_key( wp_unslash( $_GET['zanoo_notice'] ) ) : '';
		$flags['waiting'] = isset( $_GET['zanoo_wait'] ) ? min( 99, absint( wp_unslash( $_GET['zanoo_wait'] ) ) ) : 0;
		return $flags;
	}

	/**
	 * Menu entry under WooCommerce.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Zanoo for WooCommerce', 'zanoo-for-woocommerce' ),
			__( 'Zanoo (WhatsApp)', 'zanoo-for-woocommerce' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'zanoo-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * Lets wp_safe_redirect() send the owner to the Zanoo dashboard.
	 *
	 * @param array $hosts Allowed hosts.
	 * @return array
	 */
	public static function allow_dashboard_host( $hosts ) {
		$host = wp_parse_url( ZANOO_APP_URL, PHP_URL_HOST );
		if ( $host ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	/**
	 * Settings registration.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			self::GROUP,
			Zanoo_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Zanoo_Settings', 'sanitize' ),
				'default'           => Zanoo_Settings::defaults(),
			)
		);
	}

	/**
	 * Styles and the small preview script, on our page only.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public static function enqueue( $hook ) {
		if ( 'plugins.php' === $hook && self::show_connect_notice() ) {
			// Remembers the dismissal of the "connect your store" notice.
			wp_enqueue_script( 'zanoo-notice', ZANOO_WC_URL . 'assets/js/zanoo-notice.js', array(), ZANOO_WC_VERSION, array( 'in_footer' => true ) );
			wp_localize_script(
				'zanoo-notice',
				'zanooNotice',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::DISMISS_NONCE ),
				)
			);
			return;
		}
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'zanoo-admin', ZANOO_WC_URL . 'assets/css/zanoo-admin.css', array(), ZANOO_WC_VERSION );
		wp_enqueue_script( 'zanoo-admin', ZANOO_WC_URL . 'assets/js/zanoo-admin.js', array(), ZANOO_WC_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			'zanoo-admin',
			'zanooAdmin',
			array(
				'confirmDisconnect' => __( 'Disconnect this store from Zanoo? WhatsApp order updates and cart reminders stop until you connect again.', 'zanoo-for-woocommerce' ),
			)
		);
	}

	/**
	 * Connect button: create the one-time state and go to the Zanoo dashboard.
	 *
	 * @return void
	 */
	public static function start_connect() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to connect this store.', 'zanoo-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'zanoo_connect' );
		$state = Zanoo_Connection::create_state( get_current_user_id() );
		wp_safe_redirect( Zanoo_Connection::dashboard_connect_url( $state, self::flag_url( array( 'zanoo_wait' => 1 ) ) ) );
		exit;
	}

	/**
	 * Disconnect button.
	 *
	 * @return void
	 */
	public static function disconnect() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to disconnect this store.', 'zanoo-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'zanoo_disconnect' );
		Zanoo_Connection::clear();
		wp_safe_redirect( self::flag_url( array( 'zanoo_notice' => 'disconnected' ) ) );
		exit;
	}

	/**
	 * Whether the "connect your store" notice is due: Plugins screen only, for users who
	 * can connect, until the store is connected or the user dismisses it.
	 *
	 * @return bool
	 */
	private static function show_connect_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen
			&& 'plugins' === $screen->id
			&& current_user_can( self::CAPABILITY )
			&& ! Zanoo_Connection::is_connected()
			&& ! get_user_meta( get_current_user_id(), self::DISMISSED_META, true );
	}

	/**
	 * One dismissible notice on the Plugins screen until the store is connected. Once
	 * dismissed it stays hidden for that user.
	 *
	 * @return void
	 */
	public static function plugins_page_notice() {
		if ( ! self::show_connect_notice() ) {
			return;
		}
		printf(
			'<div class="notice notice-info is-dismissible zanoo-connect-notice"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'Zanoo for WooCommerce is installed. Connect your store to start sending WhatsApp order updates and cart reminders.', 'zanoo-for-woocommerce' ),
			esc_url( self::page_url() ),
			esc_html__( 'Connect to Zanoo', 'zanoo-for-woocommerce' )
		);
	}

	/**
	 * AJAX: remembers that this user dismissed the "connect your store" notice.
	 *
	 * @return void
	 */
	public static function dismiss_notice() {
		check_ajax_referer( self::DISMISS_NONCE, 'nonce' );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( null, 403 );
		}
		update_user_meta( get_current_user_id(), self::DISMISSED_META, 1 );
		wp_send_json_success();
	}

	/**
	 * Setup checks shown before connecting.
	 *
	 * @return array<int, array{ok: bool, label: string, fix: string}>
	 */
	public static function checks() {
		$checks   = array();
		$checks[] = array(
			'ok'    => 0 === strpos( home_url(), 'https://' ),
			'label' => __( 'Your store uses HTTPS', 'zanoo-for-woocommerce' ),
			'fix'   => __( 'WooCommerce only shares API keys over HTTPS. Ask your host to turn on an SSL certificate, then update the site address under Settings → General.', 'zanoo-for-woocommerce' ),
		);
		$checks[] = array(
			'ok'    => '' !== (string) get_option( 'permalink_structure' ),
			'label' => __( 'Pretty permalinks are on', 'zanoo-for-woocommerce' ),
			'fix'   => __( 'WooCommerce\'s approval page needs them. Go to Settings → Permalinks, choose "Post name" and save.', 'zanoo-for-woocommerce' ),
		);
		$checks[] = array(
			'ok'    => defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '7.0', '>=' ),
			'label' => __( 'WooCommerce 7.0 or newer', 'zanoo-for-woocommerce' ),
			'fix'   => __( 'Update WooCommerce under Dashboard → Updates.', 'zanoo-for-woocommerce' ),
		);
		return $checks;
	}

	/**
	 * The page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$settings   = Zanoo_Settings::all();
		$connection = Zanoo_Connection::get();
		$flags      = self::page_flags();
		$notice     = $flags['notice'];
		$waiting    = $flags['waiting'];
		?>
		<div class="wrap zanoo-admin">
			<h1 class="zanoo-admin__title"><?php esc_html_e( 'Zanoo for WooCommerce', 'zanoo-for-woocommerce' ); ?></h1>
			<p class="zanoo-admin__lead"><?php esc_html_e( 'WhatsApp order updates, abandoned cart reminders and COD confirmation, run from your Zanoo account.', 'zanoo-for-woocommerce' ); ?></p>

			<?php if ( 'disconnected' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php esc_html_e( 'Disconnected. This store no longer sends carts or opt-ins to Zanoo.', 'zanoo-for-woocommerce' ); ?>
					<?php esc_html_e( 'To also remove Zanoo\'s access to your store, delete the "Zanoo" key under WooCommerce → Settings → Advanced → REST API, or remove the store in Zanoo.', 'zanoo-for-woocommerce' ); ?>
				</p></div>
			<?php endif; ?>
			<?php settings_errors( Zanoo_Settings::OPTION ); ?>

			<?php self::render_status_card( $connection, $waiting ); ?>

			<form method="post" action="options.php" class="zanoo-admin__form">
				<?php settings_fields( self::GROUP ); ?>
				<?php self::render_optin_card( $settings ); ?>
				<?php self::render_cart_card( $settings ); ?>
				<?php self::render_chat_card( $settings, $connection ); ?>
				<?php self::render_forms_card( $settings ); ?>
				<?php submit_button( __( 'Save changes', 'zanoo-for-woocommerce' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Connection status card.
	 *
	 * @param array $connection Stored connection.
	 * @param int   $waiting    Reload counter after returning from Zanoo.
	 * @return void
	 */
	private static function render_status_card( array $connection, $waiting ) {
		$connected = Zanoo_Connection::is_connected();
		$pending   = ! $connected && Zanoo_Connection::has_pending_state();
		?>
		<section class="zanoo-card zanoo-card--status" aria-labelledby="zanoo-status-title">
			<?php if ( $connected ) : ?>
				<p class="zanoo-pill zanoo-pill--ok"><span aria-hidden="true">●</span> <?php esc_html_e( 'Connected', 'zanoo-for-woocommerce' ); ?></p>
				<h2 id="zanoo-status-title">
					<?php
					if ( ! empty( $connection['workspace_name'] ) ) {
						/* translators: %s: Zanoo workspace name. */
						echo esc_html( sprintf( __( 'Connected to %s on Zanoo', 'zanoo-for-woocommerce' ), $connection['workspace_name'] ) );
					} else {
						esc_html_e( 'Your store is connected to Zanoo', 'zanoo-for-woocommerce' );
					}
					?>
				</h2>
				<p><?php esc_html_e( 'Orders, checkout opt-ins and abandoned carts now reach Zanoo. Choose which WhatsApp messages to send in Zanoo → Automations.', 'zanoo-for-woocommerce' ); ?></p>
				<p class="zanoo-meta">
					<?php
					/* translators: %s: connection id. */
					echo esc_html( sprintf( __( 'Connection ID: %s', 'zanoo-for-woocommerce' ), Zanoo_Connection::public_id() ) );
					if ( ! empty( $connection['connected_at'] ) ) {
						echo ' · ';
						/* translators: %s: date. */
						echo esc_html( sprintf( __( 'since %s', 'zanoo-for-woocommerce' ), wp_date( get_option( 'date_format' ), (int) $connection['connected_at'] ) ) );
					}
					?>
				</p>
				<div class="zanoo-actions">
					<a class="button button-primary" href="<?php echo esc_url( trailingslashit( ZANOO_APP_URL ) . 'automations' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Zanoo', 'zanoo-for-woocommerce' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'zanoo-for-woocommerce' ); ?></span></a>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="zanoo-inline-form" data-zanoo-confirm>
						<input type="hidden" name="action" value="zanoo_disconnect">
						<?php wp_nonce_field( 'zanoo_disconnect' ); ?>
						<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Disconnect', 'zanoo-for-woocommerce' ); ?></button>
					</form>
				</div>
			<?php elseif ( $pending && $waiting > 0 ) : ?>
				<p class="zanoo-pill zanoo-pill--wait"><span aria-hidden="true">●</span> <?php esc_html_e( 'Finishing connection', 'zanoo-for-woocommerce' ); ?></p>
				<h2 id="zanoo-status-title"><?php esc_html_e( 'Almost there', 'zanoo-for-woocommerce' ); ?></h2>
				<p role="status"><?php esc_html_e( 'If you approved access in WooCommerce, Zanoo is finishing the setup. This page checks again in a few seconds.', 'zanoo-for-woocommerce' ); ?></p>
				<div class="zanoo-actions">
					<a class="button button-primary" href="<?php echo esc_url( self::flag_url( array( 'zanoo_wait' => $waiting + 1 ) ) ); ?>" data-zanoo-recheck="<?php echo esc_attr( $waiting < 12 ? '5000' : '' ); ?>"><?php esc_html_e( 'Check again', 'zanoo-for-woocommerce' ); ?></a>
					<?php self::connect_button( __( 'Start again', 'zanoo-for-woocommerce' ), 'button' ); ?>
				</div>
				<?php if ( $waiting >= 12 ) : ?>
					<p class="zanoo-help"><?php esc_html_e( 'Still not connected? Make sure you pressed "Approve" on the WooCommerce page, then press Start again. If it keeps failing, contact support@zanoo.in.', 'zanoo-for-woocommerce' ); ?></p>
				<?php endif; ?>
			<?php else : ?>
				<p class="zanoo-pill"><span aria-hidden="true">○</span> <?php esc_html_e( 'Not connected', 'zanoo-for-woocommerce' ); ?></p>
				<h2 id="zanoo-status-title"><?php esc_html_e( 'Connect your store to Zanoo', 'zanoo-for-woocommerce' ); ?></h2>
				<ol class="zanoo-steps">
					<li><?php esc_html_e( 'Press Connect. You\'ll sign in to Zanoo, or create an account.', 'zanoo-for-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'Approve access on the WooCommerce page that opens. Zanoo gets read and write access to orders, customers and coupons, to send updates and create discount codes.', 'zanoo-for-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'You come back here, connected. Then pick your WhatsApp messages in Zanoo.', 'zanoo-for-woocommerce' ); ?></li>
				</ol>
				<?php
				$checks  = self::checks();
				$blocked = false;
				foreach ( $checks as $check ) {
					$blocked = $blocked || ! $check['ok'];
				}
				?>
				<ul class="zanoo-checks">
					<?php foreach ( $checks as $check ) : ?>
						<li class="<?php echo esc_attr( $check['ok'] ? 'is-ok' : 'is-bad' ); ?>">
							<span class="zanoo-checks__icon" aria-hidden="true"><?php echo $check['ok'] ? '✓' : '!'; ?></span>
							<span>
								<strong><?php echo esc_html( $check['label'] ); ?></strong>
								<span class="screen-reader-text"><?php echo $check['ok'] ? esc_html__( '(ready)', 'zanoo-for-woocommerce' ) : esc_html__( '(needs fixing)', 'zanoo-for-woocommerce' ); ?></span>
								<?php if ( ! $check['ok'] ) : ?>
									<br><span class="zanoo-help"><?php echo esc_html( $check['fix'] ); ?></span>
								<?php endif; ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
				<div class="zanoo-actions">
					<?php self::connect_button( __( 'Connect to Zanoo', 'zanoo-for-woocommerce' ), 'button button-primary button-hero', $blocked ); ?>
				</div>
				<?php if ( $blocked ) : ?>
					<p class="zanoo-help"><?php esc_html_e( 'Fix the items marked "!" first, then connect.', 'zanoo-for-woocommerce' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * The Connect form button.
	 *
	 * @param string $label    Button text.
	 * @param string $classes  CSS classes.
	 * @param bool   $disabled Disabled.
	 * @return void
	 */
	private static function connect_button( $label, $classes, $disabled = false ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="zanoo-inline-form">
			<input type="hidden" name="action" value="zanoo_connect">
			<?php wp_nonce_field( 'zanoo_connect' ); ?>
			<button type="submit" class="<?php echo esc_attr( $classes ); ?>" <?php disabled( $disabled ); ?>><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Name attribute for a setting.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function name( $key ) {
		return Zanoo_Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * A labelled on/off checkbox.
	 *
	 * @param array  $settings Settings.
	 * @param string $key      Key.
	 * @param string $label    Label.
	 * @param string $help     Help text.
	 * @return void
	 */
	private static function checkbox( array $settings, $key, $label, $help = '' ) {
		$id = 'zanoo-' . str_replace( '_', '-', $key );
		?>
		<div class="zanoo-field zanoo-field--check">
			<input type="hidden" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="0">
			<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?> <?php echo '' !== $help ? 'aria-describedby="' . esc_attr( $id . '-help' ) . '"' : ''; ?>>
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<?php if ( '' !== $help ) : ?>
				<p class="zanoo-help" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * A labelled text input.
	 *
	 * @param array  $settings    Settings.
	 * @param string $key         Key.
	 * @param string $label       Label.
	 * @param string $placeholder Placeholder.
	 * @param string $help        Help.
	 * @param string $type        Input type.
	 * @return void
	 */
	private static function text( array $settings, $key, $label, $placeholder = '', $help = '', $type = 'text' ) {
		$id = 'zanoo-' . str_replace( '_', '-', $key );
		?>
		<div class="zanoo-field">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input class="regular-text" type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="<?php echo esc_attr( (string) $settings[ $key ] ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" <?php echo '' !== $help ? 'aria-describedby="' . esc_attr( $id . '-help' ) . '"' : ''; ?>>
			<?php if ( '' !== $help ) : ?>
				<p class="zanoo-help" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * A labelled select.
	 *
	 * @param array  $settings Settings.
	 * @param string $key      Key.
	 * @param string $label    Label.
	 * @param array  $options  value => label.
	 * @return void
	 */
	private static function select( array $settings, $key, $label, array $options ) {
		$id = 'zanoo-' . str_replace( '_', '-', $key );
		?>
		<div class="zanoo-field">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>">
				<?php foreach ( $options as $value => $text ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $settings[ $key ], (string) $value ); ?>><?php echo esc_html( $text ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}

	/**
	 * Checkout opt-in settings.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private static function render_optin_card( array $settings ) {
		?>
		<section class="zanoo-card" aria-labelledby="zanoo-optin-title">
			<h2 id="zanoo-optin-title"><?php esc_html_e( 'WhatsApp opt-in at checkout', 'zanoo-for-woocommerce' ); ?></h2>
			<p><?php esc_html_e( 'Adds an unticked checkbox to the checkout. Shoppers who tick it can get order updates, and cart reminders if the text mentions offers. It works on the classic and the block checkout.', 'zanoo-for-woocommerce' ); ?></p>
			<?php
			self::checkbox( $settings, 'optin_enabled', __( 'Show the WhatsApp checkbox at checkout', 'zanoo-for-woocommerce' ) );
			self::checkbox( $settings, 'optin_marketing', __( 'The checkbox also covers offers and cart reminders', 'zanoo-for-woocommerce' ), __( 'Marketing messages on WhatsApp (cart reminders, offers) need this consent. Keep the checkbox text clear about it.', 'zanoo-for-woocommerce' ) );
			self::text( $settings, 'optin_label', __( 'Checkbox text', 'zanoo-for-woocommerce' ), Zanoo_Settings::optin_label(), __( 'Leave empty to use the text shown, translated to the shopper\'s language.', 'zanoo-for-woocommerce' ) );
			?>
			<div class="zanoo-preview" aria-hidden="true">
				<span class="zanoo-preview__label"><?php esc_html_e( 'Preview', 'zanoo-for-woocommerce' ); ?></span>
				<label><input type="checkbox" tabindex="-1"> <span data-zanoo-optin-preview><?php echo esc_html( Zanoo_Settings::optin_label() ); ?></span></label>
			</div>
		</section>
		<?php
	}

	/**
	 * Cart capture settings.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private static function render_cart_card( array $settings ) {
		?>
		<section class="zanoo-card" aria-labelledby="zanoo-cart-title">
			<h2 id="zanoo-cart-title"><?php esc_html_e( 'Abandoned cart reminders', 'zanoo-for-woocommerce' ); ?></h2>
			<p><?php esc_html_e( 'When a shopper types their phone number on the checkout and leaves without ordering, Zanoo can send a WhatsApp reminder with a link that brings their cart back. You choose the wait and the message in Zanoo → Automations.', 'zanoo-for-woocommerce' ); ?></p>
			<?php
			self::checkbox( $settings, 'cart_capture', __( 'Save the cart when a phone number is entered at checkout', 'zanoo-for-woocommerce' ) );
			self::checkbox( $settings, 'cart_before_consent', __( 'Save it even before the WhatsApp box is ticked', 'zanoo-for-woocommerce' ), __( 'Zanoo still only sends reminders to shoppers who opted in, and shows how many carts it skipped. Turn this off if your privacy policy doesn\'t allow saving checkout details before the order is placed (common for EU and UK stores).', 'zanoo-for-woocommerce' ) );
			?>
		</section>
		<?php
	}

	/**
	 * Chat button settings.
	 *
	 * @param array $settings   Settings.
	 * @param array $connection Connection.
	 * @return void
	 */
	private static function render_chat_card( array $settings, array $connection ) {
		$connected_number = isset( $connection['whatsapp_number'] ) ? (string) $connection['whatsapp_number'] : '';
		?>
		<section class="zanoo-card" aria-labelledby="zanoo-chat-title">
			<h2 id="zanoo-chat-title"><?php esc_html_e( 'WhatsApp chat button', 'zanoo-for-woocommerce' ); ?></h2>
			<p><?php esc_html_e( 'A floating button that opens a WhatsApp chat with your business. Messages arrive in your Zanoo inbox.', 'zanoo-for-woocommerce' ); ?></p>
			<?php
			self::checkbox( $settings, 'chat_enabled', __( 'Show the chat button', 'zanoo-for-woocommerce' ) );
			self::text(
				$settings,
				'chat_number',
				__( 'WhatsApp number', 'zanoo-for-woocommerce' ),
				'' !== $connected_number ? $connected_number : '919876543210',
				'' !== $connected_number
					? __( 'With country code, digits only. Leave empty to use the number connected in Zanoo (shown).', 'zanoo-for-woocommerce' )
					: __( 'With country code, digits only, for example 919876543210.', 'zanoo-for-woocommerce' ),
				'tel'
			);
			self::text( $settings, 'chat_greeting', __( 'Pre-filled message', 'zanoo-for-woocommerce' ), __( 'Hi! I have a question.', 'zanoo-for-woocommerce' ), __( 'Shoppers can change it before sending.', 'zanoo-for-woocommerce' ) );
			self::checkbox( $settings, 'chat_include_page', __( 'Add the page link to the message', 'zanoo-for-woocommerce' ), __( 'Your team sees which product the shopper is asking about.', 'zanoo-for-woocommerce' ) );
			?>
			<details class="zanoo-more">
				<summary><?php esc_html_e( 'Look and placement', 'zanoo-for-woocommerce' ); ?></summary>
				<?php
				self::text( $settings, 'chat_label', __( 'Button text', 'zanoo-for-woocommerce' ), __( 'Chat with us', 'zanoo-for-woocommerce' ) );
				self::checkbox( $settings, 'chat_show_label', __( 'Show the text next to the icon', 'zanoo-for-woocommerce' ) );
				self::select(
					$settings,
					'chat_position',
					__( 'Position', 'zanoo-for-woocommerce' ),
					array(
						'right' => __( 'Bottom right', 'zanoo-for-woocommerce' ),
						'left'  => __( 'Bottom left', 'zanoo-for-woocommerce' ),
					)
				);
				self::text( $settings, 'chat_color', __( 'Button colour', 'zanoo-for-woocommerce' ), '#25D366', '', 'color' );
				self::select(
					$settings,
					'chat_pages',
					__( 'Show on', 'zanoo-for-woocommerce' ),
					array(
						'all'          => __( 'All pages', 'zanoo-for-woocommerce' ),
						'not_checkout' => __( 'All pages except cart and checkout', 'zanoo-for-woocommerce' ),
						'shop'         => __( 'Shop and product pages only', 'zanoo-for-woocommerce' ),
					)
				);
				self::checkbox( $settings, 'chat_hide_mobile', __( 'Hide on phones', 'zanoo-for-woocommerce' ) );
				?>
			</details>
			<div class="zanoo-preview zanoo-preview--chat" aria-hidden="true">
				<span class="zanoo-preview__label"><?php esc_html_e( 'Preview', 'zanoo-for-woocommerce' ); ?></span>
				<div class="zanoo-preview__page" data-zanoo-chat-preview data-position="<?php echo esc_attr( $settings['chat_position'] ); ?>">
					<span class="zanoo-preview__button" style="background: <?php echo esc_attr( $settings['chat_color'] ); ?>">
						<span class="zanoo-preview__icon">✆</span>
						<span class="zanoo-preview__text" <?php echo $settings['chat_show_label'] ? '' : 'hidden'; ?>><?php echo esc_html( '' !== $settings['chat_label'] ? $settings['chat_label'] : __( 'Chat with us', 'zanoo-for-woocommerce' ) ); ?></span>
					</span>
				</div>
			</div>
		</section>
		<?php
	}

	/**
	 * Form capture settings.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private static function render_forms_card( array $settings ) {
		$sources = array(
			'forms_cf7'       => array( __( 'Contact Form 7', 'zanoo-for-woocommerce' ), defined( 'WPCF7_VERSION' ) ),
			'forms_elementor' => array( __( 'Elementor Pro Forms', 'zanoo-for-woocommerce' ), defined( 'ELEMENTOR_PRO_VERSION' ) ),
			'forms_wpforms'   => array( __( 'WPForms', 'zanoo-for-woocommerce' ), function_exists( 'wpforms' ) ),
		);
		?>
		<section class="zanoo-card" aria-labelledby="zanoo-forms-title">
			<h2 id="zanoo-forms-title"><?php esc_html_e( 'Website forms', 'zanoo-for-woocommerce' ); ?></h2>
			<p><?php esc_html_e( 'Form submissions that include a phone number become leads in Zanoo, so your team can reply on WhatsApp within minutes.', 'zanoo-for-woocommerce' ); ?></p>
			<ul class="zanoo-sources">
				<?php foreach ( $sources as $key => $source ) : ?>
					<li>
						<?php self::checkbox( $settings, $key, $source[0] ); ?>
						<span class="zanoo-pill <?php echo esc_attr( $source[1] ? 'zanoo-pill--ok' : '' ); ?>"><?php echo $source[1] ? esc_html__( 'Installed', 'zanoo-for-woocommerce' ) : esc_html__( 'Not installed', 'zanoo-for-woocommerce' ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="zanoo-help"><?php esc_html_e( 'To record WhatsApp consent with a form, add a checkbox whose text mentions WhatsApp, for example "Send me updates on WhatsApp". Without it, the lead is saved but marketing messages are not sent.', 'zanoo-for-woocommerce' ); ?></p>
			<details class="zanoo-more">
				<summary><?php esc_html_e( 'Only some forms', 'zanoo-for-woocommerce' ); ?></summary>
				<?php self::text( $settings, 'forms_only_ids', __( 'Form IDs', 'zanoo-for-woocommerce' ), '12, 345, a1b2c3d', __( 'Comma separated. Leave empty to send every form that has a phone number.', 'zanoo-for-woocommerce' ) ); ?>
			</details>
		</section>
		<?php
	}
}
