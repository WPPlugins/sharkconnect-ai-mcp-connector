<?php
/**
 * Settings storage.
 *
 * @package SharkConnect
 */

namespace SharkConnect;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the on/off switch and the list of abilities exposed to AI apps.
 *
 * The option is never shown in REST, so it can only change from the admin
 * screen (cookie session + nonce via options.php), never from an MCP call.
 */
class Settings {

	const OPTION = 'sharkconnect_settings';
	const GROUP  = 'sharkconnect';

	/**
	 * Register the setting.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the option with the Settings API.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Default values: off, nothing exposed.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'   => false,
			'abilities' => array(),
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$value = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $value ) ? $value : array(), self::defaults() );
	}

	/**
	 * Sanitize the submitted form.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = self::defaults();

		$clean['enabled'] = ! empty( $input['enabled'] );

		$names = isset( $input['abilities'] ) && is_array( $input['abilities'] ) ? $input['abilities'] : array();
		foreach ( $names as $name ) {
			$name    = sanitize_text_field( (string) $name );
			$ability = wp_get_ability( $name );
			// Destructive abilities cannot be exposed until per-call approval exists.
			if ( $ability && ! self::is_destructive( $ability ) ) {
				$clean['abilities'][] = $name;
			}
		}
		$clean['abilities'] = array_values( array_unique( $clean['abilities'] ) );

		return $clean;
	}

	/**
	 * Whether the ability says it may destroy data.
	 *
	 * @param \WP_Ability $ability Ability.
	 * @return bool
	 */
	public static function is_destructive( $ability ) {
		$annotations = $ability->get_meta_item( 'annotations', array() );
		return is_array( $annotations ) && ! empty( $annotations['destructive'] );
	}

	/**
	 * Whether an ability is exposed to AI apps.
	 *
	 * @param string $name Ability name.
	 * @return bool
	 */
	public static function is_exposed( $name ) {
		$settings = self::get();
		return in_array( $name, (array) $settings['abilities'], true );
	}
}
