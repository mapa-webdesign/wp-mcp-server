<?php
/**
 * Plugin settings.
 *
 * @package WPMCPServer
 */

namespace WPMCPServer;

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper around the plugin option.
 */
class Settings {

	const OPTION = 'wp_mcp_server_settings';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'        => true,
			'read_only'      => false,
			'disabled_tools' => array(),
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
	}

	/**
	 * Single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitize settings coming from the admin form.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();

		$enabled_tools = isset( $input['enabled_tools'] ) && is_array( $input['enabled_tools'] )
			? array_map( 'sanitize_key', $input['enabled_tools'] )
			: array();
		$all_tools     = isset( $input['all_tools'] ) && is_array( $input['all_tools'] )
			? array_map( 'sanitize_key', $input['all_tools'] )
			: array();

		return array(
			'enabled'        => ! empty( $input['enabled'] ),
			'read_only'      => ! empty( $input['read_only'] ),
			'disabled_tools' => array_values( array_diff( $all_tools, $enabled_tools ) ),
		);
	}
}
