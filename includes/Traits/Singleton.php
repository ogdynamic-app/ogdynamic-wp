<?php
/**
 * Reusable singleton helper.
 *
 * @package OGD
 */

namespace OGDynamic\Traits;

use LogicException;

trait Singleton {
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new static();
		}

		return self::$instance;
	}

	private function __clone() {}

	public function __wakeup() {
		throw new LogicException( 'Cannot unserialize singleton instance.' );
	}
}
