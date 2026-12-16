<?php
/**
 * Value Formatting
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2025, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

use SugarCommerce\Dates\Site;
use SugarCommerce\Fields\Icons\Icons;
use SugarCommerce\Money\Currencies;
use SugarCommerce\Money\Money;
use SugarCommerce\Text\Numbers;

/**
 * How a report shows a number.
 *
 * There were two of these: one for the page and one for the REST response the
 * auto-refresh replaces it with. They had drifted, so a tile read 1,204.50 on
 * load and 1,204 thirty seconds later — the number appeared to change on its
 * own, which is the worst way for a dashboard to be wrong.
 *
 * A report is read rather than edited, so a formatting mistake does not throw.
 * It prints a plausible wrong number and nobody notices until somebody
 * reconciles it against something else.
 *
 * @since 1.0.0
 */
final class Format {

	/**
	 * Whether a change is good news, for a tile whose figure is better
	 * falling: failed sign-ins, refunds, churn.
	 *
	 * A tile's `rising` says what a rise means -- `good`, the default, `bad`
	 * or `neutral` -- and the arrow keeps saying which way it went. Only a
	 * tile that says something other than the default has a tone of its
	 * own; every other tile is coloured by its direction, as it always was.
	 *
	 * @param string $direction up, down or neutral.
	 * @param string $rising    What a rise means: good, bad or neutral.
	 *
	 * @return string|null good, bad or neutral; null for the default reading.
	 * @since 1.0.0
	 */
	public static function tone( string $direction, string $rising ): ?string {
		if ( ! in_array( $rising, [ 'bad', 'neutral' ], true ) || ! in_array( $direction, [ 'up', 'down' ], true ) ) {
			return null;
		}

		if ( 'neutral' === $rising ) {
			return 'neutral';
		}

		return 'up' === $direction ? 'bad' : 'good';
	}

	/**
	 * A change as a tile shows it: its size, one decimal, as the site writes
	 * numbers -- `40.3%`, `40,3%` -- with no sign, since the arrow beside it
	 * carries the direction.
	 *
	 * @param float $change The change, in per cent.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function change_size( float $change ): string {
		return number_format_i18n( abs( $change ), 1 ) . '%';
	}

	/**
	 * The arrow a change is shown with, by direction.
	 */
	public const array CHANGE_ICONS = [
		'up'      => 'heroicons-outline:arrow-up',
		'down'    => 'heroicons-outline:arrow-down',
		'neutral' => 'heroicons-outline:minus',
	];

	/**
	 * The icon a tile has when it names none.
	 */
	public const string TILE_ICON = 'heroicons-outline:chart-bar';

	/**
	 * A value, in the format a component asked for.
	 *
	 * @param mixed  $value    The value.
	 * @param string $format   currency, percentage, number, integer, decimal, date, datetime.
	 * @param string $currency Currency code, for the money one.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function value( $value, string $format, string $currency = 'USD' ): string {
		switch ( $format ) {
			case 'currency':
				return Money::format( self::minor_units( $value, $currency ), [ 'currency' => $currency ] );

			case 'percentage':
				// A rate with nothing to be a share of -- no checkouts to
				// pay, no orders to refund -- is a dash, not 0%: nought
				// would say something happened none of the time.
				return is_numeric( $value ) ? Numbers::percent_i18n( (float) $value, 1 ) : '—';

			case 'number':
				// Decimals only when there are some: a count of orders
				// reading 1,204.00 is what this avoids.
				return self::has_fraction( $value )
					? number_format_i18n( (float) $value, 2 )
					: number_format_i18n( (int) $value );

			case 'integer':
				// What a chart calls a count. Said of a tile it meant the
				// same, and printed the bare digits -- "178332" beside
				// figures written "1,204".
				return number_format_i18n( (int) round( (float) $value ) );

			case 'decimal':
				return number_format_i18n( (float) $value, 2 );

			case 'date':
				return Site::format( $value );

			case 'datetime':
				return Site::format_datetime( $value );

			default:
				// Not empty: a report naming a format that does not exist
				// should still show its number, so the mistake reads as a
				// missing currency symbol rather than a missing metric.
				return (string) $value;
		}
	}

	/**
	 * The smallest figure a tile shortens: anything under it already fits.
	 */
	public const int COMPACT_FROM = 10000;

	/**
	 * A value shortened for a tile -- `£667k` for £667,007.35, `13.7k` for
	 * 13,683 -- or null when it is short enough as it is.
	 *
	 * Three figures are kept, which is what a glance reads: `£12.3k`,
	 * `£667k`, `£1.25M`. The suffixes are words, translated, so a site in
	 * German can say `Tsd.` and `Mio.`; the number in front is written as
	 * the site writes numbers, and money keeps its symbol where the
	 * currency puts it. Only money and counts are shortened: a rate or a
	 * sentence is printed as it was given.
	 *
	 * @param mixed  $value    The value, as a tile's callback gave it.
	 * @param string $format   The tile's `value_format`.
	 * @param string $currency Currency code, for money.
	 *
	 * @return string|null The short form, or null to print the exact one.
	 * @since 1.0.0
	 */
	public static function compact( $value, string $format, string $currency = 'USD' ): ?string {
		if ( ! is_numeric( $value ) || ! in_array( $format, [ 'currency', 'number', 'integer' ], true ) ) {
			return null;
		}

		$amount = 'currency' === $format
			? self::minor_units( $value, $currency ) / ( 10 ** Currencies::decimals( $currency ) )
			: (float) $value;

		if ( abs( $amount ) < self::COMPACT_FROM ) {
			return null;
		}

		$short = self::shortened( abs( $amount ) );

		if ( 'currency' !== $format ) {
			return ( $amount < 0 ? '-' : '' ) . $short;
		}

		// Where the currency puts its symbol, found by writing one whole
		// unit and putting the short number where its "1" is: "£1" makes
		// "£667k", "1 kr" makes "667k kr".
		$places = Currencies::decimals( $currency );
		$one    = Money::format( ( $amount < 0 ? -1 : 1 ) * ( 10 ** $places ), [
			'currency' => $currency,
			'compact'  => true,
		] );
		$at     = strpos( $one, '1' );

		return false === $at ? $short : substr_replace( $one, $short, $at, 1 );
	}

	/**
	 * A positive number of ten thousand or more in thousands, millions or
	 * billions, to three figures, with its suffix.
	 *
	 * @param float $number The number.
	 *
	 * @return string "667k", "12.3k", "1.25M".
	 * @since 1.0.0
	 */
	private static function shortened( float $number ): string {
		$units = [
			/* translators: %s: a number of billions, as in "2.5B". */
			[ 1e9, __( '%sB', 'sugarcommerce' ) ],
			/* translators: %s: a number of millions, as in "1.25M". */
			[ 1e6, __( '%sM', 'sugarcommerce' ) ],
			/* translators: %s: a number of thousands, as in "667k". */
			[ 1e3, __( '%sk', 'sugarcommerce' ) ],
		];

		foreach ( $units as $at => [ $size, $words ] ) {
			$scaled   = $number / $size;
			$decimals = $scaled < 10 ? 2 : ( $scaled < 100 ? 1 : 0 );
			$rounded  = round( $scaled, $decimals );

			if ( $scaled < 1 ) {
				continue;
			}

			// 999,950 rounds to "1000k", which is "1M" in the next unit up.
			if ( $rounded >= 1000 && $at > 0 ) {
				[ $size, $words ] = $units[ $at - 1 ];
				$rounded          = round( $number / $size, 2 );
				$decimals         = 2;
			}

			// "12k", not "12.0k": the places only when they say something.
			while ( $decimals > 0 && 0.0 === fmod( round( $rounded * ( 10 ** $decimals ) ), 10.0 ) ) {
				--$decimals;
			}

			return sprintf( $words, number_format_i18n( $rounded, $decimals ) );
		}

		return number_format_i18n( $number );
	}

	/**
	 * A change, with its sign.
	 *
	 * Null rather than zero when there is nothing to compare against: a
	 * period with no previous one has no change, and printing 0.0% would
	 * claim it held steady.
	 *
	 * @param mixed $change The change, as a percentage.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function change( $change ): string {
		if ( null === $change || '' === $change ) {
			return '';
		}

		return ( $change > 0 ? '+' : '' ) . number_format_i18n( (float) $change, 1 ) . '%';
	}

	/**
	 * A formatted value, as the words the page shows.
	 *
	 * The page prints these through esc_html(), which leaves an entity that
	 * is already there to the browser: `Tom &amp; Jerry`, or the `&nbsp;`
	 * number_format_i18n() writes thousands with in some languages. The
	 * refresh writes the same value as text, where an entity is letters, so
	 * it is sent as what the browser would have made of it.
	 *
	 * Text, not markup: whatever prints it escapes it.
	 *
	 * @param string $value The formatted value.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function plain( string $value ): string {
		return html_entity_decode( esc_html( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * An icon, ready to print.
	 *
	 * Every icon this library draws comes through here, whether a report
	 * handed it over (a tile's, a section's, a row's) or it is one of the
	 * library's own (the arrow beside a change, the caret on the date
	 * picker). Two forms are read: `set:name` from the icon sets of sugarcommerce/fields
	 * (`heroicons-outline:key`), drawn as inline SVG in the colour of the
	 * text around it; and a bare Dashicons name (`admin-network` or
	 * `dashicons-admin-network`), drawn as the font's span it always was.
	 *
	 * Either way the element carries `sugarcommerce-icon` and the class asked
	 * for, which is what the stylesheet sizes. Anything else -- a typo, a
	 * URL, markup -- draws nothing rather than a broken class.
	 *
	 * @param mixed                $value A `set:name` value or a Dashicons name.
	 * @param array<string, mixed> $args  `size` (pixels), `class`, `label`.
	 *
	 * @return string Safe markup, or ''.
	 * @since 1.0.0
	 */
	public static function icon( mixed $value, array $args = [] ): string {
		return Icons::render( $value, $args );
	}

	/**
	 * A row's icon, where it names one rather than giving a picture's URL.
	 *
	 * Only the `set:name` form: a row's `icon` has always been a URL, and a
	 * bare word there is a relative address, not a Dashicon.
	 *
	 * @param mixed $value The row's `icon`.
	 *
	 * @return string Inline SVG at 16px, escaped, or '' for a URL or nothing.
	 * @since 1.0.0
	 */
	public static function row_glyph( mixed $value ): string {
		return Pictures::glyph( $value );
	}

	/**
	 * The arrow beside a change, for the way it went.
	 *
	 * @param string $direction up, down or neutral; anything else is neutral.
	 *
	 * @return string Safe markup.
	 * @since 1.0.0
	 */
	public static function change_icon( string $direction ): string {
		return self::icon( self::CHANGE_ICONS[ $direction ] ?? self::CHANGE_ICONS['neutral'] );
	}

	/**
	 * An amount in minor units, however it arrived.
	 *
	 * A whole number is already minor units — 9900 is ninety-nine pounds. A
	 * number written with a decimal point is a decimal amount, and 99.00 is
	 * the same ninety-nine pounds.
	 *
	 * The distinction used to be `is_float()`, which asks PHP what type the
	 * value is rather than what the value says. `$wpdb` returns every column
	 * as a string, so `SUM(total)` on a DECIMAL column arrives as `'99.00'` —
	 * not a float, so it was cast straight to 99 and a revenue tile read
	 * $0.99. A hundredfold error, on a number nobody would think to check.
	 *
	 * A decimal amount is scaled by the currency's own places: 99.00 yen is
	 * 99, not 9900, and 1.5 dinars is 1500 fils. Without a currency it is
	 * two places, as most are.
	 *
	 * @param mixed  $value    The amount.
	 * @param string $currency Its currency code, for its decimal places.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public static function minor_units( $value, string $currency = '' ): int {
		if ( ! is_numeric( $value ) ) {
			return 0;
		}

		if ( ! self::is_decimal_amount( $value ) ) {
			return (int) $value;
		}

		$places = '' === $currency ? 2 : Currencies::decimals( $currency );

		return (int) round( (float) $value * ( 10 ** $places ) );
	}

	/**
	 * Whether an amount was written as a decimal rather than as minor units.
	 *
	 * Not "has a non-zero fraction": 99.00 is a decimal amount whose fraction
	 * happens to be nought, and reading it as minor units gives 99p.
	 *
	 * Both halves are needed because the two origins look different. A float
	 * is a decimal by construction — but PHP casts 99.00 to the string "99",
	 * so looking for a point would miss it. A string comes from `$wpdb`,
	 * which returns every column as one, so `'99.00'` keeps its point and its
	 * type says nothing.
	 *
	 * @param mixed $value The amount.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function is_decimal_amount( $value ): bool {
		return is_float( $value ) || str_contains( (string) $value, '.' );
	}

	/**
	 * Whether a value has digits after the point that matter.
	 *
	 * A different question from the one above, and only used for deciding
	 * whether to print decimals: 1204.0 is a whole number however it is
	 * typed, and a count of orders reading 1,204.00 is what this avoids.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function has_fraction( $value ): bool {
		return is_numeric( $value ) && 0.0 !== fmod( (float) $value, 1.0 );
	}

	/**
	 * A row's share of the whole, as the text to print.
	 *
	 * The rows of a ranked list are usually the top few of many, and the sum
	 * of the rows shown is not the whole: the best of five sources is not
	 * 41% of revenue because it is 41% of the five. So a row may say what
	 * its share is -- a number, or the finished text -- and only a row that
	 * does not is worked out against the rows beside it.
	 *
	 * @param array<string, mixed> $row   The row.
	 * @param float                $value Its value.
	 * @param float                $total The sum of the rows shown.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function share( array $row, float $value, float $total ): string {
		$stated = $row['share'] ?? null;

		if ( is_string( $stated ) && '' !== $stated && ! is_numeric( $stated ) ) {
			return $stated;
		}

		$percent = is_numeric( $stated )
			? (float) $stated
			: ( $total > 0 ? ( $value / $total ) * 100 : 0.0 );

		return Numbers::percent_i18n( $percent, 1 );
	}

	/**
	 * How a tile has changed: what its callback said, or worked out from
	 * its value and the one before (see Change for the rules -- nothing
	 * from nothing, "from 3" from a small count, "999%+" past the cap).
	 *
	 * @param array<string, mixed> $raw       What the callback returned.
	 * @param array<string, mixed> $component The tile: its `value_format`,
	 *                                        `currency` and `change_floor`.
	 *
	 * @return array{0: mixed, 1: mixed, 2: string|null} The change, as a
	 *         size, its direction, and what the chip says beside the arrow
	 *         (null for no chip).
	 * @since 1.0.0
	 */
	public static function tile_change( array $raw, array $component = [] ): array {
		$change = $raw['change'] ?? null;

		// A callback may give numbers as strings ("4.5"), as a database row does.
		if ( null === $change && null !== ( $raw['previous_value'] ?? null ) ) {
			$worked = Change::between( $raw['value'] ?? 0, $raw['previous_value'], $component );

			return null === $worked
				? [ null, null, null ]
				: [ $worked['size'], $worked['direction'], $worked['label'] ];
		}

		// Given as a size, said as one; given in words, said as given.
		$label = null;

		if ( is_numeric( $change ) ) {
			$label = Change::label( abs( (float) $change ) );
		} elseif ( is_string( $change ) && '' !== $change ) {
			$label = $change;
		}

		return [ $change, $raw['change_direction'] ?? null, $label ];
	}
}
