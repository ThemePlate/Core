<?php

/**
 * @package ThemePlate
 */

namespace Tests\Unit;

use ThemePlate\Core\Helper\MainHelper;

class MainHelperTest extends AbstractTestCase {
	public function for_fool_proof(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'with object to array' => array(
				array( 'array' => (object) array() ),
				array( 'array' => array() ),
			),
			'with boolean to array' => array(
				array( 'array' => true ),
				array( 'array' => array( true ) ),
			),
			'with integer to array' => array(
				array( 'array' => 10 ),
				array( 'array' => array( 10 ) ),
			),
			'with string to array' => array(
				array( 'array' => 'array' ),
				array( 'array' => array( 'array' ) ),
			),
			'with null to array' => array(
				array( 'array' => null ),
				array( 'array' => array() ),
			),
			'with array to bool' => array(
				array( 'bool' => array() ),
				array( 'bool' => false ),
			),
			'with object to bool' => array(
				array( 'bool' => (object) array() ),
				array( 'bool' => true ),
			),
			'with integer to bool' => array(
				array( 'bool' => 0 ),
				array( 'bool' => false ),
			),
			'with string to bool' => array(
				array( 'bool' => 'bool' ),
				array( 'bool' => true ),
			),
			'with null to bool' => array(
				array( 'bool' => null ),
				array( 'bool' => false ),
			),
			'with array to int' => array(
				array( 'int' => array() ),
				array( 'int' => 0 ),
			),
			'with object to int' => array(
				array( 'int' => (object) array() ),
				array( 'int' => 1 ),
			),
			'with boolean to int' => array(
				array( 'int' => false ),
				array( 'int' => 0 ),
			),
			'with string to int' => array(
				array( 'int' => 'int' ),
				array( 'int' => 0 ),
			),
			'with null to int' => array(
				array( 'int' => null ),
				array( 'int' => 0 ),
			),
			'with array to string' => array(
				array( 'string' => array() ),
				array( 'string' => '[]' ),
			),
			'with object to string' => array(
				array( 'string' => (object) array() ),
				array( 'string' => '{}' ),
			),
			'with boolean to string' => array(
				array( 'string' => true ),
				array( 'string' => '1' ),
			),
			'with integer to string' => array(
				array( 'string' => 0 ),
				array( 'string' => '0' ),
			),
			'with null to string' => array(
				array( 'string' => null ),
				array( 'string' => '' ),
			),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_fool_proof
	 */
	public function test_fool_proof( array $options, array $expected ): void {
		$defaults = array(
			'array'  => array(),
			'bool'   => true,
			'int'    => 1,
			'string' => '',
		);

		$options  = array_merge( $defaults, $options );
		$expected = array_merge( $defaults, $expected );

		$this->assertSame( $expected, MainHelper::fool_proof( $defaults, $options ) );
	}

	public function for_is_sequential(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'with different type values' => array(
				array( 1, 3, 'five', true ),
				true,
			),
			'with multidimensional no keys' => array(
				array( array( 1, 2, 3 ), array( 'test' => 'this' ) ),
				true,
			),
			'with consecutive number keys' => array(
				array(
					0 => array( 1, 2, 3 ),
					1 => array( 'test' => 'this' ),
				),
				true,
			),
			'with integer keys not starting 0' => array(
				array(
					4 => array( 1, 2, 3 ),
					5 => array( 'test' => 'this' ),
				),
				false,
			),
			'with a single added key' => array(
				array(
					'first' => array( 1, 2, 3 ),
					array( 'test' => 'this' ),
				),
				false,
			),
			'with empty array' => array(
				array(),
				true,
			),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_is_sequential
	 */
	public function test_is_sequential( array $input, bool $is_sequential ): void {
		if ( $is_sequential ) {
			$this->assertTrue( MainHelper::is_sequential( $input ) );
		} else {
			$this->assertFalse( MainHelper::is_sequential( $input ) );
		}
	}

	public function for_is_complete(): array {
		return array(
			array(
				array(
					'significant' => 'yes',
				),
				false,
			),
			array(
				array(
					'important' => array(),
				),
				false,
			),
			array(
				array(
					'important' => true,
					'critical'  => 1,
				),
				true,
			),
		);
	}

	/**
	 * @dataProvider for_is_complete
	 */
	public function test_is_complete( array $config, bool $is_complete ): void {
		$expected = array(
			'important',
			array( 'critical', 'crucial' ),
		);

		if ( $is_complete ) {
			$this->assertTrue( MainHelper::is_complete( $config, $expected ) );
		} else {
			$this->assertFalse( MainHelper::is_complete( $config, $expected ) );
		}
	}


	public function test_is_complete_with_multiple_or_groups(): void {
		$expected = array(
			'important',
			array( 'a', 'b' ),
			array( 'c', 'd' ),
		);

		$config_both = array(
			'important' => true,
			'a'         => true,
			'c'         => true,
		);
		$this->assertTrue( MainHelper::is_complete( $config_both, $expected ) );

		$config_missing_first = array(
			'important' => true,
			'c'         => true,
		);
		$this->assertFalse( MainHelper::is_complete( $config_missing_first, $expected ) );

		$config_missing_second = array(
			'important' => true,
			'b'         => true,
		);
		$this->assertFalse( MainHelper::is_complete( $config_missing_second, $expected ) );
	}

	public function test_for_repeatable_with_empty_array(): void {
		$this->assertFalse( MainHelper::for_repeatable( array() ) );
	}

	public function test_fool_proof_preserves_invokable_callable(): void {
		$callable = new class() {
			public function __invoke(): bool {
				return true;
			}
		};
		$defaults = array( 'array' => array() );
		$options  = array( 'array' => $callable );

		$result = MainHelper::fool_proof( $defaults, $options );

		$this->assertSame( $callable, $result['array'] );
	}

	public function test_fool_proof_preserves_static_method_callable(): void {
		$callable = array( 'DateTime', 'createFromFormat' );
		$defaults = array( 'array' => array() );
		$options  = array( 'array' => $callable );

		$result = MainHelper::fool_proof( $defaults, $options );

		$this->assertSame( $callable, $result['array'] );
	}

	public function test_fool_proof_still_casts_normal_array(): void {
		$defaults = array( 'array' => array() );
		$options  = array( 'array' => array( 'post_type' => 'page' ) );

		$result = MainHelper::fool_proof( $defaults, $options );

		$this->assertSame( array( 'post_type' => 'page' ), $result['array'] );
	}

	public function for_is_empty_value(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'null' => array( null, true ),
			'empty string' => array( '', true ),
			'empty array' => array( array(), true ),
			'string zero' => array( '0', false ),
			'integer zero' => array( 0, false ),
			'float zero' => array( 0.0, false ),
			'false' => array( false, false ),
			'space' => array( ' ', false ),
			'array of empty string' => array( array( '' ), false ),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * @dataProvider for_is_empty_value
	 * @param mixed $value
	 */
	public function test_is_empty_value( $value, bool $expected ): void {
		$this->assertSame( $expected, MainHelper::is_empty_value( $value ) );
	}
}
