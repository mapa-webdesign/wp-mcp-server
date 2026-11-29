<?php
/**
 * MCP server: REST endpoint + JSON-RPC 2.0 dispatcher (Streamable HTTP transport).
 *
 * @package SiteLinkMCP
 */

namespace SiteLinkMCP;

defined( 'ABSPATH' ) || exit;

/**
 * Handles MCP requests on /wp-json/sitelink-mcp/v1/mcp.
 */
class Server {

	const REST_NAMESPACE = 'sitelink-mcp/v1';
	const REST_ROUTE     = '/mcp';

	/**
	 * Protocol versions this server understands, newest first.
	 */
	const PROTOCOL_VERSIONS = array( '2025-06-18', '2025-03-26', '2024-11-05' );

	// JSON-RPC error codes.
	const PARSE_ERROR      = -32700;
	const INVALID_REQUEST  = -32600;
	const METHOD_NOT_FOUND = -32601;
	const INVALID_PARAMS   = -32602;
	const INTERNAL_ERROR   = -32603;

	/**
	 * Tool registry.
	 *
	 * @var Tools
	 */
	private $tools;

	/**
	 * Constructor.
	 *
	 * @param Tools $tools Tool registry.
	 */
	public function __construct( Tools $tools ) {
		$this->tools = $tools;
	}

	/**
	 * Hook into WordPress.
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Public endpoint URL.
	 *
	 * @return string
	 */
	public function endpoint_url() {
		return rest_url( self::REST_NAMESPACE . self::REST_ROUTE );
	}

	/**
	 * Register the REST route.
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_post' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					// No server-initiated SSE stream: the spec allows answering GET with 405.
					'methods'             => 'GET, DELETE',
					'callback'            => array( $this, 'handle_not_allowed' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);
	}

	/**
	 * Only authenticated users with the required capability may talk to the server.
	 *
	 * Authentication itself is done by WordPress (Application Passwords, cookies + nonce,
	 * or any auth plugin that hooks into the REST API).
	 *
	 * @return true|\WP_Error
	 */
	public function check_permission() {
		if ( ! Settings::get( 'enabled' ) ) {
			return new \WP_Error( 'sitelink_mcp_disabled', __( 'The MCP server is disabled on this site.', 'sitelink-mcp' ), array( 'status' => 503 ) );
		}

		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'sitelink_mcp_unauthorized', __( 'Authentication required. Use an Application Password.', 'sitelink-mcp' ), array( 'status' => 401 ) );
		}

		/**
		 * Capability a user needs to use the MCP endpoint at all.
		 * Individual tools additionally check their own capabilities.
		 *
		 * @param string $capability Default 'edit_posts'.
		 */
		$capability = apply_filters( 'sitelink_mcp_required_capability', 'edit_posts' );

		if ( ! current_user_can( $capability ) ) {
			return new \WP_Error( 'sitelink_mcp_forbidden', __( 'You are not allowed to use the MCP server.', 'sitelink-mcp' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * GET / DELETE are not supported.
	 *
	 * @return \WP_REST_Response
	 */
	public function handle_not_allowed() {
		$response = new \WP_REST_Response( null, 405 );
		$response->header( 'Allow', 'POST' );
		return $response;
	}

	/**
	 * Handle a JSON-RPC message or batch.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle_post( \WP_REST_Request $request ) {
		$body    = $request->get_body();
		$message = json_decode( $body, true );

		if ( null === $message && JSON_ERROR_NONE !== json_last_error() ) {
			return $this->respond( $this->error( null, self::PARSE_ERROR, 'Parse error' ) );
		}

		if ( ! is_array( $message ) || array() === $message ) {
			return $this->respond( $this->error( null, self::INVALID_REQUEST, 'Invalid Request' ) );
		}

		// Batch (supported by older protocol versions).
		if ( $this->is_list( $message ) ) {
			$responses = array();
			foreach ( $message as $item ) {
				$result = $this->dispatch( $item );
				if ( null !== $result ) {
					$responses[] = $result;
				}
			}
			return $responses ? $this->respond( $responses ) : new \WP_REST_Response( null, 202 );
		}

		$result = $this->dispatch( $message );
		return null === $result ? new \WP_REST_Response( null, 202 ) : $this->respond( $result );
	}

	/**
	 * Dispatch a single JSON-RPC message.
	 *
	 * @param mixed $message Decoded message.
	 * @return array|null Response, or null for notifications and client responses.
	 */
	public function dispatch( $message ) {
		if ( ! is_array( $message ) || ! isset( $message['jsonrpc'] ) || '2.0' !== $message['jsonrpc'] ) {
			return $this->error( null, self::INVALID_REQUEST, 'Invalid Request' );
		}

		$has_id = array_key_exists( 'id', $message );
		$id     = $has_id ? $message['id'] : null;

		// A response from the client (e.g. to a ping we never send) – nothing to do.
		if ( ! isset( $message['method'] ) ) {
			return null;
		}

		if ( ! is_string( $message['method'] ) ) {
			return $has_id ? $this->error( $id, self::INVALID_REQUEST, 'Invalid Request' ) : null;
		}

		$method = $message['method'];
		$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();

		// Notifications never get a response.
		if ( ! $has_id ) {
			return null;
		}

		try {
			switch ( $method ) {
				case 'initialize':
					return $this->result( $id, $this->initialize( $params ) );

				case 'ping':
					return $this->result( $id, new \stdClass() );

				case 'tools/list':
					return $this->result( $id, array( 'tools' => $this->tools->list_for_client() ) );

				case 'tools/call':
					return $this->call_tool( $id, $params );

				default:
					return $this->error( $id, self::METHOD_NOT_FOUND, sprintf( 'Method not found: %s', $method ) );
			}
		} catch ( \Throwable $e ) {
			return $this->error( $id, self::INTERNAL_ERROR, 'Internal error' );
		}
	}

	/**
	 * Initialize handshake.
	 *
	 * @param array $params Params.
	 * @return array
	 */
	private function initialize( array $params ) {
		$requested = isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : '';
		$version   = in_array( $requested, self::PROTOCOL_VERSIONS, true ) ? $requested : self::PROTOCOL_VERSIONS[0];

		$instructions = sprintf(
			/* translators: %s: site name */
			__( 'You are connected to the WordPress site "%s". Call get_site_info first to learn which post types and taxonomies exist. New content is created as draft unless a status is given.', 'sitelink-mcp' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
		);

		return array(
			'protocolVersion' => $version,
			'capabilities'    => array(
				'tools' => array( 'listChanged' => false ),
			),
			'serverInfo'      => array(
				'name'    => 'sitelink-mcp',
				'title'   => 'SiteLink MCP',
				'version' => SITELINK_MCP_VERSION,
			),
			/** Filter the instructions sent to the client on initialize. */
			'instructions'    => apply_filters( 'sitelink_mcp_instructions', $instructions ),
		);
	}

	/**
	 * Execute tools/call.
	 *
	 * @param mixed $id     Request id.
	 * @param array $params Params.
	 * @return array
	 */
	private function call_tool( $id, array $params ) {
		$name = isset( $params['name'] ) && is_string( $params['name'] ) ? $params['name'] : '';
		$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();

		if ( '' === $name || ! $this->tools->is_available( $name ) ) {
			return $this->error( $id, self::INVALID_PARAMS, sprintf( 'Unknown tool: %s', $name ) );
		}

		try {
			$data = $this->tools->call( $name, $args );
			$text = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

			return $this->result(
				$id,
				array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => false === $text ? '' : $text,
						),
					),
					'isError' => false,
				)
			);
		} catch ( Tool_Error $e ) {
			return $this->result(
				$id,
				array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => wp_specialchars_decode( $e->getMessage(), ENT_QUOTES ),
						),
					),
					'isError' => true,
				)
			);
		}
	}

	/**
	 * Build a success response.
	 *
	 * @param mixed $id     Id.
	 * @param mixed $result Result.
	 * @return array
	 */
	private function result( $id, $result ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * Build an error response.
	 *
	 * @param mixed  $id      Id.
	 * @param int    $code    Code.
	 * @param string $message Message.
	 * @return array
	 */
	private function error( $id, $code, $message ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}

	/**
	 * Wrap data in a REST response.
	 *
	 * @param array $data Data.
	 * @return \WP_REST_Response
	 */
	private function respond( $data ) {
		$response = new \WP_REST_Response( $data, 200 );
		$response->header( 'Content-Type', 'application/json; charset=utf-8' );
		return $response;
	}

	/**
	 * Is the array a JSON list (batch)?
	 *
	 * @param array $value Value.
	 * @return bool
	 */
	private function is_list( array $value ) {
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}
}
