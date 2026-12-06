<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use _WP_Editors;
use ReflectionProperty;
use ThemePlate\Core\Helper\FormHelper;
use WP_UnitTestCase;

class FormHelperTest extends WP_UnitTestCase {
	public function test_enqueue_assets(): void {
		ob_start();
		FormHelper::enqueue_assets( 'test' ); // custom hook suffix
		$this->assertTrue( wp_script_is( 'themeplate-script' ) );

		FormHelper::enqueue_assets( 'test' ); // firing again is short-circuited
		$this->assertTrue( wp_script_is( 'themeplate-script' ) );
		wp_dequeue_script( 'themeplate-script' ); // force dequeue

		FormHelper::enqueue_assets( 'post.php' ); // in a classic editing screen
		$this->assertTrue( wp_script_is( 'themeplate-show-hide-classic' ) );
		wp_dequeue_script( 'themeplate-script' ); // force dequeue

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['post'] = $this->factory()->post->create_and_get();

		FormHelper::enqueue_assets( 'post.php' ); // in a gutenberg editing screen
		$this->assertTrue( wp_script_is( 'themeplate-show-hide-gutenberg' ) );
		wp_dequeue_script( 'themeplate-script' ); // force dequeue
		ob_get_clean();
	}

	public function test_link_dialog_is_deferred_to_admin_footer(): void {
		require_once ABSPATH . 'wp-includes/class-wp-editor.php';

		$printed = new ReflectionProperty( _WP_Editors::class, 'link_dialog_printed' );
		$printed->setAccessible( true );
		$printed->setValue( null, false );
		wp_dequeue_script( 'themeplate-script' );

		ob_start();
		FormHelper::enqueue_assets( 'test' );
		$this->assertSame( '', ob_get_clean() );
		$this->assertSame( 10, has_action( 'admin_footer', array( _WP_Editors::class, 'wp_link_dialog' ) ) );

		ob_start();
		do_action( 'admin_footer' );
		do_action( 'admin_footer' );
		$this->assertSame( 1, substr_count( (string) ob_get_clean(), 'id="wp-link-wrap"' ) );
		wp_dequeue_script( 'themeplate-script' );
	}

	public function test_link_dialog_is_not_hooked_on_post_screen(): void {
		wp_dequeue_script( 'themeplate-script' );

		ob_start();
		FormHelper::enqueue_assets( 'post.php' );
		ob_end_clean();
		$this->assertFalse( has_action( 'admin_footer', array( _WP_Editors::class, 'wp_link_dialog' ) ) );
		wp_dequeue_script( 'themeplate-script' );
	}
}
