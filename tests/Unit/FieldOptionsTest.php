<?php

/**
 * @package ThemePlate
 */

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use ThemePlate\Core\Field;
use ThemePlate\Core\Field\CheckboxField;
use ThemePlate\Core\Field\HtmlField;
use ThemePlate\Core\Field\RadioField;
use ThemePlate\Core\Field\SelectField;

class FieldOptionsTest extends TestCase {
	/**
	 * @param mixed $value
	 */
	protected function render_field( Field $field, $value ): string {
		$field->set_id( 'test' );
		$field->set_name( 'test' );

		ob_start();
		$field->render( $value );

		return (string) ob_get_clean();
	}

	public function for_array_options_render(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'select sequential' => array(
				SelectField::class,
				array( 'one', 'two' ),
				'2',
				array( '<option value="1">one</option>', '<option value="2" selected="selected">two</option>' ),
			),
			'select associative' => array(
				SelectField::class,
				array(
					'a' => 'one',
					'b' => 'two',
				),
				'b',
				array( '<option value="a">one</option>', '<option value="b" selected="selected">two</option>' ),
			),
			'checkbox sequential' => array(
				CheckboxField::class,
				array( 'one', 'two' ),
				array( '2' ),
				array( 'value="1" />one</label>', 'value="2" checked="checked" />two</label>' ),
			),
			'checkbox associative' => array(
				CheckboxField::class,
				array(
					'a' => 'one',
					'b' => 'two',
				),
				array( 'b' ),
				array( 'value="a" />one</label>', 'value="b" checked="checked" />two</label>' ),
			),
			'radio sequential' => array(
				RadioField::class,
				array( 'one', 'two' ),
				'2',
				array( 'value="1"', 'value="2"', "checked='checked'", '/>two</label>' ),
			),
			'radio associative' => array(
				RadioField::class,
				array(
					'a' => 'one',
					'b' => 'two',
				),
				'b',
				array( 'value="a"', 'value="b"', "checked='checked'", '/>two</label>' ),
			),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_array_options_render
	 * @param class-string<Field> $field_class
	 * @param array<int|string, string> $options
	 * @param mixed $value
	 * @param string[] $expected
	 */
	public function test_array_options_render( string $field_class, array $options, $value, array $expected ): void {
		$output = $this->render_field( new $field_class( 'test', compact( 'options' ) ), $value );

		foreach ( $expected as $fragment ) {
			$this->assertStringContainsString( $fragment, $output );
		}
	}

	public function for_callable_options_on_choice_fields(): array {
		return array(
			'select'   => array( SelectField::class ),
			'checkbox' => array( CheckboxField::class ),
			'radio'    => array( RadioField::class ),
		);
	}

	/**
	 * @dataProvider for_callable_options_on_choice_fields
	 * @param class-string<Field> $field_class
	 */
	public function test_callable_options_render_as_empty_on_choice_fields( string $field_class ): void {
		$options = static function (): array {
			return array( 'unused' => 'Unused' );
		};

		$output = $this->render_field( new $field_class( 'test', compact( 'options' ) ), '' );

		$this->assertStringNotContainsString( 'Unused', $output );
		$this->assertStringNotContainsString( 'unused', $output );
	}

	public function unused_options(): string {
		return 'Unused';
	}

	/**
	 * @dataProvider for_callable_options_on_choice_fields
	 * @param class-string<Field> $field_class
	 */
	public function test_method_callable_options_render_as_empty_on_choice_fields( string $field_class ): void {
		$options = array( $this, 'unused_options' );

		$output = $this->render_field( new $field_class( 'test', compact( 'options' ) ), '' );

		$this->assertStringNotContainsString( 'unused_options', $output );
	}

	public function test_callable_options_keep_checkbox_single(): void {
		$options = static function (): array {
			return array( 'unused' => 'Unused' );
		};

		$field = new CheckboxField( 'test', compact( 'options' ) );

		$this->assertFalse( $field->get_config( 'multiple' ) );
		$this->assertStringContainsString( 'type="checkbox"', $this->render_field( $field, '' ) );
	}

	public function for_html_callable_options(): array {
		$callback = static function ( $value, array $config ): string {
			return '<b>' . $value . '|' . $config['type'] . '</b>';
		};

		return array(
			'direct'      => array( $callback ),
			'first entry' => array( array( $callback ) ),
		);
	}

	/**
	 * @dataProvider for_html_callable_options
	 * @param callable|array{callable} $options
	 */
	public function test_html_field_renders_callable_options( $options ): void {
		$output = $this->render_field(
			new HtmlField(
				'test',
				array(
					'type'    => 'html',
					'options' => $options,
				)
			),
			'hello'
		);

		$this->assertSame( '<b>hello|html</b>', $output );
	}
}
