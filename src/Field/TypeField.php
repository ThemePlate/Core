<?php

/**
 * Setup a field type
 *
 * @package ThemePlate
 * @since 0.1.0
 */

namespace ThemePlate\Core\Field;

use ThemePlate\Core\Field;
use ThemePlate\Core\Helper\MainHelper;
use ThemePlate\Core\Helper\TypeHelper;

class TypeField extends Field {

	public const MULTIPLE_ABLE = true;

	public const ACTION_PREFIX = 'themeplate_type_';


	private const KIND_MAP = array(
		'user' => array(
			'type_key' => 'role',
			'defaults' => array( 'role' => null ),
		),
		'term' => array(
			'type_key' => 'taxonomy',
			'defaults' => array( 'taxonomy' => null ),
		),
	);


	protected static function get_correct_type( string $type ): string {

		$type = strtolower( $type );

		if ( ! in_array( $type, array( 'post', 'user', 'term' ), true ) ) {
			$type = 'post';
		}

		return $type . 's';
	}


	protected static function get_action_name( string $type ): string {

		return self::ACTION_PREFIX . self::get_correct_type( $type );

	}


	protected static function get_callback( string $type ): callable {

		$type = self::get_correct_type( $type );

		switch ( $type ) {
			case 'users':
				return array( self::class, 'get_users' );
			case 'terms':
				return array( self::class, 'get_terms' );
			case 'posts':
			default:
				return array( self::class, 'get_posts' );
		}

	}


	protected function initialize(): void {

		$hook_name = 'wp_ajax_' . static::get_action_name( $this->get_config( 'type' ) );

		add_action( $hook_name, static::get_callback( $this->get_config( 'type' ) ) );

	}


	protected static function maybe_invalid( string $action ): void {

		TypeHelper::authorize( self::ACTION_PREFIX . 'field_capability_' . $action );

	}


	public function render( $value ): void {

		$config_options = $this->get_options();
		$type           = $this->get_config( 'type' );
		$kind           = self::KIND_MAP[ $type ] ?? array(
			'type_key' => 'post_type',
			'defaults' => array( 'post_type' => array( $type ) ),
		);
		$type_key       = $kind['type_key'];

		if ( ! empty( $config_options ) && MainHelper::is_sequential( $config_options ) ) {
			$config_options = array( $type_key => $config_options );
		}

		$args = MainHelper::fool_proof( $kind['defaults'], $config_options );

		if ( empty( $args[ $type_key ] ) ) {
			unset( $args[ $type_key ] );
		}

		echo '<select disabled><option>Loading values...</option></select>';
		echo '<select class="themeplate-select2 select2-hidden-accessible"
				name="' . esc_attr( $this->get_config( 'name' ) ) . ( $this->get_config( 'multiple' ) ? '[]' : '' ) . '"
				id="' . esc_attr( $this->get_config( 'id' ) ) . '"' .
				( $this->get_config( 'multiple' ) ? ' multiple="multiple"' : '' ) .
				( $this->get_config( 'none' ) ? ' data-none="true"' : '' ) .
				$this->required_attr() . // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				'>';

		$value = array_filter( (array) $value );

		foreach ( $value as $item ) {
			echo '<option value="' . esc_attr( $item ) . '" selected="selected">' . esc_html( $item ) . '</option>';
		}

		$action  = static::get_action_name( $type );
		$options = (string) wp_json_encode( $args, JSON_NUMERIC_CHECK );

		echo '</select>';
		echo '<div class="select2-options"
				data-action="' . esc_attr( $action ) . '"
				data-options="' . htmlspecialchars( $options, ENT_QUOTES, 'UTF-8' ) . '"' . // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Double-encodes and skips the attribute_escape filter, so the signed JSON survives the round trip.
				'
				data-signature="' . esc_attr( TypeHelper::sign( $action, $options ) ) . '"
				data-value="' . esc_attr( (string) wp_json_encode( array() === $value ? '' : $value, JSON_NUMERIC_CHECK ) ) . '"
				></div>';

	}


	/**
	 * Stays the hooked callable for the post lookup action through 3.x;
	 * 4.0 removes it and hooks `TypeHelper::get_posts()` instead.
	 *
	 * @deprecated 3.0.0 Use `TypeHelper::get_posts()`.
	 */
	public static function get_posts(): void {

		TypeHelper::get_posts( static::get_action_name( 'post' ) );

	}


	/**
	 * Stays the hooked callable for the user lookup action through 3.x;
	 * 4.0 removes it and hooks `TypeHelper::get_users()` instead.
	 *
	 * @deprecated 3.0.0 Use `TypeHelper::get_users()`.
	 */
	public static function get_users(): void {

		TypeHelper::get_users( static::get_action_name( 'user' ) );

	}


	/**
	 * Stays the hooked callable for the term lookup action through 3.x;
	 * 4.0 removes it and hooks `TypeHelper::get_terms()` instead.
	 *
	 * @deprecated 3.0.0 Use `TypeHelper::get_terms()`.
	 */
	public static function get_terms(): void {

		TypeHelper::get_terms( static::get_action_name( 'term' ) );

	}

}
