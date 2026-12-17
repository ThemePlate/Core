<?php

/**
 * @package ThemePlate
 */

namespace ThemePlate\Core;

use ThemePlate\Core\Helper\MainHelper;

/**
 * Shared read path for handlers that store field values, such as meta and options.
 *
 * @internal
 */
abstract class StorageHandler extends Handler {

	/**
	 * @return mixed The stored value, or the field default when nothing is stored.
	 */
	public function get_value( Field $field, string $data_prefix, string $current_id ) {

		$stored = $this->read( $field->data_key( $data_prefix ), $current_id, ! $field->get_config( 'repeatable' ) );

		// Zero and false are values: only an Empty value falls back to the default.
		if ( MainHelper::is_empty_value( $stored ) ) {
			return $field->get_config( 'default' );
		}

		return $stored;

	}


	/**
	 * Read the stored value of one key.
	 *
	 * @param bool $single False for a repeatable field.
	 */
	abstract protected function read( string $key, string $current_id, bool $single ): mixed;

}
