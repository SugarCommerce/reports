<?php
/**
 * Row pictures
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

use SugarCommerce\Fields\Icons\Icons;

/**
 * The small picture before a row's words: a flag, a logo, a named icon, or
 * a thumbnail of the thing the row is about.
 *
 * A row's label and value are escaped, so a picture cannot arrive inside
 * either, and letting markup through for the sake of one image would be
 * letting everything through. So the row says where the picture is and the
 * element is written here -- for the page, for the refresh, and for a table
 * cell -- with its size stated, so nothing moves when it loads, and empty
 * alternative text, the words beside it already saying what it shows.
 *
 * Two kinds. An `icon` is drawn as it is: a brand's mark is made for a
 * square and a flag that should be round is round in its own artwork. A
 * `thumbnail` is a photograph of the thing, cropped to a square with
 * rounded corners; one that names an icon instead of a URL is the
 * placeholder for a thing with no picture -- that icon on a grey tile the
 * same size -- so every row has one and the names line up. And a thing
 * whose picture is a sign -- a discount's "%" or "£" -- gives
 * `[ 'sign' => '%' ]`: the sign on the same grey tile.
 *
 * @since 1.0.0
 */
final class Pictures {

	/**
	 * How big a row's picture is, unless its component says.
	 */
	public const int SIZE = 16;

	/**
	 * How big a thumbnail in a table cell is.
	 */
	public const int CELL_SIZE = 24;

	/**
	 * The smallest and largest size a component may ask for.
	 */
	private const array BOUNDS = [ 12, 48 ];

	/**
	 * How big a component's row pictures are: its `icon_size`, in pixels.
	 *
	 * @param array<string, mixed> $component The component's configuration.
	 *
	 * @return int Pixels each way.
	 * @since 1.0.0
	 */
	public static function size( array $component ): int {
		$size = (int) ( $component['icon_size'] ?? 0 );

		return $size < 1 ? self::SIZE : max( self::BOUNDS[0], min( self::BOUNDS[1], $size ) );
	}

	/**
	 * A row's picture: its thumbnail when it has one, its icon when not.
	 *
	 * @param array<string, mixed> $row  The row.
	 * @param int                  $size Pixels each way.
	 *
	 * @return string Escaped markup, or nothing for a row without one.
	 * @since 1.0.0
	 */
	public static function row( array $row, int $size = self::SIZE ): string {
		$sign = self::sign_value( $row['thumbnail'] ?? null );

		if ( '' !== $sign ) {
			return self::sign( $sign, $size, (array) $row['thumbnail'] );
		}

		$tiled = self::tiled_icon( $row['thumbnail'] ?? null, $size );

		if ( '' !== $tiled ) {
			return $tiled;
		}

		$thumbnail = self::thumbnail_value( $row );

		if ( '' !== $thumbnail ) {
			return self::thumbnail( $thumbnail, $size );
		}

		$glyph = self::glyph( $row['icon'] ?? '', $size );

		return '' !== $glyph ? $glyph : self::image( (string) ( $row['icon'] ?? '' ), $size, 'reports-row-icon' );
	}

	/**
	 * A thumbnail: a picture's URL cropped to a rounded square, or a named
	 * icon on a grey tile of the same size, for a thing with no picture.
	 *
	 * @param mixed $value A URL, a `set:name` icon, `[ 'sign' => '%' ]`
	 *                     (with a `background` and `color`, a monogram on
	 *                     its own colour), or `[ 'icon' => 'set:name',
	 *                     'background' => …, 'color' => … ]`.
	 * @param int   $size  Pixels each way.
	 *
	 * @return string Escaped markup, or nothing.
	 * @since 1.0.0
	 */
	public static function thumbnail( mixed $value, int $size ): string {
		$sign = self::sign_value( $value );

		if ( '' !== $sign ) {
			return self::sign( $sign, $size, (array) $value );
		}

		$tiled = self::tiled_icon( $value, $size );

		if ( '' !== $tiled ) {
			return $tiled;
		}

		if ( Icons::is_set_value( $value ) ) {
			// The tile is the icon's own box, its background and corners
			// from the stylesheet; the padding is what shrinks the icon
			// inside it, and it depends on the size.
			return Format::icon(
				$value,
				[
					'size'  => $size,
					'class' => 'reports-row-icon reports-row-thumb',
					'style' => sprintf( 'padding:%dpx', (int) round( $size / 5 ) ),
				]
			);
		}

		return self::image( is_string( $value ) ? $value : '', $size, 'reports-row-icon reports-row-thumb' );
	}

	/**
	 * What a refresh sends for a row's picture.
	 *
	 * A named icon -- or a placeholder thumbnail -- goes drawn, as
	 * `icon_html`, and is inserted as it is. A picture goes as its URL,
	 * `icon` or `thumbnail`, and the script builds the image attribute by
	 * attribute, `icon_size` square, as this class does.
	 *
	 * @param array<string, mixed> $row  The row as the callback gave it.
	 * @param int                  $size Pixels each way.
	 *
	 * @return array{icon: string, icon_html: string, thumbnail: string, icon_size: int}
	 * @since 1.0.0
	 */
	public static function payload( array $row, int $size ): array {
		$sign  = self::sign_value( $row['thumbnail'] ?? null );
		$drawn = '' !== $sign ? self::sign( $sign, $size, (array) $row['thumbnail'] ) : self::tiled_icon( $row['thumbnail'] ?? null, $size );

		if ( '' !== $drawn ) {
			return [
				'icon'      => '',
				'icon_html' => $drawn,
				'thumbnail' => '',
				'icon_size' => $size,
			];
		}

		$thumbnail = self::thumbnail_value( $row );
		$named     = '' !== $thumbnail ? Icons::is_set_value( $thumbnail ) : false;

		return [
			'icon'      => '' === $thumbnail ? esc_url_raw( (string) ( $row['icon'] ?? '' ) ) : '',
			'icon_html' => '' === $thumbnail ? self::glyph( $row['icon'] ?? '', $size ) : ( $named ? self::thumbnail( $thumbnail, $size ) : '' ),
			'thumbnail' => '' === $thumbnail || $named ? '' : esc_url_raw( $thumbnail ),
			'icon_size' => $size,
		];
	}

	/**
	 * A table's cells, each with the thumbnail its column asks for.
	 *
	 * A column says which of the row's keys holds its thumbnail --
	 * `'title' => [ 'label' => 'Product', 'thumbnail' => 'image' ]` -- and
	 * the cell is drawn with that picture before what it says.
	 *
	 * @param array<string, string> $cells     The row's cells, escaped.
	 * @param array<string, mixed>  $row       The row as the callback gave it.
	 * @param array<string, mixed>  $component The table's configuration.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public static function cells( array $cells, array $row, array $component ): array {
		foreach ( (array) ( $component['columns'] ?? [] ) as $key => $column ) {
			if ( is_string( $key ) && isset( $cells[ $key ] ) ) {
				$cells[ $key ] = self::cell( $cells[ $key ], $row, $column );
			}
		}

		return $cells;
	}

	/**
	 * One table cell, with its column's thumbnail before what it says.
	 *
	 * @param string $markup The cell, escaped.
	 * @param array  $row    The row as the callback gave it.
	 * @param mixed  $column The column's configuration.
	 *
	 * @return string The cell, unchanged for a column without a thumbnail or
	 *                a row without a picture.
	 * @since 1.0.0
	 */
	public static function cell( string $markup, array $row, mixed $column ): string {
		$key     = is_array( $column ) ? (string) ( $column['thumbnail'] ?? '' ) : '';
		$picture = '' === $key ? '' : self::thumbnail( $row[ $key ] ?? '', self::CELL_SIZE );

		if ( '' === $picture ) {
			return $markup;
		}

		return '<span class="reports-cell-thumb">' . $picture . '<span class="reports-cell-thumb-text">' . $markup . '</span></span>';
	}

	/**
	 * A row's icon, where it names one rather than giving a picture's URL.
	 *
	 * Only the `set:name` form: a row's `icon` has always been a URL, and a
	 * bare word there is a relative address, not a Dashicon.
	 *
	 * @param mixed $value The row's `icon`.
	 * @param int   $size  Pixels each way.
	 *
	 * @return string Inline SVG, escaped, or '' for a URL or nothing.
	 * @since 1.0.0
	 */
	public static function glyph( mixed $value, int $size = self::SIZE ): string {
		if ( ! Icons::is_set_value( $value ) ) {
			return '';
		}

		return Format::icon(
			$value,
			[
				'size'  => $size,
				'class' => 'reports-row-icon',
			]
		);
	}

	/**
	 * A sign on a grey tile, as a thumbnail: "%" for a percentage off, "£"
	 * for an amount.
	 *
	 * The size of a thumbnail, its tile and corners from the stylesheet,
	 * the sign smaller the more characters it has. Decoration, as every
	 * row picture is: the words beside it say what it is.
	 *
	 * With `background` and `color` it is a monogram on a tile of its own
	 * colour: `[ 'sign' => 'LO', 'background' => '#4f46e5', 'color' =>
	 * '#ffffff' ]`, a collection's initials as its list draws them.
	 *
	 * @param string               $sign A few characters.
	 * @param int                  $size Pixels each way.
	 * @param array<string, mixed> $tile `background` and `color`, hex.
	 *
	 * @return string Escaped markup, or nothing for no sign.
	 * @since 1.0.0
	 */
	public static function sign( string $sign, int $size, array $tile = [] ): string {
		$sign = trim( $sign );

		if ( '' === $sign ) {
			return '';
		}

		$length = mb_strlen( $sign );
		$scale  = $length > 2 ? 0.34 : ( 2 === $length ? 0.42 : 0.5 );

		return sprintf(
			'<span class="reports-row-icon reports-row-thumb reports-row-sign" style="width:%1$dpx;height:%1$dpx;font-size:%2$dpx%3$s" aria-hidden="true">%4$s</span>',
			$size,
			max( 8, (int) round( $size * $scale ) ),
			esc_attr( self::tile_style( $tile ) ),
			esc_html( $sign )
		);
	}

	/**
	 * A tile's own colours, as more of a `style` attribute: a thing that
	 * has a colour -- a collection's initials on it -- rather than the
	 * grey of a placeholder.
	 *
	 * @param array<string, mixed> $tile `background` and `color`, hex.
	 *
	 * @return string ";background:#…;color:#…", or nothing.
	 * @since 1.0.0
	 */
	private static function tile_style( array $tile ): string {
		$style = '';

		foreach ( [ 'background', 'color' ] as $property ) {
			$colour = (string) sanitize_hex_color( (string) ( $tile[ $property ] ?? '' ) );

			if ( '' !== $colour ) {
				$style .= ';' . $property . ':' . $colour;
			}
		}

		return $style;
	}

	/**
	 * A named icon on a tile of its own colour: `[ 'icon' => 'set:name',
	 * 'background' => '#…', 'color' => '#…' ]`, as a collection with an
	 * icon and a colour is drawn.
	 *
	 * @param mixed $value A row's thumbnail.
	 * @param int   $size  Pixels each way.
	 *
	 * @return string Escaped markup, or nothing when the value is not one.
	 * @since 1.0.0
	 */
	private static function tiled_icon( mixed $value, int $size ): string {
		if ( ! is_array( $value ) || ! Icons::is_set_value( $value['icon'] ?? null ) ) {
			return '';
		}

		return Format::icon(
			$value['icon'],
			[
				'size'  => $size,
				'class' => 'reports-row-icon reports-row-thumb',
				'style' => sprintf( 'padding:%dpx', (int) round( $size / 5 ) ) . self::tile_style( $value ),
			]
		);
	}

	/**
	 * The sign a thumbnail is, when it is one.
	 *
	 * @param mixed $value A row's thumbnail.
	 *
	 * @return string The sign, at most four characters; empty for none.
	 * @since 1.0.0
	 */
	private static function sign_value( mixed $value ): string {
		if ( ! is_array( $value ) || ! is_string( $value['sign'] ?? null ) ) {
			return '';
		}

		return mb_substr( trim( $value['sign'] ), 0, 4 );
	}

	/**
	 * A row's `thumbnail`, when it has one.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function thumbnail_value( array $row ): string {
		return is_string( $row['thumbnail'] ?? null ) ? trim( $row['thumbnail'] ) : '';
	}

	/**
	 * A picture, by its URL.
	 *
	 * @param string $url     Where it is.
	 * @param int    $size    Pixels each way.
	 * @param string $classes Its classes.
	 *
	 * @return string The image, escaped, or nothing without a URL.
	 * @since 1.0.0
	 */
	private static function image( string $url, int $size, string $classes ): string {
		$url = esc_url( $url );

		if ( '' === $url ) {
			return '';
		}

		return sprintf(
			'<img class="%1$s" src="%2$s" width="%3$d" height="%3$d" alt="" loading="lazy" decoding="async" />',
			esc_attr( $classes ),
			$url,
			$size
		);
	}
}
