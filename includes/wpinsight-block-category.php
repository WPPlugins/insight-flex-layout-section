<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Shared WPInsight block inserter category (idempotent across WPInsight plugins).
 *
 * @package WPInsight
 */

if ( ! defined( 'BB_LAYOUT_BLOCK_CATEGORY_SLUG' ) ) {
	define( 'BB_LAYOUT_BLOCK_CATEGORY_SLUG', 'wpinsight' );
}

if ( ! function_exists( 'bb_layout_register_block_category' ) ) {
	/**
	 * Register the WPInsight category once (first active plugin wins).
	 *
	 * @param mixed $categories Block categories from core.
	 * @return mixed
	 */
	function bb_layout_register_block_category( $categories ) {
		if ( ! is_array( $categories ) ) {
			return $categories;
		}

		foreach ( $categories as $category ) {
			if ( is_array( $category ) && isset( $category['slug'] ) && BB_LAYOUT_BLOCK_CATEGORY_SLUG === $category['slug'] ) {
				return $categories;
			}
		}

		array_unshift(
			$categories,
			array(
				'slug'  => BB_LAYOUT_BLOCK_CATEGORY_SLUG,
				'title' => 'WPInsight',
				'icon'  => null,
			)
		);

		return $categories;
	}

	add_filter( 'block_categories_all', 'bb_layout_register_block_category', 5 );
}
