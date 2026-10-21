<?php

/**
 * @package ThemePlate
 */

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use ThemePlate\Core\Field;
use ThemePlate\Core\Helper\FormHelper;

class FormHelperTest extends TestCase {
	public static function render_no_issues( Field $field ): void {
		ob_start();
		$field->render( $field->clone_value() );
		ob_get_clean();
	}

	public function test_make_field(): void {
		$namespace = \ThemePlate\Core\Field::class;

		$files = glob( __DIR__ . '/../../src/Field/*.php', GLOB_MARK );

		if ( false === $files ) {
			return;
		}

		foreach ( $files as $file ) {
			$base  = basename( $file, '.php' );
			$type  = strtolower( str_replace( 'Field', '', $base ) );
			$field = FormHelper::make_field( 'test', compact( 'type' ) );

			$this->assertInstanceOf( Field::class, $field );
			$this->assertSame( $namespace . '\\' . $base, get_class( $field ) );
			self::render_no_issues( $field );
		}
	}

	public function test_make_field_with_undefined_type(): void {
		$field = FormHelper::make_field( 'wanted', array() );

		$this->assertInstanceOf( FormHelper::get_field_class( Field::DEFAULTS['type'] ), $field );
		self::render_no_issues( $field );
	}


	public function for_get_field_class(): array {
		return array(
			'textarea'  => array( 'textarea', Field\TextareaField::class ),
			'date'      => array( 'date', Field\DateField::class ),
			'select'    => array( 'select', Field\SelectField::class ),
			'select2'   => array( 'select2', Field\SelectField::class ),
			'radiolist' => array( 'radiolist', Field\RadioField::class ),
			'radio'     => array( 'radio', Field\RadioField::class ),
			'checklist' => array( 'checklist', Field\CheckboxField::class ),
			'checkbox'  => array( 'checkbox', Field\CheckboxField::class ),
			'color'     => array( 'color', Field\ColorField::class ),
			'file'      => array( 'file', Field\FileField::class ),
			'number'    => array( 'number', Field\NumberField::class ),
			'range'     => array( 'range', Field\NumberField::class ),
			'editor'    => array( 'editor', Field\EditorField::class ),
			'type'      => array( 'type', Field\TypeField::class ),
			'post'      => array( 'post', Field\TypeField::class ),
			'page'      => array( 'page', Field\TypeField::class ),
			'user'      => array( 'user', Field\TypeField::class ),
			'term'      => array( 'term', Field\TypeField::class ),
			'html'      => array( 'html', Field\HtmlField::class ),
			'link'      => array( 'link', Field\LinkField::class ),
			'group'     => array( 'group', Field\GroupField::class ),
			'text'      => array( 'text', Field\InputField::class ),
			'time'      => array( 'time', Field\InputField::class ),
			'email'     => array( 'email', Field\InputField::class ),
			'url'       => array( 'url', Field\InputField::class ),
			'unknown'   => array( 'anything_else', Field\InputField::class ),
		);
	}

	/**
	 * @dataProvider for_get_field_class
	 */
	public function test_get_field_class( string $type, string $expected_class ): void {
		$this->assertSame( $expected_class, FormHelper::get_field_class( $type ) );
	}
}
