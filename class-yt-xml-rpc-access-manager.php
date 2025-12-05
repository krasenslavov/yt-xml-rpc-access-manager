<?php
/**
 * Plugin Name: YT XML-RPC Access Manager
 * Plugin URI: https://github.com/krasenslavov/yt-xml-rpc-access-manager
 * Description: Fine-grained control over XML-RPC and REST API endpoints. Toggle XML-RPC globally or per-user role, disable specific REST routes, and log blocked requests for security monitoring.
 * Version: 1.0.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Krasen Slavov
 * Author URI: https://krasenslavov.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: yt-xml-rpc-access-manager
 * Domain Path: /languages
 *
 * @package YT_XML_RPC_Access_Manager
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Current plugin version.
 */
define( 'YT_XML_RPC_ACCESS_MANAGER_VERSION', '1.0.0' );

/**
 * Plugin base name.
 */
define( 'YT_XML_RPC_ACCESS_MANAGER_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Plugin directory path.
 */
define( 'YT_XML_RPC_ACCESS_MANAGER_PATH', plugin_dir_path( __FILE__ ) );

/**
 * Plugin directory URL.
 */
define( 'YT_XML_RPC_ACCESS_MANAGER_URL', plugin_dir_url( __FILE__ ) );

/**
 * Main plugin class.
 *
 * @since 1.0.0
 */
class YT_XML_RPC_Access_Manager {

	/**
	 * Single instance of the class.
	 *
	 * @var YT_XML_RPC_Access_Manager|null
	 */
	private static $instance = null;

	/**
	 * Plugin options.
	 *
	 * @var array
	 */
	private $options = array();

	/**
	 * Get single instance of the class.
	 *
	 * @return YT_XML_RPC_Access_Manager
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->options = get_option( 'yt_xml_rpc_access_manager_options', array() );
		$this->xram_init_hooks();
	}

	/**
	 * Initialize WordPress hooks.
	 *
	 * @return void
	 */
	private function xram_init_hooks() {
		// Load plugin text domain.
		add_action( 'plugins_loaded', array( $this, 'xram_load_textdomain' ) );

		// Admin hooks.
		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'xram_add_admin_menu' ) );
			add_action( 'admin_init', array( $this, 'xram_register_settings' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'xram_admin_enqueue_scripts' ) );
			add_filter( 'plugin_action_links_' . YT_XML_RPC_ACCESS_MANAGER_BASENAME, array( $this, 'xram_add_action_links' ) );
		}

		// XML-RPC controls.
		add_filter( 'xmlrpc_enabled', array( $this, 'xram_control_xmlrpc' ) );
		add_filter( 'xmlrpc_methods', array( $this, 'xram_filter_xmlrpc_methods' ) );

		// REST API controls.
		add_filter( 'rest_authentication_errors', array( $this, 'xram_control_rest_api' ) );
		add_filter( 'rest_endpoints', array( $this, 'xram_filter_rest_endpoints' ) );

		// Logging.
		add_action( 'xmlrpc_call', array( $this, 'xram_log_xmlrpc_call' ) );

		// AJAX for logs.
		add_action( 'wp_ajax_xram_clear_logs', array( $this, 'xram_ajax_clear_logs' ) );
		add_action( 'wp_ajax_xram_export_logs', array( $this, 'xram_ajax_export_logs' ) );
	}

	/**
	 * Load plugin text domain for translations.
	 *
	 * @return void
	 */
	public function xram_load_textdomain() {
		load_plugin_textdomain(
			'yt-xml-rpc-access-manager',
			false,
			dirname( YT_XML_RPC_ACCESS_MANAGER_BASENAME ) . '/languages'
		);
	}

	/**
	 * Add plugin admin menu.
	 *
	 * @return void
	 */
	public function xram_add_admin_menu() {
		add_options_page(
			__( 'XML-RPC Access Manager', 'yt-xml-rpc-access-manager' ),
			__( 'XML-RPC Manager', 'yt-xml-rpc-access-manager' ),
			'manage_options',
			'yt-xml-rpc-access-manager',
			array( $this, 'xram_render_settings_page' )
		);
	}

	/**
	 * Register plugin settings.
	 *
	 * @return void
	 */
	public function xram_register_settings() {
		register_setting(
			'yt_xml_rpc_access_manager_group',
			'yt_xml_rpc_access_manager_options',
			array( $this, 'xram_sanitize_options' )
		);

		// XML-RPC Section.
		add_settings_section(
			'xram_xmlrpc_section',
			__( 'XML-RPC Settings', 'yt-xml-rpc-access-manager' ),
			array( $this, 'xram_render_xmlrpc_section' ),
			'yt-xml-rpc-access-manager'
		);

		add_settings_field(
			'disable_xmlrpc',
			__( 'Disable XML-RPC', 'yt-xml-rpc-access-manager' ),
			array( $this, 'xram_render_disable_xmlrpc_field' ),
			'yt-xml-rpc-access-manager',
			'xram_xmlrpc_section'
		);

		add_settings_field(
			'xmlrpc_allowed_roles',
			__( 'Allowed User Roles', 'yt-xml-rpc-access-manager' ),
			array( $this, 'xram_render_allowed_roles_field' ),
			'yt-xml-rpc-access-manager',
			'xram_xmlrpc_section'
		);

		// REST API Section.
		add_settings_section(
			'xram_rest_section',
			__( 'REST API Settings', 'yt-xml-rpc-access-manager' ),
			array( $this, 'xram_render_rest_section' ),
			'yt-xml-rpc-access-manager'
		);

		add_settings_field(
			'disable_rest_api',
			__( 'Disable REST API', 'yt-xml-rpc-access-manager' ),
			array( $this, 'xram_render_disable_rest_field' ),
			'yt-xml-rpc-access-manager',
			'xram_rest_section'
		);

		add_settings_field(
			'rest_allowed_roles',
			__( 'Allowed User Roles', 'yt-xml-rpc-access-manager' ),
			array( $this, 'xram_render_rest_allowed_roles_field' ),
			'yt-xml-rpc-access-manager',
			'xram_rest_section'
		);

		add_settings_field(
			'disabled_rest_routes',
			__( 'Disabled Routes', 'yt-xml-rpc-access-manager' ),
			array( $this, 'xram_render_disabled_routes_field' ),
			'yt-xml-rpc-access-manager',
			'xram_rest_section'
		);

		// Logging Section.
		add_settings_section(
			'xram_logging_section',
			__( 'Logging Settings', 'yt-xml-rpc-access-manager' ),
			array( $this, 'xram_render_logging_section' ),
			'yt-xml-rpc-access-manager'
		);

		add_settings_field(
			'enable_logging',
			__( 'Enable Logging', 'yt-xml-rpc-access-manager' ),
			array( $this, 'xram_render_enable_logging_field' ),
			'yt-xml-rpc-access-manager',
			'xram_logging_section'
		);
	}

	/**
	 * Sanitize plugin options.
	 *
	 * @param array $input Raw input data.
	 * @return array Sanitized data.
	 */
	public function xram_sanitize_options( $input ) {
		$sanitized = array();

		// XML-RPC settings.
		$sanitized['disable_xmlrpc'] = isset( $input['disable_xmlrpc'] ) ? (bool) $input['disable_xmlrpc'] : false;

		if ( isset( $input['xmlrpc_allowed_roles'] ) && is_array( $input['xmlrpc_allowed_roles'] ) ) {
			$sanitized['xmlrpc_allowed_roles'] = array_map( 'sanitize_key', $input['xmlrpc_allowed_roles'] );
		} else {
			$sanitized['xmlrpc_allowed_roles'] = array();
		}

		// REST API settings.
		$sanitized['disable_rest_api'] = isset( $input['disable_rest_api'] ) ? (bool) $input['disable_rest_api'] : false;

		if ( isset( $input['rest_allowed_roles'] ) && is_array( $input['rest_allowed_roles'] ) ) {
			$sanitized['rest_allowed_roles'] = array_map( 'sanitize_key', $input['rest_allowed_roles'] );
		} else {
			$sanitized['rest_allowed_roles'] = array();
		}

		if ( isset( $input['disabled_rest_routes'] ) ) {
			$routes                            = explode( "\n", $input['disabled_rest_routes'] );
			$routes                            = array_map( 'trim', $routes );
			$routes                            = array_filter( $routes );
			$sanitized['disabled_rest_routes'] = array_map( 'sanitize_text_field', $routes );
		} else {
			$sanitized['disabled_rest_routes'] = array();
		}

		// Logging.
		$sanitized['enable_logging'] = isset( $input['enable_logging'] ) ? (bool) $input['enable_logging'] : false;

		return $sanitized;
	}

	/**
	 * Render XML-RPC section.
	 *
	 * @return void
	 */
	public function xram_render_xmlrpc_section() {
		echo '<p>' . esc_html__( 'Control XML-RPC access globally or by user role.', 'yt-xml-rpc-access-manager' ) . '</p>';
	}

	/**
	 * Render REST section.
	 *
	 * @return void
	 */
	public function xram_render_rest_section() {
		echo '<p>' . esc_html__( 'Manage REST API access and disable specific routes.', 'yt-xml-rpc-access-manager' ) . '</p>';
	}

	/**
	 * Render logging section.
	 *
	 * @return void
	 */
	public function xram_render_logging_section() {
		echo '<p>' . esc_html__( 'Enable logging to track blocked requests.', 'yt-xml-rpc-access-manager' ) . '</p>';
	}

	/**
	 * Render disable XML-RPC field.
	 *
	 * @return void
	 */
	public function xram_render_disable_xmlrpc_field() {
		$value = $this->xram_get_option( 'disable_xmlrpc', false );
		?>
		<label>
			<input type="checkbox" name="yt_xml_rpc_access_manager_options[disable_xmlrpc]" value="1" <?php checked( $value, true ); ?>>
			<?php esc_html_e( 'Disable XML-RPC completely', 'yt-xml-rpc-access-manager' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Blocks all XML-RPC requests. Overrides role permissions below.', 'yt-xml-rpc-access-manager' ); ?></p>
		<?php
	}

	/**
	 * Render XML-RPC allowed roles field.
	 *
	 * @return void
	 */
	public function xram_render_allowed_roles_field() {
		$allowed = $this->xram_get_option( 'xmlrpc_allowed_roles', array() );
		$roles   = wp_roles()->roles;
		?>
		<fieldset>
			<?php foreach ( $roles as $role_key => $role ) : ?>
				<label>
					<input type="checkbox" name="yt_xml_rpc_access_manager_options[xmlrpc_allowed_roles][]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( in_array( $role_key, $allowed, true ), true ); ?>>
					<?php echo esc_html( $role['name'] ); ?>
				</label><br>
			<?php endforeach; ?>
		</fieldset>
		<p class="description"><?php esc_html_e( 'Select roles allowed to use XML-RPC (only when not disabled globally).', 'yt-xml-rpc-access-manager' ); ?></p>
		<?php
	}

	/**
	 * Render disable REST API field.
	 *
	 * @return void
	 */
	public function xram_render_disable_rest_field() {
		$value = $this->xram_get_option( 'disable_rest_api', false );
		?>
		<label>
			<input type="checkbox" name="yt_xml_rpc_access_manager_options[disable_rest_api]" value="1" <?php checked( $value, true ); ?>>
			<?php esc_html_e( 'Disable REST API for non-authenticated users', 'yt-xml-rpc-access-manager' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Requires authentication for all REST API requests.', 'yt-xml-rpc-access-manager' ); ?></p>
		<?php
	}

	/**
	 * Render REST allowed roles field.
	 *
	 * @return void
	 */
	public function xram_render_rest_allowed_roles_field() {
		$allowed = $this->xram_get_option( 'rest_allowed_roles', array() );
		$roles   = wp_roles()->roles;
		?>
		<fieldset>
			<?php foreach ( $roles as $role_key => $role ) : ?>
				<label>
					<input type="checkbox" name="yt_xml_rpc_access_manager_options[rest_allowed_roles][]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( in_array( $role_key, $allowed, true ), true ); ?>>
					<?php echo esc_html( $role['name'] ); ?>
				</label><br>
			<?php endforeach; ?>
		</fieldset>
		<p class="description"><?php esc_html_e( 'Select roles allowed to use REST API (when authentication is required).', 'yt-xml-rpc-access-manager' ); ?></p>
		<?php
	}

	/**
	 * Render disabled REST routes field.
	 *
	 * @return void
	 */
	public function xram_render_disabled_routes_field() {
		$routes = $this->xram_get_option( 'disabled_rest_routes', array() );
		$value  = implode( "\n", $routes );
		?>
		<textarea name="yt_xml_rpc_access_manager_options[disabled_rest_routes]" rows="10" class="large-text code"><?php echo esc_textarea( $value ); ?></textarea>
		<p class="description">
			<?php esc_html_e( 'Enter REST API routes to disable (one per line). Example: /wp/v2/users', 'yt-xml-rpc-access-manager' ); ?>
		</p>
		<?php
	}

	/**
	 * Render enable logging field.
	 *
	 * @return void
	 */
	public function xram_render_enable_logging_field() {
		$value = $this->xram_get_option( 'enable_logging', false );
		?>
		<label>
			<input type="checkbox" name="yt_xml_rpc_access_manager_options[enable_logging]" value="1" <?php checked( $value, true ); ?>>
			<?php esc_html_e( 'Log blocked requests', 'yt-xml-rpc-access-manager' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Keep a log of blocked XML-RPC and REST API requests.', 'yt-xml-rpc-access-manager' ); ?></p>
		<?php
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public function xram_render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'yt-xml-rpc-access-manager' ) );
		}
		?>
		<div class="wrap xram-settings-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="xram-tabs">
				<button class="xram-tab-button active" data-tab="settings"><?php esc_html_e( 'Settings', 'yt-xml-rpc-access-manager' ); ?></button>
				<button class="xram-tab-button" data-tab="logs"><?php esc_html_e( 'Request Logs', 'yt-xml-rpc-access-manager' ); ?></button>
			</div>

			<!-- Settings Tab -->
			<div id="xram-tab-settings" class="xram-tab-content active">
				<form method="post" action="options.php">
					<?php
					settings_fields( 'yt_xml_rpc_access_manager_group' );
					do_settings_sections( 'yt-xml-rpc-access-manager' );
					submit_button();
					?>
				</form>
			</div>

			<!-- Logs Tab -->
			<div id="xram-tab-logs" class="xram-tab-content">
				<?php $this->xram_render_logs_tab(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render logs tab.
	 *
	 * @return void
	 */
	private function xram_render_logs_tab() {
		$logs = get_option( 'yt_xram_blocked_logs', array() );
		?>
		<div class="xram-logs-header">
			<h2><?php esc_html_e( 'Blocked Request Logs', 'yt-xml-rpc-access-manager' ); ?></h2>
			<div class="xram-logs-actions">
				<button type="button" class="button" id="xram-refresh-logs"><?php esc_html_e( 'Refresh', 'yt-xml-rpc-access-manager' ); ?></button>
				<button type="button" class="button" id="xram-export-logs"><?php esc_html_e( 'Export CSV', 'yt-xml-rpc-access-manager' ); ?></button>
				<button type="button" class="button button-link-delete" id="xram-clear-logs"><?php esc_html_e( 'Clear Logs', 'yt-xml-rpc-access-manager' ); ?></button>
			</div>
		</div>

		<?php if ( empty( $logs ) ) : ?>
			<p class="xram-no-logs"><?php esc_html_e( 'No blocked requests logged yet.', 'yt-xml-rpc-access-manager' ); ?></p>
		<?php else : ?>
			<table class="wp-list-table widefat fixed striped xram-logs-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date/Time', 'yt-xml-rpc-access-manager' ); ?></th>
						<th><?php esc_html_e( 'Type', 'yt-xml-rpc-access-manager' ); ?></th>
						<th><?php esc_html_e( 'Method/Route', 'yt-xml-rpc-access-manager' ); ?></th>
						<th><?php esc_html_e( 'IP Address', 'yt-xml-rpc-access-manager' ); ?></th>
						<th><?php esc_html_e( 'User', 'yt-xml-rpc-access-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( array_reverse( $logs ) as $log ) : ?>
						<tr>
							<td><?php echo esc_html( $log['timestamp'] ); ?></td>
							<td><span class="xram-badge xram-badge-<?php echo esc_attr( strtolower( $log['type'] ) ); ?>"><?php echo esc_html( $log['type'] ); ?></span></td>
							<td><code><?php echo esc_html( $log['method'] ); ?></code></td>
							<td><?php echo esc_html( $log['ip'] ); ?></td>
							<td><?php echo esc_html( $log['user'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}

	/**
	 * Control XML-RPC access.
	 *
	 * @param bool $enabled Whether XML-RPC is enabled.
	 * @return bool Modified enable status.
	 */
	public function xram_control_xmlrpc( $enabled ) {
		// Check if disabled globally.
		if ( $this->xram_get_option( 'disable_xmlrpc', false ) ) {
			$this->xram_log_blocked_request( 'XML-RPC', 'Global disable' );
			return false;
		}

		// Check role-based access.
		if ( ! is_user_logged_in() ) {
			$this->xram_log_blocked_request( 'XML-RPC', 'Not logged in' );
			return false;
		}

		$allowed_roles = $this->xram_get_option( 'xmlrpc_allowed_roles', array() );
		if ( ! empty( $allowed_roles ) ) {
			$user       = wp_get_current_user();
			$user_roles = $user->roles;
			$has_access = ! empty( array_intersect( $user_roles, $allowed_roles ) );

			if ( ! $has_access ) {
				$this->xram_log_blocked_request( 'XML-RPC', 'Role not allowed' );
				return false;
			}
		}

		return $enabled;
	}

	/**
	 * Filter XML-RPC methods.
	 *
	 * @param array $methods Available methods.
	 * @return array Filtered methods.
	 */
	public function xram_filter_xmlrpc_methods( $methods ) {
		// Could add specific method filtering here if needed.
		return $methods;
	}

	/**
	 * Control REST API access.
	 *
	 * @param mixed $result Error or null.
	 * @return mixed Modified result.
	 */
	public function xram_control_rest_api( $result ) {
		if ( ! empty( $result ) ) {
			return $result;
		}

		// Check if disabled for non-authenticated users.
		if ( $this->xram_get_option( 'disable_rest_api', false ) && ! is_user_logged_in() ) {
			$this->xram_log_blocked_request( 'REST API', $_SERVER['REQUEST_URI'] ?? 'Unknown' );
			return new WP_Error(
				'rest_disabled',
				__( 'REST API is disabled for non-authenticated users.', 'yt-xml-rpc-access-manager' ),
				array( 'status' => 401 )
			);
		}

		// Check role-based access for authenticated users.
		if ( is_user_logged_in() ) {
			$allowed_roles = $this->xram_get_option( 'rest_allowed_roles', array() );
			if ( ! empty( $allowed_roles ) ) {
				$user       = wp_get_current_user();
				$user_roles = $user->roles;
				$has_access = ! empty( array_intersect( $user_roles, $allowed_roles ) );

				if ( ! $has_access ) {
					$this->xram_log_blocked_request( 'REST API', $_SERVER['REQUEST_URI'] ?? 'Unknown' );
					return new WP_Error(
						'rest_role_forbidden',
						__( 'Your user role is not allowed to access the REST API.', 'yt-xml-rpc-access-manager' ),
						array( 'status' => 403 )
					);
				}
			}
		}

		return $result;
	}

	/**
	 * Filter REST endpoints.
	 *
	 * @param array $endpoints Available endpoints.
	 * @return array Filtered endpoints.
	 */
	public function xram_filter_rest_endpoints( $endpoints ) {
		$disabled_routes = $this->xram_get_option( 'disabled_rest_routes', array() );

		foreach ( $disabled_routes as $route ) {
			if ( isset( $endpoints[ $route ] ) ) {
				unset( $endpoints[ $route ] );
			}
		}

		return $endpoints;
	}

	/**
	 * Log XML-RPC call.
	 *
	 * @param string $method Method name.
	 * @return void
	 */
	public function xram_log_xmlrpc_call( $method ) {
		// Logging handled in control methods.
	}

	/**
	 * Log blocked request.
	 *
	 * @param string $type Request type.
	 * @param string $method Method or route.
	 * @return void
	 */
	private function xram_log_blocked_request( $type, $method ) {
		if ( ! $this->xram_get_option( 'enable_logging', false ) ) {
			return;
		}

		$logs = get_option( 'yt_xram_blocked_logs', array() );

		$log_entry = array(
			'timestamp' => current_time( 'Y-m-d H:i:s' ),
			'type'      => $type,
			'method'    => $method,
			'ip'        => $_SERVER['REMOTE_ADDR'] ?? 'Unknown',
			'user'      => is_user_logged_in() ? wp_get_current_user()->user_login : 'Guest',
		);

		$logs[] = $log_entry;

		// Keep only last 500 entries.
		if ( count( $logs ) > 500 ) {
			$logs = array_slice( $logs, -500 );
		}

		update_option( 'yt_xram_blocked_logs', $logs );
	}

	/**
	 * AJAX handler to clear logs.
	 *
	 * @return void
	 */
	public function xram_ajax_clear_logs() {
		check_ajax_referer( 'xram_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'yt-xml-rpc-access-manager' ) ) );
		}

		delete_option( 'yt_xram_blocked_logs' );

		wp_send_json_success( array( 'message' => __( 'Logs cleared successfully', 'yt-xml-rpc-access-manager' ) ) );
	}

	/**
	 * AJAX handler to export logs.
	 *
	 * @return void
	 */
	public function xram_ajax_export_logs() {
		check_ajax_referer( 'xram_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'yt-xml-rpc-access-manager' ) ) );
		}

		$logs = get_option( 'yt_xram_blocked_logs', array() );

		$csv = "Date/Time,Type,Method/Route,IP Address,User\n";
		foreach ( $logs as $log ) {
			$csv .= sprintf(
				'"%s","%s","%s","%s","%s"' . "\n",
				$log['timestamp'],
				$log['type'],
				$log['method'],
				$log['ip'],
				$log['user']
			);
		}

		wp_send_json_success( array( 'csv' => $csv ) );
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function xram_admin_enqueue_scripts( $hook ) {
		if ( 'settings_page_yt-xml-rpc-access-manager' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'yt-xml-rpc-access-manager-admin-style',
			YT_XML_RPC_ACCESS_MANAGER_URL . 'assets/css/yt-xml-rpc-access-manager-admin.css',
			array(),
			YT_XML_RPC_ACCESS_MANAGER_VERSION
		);

		wp_enqueue_script(
			'yt-xml-rpc-access-manager-admin-script',
			YT_XML_RPC_ACCESS_MANAGER_URL . 'assets/js/yt-xml-rpc-access-manager-admin.js',
			array( 'jquery' ),
			YT_XML_RPC_ACCESS_MANAGER_VERSION,
			true
		);

		wp_localize_script(
			'yt-xml-rpc-access-manager-admin-script',
			'xramData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'xram_nonce' ),
			)
		);
	}

	/**
	 * Add plugin action links.
	 *
	 * @param array $links Existing action links.
	 * @return array Modified action links.
	 */
	public function xram_add_action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=yt-xml-rpc-access-manager' ) ),
			esc_html__( 'Settings', 'yt-xml-rpc-access-manager' )
		);

		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Get option value.
	 *
	 * @param string $key     Option key.
	 * @param mixed  $default Default value.
	 * @return mixed Option value.
	 */
	private function xram_get_option( $key, $default = null ) {
		return isset( $this->options[ $key ] ) ? $this->options[ $key ] : $default;
	}

	/**
	 * Plugin activation hook.
	 *
	 * @return void
	 */
	public static function activate() {
		$default_options = array(
			'disable_xmlrpc'       => false,
			'xmlrpc_allowed_roles' => array(),
			'disable_rest_api'     => false,
			'rest_allowed_roles'   => array(),
			'disabled_rest_routes' => array(),
			'enable_logging'       => false,
		);

		if ( ! get_option( 'yt_xml_rpc_access_manager_options' ) ) {
			add_option( 'yt_xml_rpc_access_manager_options', $default_options );
		}
	}

	/**
	 * Plugin deactivation hook.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Nothing to do on deactivation.
	}
}

/**
 * Plugin uninstall hook.
 *
 * @return void
 */
function yt_xml_rpc_access_manager_uninstall() {
	delete_option( 'yt_xml_rpc_access_manager_options' );
	delete_option( 'yt_xram_blocked_logs' );
	wp_cache_flush();
}

// Register hooks.
register_activation_hook( __FILE__, array( 'YT_XML_RPC_Access_Manager', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'YT_XML_RPC_Access_Manager', 'deactivate' ) );
register_uninstall_hook( __FILE__, 'yt_xml_rpc_access_manager_uninstall' );

// Initialize the plugin.
add_action( 'plugins_loaded', array( 'YT_XML_RPC_Access_Manager', 'get_instance' ) );
