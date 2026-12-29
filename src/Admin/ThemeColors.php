<?php
/**
 * Read Primary and Accent colors from the active theme.
 *
 * @package WPEvents
 */

namespace WPEvents\Admin;

/**
 * Looks up theme palette colors for the settings comparison.
 */
class ThemeColors {

	/**
	 * Theme primary color, or empty when none is found.
	 *
	 * @return string Hex color or empty string.
	 */
	public static function primary() {
		return self::find(
			array( '--primary-color', '--wp--preset--color--primary', '--wp--preset--color--primary-color', '--color-primary' ),
			array( 'primary', 'primary-color' )
		);
	}

	/**
	 * Theme accent color, or empty when none is found.
	 *
	 * @return string Hex color or empty string.
	 */
	public static function accent() {
		return self::find(
			array( '--accent-color', '--wp--preset--color--accent', '--color-accent', '--accent' ),
			array( 'accent', 'accent-color' )
		);
	}

	/**
	 * Find a hex color from CSS variables, then theme.json palette slugs.
	 *
	 * @param string[] $css_vars CSS custom property names.
	 * @param string[] $slugs    Palette slugs.
	 * @return string
	 */
	private static function find( $css_vars, $slugs ) {
		$css = self::theme_css();

		foreach ( $css_vars as $var ) {
			$color = self::css_variable( $css, $var );
			if ( $color ) {
				return $color;
			}
		}

		foreach ( $slugs as $slug ) {
			$color = self::palette_color( $slug );
			if ( $color ) {
				return $color;
			}
		}

		return '';
	}

	/**
	 * Combined CSS from global styles and theme stylesheets.
	 *
	 * @return string
	 */
	private static function theme_css() {
		$chunks = array();

		if ( function_exists( 'wp_get_global_stylesheet' ) ) {
			$chunks[] = (string) wp_get_global_stylesheet();
		}

		$files = array_unique(
			array(
				get_stylesheet_directory() . '/style.css',
				get_template_directory() . '/style.css',
				get_stylesheet_directory() . '/assets/css/theme.css',
				get_template_directory() . '/assets/css/theme.css',
			)
		);

		foreach ( $files as $file ) {
			if ( is_readable( $file ) ) {
				$chunks[] = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
			}
		}

		return implode( "\n", $chunks );
	}

	/**
	 * Read a hex value for a CSS custom property.
	 *
	 * @param string $css CSS source.
	 * @param string $var Property name, including leading dashes.
	 * @return string
	 */
	private static function css_variable( $css, $var ) {
		$pattern = '/(?:^|[^a-zA-Z0-9_-])' . preg_quote( $var, '/' ) . '\s*:\s*(#[0-9a-fA-F]{3,8})\b/';

		if ( ! preg_match( $pattern, $css, $matches ) ) {
			return '';
		}

		$color = sanitize_hex_color( $matches[1] );

		return $color ? $color : '';
	}

	/**
	 * Read a palette color by slug from theme.json / global settings.
	 *
	 * @param string $slug Palette slug.
	 * @return string
	 */
	private static function palette_color( $slug ) {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return '';
		}

		$palette = wp_get_global_settings( array( 'color', 'palette' ) );
		if ( ! is_array( $palette ) ) {
			return '';
		}

		foreach ( array( 'theme', 'custom', 'default' ) as $origin ) {
			if ( empty( $palette[ $origin ] ) || ! is_array( $palette[ $origin ] ) ) {
				continue;
			}

			foreach ( $palette[ $origin ] as $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['slug'] ) || $entry['slug'] !== $slug ) {
					continue;
				}

				$color = isset( $entry['color'] ) ? sanitize_hex_color( (string) $entry['color'] ) : '';
				if ( $color ) {
					return $color;
				}
			}
		}

		return '';
	}
}
