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

	protected function minimal_form( array $config = array() ): Form {
		return new class( 'Minimal Box', $config ) extends Form {
			protected function get_handler(): Handler {
				return new class() extends Handler {
					public function get_value( Field $field, string $data_prefix, string $current_id ) {
						return null;
					}
				};
			}

			protected function fields_group_key(): string {
				return 'minimal';
			}

			protected function maybe_nonce_fields( string $current_id ): void {}
		};
	}

	public function test_a_subclass_needs_only_the_handler_group_key_and_nonce_methods(): void {
		$form = $this->minimal_form( array( 'data_prefix' => 'prefix_' ) );

		$form->fields(
			array(
				'one' => array( 'type' => 'text' ),
				'two' => array( 'type' => 'date' ),
			)
		);

		$config = $form->get_config();

		$this->assertInstanceOf( Config::class, $config );
		$this->assertSame( array( 'prefix_one', 'prefix_two' ), array_keys( $config->get_fields() ) );
		$this->assertInstanceOf( Field\DateField::class, $config->get_fields()['prefix_two'] );
	}

	public function test_get_config_holds_no_fields_when_none_are_set(): void {
		$this->assertSame( array(), $this->minimal_form()->get_config()->get_fields() );
	}

	public function test_build_schema_adds_the_prefixed_field_schemas_to_the_data(): void {
		$form = $this->minimal_form( array( 'data_prefix' => 'prefix_' ) );

		$form->fields(
			array(
				'one' => array( 'type' => 'text' ),
				'two' => array( 'type' => 'link' ),
			)
		);

		$data = array(
			'existing'   => array( 'type' => 'boolean' ),
			'prefix_one' => array( 'type' => 'integer' ),
		);

		$this->assertSame(
			array(
				'existing'   => array( 'type' => 'boolean' ),
				'prefix_one' => array(
					'type'    => 'string',
					'default' => '',
				),
				'prefix_two' => array(
					'type'       => 'object',
					'default'    => array(
						'url'    => '',
						'text'   => '',
						'target' => '',
					),
					'properties' => array(
						'url'    => array(
							'type'    => 'string',
							'default' => '',
						),
						'text'   => array(
							'type'    => 'string',
							'default' => '',
						),
						'target' => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				),
			),
			$form->build_schema( $data )
		);
	}

	public function test_build_schema_returns_the_data_unchanged_when_no_fields_are_set(): void {
		$data = array( 'existing' => array( 'type' => 'boolean' ) );

		$this->assertSame( $data, $this->minimal_form()->build_schema( $data ) );
	}

	protected function deferring_form( callable $callback ): Form {
		return new class( $callback ) extends Form {
			public function __construct( callable $callback ) {
				parent::__construct( 'Deferring Box' );

				$this->defer_to_init( $callback );
			}

			protected function get_handler(): Handler {
				return new class() extends Handler {
					public function get_value( Field $field, string $data_prefix, string $current_id ) {
						return null;
					}
				};
			}

			protected function fields_group_key(): string {
				return 'deferring';
			}

			protected function maybe_nonce_fields( string $current_id ): void {}
		};
	}

	public function test_defer_to_init_calls_the_callback_now_once_init_has_fired(): void {
		$spy = new class() {
			public int $calls = 0;

			public function run(): void {
				++$this->calls;
			}
		};

		$this->assertGreaterThan( 0, did_action( 'init' ) );

		$this->deferring_form( array( $spy, 'run' ) );

		$this->assertSame( 1, $spy->calls );
		$this->assertFalse( has_action( 'init', array( $spy, 'run' ) ) );
	}

	public function test_defer_to_init_hooks_the_callback_on_init_before_it_fires(): void {
		$spy = new class() {
			public int $calls = 0;

			public function run(): void {
				++$this->calls;
			}
		};

		$fired = $GLOBALS['wp_actions']['init'];

		unset( $GLOBALS['wp_actions']['init'] );

		try {
			$this->deferring_form( array( $spy, 'run' ) );
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$GLOBALS['wp_actions']['init'] = $fired;
		}

		try {
			$this->assertSame( 0, $spy->calls );
			$this->assertSame( 10, has_action( 'init', array( $spy, 'run' ) ) );
		} finally {
			remove_action( 'init', array( $spy, 'run' ) );
		}
	}

	public function test_bare_show_on_and_hide_on_callbacks_decide_visibility(): void {
		$show_on = fn( string $id ): bool => 'show-false' !== $id;
		$hide_on = fn( string $id ): bool => 'hide-true' === $id;
		$spy     = new \stdClass();

		new class( $spy, $show_on, $hide_on ) extends Form {
			public function __construct( private \stdClass $spy, callable $show_on, callable $hide_on ) {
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
