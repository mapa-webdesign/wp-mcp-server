<?php
/**
 * Exception for errors that should be reported back to the model.
 *
 * @package SiteLinkMCP
 */

namespace SiteLinkMCP;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown by tool callbacks. The message is returned to the client as a tool
 * result with isError = true, so the model can read it and correct itself.
 */
class Tool_Error extends \Exception {

	/**
	 * Build from a WP_Error.
	 *
	 * @param \WP_Error $error Error.
	 * @return Tool_Error
	 */
	public static function from_wp_error( \WP_Error $error ) {
		return new self( $error->get_error_message() );
	}
}
