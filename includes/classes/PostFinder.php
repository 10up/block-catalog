<?php
/**
 * PostFinder
 *
 * @package BlockCatalog
 */

namespace BlockCatalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PostFinder searches for posts that have a specific block.
 */
class PostFinder {

	/**
	 * Find posts that have a specific block.
	 *
	 * The $opts array can contain:
	 * - post_type: post type to search for.
	 * - post_status: post status to search for.
	 * - posts_per_page: maximum number of posts to return.
	 * - operator: query operator to use in the search.
	 *
	 * @param string[]             $blocks Blocks to search for.
	 * @param array<string, mixed> $opts Options for the search.
	 * @return array<mixed>|\WP_Error
	 */
	public function find( $blocks, $opts = array() ) {
		if ( ! $this->is_indexed() ) {
			return new \WP_Error(
				'not-indexed',
				__( 'Block Catalog index is empty, please index the site first.', 'block-catalog' )
			);
		}

		$slugs = $this->get_tax_query_terms( $blocks );

		if ( empty( $slugs ) ) {
			return array();
		}

		$query_params = array(
			'post_type'      => ! empty( $opts['post_type'] ) ? $opts['post_type'] : \BlockCatalog\Utility\get_supported_post_types(),
			'post_status'    => ! empty( $opts['post_status'] ) ? $opts['post_status'] : 'any',
			'posts_per_page' => ! empty( $opts['posts_per_page'] ) ? $opts['posts_per_page'] : 10,
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => BLOCK_CATALOG_TAXONOMY,
					'field'    => 'slug',
					'terms'    => $slugs,
					'operator' => ! empty( $opts['operator'] ) ? $opts['operator'] : 'IN',
				),
			),
		);

		$query = new \WP_Query( $query_params );
		$posts = $query->posts;

		return $posts;
	}

	/**
	 * Find posts that have a specific block on a multisite network.
	 *
	 * @param int[]                $sites Sites to search.
	 * @param string[]             $blocks Blocks to search for.
	 * @param array<string, mixed> $opts Options for the search.
	 * @return array<int, array<string, mixed>>
	 */
	public function find_on_network( $sites = array(), $blocks = array(), $opts = array() ) {
		$found_posts = array();

		foreach ( $sites as $blog_id ) {
			// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.switch_to_blog_switch_to_blog -- Only queries and updates posts and terms on each site of the network.
			switch_to_blog( $blog_id );

			$found_on_site = $this->find( $blocks, $opts );

			$result = array(
				'blog_id'  => $blog_id,
				'blog_url' => get_site_url( $blog_id ),
				'posts'    => ! is_wp_error( $found_on_site ) ? $found_on_site : array(),
			);

			if ( is_wp_error( $found_on_site ) ) {
				$result['error'] = $found_on_site;
			}

			$found_posts[] = $result;

			restore_current_blog();
		}

		return $found_posts;
	}

	/**
	 * Count posts that have a specific block.
	 *
	 * @param string[]             $blocks Blocks to search for.
	 * @param array<string, mixed> $opts Options for the search.
	 * @return int Total number of posts.
	 */
	public function count( $blocks = array(), $opts = array() ) {
		$slugs = $this->get_tax_query_terms( $blocks );

		if ( empty( $slugs ) ) {
			return 0;
		}

		$query_params = array(
			'post_type'   => ! empty( $opts['post_type'] ) ? $opts['post_type'] : \BlockCatalog\Utility\get_supported_post_types(),
			'post_status' => ! empty( $opts['post_status'] ) ? $opts['post_status'] : 'any',
			'tax_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => BLOCK_CATALOG_TAXONOMY,
					'field'    => 'slug',
					'terms'    => $slugs,
					'operator' => ! empty( $opts['operator'] ) ? $opts['operator'] : 'IN',
				),
			),
		);

		$query = new \WP_Query( $query_params );

		return $query->found_posts;
	}

	/**
	 * Count posts that have a specific block on a multisite network.
	 *
	 * @param int[]                $sites Sites to search.
	 * @param string[]             $blocks Blocks to search for.
	 * @param array<string, mixed> $opts Options for the search.
	 * @return array<int, array<string, mixed>> The blog_id, blog_url and count of each site.
	 */
	public function count_on_network( $sites = array(), $blocks = array(), $opts = array() ) {
		$found_posts = array();

		foreach ( $sites as $blog_id ) {
			// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.switch_to_blog_switch_to_blog -- Only queries and updates posts and terms on each site of the network.
			switch_to_blog( $blog_id );

			$found_on_site = $this->count( $blocks, $opts );
			$found_posts[] = array(
				'blog_id'  => $blog_id,
				'blog_url' => get_site_url( $blog_id ),
				'count'    => $found_on_site,
			);

			restore_current_blog();
		}

		return $found_posts;
	}

	/**
	 * Converts the search query terms like 'core/block' into slugs like 'core-block'.
	 *
	 * @param string[] $args Query terms.
	 * @return string[]
	 */
	public function get_tax_query_terms( $args = array() ) {
		$slugs = array();

		foreach ( $args as $index => $arg ) {
			$slug      = sanitize_title( $arg );
			$slug_term = get_term_by( 'slug', $slug, BLOCK_CATALOG_TAXONOMY );

			/**
			 * Filters the slug term for a block query.
			 *
			 * @param \WP_Term|false $slug_term The term for the slug, or false if there is none.
			 * @param string        $arg       The original argument.
			 * @return mixed False to leave the block out of the query.
			 */
			$slug_term = apply_filters( 'block_catalog_block_query_slug', $slug_term, $arg );

			if ( false !== $slug_term ) {
				$slugs[] = $slug;
			}
		}

		$slugs = array_unique( $slugs );

		return $slugs;
	}

	/**
	 * Checks if the Block Catalog taxonomy is indexed.
	 *
	 * @return bool
	 */
	public function is_indexed() {
		$catalog_terms = wp_count_terms(
			array(
				'taxonomy'   => BLOCK_CATALOG_TAXONOMY,
				'hide_empty' => false,
			)
		);

		return ! empty( $catalog_terms );
	}
}
