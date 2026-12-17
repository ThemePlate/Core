<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use ThemePlate\Core\Config;
use ThemePlate\Core\Field;
use ThemePlate\Core\Form;
use ThemePlate\Core\Handler;
use WP_UnitTestCase;

class FormTest extends WP_UnitTestCase {
	public function test_layout_postbox_prints_the_postbox_header_without_a_wp_version(): void {
		$form = new class( 'Test Box' ) extends Form {
			protected function get_handler(): Handler {
				return new class() extends Handler {
					public function get_value( Field $field, string $data_prefix, string $current_id ) {
						return null;
					}
				};
			}

			protected function initialize( array &$config ): void {}

			protected function fields_group_key(): string {
				return 'test';
			}

			protected function maybe_nonce_fields( string $current_id ): void {}

			public function get_config(): Config {
				return new Config( '', null );
			}
		};

		$saved_wp_version = $GLOBALS['wp_version'];

		unset( $GLOBALS['wp_version'] );

		try {
			ob_start();
			$form->layout_postbox( '1' );
			$output = (string) ob_get_clean();
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$GLOBALS['wp_version'] = $saved_wp_version;
		}

		$this->assertStringContainsString( '<div class="postbox-header"><h2 class="hndle"><span>Test Box</span></h2><div class="handle-actions hide-if-no-js">', $output );
	}
}
