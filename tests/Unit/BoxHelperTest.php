<?php

/**
 * @package ThemePlate
 */

namespace Tests\Unit;

use ThemePlate\Core\Helper\BoxHelper;

class BoxHelperTest extends AbstractTestCase {
	public function for_prepare_save(): array {
		$empty_like_values = array(
			'',
			false,
			null,
			0,
			array(),
		);

		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'with sequential empty-like' => array(
				$empty_like_values,
				$empty_like_values,
			),
			'with associative empty-like' => array(
				array(
					'test0' => $empty_like_values[0],
					'test1' => $empty_like_values[1],
					'test2' => $empty_like_values[2],
					'test3' => $empty_like_values[3],
					'test4' => $empty_like_values[4],
				),
				array(
					'test0' => $empty_like_values[0],
					'test1' => $empty_like_values[1],
					'test2' => $empty_like_values[2],
					'test3' => $empty_like_values[3],
					'test4' => $empty_like_values[4],
				),
			),
			'with empty-like 2nd level' => array(
				array(
					'test1' => 'test',
					'test2' => $empty_like_values,
					'test3' => array(
						'test4' => 'test0',
						'test5' => $empty_like_values,
						'i-x'   => 'important!',
					),
				),
				array(
					'test1' => 'test',
					'test2' => array( false, 0 ),
					'test3' => array(
						'test4' => 'test0',
						'test5' => array( false, 0 ),
					),
				),
			),
			'with empty-like deep level' => array(
				array(
					'test1' => 'test',
					'test2' => $empty_like_values,
					'test3' => array(
						'test4' => 'test0',
						'test5' => $empty_like_values,
						'test6' => array(
							'test7' => 'test8',
							'test9' => $empty_like_values,
							'i-x'   => 'important!',
						),
					),
				),
				array(
					'test1' => 'test',
					'test2' => array( false, 0 ),
					'test3' => array(
						'test4' => 'test0',
						'test5' => array( false, 0 ),
						'test6' => array(
							'test7' => 'test8',
							'test9' => array( false, 0 ),
						),
					),
				),
			),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_prepare_save
	 */
	public function test_prepare_save( array $data, array $expected ): void {
		$this->assertSame( $expected, BoxHelper::prepare_save( $data ) );
	}

	public function for_prepare_save_zero_and_false(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'in a group' => array(
				array(
					'group' => array(
						'string' => '0',
						'int' => 0,
						'float' => 0.0,
						'bool' => false,
						'blank' => '',
						'null' => null,
						'list' => array(),
						'text' => 'a',
					),
				),
				array(
					'group' => array(
						'string' => '0',
						'int' => 0,
						'float' => 0.0,
						'bool' => false,
						'text' => 'a',
					),
				),
			),
			'in a repeatable row' => array(
				array(
					'repeatable' => array(
						'a',
						'0',
						'',
						0,
						0.0,
						false,
						null,
						'i-x' => '',
					),
				),
				array( 'repeatable' => array( 'a', '0', 0, 0.0, false ) ),
			),
			'in a repeatable group row' => array(
				array(
					'repeatable' => array(
						array(
							'n' => '0',
							't' => '',
						),
						array(
							'n' => '',
							't' => '',
						),
						'i-x' => array(
							'n' => '',
							't' => '',
						),
					),
				),
				array(
					'repeatable' => array(
						array( 'n' => '0' ),
					),
				),
			),
			'in a repeatable group row of every type' => array(
				array(
					'repeatable' => array(
						array( 'n' => 0 ),
						array( 'n' => 0.0 ),
						array( 'n' => false ),
						array( 'n' => null ),
					),
				),
				array(
					'repeatable' => array(
						array( 'n' => 0 ),
						array( 'n' => 0.0 ),
						array( 'n' => false ),
					),
				),
			),
			'in a top-level multiple-value array' => array(
				array( 'multiple' => array( '0', '5' ) ),
				array( 'multiple' => array( '0', '5' ) ),
			),
			'with a nested template entry' => array(
				array(
					'group' => array(
						'rows' => array(
							array( 'n' => '0' ),
							'i-x' => array( 'n' => '0' ),
						),
						'i-x' => '0',
					),
				),
				array(
					'group' => array(
						'rows' => array(
							array( 'n' => '0' ),
						),
					),
				),
			),
			'with top-level entries left empty' => array(
				array(
					'blank' => '',
					'zero' => '0',
					'emptied' => array( '', null, array( '' ) ),
				),
				array(
					'blank' => '',
					'zero' => '0',
					'emptied' => array(),
				),
			),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_prepare_save_zero_and_false
	 */
	public function test_prepare_save_keeps_zero_and_false( array $data, array $expected ): void {
		$this->assertSame( $expected, BoxHelper::prepare_save( $data ) );
	}

	/** @return array<string, array{0: array{priority: string}, 1: int}> */
	public function for_get_priority(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'test with default' => array(
				array( 'priority' => 'default' ),
				10,
			),
			'test with high' => array(
				array( 'priority' => 'high' ),
				5,
			),
			'test with low' => array(
				array( 'priority' => 'low' ),
				15,
			),
			'test with unknown' => array(
				array( 'priority' => 'unknown' ),
				10,
			),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @param array{priority: string} $config
	 *
	 * @dataProvider for_get_priority
	 */
	public function test_get_priority( array $config, int $priority ): void {
		$this->assertSame( $priority, BoxHelper::get_priority( $config ) );
	}
}
