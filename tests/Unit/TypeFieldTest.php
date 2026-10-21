<?php

/**
 * @package ThemePlate
 */

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use ThemePlate\Core\Field\TypeField;

class TypeFieldTest extends TestCase {
	public function test_render_keeps_type_restriction_without_options_config(): void {
		$field = new TypeField( 'test', array( 'type' => 'post' ) );

		ob_start();
		$field->render( $field->clone_value() );
		$output = ob_get_clean();

		$this->assertIsString( $output );
		$this->assertStringContainsString( esc_attr( '"post_type":["post"]' ), $output );
	}


	public function for_render_with_type(): array {
		return array(
			'post type with sequential options'  => array(
				'post',
				array( 'post', 'page' ),
			),
			'user type with sequential options'  => array(
				'user',
				array( 'editor', 'author' ),
			),
			'term type with sequential options'  => array(
				'term',
				array( 'category', 'post_tag' ),
			),
			'post type with associative options' => array(
				'post',
				array( 'post_type' => array( 'post' ) ),
			),
			'user type with no options'          => array(
				'user',
				array(),
			),
		);
	}

	/**
	 * @dataProvider for_render_with_type
	 */
	public function test_render_with_type( string $type, array $options ): void {
		$field = new TypeField(
			'test',
			array(
				'type'    => $type,
				'options' => $options,
			)
		);

		$field->set_id( 'test' );
		$field->set_name( 'test' );

		ob_start();
		$field->render( array() );
		$output = ob_get_clean();

		$this->assertIsString( $output );
		$this->assertStringContainsString( 'themeplate-select2', $output );
		$this->assertStringContainsString( 'data-action', $output );
	}
}
