<?php

namespace Tests\Integration;

use ThemePlate\Core\Field\TypeField;
use ThemePlate\Core\Helper\AssetsHelper;

class TypeFieldAjaxTest extends \WP_UnitTestCase {
	// phpcs:disable WordPress.Security.NonceVerification
	protected function setUp(): void {
		parent::setUp();

		wp_set_current_user( 1 );
		$_REQUEST['_ajax_nonce'] = wp_create_nonce( AssetsHelper::LOADER_ACTION );
	}
	// phpcs:enable WordPress.Security.NonceVerification

	protected function tearDown(): void {
		unset( $_GET['options'], $_GET['signature'], $_GET['_page'], $_GET['search'], $_GET['ids__in'] );
		unset( $_REQUEST['_ajax_nonce'] );

		parent::tearDown();
	}

	/**
	 * The signed options a field of this type prints when it configures none.
	 *
	 * @return array{options: string, signature: string}
	 */
	private function signed( string $type ): array {
		$field = new TypeField( 'test', array( 'type' => $type ) );

		ob_start();
		$field->render( array() );

		$tags = new \WP_HTML_Tag_Processor( (string) ob_get_clean() );

		$tags->next_tag( array( 'class_name' => 'select2-options' ) );

		return wp_slash(
			array(
				'options'   => (string) $tags->get_attribute( 'data-options' ),
				'signature' => (string) $tags->get_attribute( 'data-signature' ),
			)
		);
	}

	// phpcs:disable WordPress.Security.NonceVerification
	public function test_get_posts_without_options_and_page(): void {
		$_GET = array(
			'_ajax_nonce' => $_REQUEST['_ajax_nonce'],
		) + $this->signed( 'post' );

		ob_start();

		try {
			TypeField::get_posts();
		} catch ( \WPDieException $e ) {
			// Expected: wp_die() throws in test context.
			unset( $e );
		}

		$output = ob_get_clean();
		$result = json_decode( (string) $output, true );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'results', $result );
		$this->assertArrayHasKey( 'pagination', $result );
	}
	// phpcs:enable WordPress.Security.NonceVerification

	// phpcs:disable WordPress.Security.NonceVerification
	public function test_get_users_without_page(): void {
		$_GET = array(
			'_ajax_nonce' => $_REQUEST['_ajax_nonce'],
		) + $this->signed( 'user' );

		ob_start();

		try {
			TypeField::get_users();
		} catch ( \WPDieException $e ) {
			// Expected: wp_die() throws in test context.
			unset( $e );
		}

		$output = ob_get_clean();
		$result = json_decode( (string) $output, true );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'results', $result );
	}
	// phpcs:enable WordPress.Security.NonceVerification
}
