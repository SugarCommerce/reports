<?php
/**
 * A world map, each country shaded by its figure.
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

use SugarCommerce\Plugin\Assets;
use SugarCommerce\Text\Numbers;

/**
 * Where something happened, at a glance: sales by country, sign-ins by
 * country.
 *
 * A `map` component's callback returns `rows`, each a country's ISO 3166-1
 * alpha-2 `code`, its `label`, its `value` (in the component's
 * `value_format`) and, if it likes, a `note` for the tooltip ("214
 * orders"); and may return `total`, the whole the shares are of, when some
 * of it has no country.
 *
 * The countries are shaded in five steps of the admin colour, lightest to
 * darkest by rank -- so a shop with one big market and forty small ones
 * still shows the forty -- and a country with nothing is grey. Under the
 * map, a line of figures: how many countries, what share of the world that
 * is, and how much of the whole came from the top three.
 *
 * The map is a static SVG in the library's assets (Natural Earth's 1:110m
 * countries, public domain), fetched by the script only when a map is on
 * the page. Everything else -- the shading, the tooltips, the figures and a
 * table of the countries for a screen reader -- is worked out here, for
 * the page and the refresh alike.
 *
 * @since 1.0.0
 */
final class Map {

	/**
	 * How many steps of shade there are.
	 */
	public const int STEPS = 5;

	/**
	 * The countries and territories there are: every assigned ISO 3166-1
	 * alpha-2 code. What "of the world" is a share of.
	 */
	public const int WORLD = 249;

	/**
	 * How many of the biggest the last figure is about.
	 */
	public const int TOP = 3;

	/**
	 * The map itself, within the assets.
	 */
	public const string ASSET = 'maps/world-110m.svg';

	/**
	 * Where the script fetches the map from.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function src(): string {
		return (string) Assets::url( __FILE__, self::ASSET );
	}

	/**
	 * The countries a callback gave, valid and added up by code.
	 *
	 * @param array<string, mixed> $data What the callback returned.
	 *
	 * @return array<string, array{label: string, value: float, raw: mixed, note: string}>
	 *         By code, biggest first.
	 * @since 1.0.0
	 */
	public static function countries( array $data ): array {
		$countries = [];

		foreach ( (array) ( $data['rows'] ?? [] ) as $row ) {
			$row   = (array) $row;
			$code  = strtoupper( (string) ( $row['code'] ?? '' ) );
			$value = $row['value'] ?? 0;

			if ( 1 !== preg_match( '/^[A-Z]{2}$/', $code ) || ! is_numeric( $value ) || (float) $value <= 0 ) {
				continue;
			}

			if ( isset( $countries[ $code ] ) ) {
				$countries[ $code ]['value'] += (float) $value;
				$countries[ $code ]['raw']    = is_int( $countries[ $code ]['raw'] ) && is_int( $value ) ? $countries[ $code ]['raw'] + $value : $countries[ $code ]['value'];
				continue;
			}

			$countries[ $code ] = [
				'label' => wp_strip_all_tags( (string) ( $row['label'] ?? $code ) ),
				'value' => (float) $value,
				'raw'   => $value,
				'note'  => wp_strip_all_tags( (string) ( $row['note'] ?? '' ) ),
			];
		}

		uasort( $countries, static fn( array $a, array $b ): int => $b['value'] <=> $a['value'] );

		return $countries;
	}

	/**
	 * Each country's shade, by rank: the biggest fifth the darkest step.
	 *
	 * By rank and not by size, because sales are not spread evenly: by
	 * size, one market a hundred times the rest leaves every other country
	 * in the palest step, and the map says one thing.
	 *
	 * @param array<string, array<string, mixed>> $countries As countries().
	 *
	 * @return array<string, int> Code to a step, 1 (palest) to STEPS.
	 * @since 1.0.0
	 */
	public static function steps( array $countries ): array {
		$steps = [];
		$count = count( $countries );
		$rank  = 0;
		$last  = null;
		$at    = 0;

		foreach ( $countries as $code => $country ) {
			// Ties share the step of the first of them.
			if ( $country['value'] !== $last ) {
				$rank = $at;
				$last = $country['value'];
			}

			$steps[ $code ] = self::STEPS - (int) floor( $rank * self::STEPS / $count );
			++$at;
		}

		return $steps;
	}

	/**
	 * The line under the map: "42 countries · 18% of the world · 61% of
	 * revenue from 3 countries".
	 *
	 * @param array<string, array<string, mixed>> $countries As countries().
	 * @param array<string, mixed>                $data      What the callback
	 *                                                       returned, for its
	 *                                                       `total`.
	 * @param array<string, mixed>                $component The component.
	 *
	 * @return string Plain text; empty with no countries.
	 * @since 1.0.0
	 */
	public static function figures( array $countries, array $data, array $component ): string {
		$count = count( $countries );

		if ( 0 === $count ) {
			return '';
		}

		$parts = [
			/* translators: %s: a number of countries. */
			sprintf( _n( '%s country', '%s countries', $count, 'sugarcommerce' ), number_format_i18n( $count ) ),
			/* translators: %s: a percentage, as in "18%". */
			sprintf( __( '%s of the world', 'sugarcommerce' ), Numbers::percent_i18n( min( 100, round( $count / self::WORLD * 100 ) ), 0 ) ),
		];

		$values = array_column( $countries, 'value' );
		$whole  = is_numeric( $data['total'] ?? null ) ? max( (float) $data['total'], array_sum( $values ) ) : array_sum( $values );

		// The few at the top are only a finding when there are more than a
		// few: "100% from 2 countries" is the count said again.
		if ( $count > self::TOP && $whole > 0 ) {
			$share = array_sum( array_slice( $values, 0, self::TOP ) ) / $whole * 100;

			/* translators: 1: a percentage, 2: a number of countries. */
			$words   = __( '%1$s of the total from %2$s countries', 'sugarcommerce' );
			$parts[] = sprintf(
				(string) ( $component['top_share'] ?? $words ),
				Numbers::percent_i18n( round( $share ), 0 ),
				number_format_i18n( self::TOP )
			);
		}

		return implode( ' · ', $parts );
	}

	/**
	 * What the map shows inside its card.
	 *
	 * @param array<string, mixed> $data      What the callback returned.
	 * @param array<string, mixed> $component The component's configuration.
	 *
	 * @return string Escaped markup.
	 * @since 1.0.0
	 */
	public static function body( array $data, array $component ): string {
		$countries = self::countries( $data );
		$empty     = '<p class="reports-drawn-empty"' . ( [] === $countries ? '' : ' hidden' ) . '>'
			. EmptyState::html( (string) ( $component['empty_message'] ?? __( 'No data available', 'sugarcommerce' ) ), $component )
			. '</p>';

		if ( [] === $countries ) {
			return $empty;
		}

		$format   = (string) ( $component['value_format'] ?? 'number' );
		$currency = (string) ( $component['currency'] ?? 'USD' );
		$steps    = self::steps( $countries );
		$shades   = [];
		$table    = '';

		foreach ( $countries as $code => $country ) {
			$value = Format::value( $country['raw'], $format, $currency );
			$said  = '' === $country['note'] ? $value : $value . ' · ' . $country['note'];

			// A step and the tooltip's two lines, per country: what the
			// script needs to shade the map and nothing else.
			$shades[ $code ] = [ $steps[ $code ], $country['label'] . "\n" . $said ];

			$table .= sprintf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html( $country['label'] ), esc_html( $said ) );
		}

		$scale = '';

		for ( $step = 1; $step <= self::STEPS; $step++ ) {
			$scale .= '<i data-step="' . $step . '"></i>';
		}

		return sprintf(
			'<div class="reports-map" data-map-src="%1$s" data-map-filter="%2$s" data-map-shades="%3$s" data-map-none="%4$s"><div class="reports-map-canvas" aria-hidden="true"></div></div>'
			. '<div class="reports-map-foot"><p class="reports-map-figures">%5$s</p><p class="reports-map-scale" aria-hidden="true"><span>%6$s</span>%7$s<span>%8$s</span></p></div>'
			// In a box of its own: a table does not shrink to the one pixel
			// screen-reader-text asks of it, and a long one ran the page on.
			. '<div class="screen-reader-text"><table><caption>%9$s</caption><thead><tr><th scope="col">%10$s</th><th scope="col">%11$s</th></tr></thead><tbody>%12$s</tbody></table></div>%13$s',
			esc_url( self::src() ),
			esc_attr( (string) ( $component['filter'] ?? '' ) ),
			esc_attr( (string) wp_json_encode( $shades ) ),
			esc_attr( (string) ( $component['none_label'] ?? __( 'Nothing in this period', 'sugarcommerce' ) ) ),
			esc_html( self::figures( $countries, $data, $component ) ),
			esc_html__( 'Less', 'sugarcommerce' ),
			$scale,
			esc_html__( 'More', 'sugarcommerce' ),
			esc_html( (string) ( $component['title'] ?? '' ) ),
			esc_html__( 'Country', 'sugarcommerce' ),
			esc_html( (string) ( $component['value_label'] ?? __( 'Value', 'sugarcommerce' ) ) ),
			$table,
			$empty
		);
	}
}
