<?php
/**
 * Plugin Name:       SharkConnect – AI MCP Connector
 * Plugin URI:        https://wordpress.org/plugins/sharkconnect-ai-mcp-connector/
 * Description:       Turns your site into an MCP server so AI apps (Claude, ChatGPT, Cursor, VS Code) can use the abilities you allow, as the WordPress user they sign in with.
 * Version:           0.1.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            WpShark
 * Author URI:        https://wpshark.xyz/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sharkconnect-ai-mcp-connector
 *
 * @package SharkConnect
 */

namespace SharkConnect;

defined( 'ABSPATH' ) || exit;

define( 'SHARKCONNECT_VERSION', '0.1.0' );
define( 'SHARKCONNECT_FILE', __FILE__ );
define( 'SHARKCONNECT_DIR', plugin_dir_path( __FILE__ ) );

require_once SHARKCONNECT_DIR . 'includes/class-settings.php';
require_once SHARKCONNECT_DIR . 'includes/class-server.php';
require_once SHARKCONNECT_DIR . 'includes/class-admin.php';

/**
 * Boot the plugin. Abilities API is core since WordPress 6.9.
 */
function boot() {
	if ( ! function_exists( 'wp_get_abilities' ) ) {
		add_action( 'admin_notices', __NAMESPACE__ . '\\missing_abilities_notice' );
		return;
	}

	Settings::init();
	Server::init();

	if ( is_admin() ) {
		Admin::init();
	}
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\boot' );

/**
 * Notice shown when WordPress is older than 6.9.
 */
function missing_abilities_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( 'SharkConnect needs WordPress 6.9 or newer (Abilities API).', 'sharkconnect-ai-mcp-connector' ) . '</p></div>';
}
