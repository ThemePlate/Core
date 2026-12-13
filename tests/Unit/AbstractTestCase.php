<?php

/**
 * @package ThemePlate
 */

namespace Tests\Unit;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;

/**
 * Base for the unit tests, which run both alone and inside the full run.
 *
 * Alone, WordPress is not loaded, so Brain Monkey stubs the WordPress
 * functions the tests reach. In the full run WordPress is loaded and the
 * tests use the real functions: Brain Monkey is not set up there, because
 * Patchwork cannot redefine functions that WordPress already defined.
 *
 * Tests must not rely on Brain Monkey expectations (`expect()`,
 * `expectAdded()` and the like) unless they are limited to runs without
 * WordPress.
 */
abstract class AbstractTestCase extends TestCase {
	protected function setUp(): void {
		parent::setUp();

		if ( defined( 'ABSPATH' ) ) {
			return;
		}

		Monkey\setUp();
		Monkey\Functions\stubEscapeFunctions();
		Monkey\Functions\stubTranslationFunctions();
		Monkey\Functions\stubs(
			array(
				'checked'             => array( self::class, 'checked' ),
				'get_current_user_id' => 0,
				'get_current_blog_id' => 1,
				'wp_salt'             => 'unit-test-salt',
				'wp_check_filetype'   => array(
					'ext'  => false,
					'type' => false,
				),
				'wp_kses_post',
				'wp_editor',
				'get_attached_file',
				'wp_ext2type',
				'includes_url',
				'get_the_title',
			)
		);
	}

	protected function tearDown(): void {
		if ( ! defined( 'ABSPATH' ) ) {
			Monkey\tearDown();
		}

		parent::tearDown();
	}

	/**
	 * Mirrors WordPress's `checked()` output and echo behavior.
	 *
	 * @param mixed $checked
	 * @param mixed $current
	 */
	public static function checked( $checked, $current = true, bool $display = true ): string {
		$result = (string) $checked === (string) $current ? " checked='checked'" : '';

		if ( $display ) {
			echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		return $result;
	}
}
