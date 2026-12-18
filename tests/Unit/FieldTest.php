<?php

/**
 * @package ThemePlate
 */

namespace Tests\Unit;

use ThemePlate\Core\Field;
use ThemePlate\Core\Field\FileField;
use ThemePlate\Core\Field\InputField;
use ThemePlate\Core\Field\GroupField;
use ThemePlate\Core\Field\LinkField;
use ThemePlate\Core\Helper\FormHelper;
use ThemePlate\Core\Helper\MetaHelper;
use ThemePlate\Core\Fields;

class FieldTest extends AbstractTestCase {
	public function for_default_can_be_an_array(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'with a group type field' => array(
				'group',
				array(),
				true,
			),
			'with a text type field' => array(
				'text',
				array(),
				false,
			),
			'with a text multiple' => array(
				'text',
				array( 'multiple' => true ),
				false,
			),
			'with a text repeatable' => array(
				'text',
				array( 'repeatable' => true ),
				true,
			),
			'with a select type field' => array(
				'select',
				array(),
				false,
			),
			'with a select multiple' => array(
				'select',
				array( 'multiple' => true ),
				true,
			),
			'with a select repeatable' => array(
				'select',
				array( 'repeatable' => true ),
				true,
			),
			'with a checkbox' => array(
				'checkbox',
				array(),
				false,
			),
			'with a multi-checkbox' => array(
				'checkbox',
				array( 'options' => array( 'test', 'try' ) ),
				true,
			),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_default_can_be_an_array
	 */
	public function test_default_can_be_an_array( string $type, array $config, bool $can_have_multiple_value ): void {
		$default = array(
			'test' => 'me',
			'out'  => 'please',
		);
		$field   = FormHelper::make_field( 'test', array_merge( $config, compact( 'type', 'default' ) ) );

		if ( $can_have_multiple_value ) {
			$this->assertIsArray( $field->get_config( 'default' ) );
		} else {
			$this->assertIsString( $field->get_config( 'default' ) );
		}

		FormHelperTest::render_no_issues( $field );
	}

	/**
	 * @dataProvider for_default_can_be_an_array
	 */
	public function test_enforcing_default_array( string $type, array $config, bool $can_have_multiple_value ): void {
		$default = 'test';
		$field   = FormHelper::make_field( 'test', array_merge( $config, compact( 'type', 'default' ) ) );

		if ( $can_have_multiple_value ) {
			$this->assertIsArray( $field->get_config( 'default' ) );
		} else {
			$this->assertIsString( $field->get_config( 'default' ) );
		}

		FormHelperTest::render_no_issues( $field );
	}

	public function for_maybe_adjust_value(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'with a non-repeatable and nothing' => array(
				false,
				null,
				null,
				null,
				null,
			),
			'with a non-repeatable and string' => array(
				false,
				null,
				null,
				'test',
				'test',
			),
			'with a non-repeatable and array' => array(
				false,
				null,
				null,
				array( 'test' ),
				array( 'test' ),
			),
			'with a repeatable and nothing' => array(
				true,
				1,
				null,
				null,
				array( '' ),
			),
			'with a repeatable and string' => array(
				true,
				1,
				null,
				'test',
				array( 'test' ),
			),
			'with a repeatable and array' => array(
				true,
				1,
				null,
				array( 'test' ),
				array( 'test' ),
			),
			'with 3 repeatable and nothing' => array(
				true,
				3,
				null,
				'',
				array( '', '', '' ),
			),
			'with 3 repeatable and string' => array(
				true,
				3,
				null,
				'test',
				array( 'test', 'test', 'test' ),
			),
			'with 3 repeatable and array' => array(
				true,
				3,
				null,
				array( 'test' ),
				array( 'test', '', '' ),
			),
			'with over the limit; a maximum of 2' => array(
				true,
				null,
				2,
				array( 'please', 'this', 'important' ),
				array( 'please', 'this' ),
			),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @param mixed $actual_value
	 * @param mixed $expected_value
	 */
	protected function assert_maybe_adjust_value( Field $field, $actual_value, $expected_value ): void {
		$count = max( $field->get_config( 'minimum' ), $field->get_config( 'maximum' ), 1 );

		$field->maybe_adjust( $actual_value );
		$this->assertSame( $expected_value, $actual_value );
		$this->assertSame( $count, $field->get_config( 'count' ) );
		FormHelperTest::render_no_issues( $field );
	}

	/**
	 * @dataProvider for_maybe_adjust_value
	 *
	 * @param mixed $actual_value
	 * @param mixed $expected_value
	 */
	public function test_maybe_adjust_value( bool $repeatable, ?int $minimum, ?int $maximum, $actual_value, $expected_value ): void {
		$default = $actual_value;

		$field = new InputField( 'test', compact( 'repeatable', 'minimum', 'maximum', 'default' ) );

		$this->assert_maybe_adjust_value( $field, $actual_value, $expected_value );
		FormHelperTest::render_no_issues( $field );
	}

	/**
	 * @dataProvider for_maybe_adjust_value
	 *
	 * @param mixed $actual_value
	 * @param mixed $expected_value
	 */
	public function test_maybe_adjust_value_multiple( bool $repeatable, ?int $minimum, ?int $maximum, $actual_value, $expected_value ): void {
		$multiple = true;
		$default  = $actual_value;

		$field = new FileField( 'test', compact( 'multiple', 'repeatable', 'minimum', 'maximum', 'default' ) );

		if ( $repeatable && is_array( $actual_value ) ) {
			$expected_value = array_fill( 0, max( $minimum ?? 0, $maximum ?? 0 ), $actual_value );

			$actual_value = array_fill( 0, $maximum ?? 0, $actual_value );
		}

		$this->assert_maybe_adjust_value( $field, $actual_value, $expected_value );
		FormHelperTest::render_no_issues( $field );
	}

	public function for_maybe_adjust_value_link(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'with a non-repeatable and nothing' => array(
				false,
				null,
				null,
				null,
				null,
			),
			'with a non-repeatable and value' => array(
				false,
				null,
				null,
				array( 'url' => 'test' ),
				array( 'url' => 'test' ),
			),
			'with a repeatable and nothing' => array(
				true,
				1,
				null,
				null,
				array( array() ),
			),
			'with a repeatable and value' => array(
				true,
				null,
				null,
				array( 'url' => 'test' ),
				array( array( 'url' => 'test' ) ),
			),
			'with 3 repeatable and value' => array(
				true,
				3,
				null,
				array( 'url' => 'test' ),
				array(
					array( 'url' => 'test' ),
					array( 'url' => 'test' ),
					array( 'url' => 'test' ),
				),
			),
			'with over the limit; a maximum of 2' => array(
				true,
				null,
				2,
				array(
					array( 'url' => 'please' ),
					array( 'url' => 'this' ),
					array( 'url' => 'important' ),
				),
				array(
					array( 'url' => 'please' ),
					array( 'url' => 'this' ),
				),
			),
			'with under the limit; a minimum of 2' => array(
				true,
				3,
				null,
				array(
					array( 'url' => 'please' ),
				),
				array(
					array( 'url' => 'please' ),
					array(),
					array(),
				),
			),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_maybe_adjust_value_link
	 */
	public function test_maybe_adjust_value_link( bool $repeatable, ?int $minimum, ?int $maximum, ?array $actual_value, ?array $expected_value ): void {
		$default = $actual_value;

		$field = new LinkField( 'test', compact( 'repeatable', 'minimum', 'maximum', 'default' ) );

		$this->assert_maybe_adjust_value( $field, $actual_value, $expected_value );
		FormHelperTest::render_no_issues( $field );
	}

	public function test_default_with_empty_array_stays_structured(): void {
		$field = new LinkField( 'test', array( 'default' => array() ) );

		$this->assertSame( LinkField::DEFAULT_VALUE, $field->get_config( 'default' ) );
		FormHelperTest::render_no_issues( $field );
	}


	public function for_correctly_passed_classname(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			array(
				'color',
				'',
				'type-color',
			),
			array(
				'editor',
				'custom-class',
				'type-editor custom-class',
			),
			array(
				'group',
				' whitespaces ',
				'type-group whitespaces',
			),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_correctly_passed_classname
	 */
	public function test_correctly_passed_classname( string $type, string $style, string $expected ): void {
		$field = FormHelper::make_field( 'test', compact( 'type', 'style' ) );

		$this->assertSame( $expected, $field->get_classname() );
		FormHelperTest::render_no_issues( $field );
	}

	public function test_set_id_and_name(): void {
		$field = new InputField( 'test' );
		$id    = 'my_id';
		$name  = 'my_name';

		$field->set_id( $id );
		$this->assertSame( $id, $field->get_config( 'id' ) );
		$field->set_name( $name );
		$this->assertSame( $name, $field->get_config( 'name' ) );
		FormHelperTest::render_no_issues( $field );
	}

	public function for_enforcing_minimum_and_maximum(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'with both less than 0' => array(
				-1,
				-1,
				false,
				array( 0, 0 ),
			),
			'with max less than min' => array(
				4,
				2,
				false,
				array( 4, 4 ),
			),
			'with marked as required' => array(
				0,
				0,
				true,
				array( 1, 0 ),
			),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_enforcing_minimum_and_maximum
	 */
	public function test_enforcing_minimum_and_maximum( int $minimum, int $maximum, bool $required, array $expected ): void {
		$field = new InputField( 'test', compact( 'minimum', 'maximum', 'required' ) );

		[$min, $max] = $expected;

		$this->assertSame( $min, $field->get_config( 'minimum' ) );
		$this->assertSame( $max, $field->get_config( 'maximum' ) );
		FormHelperTest::render_no_issues( $field );
	}

	public function for_group_default_values(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'with empty fields' => array(
				array(),
				array(),
			),
			'with no default' => array(
				array(
					'fields' => array(
						'test' => array(
							'type' => 'text',
						),
						'this' => array(
							'type' => 'text',
						),
					),
				),
				array(
					'test' => '',
					'this' => '',
				),
			),
			'on field level' => array(
				array(
					'fields' => array(
						'another' => array(
							'type' => 'text',
							'default' => 'one',
						),
						'try' => array(
							'type' => 'text',
							'default' => 'again',
						),
					),
				),
				array(
					'another' => 'one',
					'try' => 'again',
				),
			),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_group_default_values
	 */
	public function test_group_default_values( array $config, array $expected ): void {
		$field = FormHelper::make_field( 'test', array_merge( $config, array( 'type' => 'group' ) ) );

		$this->assertSame( $expected, $field->get_config( 'default' ) );
		FormHelperTest::render_no_issues( $field );
	}


	public function test_maybe_adjust_value_group_empty_array(): void {
		$field = new GroupField(
			'test',
			array(
				'repeatable' => true,
				'minimum'    => 1,
				'fields'     => new Fields( array() ),
			)
		);

		$value = array();
		$field->maybe_adjust( $value );

		$this->assertSame( array( array() ), $value );
	}


	public function test_group_field_nested_hide_on_excludes_sub_field(): void {
		$fields = new \ThemePlate\Core\Fields(
			array(
				'visible' => array(
					'type'    => 'text',
					'default' => 'yes',
				),
				'hidden'  => array(
					'type'    => 'text',
					'default' => 'no',
					'hide_on' => array(
						'key'   => 'id',
						'value' => '42',
					),
				),
			)
		);

		$field = new GroupField( 'test_group', array( 'fields' => $fields ) );
		$field->set_id( 'test_group' );
		$field->set_name( 'test_group' );

		$field->set_current_id( '42' );

		ob_start();
		$field->render(
			array(
				'visible' => 'yes',
				'hidden'  => 'no',
			)
		);
		$output = ob_get_clean();

		$this->assertIsString( $output );
		$this->assertStringContainsString( 'test_group_visible', $output );
		$this->assertStringNotContainsString( 'test_group_hidden', $output );
	}

	public function test_group_field_nested_show_on_includes_sub_field(): void {
		$fields = new \ThemePlate\Core\Fields(
			array(
				'visible' => array(
					'type'    => 'text',
					'default' => 'yes',
					'show_on' => array(
						'key'   => 'id',
						'value' => '42',
					),
				),
			)
		);

		$field = new GroupField( 'test_group', array( 'fields' => $fields ) );
		$field->set_id( 'test_group' );
		$field->set_name( 'test_group' );

		$field->set_current_id( '42' );

		ob_start();
		$field->render( array( 'visible' => 'yes' ) );
		$output = ob_get_clean();

		$this->assertIsString( $output );
		$this->assertStringContainsString( 'test_group_visible', $output );
	}

	public function test_bare_show_on_and_hide_on_callbacks_decide_visibility(): void {
		$show_on = new class() {
			public function __invoke( string $id ): bool {
				return 'show-false' !== $id;
			}
		};

		$field = new InputField(
			'test',
			array(
				'type'    => 'text',
				'show_on' => $show_on,
				'hide_on' => 'is_numeric',
			)
		);

		$config = $field->get_config();

		$this->assertSame( $show_on, $config['show_on_cb'] ?? null );
		$this->assertSame( 'is_numeric', $config['hide_on_cb'] ?? null );
		$this->assertTrue( MetaHelper::should_display( $config, 'visible' ) );
		$this->assertFalse( MetaHelper::should_display( $config, '42' ) );
		$this->assertFalse( MetaHelper::should_display( $config, 'show-false' ) );
	}


	public function test_color_field_render_with_empty_default(): void {
		$field = new \ThemePlate\Core\Field\ColorField(
			'test_color',
			array(
				'default' => array(),
			)
		);

		$field->set_id( 'test_color' );
		$field->set_name( 'test_color' );

		ob_start();
		$field->render( '' );
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'themeplate-color-picker', $output );
	}

	public function test_check_repeatable_multiple_with_empty_default(): void {
		$field = new \ThemePlate\Core\Field\SelectField(
			'test_select',
			array(
				'repeatable' => true,
				'multiple'   => true,
				'default'    => array(),
			)
		);

		$config = $field->get_config();

		$this->assertSame( array(), $config['default'] );
	}

	public function test_repeatable_field_render_without_wp_version(): void {
		$field = new \ThemePlate\Core\Field\InputField(
			'test',
			array(
				'repeatable' => true,
			)
		);

		$field->set_id( 'test' );
		$field->set_name( 'test' );

		$value = array( 'one', 'two' );
		$field->maybe_adjust( $value );

		$fields = new \ThemePlate\Core\Fields( array() );

		$saved_wp_version = $GLOBALS['wp_version'] ?? null;
		$deprecations     = array();

		try {
			unset( $GLOBALS['wp_version'] );

			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			set_error_handler(
				static function ( int $errno, string $errstr ) use ( &$deprecations ): bool {
					$deprecations[] = $errstr;

					return true;
				},
				E_DEPRECATED
			);

			ob_start();
			$fields->layout( $field, $value );
			$output = (string) ob_get_clean();
		} finally {
			restore_error_handler();

			if ( null !== $saved_wp_version ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				$GLOBALS['wp_version'] = $saved_wp_version;
			}
		}

		$this->assertStringContainsString( 'themeplate-clone', $output );
		$this->assertSame( array(), $deprecations, 'version_compare() should not receive a null $wp_version' );
	}


	public function test_required_attr_when_required(): void {
		$field = new \ThemePlate\Core\Field\InputField(
			'test',
			array(
				'required' => true,
			)
		);

		$field->set_id( 'test' );
		$field->set_name( 'test' );

		ob_start();
		$field->render( '' );
		$output = ob_get_clean();

		$this->assertIsString( $output );
		$this->assertStringContainsString( 'required="required"', $output );
	}

	public function test_required_attr_when_not_required(): void {
		$field = new \ThemePlate\Core\Field\InputField(
			'test',
			array(
				'required' => false,
			)
		);

		$field->set_id( 'test' );
		$field->set_name( 'test' );

		ob_start();
		$field->render( '' );
		$output = ob_get_clean();

		$this->assertIsString( $output );
		$this->assertStringNotContainsString( 'required', $output );
	}
}
