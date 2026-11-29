<?php
/**
 * Plugin Name:       WP MCP Server
 * Plugin URI:        https://github.com/mapa-webdesign/wp-mcp-server
 * Description:       Turns your WordPress site into a Model Context Protocol (MCP) server, so AI assistants such as Claude can read and manage content through a secure, permission-aware endpoint.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Martin Pappenberger
 * Author URI:        https://github.com/mapa-webdesign
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-mcp-server
 *
 * @package WPMCPServer
 */

defined( 'ABSPATH' ) || exit;

define( 'WP_MCP_SERVER_VERSION', '0.1.0' );
define( 'WP_MCP_SERVER_FILE', __FILE__ );
define( 'WP_MCP_SERVER_DIR', plugin_dir_path( __FILE__ ) );

require_once WP_MCP_SERVER_DIR . 'includes/class-settings.php';
require_once WP_MCP_SERVER_DIR . 'includes/class-tool-error.php';
require_once WP_MCP_SERVER_DIR . 'includes/class-tools.php';
require_once WP_MCP_SERVER_DIR . 'includes/class-server.php';
require_once WP_MCP_SERVER_DIR . 'includes/class-admin.php';

add_action(
	'plugins_loaded',
	static function () {
		$tools  = new WPMCPServer\Tools();
		$server = new WPMCPServer\Server( $tools );
		$server->init();

		if ( is_admin() ) {
			( new WPMCPServer\Admin( $tools, $server ) )->init();
		}
	}
);
