<?php

/**
 * @package ThemePlate
 */

namespace Tests\Unit;

use ThemePlate\Core\Field\LinkField;

class LinkFieldTest extends AbstractTestCase {
	private const SHOWN = 'button link-remove';

	private const HIDDEN = 'button link-remove hidden';

	/**
	 * @param array<string, mixed> $config
	 */
	private function create_field( array $config = array() ): LinkField {
		$field = new LinkField( 'test', $config );

		$field->set_id( 'test' );
		$field->set_name( 'test' );

		return $field;
	}

	/**
	 * @param mixed $value
	 */
	private function remove_button_class( LinkField $field, $value ): string {
		ob_start();
		$field->render( $value );

		$output = (string) ob_get_clean();

		$this->assertSame( 1, preg_match_all( '/<input type="button" class="([^"]*)" value="Remove" \/>/', $output, $matches ) );

		return $matches[1][0];
	}

	public function for_zero_or_false_as_only_filled_part(): array {
		return array(
			'url string zero, text and target empty'   => array(
				array(
					'url'    => '0',
					'text'   => '',
					'target' => '',
				),
			),
			'url string zero, text and target missing' => array( array( 'url' => '0' ) ),
			'url integer zero only'                    => array( array( 'url' => 0 ) ),
			'url float zero only'                      => array( array( 'url' => 0.0 ) ),
			'url false only'                           => array( array( 'url' => false ) ),
			'text string zero only'                    => array( array( 'text' => '0' ) ),
		);
	}

	/**
	 * @dataProvider for_zero_or_false_as_only_filled_part
	 * @param array<string, mixed> $value
	 */
	public function test_link_with_zero_or_false_as_only_filled_part_shows_remove( array $value ): void {
		$this->assertSame( self::SHOWN, $this->remove_button_class( $this->create_field(), $value ) );
	}

	public function for_single_zero_or_false(): array {
		return array(
			'string zero'  => array( '0' ),
			'integer zero' => array( 0 ),
			'false'        => array( false ),
		);
	}

	/**
	 * @dataProvider for_single_zero_or_false
	 * @param mixed $value
	 */
	public function test_single_zero_or_false_value_shows_remove( $value ): void {
		$this->assertSame( self::SHOWN, $this->remove_button_class( $this->create_field(), $value ) );
	}

	public function test_configured_default_with_zero_url_shows_remove(): void {
		$field = $this->create_field( array( 'default' => array( 'url' => '0' ) ) );

		$this->assertSame( self::SHOWN, $this->remove_button_class( $field, $field->get_config( 'default' ) ) );
	}

	public function for_empty_values(): array {
		return array(
			'all parts empty string' => array(
				array(
					'url'    => '',
					'text'   => '',
					'target' => '',
				),
			),
			'all parts null'         => array(
				array(
					'url'    => null,
					'text'   => null,
					'target' => null,
				),
			),
			'empty array'            => array( array() ),
			'single empty string'    => array( '' ),
			'single null'            => array( null ),
		);
	}

	/**
	 * @dataProvider for_empty_values
	 * @param mixed $value
	 */
	public function test_empty_value_keeps_remove_hidden( $value ): void {
		$this->assertSame( self::HIDDEN, $this->remove_button_class( $this->create_field(), $value ) );
	}

	public function for_filled_values(): array {
		return array(
			'target only'    => array( array( 'target' => '_self' ) ),
			'text only'      => array( array( 'text' => 'Hello' ) ),
			'url only'       => array( array( 'url' => 'https://example.com' ) ),
			'url string 0.0' => array( array( 'url' => '0.0' ) ),
			'single url'     => array( 'https://example.com' ),
		);
	}

	/**
	 * @dataProvider for_filled_values
	 * @param mixed $value
	 */
	public function test_filled_value_keeps_remove_shown( $value ): void {
		$this->assertSame( self::SHOWN, $this->remove_button_class( $this->create_field(), $value ) );
	}
}
