<?php
/**
 * MCP server (Streamable HTTP, JSON responses only).
 *
 * @package SharkConnect
 */

namespace SharkConnect;

defined( 'ABSPATH' ) || exit;

/**
 * A minimal MCP server on top of the WordPress REST API.
 *
 * Endpoint: POST /wp-json/sharkconnect/v1/mcp
 * Auth:     any WordPress REST auth (Application Passwords for AI apps).
 * Tools:    the abilities an admin exposed on Settings → SharkConnect.
 */
class Server {

	const REST_NAMESPACE = 'sharkconnect/v1';
	const ROUTE          = '/mcp';
	const LATEST         = '2025-06-18';
	const SUPPORTED      = array( '2025-06-18', '2025-03-26', '2024-11-05' );

	/**
	 * Hook into REST.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'no_store' ), 10, 3 );
	}

	/**
	 * Full endpoint URL.
	 *
	 * @return string
	 */
	public static function url() {
		return rest_url( self::REST_NAMESPACE . self::ROUTE );
	}

	/**
	 * Register the MCP route.
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'handle' ),
					'permission_callback' => array( __CLASS__, 'permission' ),
				),
				array(
					// No server-to-client stream in this version.
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'method_not_allowed' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * Only signed-in users, and only while the admin switch is on.
	 *
	 * @return true|\WP_Error
	 */
	public static function permission() {
		$settings = Settings::get();
		if ( empty( $settings['enabled'] ) ) {
			return new \WP_Error( 'sharkconnect_disabled', __( 'SharkConnect is turned off on this site.', 'sharkconnect-ai-mcp-connector' ), array( 'status' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'sharkconnect_unauthorized', __( 'Sign in with a WordPress Application Password.', 'sharkconnect-ai-mcp-connector' ), array( 'status' => 401 ) );
		}
		return true;
	}

	/**
	 * GET is not supported (no SSE stream).
	 *
	 * @return \WP_REST_Response
	 */
	public static function method_not_allowed() {
		$response = new \WP_REST_Response( null, 405 );
		$response->header( 'Allow', 'POST' );
		return $response;
	}

	/**
	 * Add Cache-Control: no-store to every response on our namespace.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_REST_Server   $server   Server.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_REST_Response
	 */
	public static function no_store( $response, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/' . self::REST_NAMESPACE ) && $response instanceof \WP_HTTP_Response ) {
			$response->header( 'Cache-Control', 'no-store' );
		}
		return $response;
	}

	/**
	 * Handle one JSON-RPC message.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function handle( \WP_REST_Request $request ) {
		$message = json_decode( $request->get_body(), true );

		if ( ! is_array( $message ) || ! isset( $message['jsonrpc'] ) || '2.0' !== $message['jsonrpc'] || empty( $message['method'] ) || ! is_string( $message['method'] ) ) {
			return self::error( null, -32700, 'Parse error or invalid JSON-RPC request.' );
		}

		$id     = array_key_exists( 'id', $message ) ? $message['id'] : null;
		$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();

		// Notifications (no id) get 202 Accepted and no body.
		if ( ! array_key_exists( 'id', $message ) ) {
			return new \WP_REST_Response( null, 202 );
		}

		switch ( $message['method'] ) {
			case 'initialize':
				return self::result( $id, self::initialize( $params ) );
			case 'ping':
				return self::result( $id, new \stdClass() );
			case 'tools/list':
				return self::result( $id, array( 'tools' => self::list_tools() ) );
			case 'tools/call':
				return self::call_tool( $id, $params );
			default:
				return self::error( $id, -32601, 'Method not found.' );
		}
	}

	/**
	 * Answer initialize.
	 *
	 * @param array $params Params.
	 * @return array
	 */
	private static function initialize( array $params ) {
		$asked = isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : '';

		return array(
			'protocolVersion' => in_array( $asked, self::SUPPORTED, true ) ? $asked : self::LATEST,
			'capabilities'    => array( 'tools' => new \stdClass() ),
			'serverInfo'      => array(
				'name'    => 'sharkconnect',
				'title'   => get_bloginfo( 'name' ),
				'version' => SHARKCONNECT_VERSION,
			),
			'instructions'    => 'Tools are WordPress abilities on this site. Every call runs as the signed-in WordPress user.',
		);
	}

	/**
	 * Exposed abilities as MCP tools.
	 *
	 * @return array
	 */
	private static function list_tools() {
		$tools = array();

		foreach ( self::exposed_abilities() as $ability ) {
			$annotations = $ability->get_meta_item( 'annotations', array() );
			$annotations = is_array( $annotations ) ? $annotations : array();

			$tool = array(
				'name'        => self::tool_name( $ability->get_name() ),
				'title'       => $ability->get_label(),
				'description' => $ability->get_description(),
				'inputSchema' => self::input_schema( $ability ),
				'annotations' => array( 'title' => $ability->get_label() ),
			);
			foreach ( array(
				'readonly'    => 'readOnlyHint',
				'destructive' => 'destructiveHint',
				'idempotent'  => 'idempotentHint',
			) as $key => $hint ) {
				if ( isset( $annotations[ $key ] ) ) {
					$tool['annotations'][ $hint ] = (bool) $annotations[ $key ];
				}
			}
			$tools[] = $tool;
		}

		return $tools;
	}

	/**
	 * Run a tool.
	 *
	 * @param mixed $id     Request id.
	 * @param array $params Params.
	 * @return \WP_REST_Response
	 */
	private static function call_tool( $id, array $params ) {
		$name = isset( $params['name'] ) ? (string) $params['name'] : '';
		$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();

		$ability = null;
		foreach ( self::exposed_abilities() as $candidate ) {
			if ( self::tool_name( $candidate->get_name() ) === $name ) {
				$ability = $candidate;
				break;
			}
		}
		if ( ! $ability ) {
			return self::error( $id, -32602, 'Unknown tool: ' . $name );
		}

		$input = self::to_ability_input( $ability, $args );

		// Run the ability's own permission_callback for the signed-in user
		// before anything else. A user can never call an ability they could
		// not run in WordPress itself.
		$allowed = self::user_can_run( $ability, $input );
		if ( true !== $allowed ) {
			return self::result(
				$id,
				array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => is_wp_error( $allowed ) ? $allowed->get_error_message() : 'You do not have permission to use this tool.',
						),
					),
					'isError' => true,
				)
			);
		}

		try {
			// execute() checks the permission_callback again (defence in depth).
			$output = $ability->execute( $input );
		} catch ( \Throwable $e ) {
			$output = new \WP_Error( 'sharkconnect_exception', $e->getMessage() );
		}

		if ( is_wp_error( $output ) ) {
			return self::result(
				$id,
				array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => $output->get_error_message(),
						),
					),
					'isError' => true,
				)
			);
		}

		return self::result(
			$id,
			array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => is_string( $output ) ? $output : (string) wp_json_encode( $output ),
					),
				),
				'isError' => false,
			)
		);
	}

	/**
	 * Check the ability's permission_callback for the current user.
	 *
	 * @param \WP_Ability $ability Ability.
	 * @param mixed       $input   Ability input.
	 * @return true|\WP_Error
	 */
	private static function user_can_run( $ability, $input ) {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'sharkconnect_unauthorized', __( 'Sign in with a WordPress Application Password.', 'sharkconnect-ai-mcp-connector' ) );
		}

		if ( method_exists( $ability, 'normalize_input' ) ) {
			$input = $ability->normalize_input( $input );
		}

		try {
			$allowed = $ability->check_permissions( $input );
		} catch ( \Throwable $e ) {
			$allowed = false;
		}

		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( true !== $allowed ) {
			return new \WP_Error( 'sharkconnect_forbidden', __( 'You do not have permission to use this tool.', 'sharkconnect-ai-mcp-connector' ) );
		}
		return true;
	}

	/**
	 * Abilities an admin exposed. Destructive ones are never exposed.
	 *
	 * @return \WP_Ability[]
	 */
	private static function exposed_abilities() {
		$list = array();
		foreach ( wp_get_abilities() as $ability ) {
			if ( Settings::is_exposed( $ability->get_name() ) && ! Settings::is_destructive( $ability ) ) {
				$list[] = $ability;
			}
		}
		return $list;
	}

	/**
	 * MCP tool names cannot contain "/". Ability names cannot contain "_".
	 *
	 * @param string $ability_name Ability name, e.g. core/get-site-info.
	 * @return string e.g. core__get-site-info
	 */
	public static function tool_name( $ability_name ) {
		return str_replace( '/', '__', $ability_name );
	}

	/**
	 * MCP needs an object schema. Wrap other schemas in { input: ... }.
	 *
	 * @param \WP_Ability $ability Ability.
	 * @return array
	 */
	private static function input_schema( $ability ) {
		$schema = $ability->get_input_schema();

		if ( empty( $schema ) ) {
			return array(
				'type'       => 'object',
				'properties' => new \stdClass(),
			);
		}
		if ( isset( $schema['type'] ) && 'object' === $schema['type'] ) {
			if ( empty( $schema['properties'] ) ) {
				$schema['properties'] = new \stdClass();
			}
			return $schema;
		}
		return array(
			'type'       => 'object',
			'properties' => array( 'input' => $schema ),
			'required'   => array( 'input' ),
		);
	}

	/**
	 * Turn MCP arguments back into the ability's input.
	 *
	 * @param \WP_Ability $ability Ability.
	 * @param array       $args    MCP arguments.
	 * @return mixed
	 */
	private static function to_ability_input( $ability, array $args ) {
		$schema = $ability->get_input_schema();

		if ( empty( $schema ) ) {
			return null;
		}
		if ( isset( $schema['type'] ) && 'object' === $schema['type'] ) {
			return $args;
		}
		return isset( $args['input'] ) ? $args['input'] : null;
	}

	/**
	 * JSON-RPC result.
	 *
	 * @param mixed $id     Id.
	 * @param mixed $result Result.
	 * @return \WP_REST_Response
	 */
	private static function result( $id, $result ) {
		return new \WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => $result,
			),
			200
		);
	}

	/**
	 * JSON-RPC error.
	 *
	 * @param mixed  $id      Id.
	 * @param int    $code    Code.
	 * @param string $message Message.
	 * @return \WP_REST_Response
	 */
	private static function error( $id, $code, $message ) {
		return new \WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => array(
					'code'    => $code,
					'message' => $message,
				),
			),
			200
		);
	}
}
