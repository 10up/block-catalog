<?php
/**
 * RESTSupport
 *
 * @package BlockCatalog
 */

namespace BlockCatalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * RESTSupport adds custom endpoints for managing the block-catalog.
 */
class RESTSupport {

	/**
	 * Registers with WordPress REST api.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_endpoints' ) );
	}

	/**
	 * Always register this endpoint since we are behind REST api init.
	 *
	 * @return bool
	 */
	public function can_register() {
		return true;
	}

	/**
	 * Registes the REST endpoint with WP.
	 *
	 * @return void
	 */
	public function register_endpoints() {
		register_rest_route(
			'block-catalog/v1',
			'/posts/',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'get_posts' ),
				'permission_callback' => function () {
					// phpcs:ignore WordPress.WP.Capabilities.Undetermined -- The capability comes from get_required_capability() (filter block_catalog_capability, default manage_categories).
					return current_user_can( \BlockCatalog\Utility\get_required_capability() );
				},
				'args'                => array(
					'post_types' => array(
						'required'          => false,
						'type'              => 'array',
						'validate_callback' => array( $this, 'validate_post_types' ),
					),
				),
			)
		);

		register_rest_route(
			'block-catalog/v1',
			'/index/',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'index' ),
				'permission_callback' => function () {
					// phpcs:ignore WordPress.WP.Capabilities.Undetermined -- The capability comes from get_required_capability() (filter block_catalog_capability, default manage_categories).
					return current_user_can( \BlockCatalog\Utility\get_required_capability() );
				},
				'args'                => array(
					'post_ids' => array(
						'required'          => true,
						'type'              => 'array',
						'validate_callback' => array( $this, 'validate_post_ids' ),
					),
				),
			)
		);

		register_rest_route(
			'block-catalog/v1',
			'/terms/',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'get_terms' ),
				'permission_callback' => function () {
					// phpcs:ignore WordPress.WP.Capabilities.Undetermined -- The capability comes from get_required_capability() (filter block_catalog_capability, default manage_categories).
					return current_user_can( \BlockCatalog\Utility\get_required_capability() );
				},
			)
		);

		register_rest_route(
			'block-catalog/v1',
			'/delete-index/',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'delete_index' ),
				'permission_callback' => function () {
					// phpcs:ignore WordPress.WP.Capabilities.Undetermined -- The capability comes from get_required_capability() (filter block_catalog_capability, default manage_categories).
					return current_user_can( \BlockCatalog\Utility\get_required_capability() );
				},
			)
		);
	}

	/**
	 * Returns the list of block catalog terms
	 *
	 * @return array<string, mixed>
	 */
	public function get_terms() {
		$term_opts = array(
			'taxonomy'   => BLOCK_CATALOG_TAXONOMY,
			'hide_empty' => false,
		);

		$terms = get_terms( $term_opts );

		if ( empty( $terms ) ) {
			return array( 'terms' => array() );
		}

		$output = array();

		foreach ( $terms as $term ) {
			$output[] = array(
				'id'    => intval( $term->term_id ),
				'slug'  => $term->slug,
				'name'  => $term->name,
				'count' => $term->count,
			);
		}

		return array( 'terms' => $output );
	}

	/**
	 * Deletes the Block catalog index.
	 *
	 * @return array<string, int>
	 */
	public function delete_index() {
		\BlockCatalog\Utility\start_bulk_operation();

		$updated = 0;
		$errors  = 0;
		$builder = new CatalogBuilder();

		$result  = $builder->delete_index( array( 'bulk' => true ) );
		$updated = $result['removed'];
		$errors  = $result['errors'];

		\BlockCatalog\Utility\stop_bulk_operation();

		return array(
			'removed' => $updated,
			'errors'  => $errors,
		);
	}

	/**
	 * Returns the list of post ids to be indexed.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return array<string, mixed>
	 */
	public function get_posts( $request ) {
		\BlockCatalog\Utility\start_bulk_operation();

		$query_params                   = $this->get_posts_to_index_query( $request );
		$query_params['posts_per_page'] = 1;

		$count_query = new \WP_Query( $query_params );
		$total       = $count_query->found_posts;

		/**
		 * Filters the number of posts fetched in the paginated ids query.
		 *
		 * @param int $page_size The page size
		 * @return int The new page size
		 */
		$page_size   = apply_filters( 'block_catalog_posts_to_index_page_size', 500 );
		$total_pages = ceil( $total / $page_size );

		$query_params['posts_per_page'] = $page_size; // phpcs:ignore

		if ( empty( $total ) ) {
			return array( 'posts' => array() );
		}

		$results = array();

		for ( $i = 0; $i < $total_pages; $i++ ) {
			$query_params['paged'] = $i + 1;

			$query = new \WP_Query( $query_params );
			$posts = $query->posts;

			if ( ! empty( $posts ) ) {
				$results = array_merge( $results, $posts );
			}

			\BlockCatalog\Utility\clear_caches();
		}

		\BlockCatalog\Utility\stop_bulk_operation();

		return array( 'posts' => $results );
	}

	/**
	 * Returns the WP Query params used to fetch the posts to index.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return array<string, mixed>
	 */
	public function get_posts_to_index_query( $request ) {
		$post_types = $request->get_param( 'post_types' );

		if ( empty( $post_types ) ) {
			$post_types = \BlockCatalog\Utility\get_supported_post_types();
		}

		$query_params = array(
			'post_type'   => $post_types,
			'post_status' => 'any',
			'fields'      => 'ids',
		);

		/**
		 * Filters the query params used to lookup the posts to index.
		 *
		 * @param array       $query_params The query params
		 * @param \WP_REST_Request $request The rest request object
		 * @return array The new query params
		 */
		return apply_filters( 'block_catalog_posts_to_index_query_params', $query_params, $request );
	}

	/**
	 * Indexes the blocks in the specified posts.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return array<string, int> The updated and errors counts.
	 */
	public function index( $request ) {
		\BlockCatalog\Utility\start_bulk_operation();

		$post_ids = $request->get_param( 'post_ids' );
		$updated  = 0;
		$errors   = 0;
		$builder  = new CatalogBuilder();

		foreach ( $post_ids as $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				++$errors;
				continue;
			}

			$result = $builder->catalog( $post_id );

			\BlockCatalog\Utility\clear_caches();

			if ( is_wp_error( $result ) ) {
				++$errors;
			} else {
				$updated += count( $result );
			}
		}

		\BlockCatalog\Utility\stop_bulk_operation();

		return array(
			'updated' => $updated,
			'errors'  => $errors,
		);
	}

	/**
	 * Verifies the post type argument matches the supported list.
	 *
	 * @param string[] $post_types The post types list.
	 * @return bool
	 */
	public function validate_post_types( $post_types ) {
		$supported = \BlockCatalog\Utility\get_supported_post_types();

		if ( empty( $post_types ) ) {
			return true;
		}

		foreach ( $post_types as $post_type ) {
			if ( ! in_array( $post_type, $supported, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Validates the specified post ids.
	 *
	 * @param int[] $post_ids The post ids to validate.
	 * @return bool
	 */
	public function validate_post_ids( $post_ids ) {
		if ( empty( $post_ids ) ) {
			return true;
		}

		$post_ids = array_map( 'intval', $post_ids );
		$post_ids = array_filter( $post_ids );

		return ! empty( $post_ids );
	}
}
