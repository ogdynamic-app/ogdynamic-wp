<?php
/**
 * Email-plugin integration contract.
 *
 * @package OGD
 */

namespace OGDynamic\Integrations;

interface Integration {
	public static function slug(): string;

	public static function label(): string;

	public static function is_available(): bool;

	public static function status(): array;

	public static function init(): void;

	public static function resolvable_sources(): array;

	public static function send_context(): SendContext;
}
