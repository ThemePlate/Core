<?php

namespace Tests\Integration;

use ReflectionClass;
use ThemePlate\Core\Field\TypeField;
use ThemePlate\Core\Helper\AssetsHelper;
use ThemePlate\Core\Helper\TypeHelper;
use WP_HTML_Tag_Processor;
use WPDieException;

// phpcs:disable WordPress.Security.NonceVerification, WordPress.WP.GlobalVariablesOverride.Prohibited
class TypeFieldDelegationTest extends \WP_UnitTestCase {
	public function tear_down(): void {
		$_GET = array();
		unset( $_REQUEST['_ajax_nonce'] );

		foreach ( array( 'post', 'user', 'term' ) as $type ) {
			remove_all_actions( 'wp_ajax_' . RenamedTypeField::PREFIX . $type );
			remove_action( 'wp_ajax_themeplate_type_' . $type . 's', array( TypeField::class, 'get_' . $type . 's' ) );
		}

		parent::tear_down();
	}

	public function for_each_type(): array {
		return array(
			'post' => array( 'post', array( RenamedTypeField::class, 'get_posts' ), array( TypeField::class, 'get_posts' ) ),
			'user' => array( 'user', array( RenamedTypeField::class, 'get_users' ), array( TypeField::class, 'get_users' ) ),
			'term' => array( 'term', array( RenamedTypeField::class, 'get_terms' ), array( TypeField::class, 'get_terms' ) ),
		);
	}

	/**
	 * @dataProvider for_each_type
	 */
	public function test_fields_hook_the_type_field_callables( string $type, callable $renamed, callable $callback ): void {
		new TypeField( 'test', array( 'type' => $type ) );

		$this->assertSame( 10, has_action( 'wp_ajax_themeplate_type_' . $type . 's', $callback ) );
	}

	/**
	 * @dataProvider for_each_type
	 */
	public function test_a_subclass_with_its_own_action_name_verifies_against_it( string $type, callable $callback, callable $inherited ): void {
		$user = self::factory()->user->create( array( 'role' => 'editor' ) );

		$this->assertIsInt( $user );
		wp_set_current_user( $user );

		$field = new RenamedTypeField( 'test', array( 'type' => $type ) );

		ob_start();
		$field->render( array() );

		$tags = new WP_HTML_Tag_Processor( (string) ob_get_clean() );

		$tags->next_tag( array( 'class_name' => 'select2-options' ) );

		$action  = RenamedTypeField::PREFIX . $type;
		$request = wp_slash(
			array(
				'options'   => (string) $tags->get_attribute( 'data-options' ),
				'signature' => (string) $tags->get_attribute( 'data-signature' ),
			)
		);

		$this->assertSame( $action, $tags->get_attribute( 'data-action' ) );
		$this->assertSame( 10, has_action( 'wp_ajax_' . $action, $callback ) );
		$this->assertSame( (string) wp_json_encode( TypeHelper::lookup( $type, $request, $action ) ), $this->call( $callback, $request ) );
		$this->assertStringStartsWith( '{"results":', $this->call( $callback, $request ) );
		$this->assertSame( 'die:403:-1', $this->call( $inherited, $request ), 'the parent checks its own action' );
	}

	public function test_lookup_classes_hold_no_static_properties(): void {
		foreach ( array( TypeField::class, TypeHelper::class ) as $class ) {
			$this->assertSame( array(), ( new ReflectionClass( $class ) )->getProperties( \ReflectionProperty::IS_STATIC ), $class );
		}
	}

	/**
	 * @return string The output, or "die:<status>:<message>".
	 */
	private function call( callable $callback, array $request ): string {
		$_GET                    = $request;
		$_REQUEST['_ajax_nonce'] = wp_create_nonce( AssetsHelper::LOADER_ACTION );

		ob_start();

		try {
			$callback();
			$result = 'no die';
		} catch ( WPDieException $e ) {
			$result = 0 === $e->getCode() ? '' : 'die:' . $e->getCode() . ':' . $e->getMessage();
		} finally {
			$output = (string) ob_get_clean();
		}

		return '' === $result ? $output : $result;
	}
}

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
class RenamedTypeField extends TypeField {
	public const PREFIX = 'tp_renamed_';

	protected static function get_action_name( string $type ): string {
		return self::PREFIX . $type;
	}

	protected static function get_callback( string $type ): callable {
		return match ( $type ) {
			'user' => array( static::class, 'get_users' ),
			'term' => array( static::class, 'get_terms' ),
			default => array( static::class, 'get_posts' ),
		};
	}
}
