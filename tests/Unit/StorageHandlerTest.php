<?php

/**
 * @package ThemePlate
 */

namespace Tests\Unit;

use ArrayObject;
use ThemePlate\Core\Field\InputField;
use ThemePlate\Core\StorageHandler;

class StorageHandlerTest extends AbstractTestCase {
	/**
	 * A handler whose storage returns $stored and logs each read() call in $reads.
	 *
	 * @param mixed $stored
	 * @param ArrayObject<int, array{string, string, bool}>|null $reads
	 */
	private function handler( $stored, ?ArrayObject $reads = null ): StorageHandler {
		return new class( $stored, $reads ?? new ArrayObject() ) extends StorageHandler {
			/** @var mixed */
			private $stored;

			/** @var ArrayObject<int, array{string, string, bool}> */
			private ArrayObject $reads;

			/**
			 * @param mixed $stored
			 * @param ArrayObject<int, array{string, string, bool}> $reads
			 */
			public function __construct( $stored, ArrayObject $reads ) {
				$this->stored = $stored;
				$this->reads  = $reads;
			}

			protected function read( string $key, string $current_id, bool $single ): mixed {
				$this->reads[] = array( $key, $current_id, $single );

				return $this->stored;
			}
		};
	}

	/**
	 * @param mixed $fallback
	 */
	private function field( bool $repeatable = false, $fallback = null ): InputField {
		$config = array(
			'type'       => 'text',
			'repeatable' => $repeatable,
		);

		if ( null !== $fallback ) {
			$config['default'] = $fallback;
		}

		return new InputField( 'key', $config );
	}

	public function test_read_receives_prefixed_key_id_and_single_flag(): void {
		$reads   = new ArrayObject();
		$handler = $this->handler( 'x', $reads );

		$handler->get_value( $this->field(), 'pre_', '42' );
		$handler->get_value( $this->field( true ), 'pre_', '42' );

		$this->assertSame(
			array(
				array( 'pre_key', '42', true ),
				array( 'pre_key', '42', false ),
			),
			$reads->getArrayCopy()
		);
	}

	public static function for_non_empty_values(): array {
		return array(
			'string zero' => array( '0' ),
			'int zero'    => array( 0 ),
			'float zero'  => array( 0.0 ),
			'false'       => array( false ),
			'string'      => array( 'x' ),
			'list'        => array( array( 'a', '0' ) ),
			'zero list'   => array( array( 0 ) ),
		);
	}

	/**
	 * @dataProvider for_non_empty_values
	 * @param mixed $stored
	 */
	public function test_stored_value_is_returned_as_stored( $stored ): void {
		$this->assertSame( $stored, $this->handler( $stored )->get_value( $this->field( false, 'DFLT' ), '', '1' ) );
	}

	public static function for_empty_values(): array {
		return array(
			'null'        => array( null ),
			'empty'       => array( '' ),
			'empty array' => array( array() ),
		);
	}

	/**
	 * @dataProvider for_empty_values
	 * @param mixed $stored
	 */
	public function test_empty_value_returns_field_default( $stored ): void {
		$this->assertSame( 'DFLT', $this->handler( $stored )->get_value( $this->field( false, 'DFLT' ), '', '1' ) );
	}

	public function test_empty_read_of_repeatable_field_returns_its_default(): void {
		$this->assertSame( array( 'DFLT' ), $this->handler( array() )->get_value( $this->field( true, 'DFLT' ), '', '1' ) );
	}

	public function test_empty_value_without_default_returns_field_fallback(): void {
		$this->assertSame( '', $this->handler( null )->get_value( $this->field(), '', '1' ) );
	}
}
