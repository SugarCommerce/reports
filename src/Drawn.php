<?php
/**
 * The components drawn whole on the server: a map, a ring, a share bar,
 * a waterfall.
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

/**
 * Components whose every figure, colour and position is worked out here.
 *
 * Each is a class with `body( $data, $component )`, which returns the
 * markup inside its card, escaped as it is built. The page prints it, and
 * a refresh sends the same markup for the script to put in its place, so
 * there is one drawing and the script holds no idea of its own of what a
 * map or a ring looks like: it shows tooltips, and fetches the map.
 *
 * @since 1.0.0
 */
final class Drawn {

	/**
	 * Each type, and the class that draws it.
	 */
	public const array TYPES = [
		'map'       => Map::class,
		'ring'      => Ring::class,
		'share'     => Share::class,
		'waterfall' => Waterfall::class,
	];

	/**
	 * Whether a component's type is one of these.
	 *
	 * @param string $type The component's `type`.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is( string $type ): bool {
		return isset( self::TYPES[ $type ] );
	}

	/**
	 * The markup inside a card.
	 *
	 * @param string               $type      The component's `type`.
	 * @param mixed                $data      What its callback returned.
	 * @param array<string, mixed> $component Its configuration.
	 *
	 * @return string Escaped markup.
	 * @since 1.0.0
	 */
	public static function body( string $type, mixed $data, array $component ): string {
		$class = self::TYPES[ $type ] ?? null;

		return null === $class ? '' : $class::body( is_array( $data ) ? $data : [], $component );
	}

	/**
	 * What a refresh sends for one.
	 *
	 * @param string               $type      The component's `type`.
	 * @param mixed                $data      What its callback returned.
	 * @param array<string, mixed> $component Its configuration.
	 *
	 * @return array{type: string, html: string}
	 * @since 1.0.0
	 */
	public static function payload( string $type, mixed $data, array $component ): array {
		return [
			'type' => $type,
			'html' => self::body( $type, $data, $component ),
		];
	}
}
