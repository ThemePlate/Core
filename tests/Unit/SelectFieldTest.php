<?php

/**
 * @package ThemePlate
 */

namespace Tests\Unit;

use ThemePlate\Core\Field\SelectField;

class SelectFieldTest extends AbstractTestCase {
	private const FIVE_THEN_ZERO = array(
		5 => 'Five',
		0 => 'Zero',
	);

	private const SEQUENTIAL = array( 'A', 'B' );

	private const ZEROS = array(
		'string zero'  => '0',
		'integer zero' => 0,
		'float zero'   => 0.0,
	);

	private const EMPTY_VALUES = array(
		'false'        => false,
		'null'         => null,
		'empty string' => '',
		'empty array'  => array(),
	);

	private const CONFIGS = array(
		'plain'            => array(),
		'plain none'       => array( 'none' => true ),
		'plain multiple'   => array( 'multiple' => true ),
		'select2'          => array( 'type' => 'select2' ),
		'select2 multiple' => array(
			'type'     => 'select2',
			'multiple' => true,
		),
	);

	/**
	 * @param array<string, mixed> $config
	 * @param mixed $value
	 */
	private function render_options( array $config, $value ): string {
		$field = new SelectField( 'test', $config );

		$field->set_id( 'test' );
		$field->set_name( 'test' );

		ob_start();
		$field->render( $value );

		$output = (string) preg_replace( '/\s+/', ' ', (string) ob_get_clean() );
		$output = (string) preg_replace( '/^<select[^>]*>|<\/select>$/', '', $output );

		// Brain Monkey's escape stub encodes the entity that WordPress's esc_attr() keeps.
		return str_replace( '&amp;mdash;', '&mdash;', $output );
	}

	/**
	 * @param array<string, string> $expected Keyed by config name.
	 * @param array<string, mixed> $values Keyed by value name.
	 */
	private function expand( string $label, array $options, array $expected, array $values ): array {
		$cases = array();

		foreach ( $expected as $config => $markup ) {
			foreach ( $values as $name => $value ) {
				$cases[ $label . ' / ' . $config . ' / ' . $name ] = array( $options, self::CONFIGS[ $config ], $value, $markup );
			}
		}

		return $cases;
	}

	public function for_matching_zero(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return $this->expand(
			'matching zero',
			self::FIVE_THEN_ZERO,
			array(
				'plain' => '<option value="5">Five</option><option value="0" selected="selected">Zero</option>',
				'plain none' => '<option value="">&mdash; None &mdash;</option><option value="5">Five</option><option value="0" selected="selected">Zero</option>',
				'plain multiple' => '<option value="5">Five</option><option value="0" selected="selected">Zero</option>',
				'select2' => '<option value="5">Five</option><option value="0" selected="selected">Zero</option>',
				'select2 multiple' => '<option value="0" selected="selected">Zero</option><option value="5">Five</option>',
			),
			self::ZEROS
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_matching_zero
	 * @param array<int|string, string> $options
	 * @param array<string, mixed> $config
	 * @param mixed $value
	 */
	public function test_matching_zero_renders_as_chosen( array $options, array $config, $value, string $expected ): void {
		$this->assertSame( $expected, $this->render_options( array_merge( $config, compact( 'options' ) ), $value ) );
	}

	public function for_unchanged_values(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array_merge(
			$this->expand(
				'sequential zero or empty',
				self::SEQUENTIAL,
				array(
					'plain' => '<option value="" disabled hidden selected>&mdash; Select &mdash;</option><option value="1">A</option><option value="2">B</option>',
					'plain none' => '<option value="" disabled hidden selected>&mdash; Select &mdash;</option><option value="1">A</option><option value="2">B</option>',
					'plain multiple' => '<option value="1">A</option><option value="2">B</option>',
					'select2' => '<option></option><option value="1">A</option><option value="2">B</option>',
					'select2 multiple' => '<option></option><option value="1">A</option><option value="2">B</option>',
				),
				self::ZEROS + self::EMPTY_VALUES
			),
			$this->expand(
				'empty',
				self::FIVE_THEN_ZERO,
				array(
					'plain' => '<option value="" disabled hidden selected>&mdash; Select &mdash;</option><option value="5">Five</option><option value="0">Zero</option>',
					'plain none' => '<option value="" disabled hidden selected>&mdash; Select &mdash;</option><option value="5">Five</option><option value="0">Zero</option>',
					'plain multiple' => '<option value="5">Five</option><option value="0">Zero</option>',
					'select2' => '<option></option><option value="5">Five</option><option value="0">Zero</option>',
					'select2 multiple' => '<option></option><option value="5">Five</option><option value="0">Zero</option>',
				),
				self::EMPTY_VALUES
			),
			$this->expand(
				'matching non-zero',
				self::FIVE_THEN_ZERO,
				array(
					'plain' => '<option value="5" selected="selected">Five</option><option value="0">Zero</option>',
					'plain none' => '<option value="">&mdash; None &mdash;</option><option value="5" selected="selected">Five</option><option value="0">Zero</option>',
					'plain multiple' => '<option value="5" selected="selected">Five</option><option value="0">Zero</option>',
					'select2' => '<option value="5" selected="selected">Five</option><option value="0">Zero</option>',
					'select2 multiple' => '<option value="5" selected="selected">Five</option><option value="0">Zero</option>',
				),
				array( 'matching' => '5' )
			),
			$this->expand(
				'non-matching non-zero',
				self::FIVE_THEN_ZERO,
				array(
					'plain' => '<option value="5">Five</option><option value="0">Zero</option>',
					'plain none' => '<option value="">&mdash; None &mdash;</option><option value="5">Five</option><option value="0">Zero</option>',
					'plain multiple' => '<option value="5">Five</option><option value="0">Zero</option>',
					'select2' => '<option value="5">Five</option><option value="0">Zero</option>',
					'select2 multiple' => '<option value="5">Five</option><option value="0">Zero</option>',
				),
				array( 'non-matching' => 'zzz' )
			),
			$this->expand(
				'zero without a zero option',
				array(
					5  => 'Five',
					10 => 'Ten',
				),
				array(
					'plain' => '<option value="" disabled hidden selected>&mdash; Select &mdash;</option><option value="5">Five</option><option value="10">Ten</option>',
					'plain none' => '<option value="" disabled hidden selected>&mdash; Select &mdash;</option><option value="5">Five</option><option value="10">Ten</option>',
					'plain multiple' => '<option value="5">Five</option><option value="10">Ten</option>',
					'select2' => '<option></option><option value="5">Five</option><option value="10">Ten</option>',
					'select2 multiple' => '<option></option><option value="5">Five</option><option value="10">Ten</option>',
				),
				self::ZEROS
			),
			$this->expand(
				'negative zero',
				array(
					5    => 'Five',
					'-0' => 'Zero',
				),
				array(
					'plain' => '<option value="" disabled hidden selected>&mdash; Select &mdash;</option><option value="5">Five</option><option value="-0" selected="selected">Zero</option>',
					'plain none' => '<option value="" disabled hidden selected>&mdash; Select &mdash;</option><option value="5">Five</option><option value="-0" selected="selected">Zero</option>',
					'plain multiple' => '<option value="5">Five</option><option value="-0" selected="selected">Zero</option>',
					'select2' => '<option></option><option value="5">Five</option><option value="-0" selected="selected">Zero</option>',
					'select2 multiple' => '<option></option><option value="5">Five</option><option value="-0" selected="selected">Zero</option>',
				),
				array( 'float negative zero' => -0.0 )
			),
			$this->expand(
				'zero in a list',
				self::FIVE_THEN_ZERO,
				array(
					'plain' => '<option value="5">Five</option><option value="0" selected="selected">Zero</option>',
					'plain none' => '<option value="">&mdash; None &mdash;</option><option value="5">Five</option><option value="0" selected="selected">Zero</option>',
					'plain multiple' => '<option value="5">Five</option><option value="0" selected="selected">Zero</option>',
					'select2' => '<option value="5">Five</option><option value="0" selected="selected">Zero</option>',
					'select2 multiple' => '<option value="0" selected="selected">Zero</option><option value="5">Five</option>',
				),
				array( 'list with string zero' => array( '0' ) )
			)
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_unchanged_values
	 * @param array<int|string, string> $options
	 * @param array<string, mixed> $config
	 * @param mixed $value
	 */
	public function test_other_values_render_as_before( array $options, array $config, $value, string $expected ): void {
		$this->assertSame( $expected, $this->render_options( array_merge( $config, compact( 'options' ) ), $value ) );
	}
}
