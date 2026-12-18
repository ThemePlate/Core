<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use ThemePlate\Core\Config;
use ThemePlate\Core\Field;
use ThemePlate\Core\Form;
use ThemePlate\Core\Handler;
use ThemePlate\Core\Helper\MetaHelper;
use WP_UnitTestCase;

class FormTest extends WP_UnitTestCase {
	public function test_bare_show_on_and_hide_on_callbacks_decide_visibility(): void {
		$show_on = fn( string $id ): bool => 'show-false' !== $id;
		$hide_on = fn( string $id ): bool => 'hide-true' === $id;
		$spy     = new \stdClass();

		new class( $spy, $show_on, $hide_on ) extends Form {
			private \stdClass $spy;

			public function __construct( \stdClass $spy, callable $show_on, callable $hide_on ) {
				$this->spy = $spy;

				parent::__construct(
					'Visibility Box',
					array(
						'show_on' => $show_on,
						'hide_on' => $hide_on,
					)
				);
			}

			protected function initialize( array &$config ): void {
				$this->spy->config = $config;
			}

			protected function get_handler(): Handler {
				return new class() extends Handler {
					public function get_value( Field $field, string $data_prefix, string $current_id ) {
						return null;
					}
				};
			}

			protected function fields_group_key(): string {
				return 'visibility';
			}

			protected function maybe_nonce_fields( string $current_id ): void {}

			public function get_config(): Config {
				return new Config( '', null );
			}
		};

		$config = $spy->config;

		$this->assertIsArray( $config );
		$this->assertSame( $show_on, $config['show_on_cb'] ?? null );
		$this->assertSame( $hide_on, $config['hide_on_cb'] ?? null );
		$this->assertTrue( MetaHelper::should_display( $config, 'visible' ) );
		$this->assertFalse( MetaHelper::should_display( $config, 'hide-true' ) );
		$this->assertFalse( MetaHelper::should_display( $config, 'show-false' ) );
	}
}
