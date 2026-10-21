<?php

/**
 * @package ThemePlate
 */

namespace ThemePlate\Core\Interfaces;

interface FieldsInterface {

	/**
	 * @param array<Field|mixed> $collection
	 * @return static
	 */
	public function fields( array $collection ): self;

}
