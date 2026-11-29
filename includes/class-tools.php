<?php
/**
 * Tool registry and built-in tools.
 *
 * @package SiteLinkMCP
 */

namespace SiteLinkMCP;

defined( 'ABSPATH' ) || exit;

/**
 * Registry of MCP tools.
 *
 * Every tool is an array with:
 * - description  (string)   Shown to the model.
 * - inputSchema  (array)    JSON Schema of the arguments.
 * - callback     (callable) Receives the arguments array, returns JSON-serialisable data
 *                           or throws Tool_Error.
 * - capability   (string)   Capability the current user needs to see/use the tool.
 * - write        (bool)     True if the tool changes data (hidden in read-only mode).
 *
 * Third-party plugins can add tools via the `sitelink_mcp_tools` filter.
 */
class Tools {

	/**
	 * Cached tool definitions.
	 *
	 * @var array|null
	 */
	private $tools = null;

	/**
	 * All registered tools (before settings / capability filtering).
	 *
	 * @return array
	 */
	public function all() {
		if ( null === $this->tools ) {
			/**
			 * Filter the list of MCP tools.
			 *
			 * @param array $tools Tool definitions keyed by tool name.
			 */
			$tools = apply_filters( 'sitelink_mcp_tools', $this->builtin_tools() );

			$this->tools = array();
			foreach ( (array) $tools as $name => $tool ) {
				if ( ! is_array( $tool ) || empty( $tool['callback'] ) || ! is_callable( $tool['callback'] ) ) {
					continue;
				}
				$this->tools[ $name ] = wp_parse_args(
					$tool,
					array(
						'description' => '',
						'inputSchema' => array(
							'type'       => 'object',
							'properties' => new \stdClass(),
						),
						'capability'  => 'read',
						'write'       => false,
					)
				);
			}
		}
		return $this->tools;
	}

	/**
	 * Is the tool enabled by settings and allowed for the current user?
	 *
	 * @param string $name Tool name.
	 * @return bool
	 */
	public function is_available( $name ) {
		$tools = $this->all();
		if ( ! isset( $tools[ $name ] ) ) {
			return false;
		}
		$tool = $tools[ $name ];

		if ( in_array( $name, (array) Settings::get( 'disabled_tools' ), true ) ) {
			return false;
		}
		if ( $tool['write'] && Settings::get( 'read_only' ) ) {
			return false;
		}
		return current_user_can( $tool['capability'] );
	}

	/**
	 * Tool list in MCP format for the current user.
	 *
	 * @return array
	 */
	public function list_for_client() {
		$list = array();
		foreach ( $this->all() as $name => $tool ) {
			if ( ! $this->is_available( $name ) ) {
				continue;
			}
			$list[] = array(
				'name'        => $name,
				'description' => $tool['description'],
				'inputSchema' => $tool['inputSchema'],
				'annotations' => array(
					'readOnlyHint'    => ! $tool['write'],
					'destructiveHint' => ! empty( $tool['destructive'] ),
				),
			);
		}
		return $list;
	}

	/**
	 * Call a tool.
	 *
	 * @param string $name Tool name.
	 * @param array  $args Arguments.
	 * @return mixed
	 * @throws Tool_Error On invalid input or failure.
	 */
	public function call( $name, array $args ) {
		$tool = $this->all()[ $name ];

		$required = isset( $tool['inputSchema']['required'] ) ? (array) $tool['inputSchema']['required'] : array();
		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $args ) || '' === $args[ $key ] || null === $args[ $key ] ) {
				throw new Tool_Error( esc_html( sprintf( 'Missing required argument: %s', $key ) ) );
			}
		}

		$result = call_user_func( $tool['callback'], $args );

		if ( is_wp_error( $result ) ) {
			throw new Tool_Error( esc_html( $result->get_error_message() ) );
		}
		return $result;
	}

	// Built-in tools.

	/**
	 * Built-in tool definitions.
	 *
	 * @return array
	 */
	private function builtin_tools() {
		$paging = array(
			'per_page' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => 100,
				'default'     => 20,
				'description' => 'Items per page (1–100).',
			),
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
		);

		$post_fields = array(
			'title'          => array( 'type' => 'string' ),
			'content'        => array(
				'type'        => 'string',
				'description' => 'Post content (HTML or block markup).',
			),
			'excerpt'        => array( 'type' => 'string' ),
			'status'         => array(
				'type' => 'string',
				'enum' => array( 'draft', 'pending', 'private', 'publish', 'future' ),
			),
			'slug'           => array( 'type' => 'string' ),
			'date'           => array(
				'type'        => 'string',
				'description' => 'Publish date in site time, e.g. 2026-12-01 09:00:00 (needed for status "future").',
			),
			'parent'         => array( 'type' => 'integer' ),
			'featured_media' => array(
				'type'        => 'integer',
				'description' => 'Attachment ID to use as featured image (0 removes it).',
			),
			'terms'          => array(
				'type'                 => 'object',
				'description'          => 'Terms per taxonomy, e.g. {"category": [3], "post_tag": ["news", "wordpress"]}. Replaces existing terms of that taxonomy.',
				'additionalProperties' => array(
					'type'  => 'array',
					'items' => array( 'type' => array( 'integer', 'string' ) ),
				),
			),
		);

		return array(
			'get_site_info'         => array(
				'description' => 'Get basic information about the WordPress site: name, URL, language, timezone, available post types and taxonomies, active theme and the current user.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
				'callback'    => array( $this, 'get_site_info' ),
				'capability'  => 'read',
			),
			'list_posts'            => array(
				'description' => 'List or search posts, pages or any other post type. Returns IDs, titles, status, dates and links.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array_merge(
						array(
							'post_type' => array(
								'type'        => 'string',
								'default'     => 'post',
								'description' => 'Post type slug, or "any" for all public types.',
							),
							'status'    => array(
								'type'        => 'string',
								'default'     => 'any',
								'description' => 'publish, draft, pending, private, future, trash or any.',
							),
							'search'    => array( 'type' => 'string' ),
							'orderby'   => array(
								'type'    => 'string',
								'enum'    => array( 'date', 'modified', 'title', 'menu_order', 'ID' ),
								'default' => 'date',
							),
							'order'     => array(
								'type'    => 'string',
								'enum'    => array( 'ASC', 'DESC' ),
								'default' => 'DESC',
							),
						),
						$paging
					),
				),
				'callback'    => array( $this, 'list_posts' ),
				'capability'  => 'edit_posts',
			),
			'get_post'              => array(
				'description' => 'Get a single post/page by ID including its raw content, excerpt, terms and featured image.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array( 'id' => array( 'type' => 'integer' ) ),
					'required'   => array( 'id' ),
				),
				'callback'    => array( $this, 'get_post' ),
				'capability'  => 'edit_posts',
			),
			'create_post'           => array(
				'description' => 'Create a post, page or other post type. Defaults to status "draft".',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array_merge(
						array(
							'post_type' => array(
								'type'    => 'string',
								'default' => 'post',
							),
						),
						$post_fields
					),
					'required'   => array( 'title' ),
				),
				'callback'    => array( $this, 'create_post' ),
				'capability'  => 'edit_posts',
				'write'       => true,
			),
			'update_post'           => array(
				'description' => 'Update an existing post/page. Only the given fields are changed.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array_merge( array( 'id' => array( 'type' => 'integer' ) ), $post_fields ),
					'required'   => array( 'id' ),
				),
				'callback'    => array( $this, 'update_post' ),
				'capability'  => 'edit_posts',
				'write'       => true,
			),
			'delete_post'           => array(
				'description' => 'Move a post/page to the trash, or delete it permanently with force=true.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'id'    => array( 'type' => 'integer' ),
						'force' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Skip the trash and delete permanently.',
						),
					),
					'required'   => array( 'id' ),
				),
				'callback'    => array( $this, 'delete_post' ),
				'capability'  => 'delete_posts',
				'write'       => true,
				'destructive' => true,
			),
			'list_terms'            => array(
				'description' => 'List terms of a taxonomy (categories, tags, custom taxonomies).',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array_merge(
						array(
							'taxonomy' => array(
								'type'    => 'string',
								'default' => 'category',
							),
							'search'   => array( 'type' => 'string' ),
						),
						$paging
					),
				),
				'callback'    => array( $this, 'list_terms' ),
				'capability'  => 'edit_posts',
			),
			'create_term'           => array(
				'description' => 'Create a term (e.g. a category or tag).',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'taxonomy'    => array(
							'type'    => 'string',
							'default' => 'category',
						),
						'name'        => array( 'type' => 'string' ),
						'slug'        => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
						'parent'      => array( 'type' => 'integer' ),
					),
					'required'   => array( 'name' ),
				),
				'callback'    => array( $this, 'create_term' ),
				'capability'  => 'edit_posts',
				'write'       => true,
			),
			'list_media'            => array(
				'description' => 'List or search the media library.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array_merge(
						array(
							'search'    => array( 'type' => 'string' ),
							'mime_type' => array(
								'type'        => 'string',
								'description' => 'e.g. image, image/webp, application/pdf',
							),
						),
						$paging
					),
				),
				'callback'    => array( $this, 'list_media' ),
				'capability'  => 'upload_files',
			),
			'upload_media_from_url' => array(
				'description' => 'Download a file from a public URL into the media library.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'url'      => array(
							'type'   => 'string',
							'format' => 'uri',
						),
						'title'    => array( 'type' => 'string' ),
						'alt_text' => array( 'type' => 'string' ),
						'caption'  => array( 'type' => 'string' ),
						'post_id'  => array(
							'type'        => 'integer',
							'description' => 'Attach the file to this post.',
						),
					),
					'required'   => array( 'url' ),
				),
				'callback'    => array( $this, 'upload_media_from_url' ),
				'capability'  => 'upload_files',
				'write'       => true,
			),
			'update_media'          => array(
				'description' => 'Update title, alt text, caption or description of a media item.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'id'          => array( 'type' => 'integer' ),
						'title'       => array( 'type' => 'string' ),
						'alt_text'    => array( 'type' => 'string' ),
						'caption'     => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
					),
					'required'   => array( 'id' ),
				),
				'callback'    => array( $this, 'update_media' ),
				'capability'  => 'upload_files',
				'write'       => true,
			),
			'list_users'            => array(
				'description' => 'List users with their IDs, display names and roles (no e-mail addresses).',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array_merge(
						array(
							'role'   => array( 'type' => 'string' ),
							'search' => array( 'type' => 'string' ),
						),
						$paging
					),
				),
				'callback'    => array( $this, 'list_users' ),
				'capability'  => 'list_users',
			),
			'list_plugins'          => array(
				'description' => 'List installed plugins with version and active status.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
				'callback'    => array( $this, 'list_plugins' ),
				'capability'  => 'activate_plugins',
			),
		);
	}

	/**
	 * Tool: get_site_info.
	 *
	 * @return array
	 */
	public function get_site_info() {
		$post_types = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
			if ( ! current_user_can( $type->cap->edit_posts ) ) {
				continue;
			}
			$post_types[] = array(
				'slug'         => $type->name,
				'label'        => $type->label,
				'hierarchical' => (bool) $type->hierarchical,
				'taxonomies'   => get_object_taxonomies( $type->name ),
			);
		}

		$taxonomies = array();
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $tax ) {
			$taxonomies[] = array(
				'slug'         => $tax->name,
				'label'        => $tax->label,
				'hierarchical' => (bool) $tax->hierarchical,
				'object_types' => $tax->object_type,
			);
		}

		$user  = wp_get_current_user();
		$theme = wp_get_theme();

		return array(
			'name'              => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'description'       => wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ),
			'url'               => home_url( '/' ),
			'admin_url'         => admin_url(),
			'language'          => get_locale(),
			'timezone'          => wp_timezone_string(),
			'wordpress_version' => get_bloginfo( 'version' ),
			'theme'             => array(
				'name'    => $theme->get( 'Name' ),
				'version' => $theme->get( 'Version' ),
			),
			'post_types'        => $post_types,
			'taxonomies'        => $taxonomies,
			'current_user'      => array(
				'id'           => $user->ID,
				'display_name' => $user->display_name,
				'roles'        => array_values( $user->roles ),
			),
		);
	}

	/**
	 * Tool: list_posts.
	 *
	 * @param array $args Arguments.
	 * @return array
	 * @throws Tool_Error On invalid post type.
	 */
	public function list_posts( array $args ) {
		$post_type = isset( $args['post_type'] ) ? sanitize_key( $args['post_type'] ) : 'post';
		if ( 'any' !== $post_type ) {
			$this->require_post_type( $post_type );
		}

		$status                  = isset( $args['status'] ) ? sanitize_key( $args['status'] ) : 'any';
		$orderby                 = isset( $args['orderby'] ) && in_array( $args['orderby'], array( 'date', 'modified', 'title', 'menu_order', 'ID' ), true ) ? $args['orderby'] : 'date';
		$order                   = isset( $args['order'] ) && 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		list( $per_page, $page ) = $this->paging( $args );

		$query = new \WP_Query(
			array(
				'post_type'           => $post_type,
				'post_status'         => $status,
				's'                   => isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '',
				'orderby'             => $orderby,
				'order'               => $order,
				'posts_per_page'      => $per_page,
				'paged'               => $page,
				'perm'                => 'readable',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => false,
			)
		);

		$items = array();
		foreach ( $query->posts as $post ) {
			if ( ! current_user_can( 'read_post', $post->ID ) ) {
				continue;
			}
			$items[] = array(
				'id'       => $post->ID,
				'type'     => $post->post_type,
				'title'    => get_the_title( $post ),
				'status'   => $post->post_status,
				'date'     => $post->post_date,
				'modified' => $post->post_modified,
				'link'     => get_permalink( $post ),
				'excerpt'  => wp_trim_words( wp_strip_all_tags( $post->post_excerpt ? $post->post_excerpt : $post->post_content ), 30 ),
			);
		}

		return array(
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'page'        => $page,
			'items'       => $items,
		);
	}

	/**
	 * Tool: get_post.
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	public function get_post( array $args ) {
		$post = $this->require_post( $args['id'], 'edit_post' );
		return $this->format_post( $post );
	}

	/**
	 * Tool: create_post.
	 *
	 * @param array $args Arguments.
	 * @return array
	 * @throws Tool_Error On failure.
	 */
	public function create_post( array $args ) {
		$post_type = isset( $args['post_type'] ) ? sanitize_key( $args['post_type'] ) : 'post';
		$type      = $this->require_post_type( $post_type );

		if ( ! current_user_can( $type->cap->create_posts ) ) {
			throw new Tool_Error( esc_html( sprintf( 'You are not allowed to create items of type "%s".', $post_type ) ) );
		}

		$data              = $this->post_data_from_args( $args, $type );
		$data['post_type'] = $post_type;
		if ( empty( $data['post_status'] ) ) {
			$data['post_status'] = 'draft';
		}

		$id = wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $id ) ) {
			throw new Tool_Error( esc_html( $id->get_error_message() ) );
		}

		$this->apply_extras( $id, $args );
		return $this->format_post( get_post( $id ) );
	}

	/**
	 * Tool: update_post.
	 *
	 * @param array $args Arguments.
	 * @return array
	 * @throws Tool_Error On failure.
	 */
	public function update_post( array $args ) {
		$post = $this->require_post( $args['id'], 'edit_post' );
		$type = get_post_type_object( $post->post_type );

		$data       = $this->post_data_from_args( $args, $type );
		$data['ID'] = $post->ID;

		$result = wp_update_post( wp_slash( $data ), true );
		if ( is_wp_error( $result ) ) {
			throw new Tool_Error( esc_html( $result->get_error_message() ) );
		}

		$this->apply_extras( $post->ID, $args );
		return $this->format_post( get_post( $post->ID ) );
	}

	/**
	 * Tool: delete_post.
	 *
	 * @param array $args Arguments.
	 * @return array
	 * @throws Tool_Error On failure.
	 */
	public function delete_post( array $args ) {
		$post  = $this->require_post( $args['id'], 'delete_post' );
		$force = ! empty( $args['force'] );

		$result = $force ? wp_delete_post( $post->ID, true ) : wp_trash_post( $post->ID );
		if ( ! $result ) {
			throw new Tool_Error( esc_html( 'The post could not be deleted.' ) );
		}

		return array(
			'id'      => $post->ID,
			'deleted' => $force,
			'trashed' => ! $force,
		);
	}

	/**
	 * Tool: list_terms.
	 *
	 * @param array $args Arguments.
	 * @return array
	 * @throws Tool_Error On failure.
	 */
	public function list_terms( array $args ) {
		$taxonomy                = isset( $args['taxonomy'] ) ? sanitize_key( $args['taxonomy'] ) : 'category';
		$tax                     = $this->require_taxonomy( $taxonomy );
		list( $per_page, $page ) = $this->paging( $args );

		$query = array(
			'taxonomy'   => $tax->name,
			'hide_empty' => false,
			'search'     => isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '',
		);

		$total = (int) wp_count_terms( $query );
		$terms = get_terms(
			array_merge(
				$query,
				array(
					'number' => $per_page,
					'offset' => ( $page - 1 ) * $per_page,
				)
			)
		);
		if ( is_wp_error( $terms ) ) {
			throw new Tool_Error( esc_html( $terms->get_error_message() ) );
		}

		return array(
			'total' => $total,
			'page'  => $page,
			'items' => array_map( array( $this, 'format_term' ), $terms ),
		);
	}

	/**
	 * Tool: create_term.
	 *
	 * @param array $args Arguments.
	 * @return array
	 * @throws Tool_Error On failure.
	 */
	public function create_term( array $args ) {
		$taxonomy = isset( $args['taxonomy'] ) ? sanitize_key( $args['taxonomy'] ) : 'category';
		$tax      = $this->require_taxonomy( $taxonomy );

		if ( ! current_user_can( $tax->cap->edit_terms ) ) {
			throw new Tool_Error( esc_html( sprintf( 'You are not allowed to create terms in "%s".', $taxonomy ) ) );
		}

		$result = wp_insert_term(
			sanitize_text_field( $args['name'] ),
			$tax->name,
			array(
				'slug'        => isset( $args['slug'] ) ? sanitize_title( $args['slug'] ) : '',
				'description' => isset( $args['description'] ) ? wp_kses_post( $args['description'] ) : '',
				'parent'      => isset( $args['parent'] ) ? absint( $args['parent'] ) : 0,
			)
		);
		if ( is_wp_error( $result ) ) {
			throw new Tool_Error( esc_html( $result->get_error_message() ) );
		}

		return $this->format_term( get_term( $result['term_id'], $tax->name ) );
	}

	/**
	 * Tool: list_media.
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	public function list_media( array $args ) {
		list( $per_page, $page ) = $this->paging( $args );

		$query = new \WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => isset( $args['mime_type'] ) ? sanitize_text_field( $args['mime_type'] ) : '',
				's'              => isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		return array(
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'page'        => $page,
			'items'       => array_map( array( $this, 'format_media' ), $query->posts ),
		);
	}

	/**
	 * Tool: upload_media_from_url.
	 *
	 * @param array $args Arguments.
	 * @return array
	 * @throws Tool_Error On failure.
	 */
	public function upload_media_from_url( array $args ) {
		$url = esc_url_raw( $args['url'], array( 'http', 'https' ) );
		if ( ! $url ) {
			throw new Tool_Error( esc_html( 'Only http(s) URLs are allowed.' ) );
		}

		$post_id = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		if ( $post_id ) {
			$this->require_post( $post_id, 'edit_post' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// download_url() uses wp_safe_remote_get(), which blocks local/private addresses.
		$tmp = download_url( $url, 60 );
		if ( is_wp_error( $tmp ) ) {
			throw new Tool_Error( esc_html( $tmp->get_error_message() ) );
		}

		$path     = (string) wp_parse_url( $url, PHP_URL_PATH );
		$filename = sanitize_file_name( wp_basename( $path ) );
		if ( '' === $filename || false === strpos( $filename, '.' ) ) {
			$filename = 'upload-' . time();
		}

		$file = array(
			'name'     => $filename,
			'tmp_name' => $tmp,
		);

		$id = media_handle_sideload( $file, $post_id, isset( $args['title'] ) ? sanitize_text_field( $args['title'] ) : null );
		if ( is_wp_error( $id ) ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			throw new Tool_Error( esc_html( $id->get_error_message() ) );
		}

		$this->update_media_fields( $id, $args );
		return $this->format_media( get_post( $id ) );
	}

	/**
	 * Tool: update_media.
	 *
	 * @param array $args Arguments.
	 * @return array
	 * @throws Tool_Error On failure.
	 */
	public function update_media( array $args ) {
		$post = $this->require_post( $args['id'], 'edit_post' );
		if ( 'attachment' !== $post->post_type ) {
			throw new Tool_Error( esc_html( 'This ID is not a media item.' ) );
		}

		$this->update_media_fields( $post->ID, $args );
		return $this->format_media( get_post( $post->ID ) );
	}

	/**
	 * Tool: list_users.
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	public function list_users( array $args ) {
		list( $per_page, $page ) = $this->paging( $args );

		$query_args = array(
			'number'      => $per_page,
			'paged'       => $page,
			'count_total' => true,
			'fields'      => 'all',
		);
		if ( ! empty( $args['role'] ) ) {
			$query_args['role'] = sanitize_key( $args['role'] );
		}
		if ( ! empty( $args['search'] ) ) {
			$query_args['search']         = '*' . sanitize_text_field( $args['search'] ) . '*';
			$query_args['search_columns'] = array( 'user_login', 'display_name', 'user_nicename' );
		}

		$query = new \WP_User_Query( $query_args );
		$items = array();
		foreach ( $query->get_results() as $user ) {
			$items[] = array(
				'id'           => $user->ID,
				'login'        => $user->user_login,
				'display_name' => $user->display_name,
				'roles'        => array_values( $user->roles ),
			);
		}

		return array(
			'total' => (int) $query->get_total(),
			'page'  => $page,
			'items' => $items,
		);
	}

	/**
	 * Tool: list_plugins.
	 *
	 * @return array
	 */
	public function list_plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$items = array();
		foreach ( get_plugins() as $file => $plugin ) {
			$items[] = array(
				'file'    => $file,
				'name'    => $plugin['Name'],
				'version' => $plugin['Version'],
				'active'  => is_plugin_active( $file ),
			);
		}
		return array( 'items' => $items );
	}

	// Helpers.

	/**
	 * Paging arguments.
	 *
	 * @param array $args Arguments.
	 * @return int[] [per_page, page]
	 */
	private function paging( array $args ) {
		$per_page = isset( $args['per_page'] ) ? (int) $args['per_page'] : 20;
		$page     = isset( $args['page'] ) ? (int) $args['page'] : 1;
		return array( max( 1, min( 100, $per_page ) ), max( 1, $page ) );
	}

	/**
	 * Get a post type object the user may edit.
	 *
	 * @param string $post_type Slug.
	 * @return \WP_Post_Type
	 * @throws Tool_Error If missing or not allowed.
	 */
	private function require_post_type( $post_type ) {
		$type = get_post_type_object( $post_type );
		if ( ! $type || ! $type->show_ui ) {
			throw new Tool_Error( esc_html( sprintf( 'Unknown post type "%s". Call get_site_info to see available types.', $post_type ) ) );
		}
		if ( ! current_user_can( $type->cap->edit_posts ) ) {
			throw new Tool_Error( esc_html( sprintf( 'You are not allowed to edit items of type "%s".', $post_type ) ) );
		}
		return $type;
	}

	/**
	 * Get a taxonomy object.
	 *
	 * @param string $taxonomy Slug.
	 * @return \WP_Taxonomy
	 * @throws Tool_Error If missing.
	 */
	private function require_taxonomy( $taxonomy ) {
		$tax = get_taxonomy( $taxonomy );
		if ( ! $tax || ! $tax->show_ui ) {
			throw new Tool_Error( esc_html( sprintf( 'Unknown taxonomy "%s". Call get_site_info to see available taxonomies.', $taxonomy ) ) );
		}
		return $tax;
	}

	/**
	 * Get a post the user has the given meta capability for.
	 *
	 * @param mixed  $id  Post ID.
	 * @param string $cap Meta capability (edit_post, delete_post, read_post).
	 * @return \WP_Post
	 * @throws Tool_Error If missing or not allowed.
	 */
	private function require_post( $id, $cap ) {
		$post = get_post( absint( $id ) );
		if ( ! $post ) {
			throw new Tool_Error( esc_html( sprintf( 'No item with ID %d.', absint( $id ) ) ) );
		}
		if ( ! current_user_can( $cap, $post->ID ) ) {
			throw new Tool_Error( esc_html( sprintf( 'You are not allowed to access item %d.', $post->ID ) ) );
		}
		return $post;
	}

	/**
	 * Map tool arguments to wp_insert_post() fields.
	 *
	 * @param array         $args Arguments.
	 * @param \WP_Post_Type $type Post type.
	 * @return array
	 * @throws Tool_Error If publishing is not allowed.
	 */
	private function post_data_from_args( array $args, $type ) {
		$map  = array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
			'slug'    => 'post_name',
			'parent'  => 'post_parent',
			'date'    => 'post_date',
		);
		$data = array();
		foreach ( $map as $arg => $field ) {
			if ( array_key_exists( $arg, $args ) ) {
				$data[ $field ] = $args[ $arg ];
			}
		}
		if ( isset( $data['post_parent'] ) ) {
			$data['post_parent'] = absint( $data['post_parent'] );
		}
		if ( isset( $data['post_name'] ) ) {
			$data['post_name'] = sanitize_title( $data['post_name'] );
		}

		if ( isset( $args['status'] ) ) {
			$status = sanitize_key( $args['status'] );
			if ( ! in_array( $status, array( 'draft', 'pending', 'private', 'publish', 'future' ), true ) ) {
				throw new Tool_Error( esc_html( sprintf( 'Invalid status "%s".', $status ) ) );
			}
			if ( in_array( $status, array( 'publish', 'future', 'private' ), true ) && ! current_user_can( $type->cap->publish_posts ) ) {
				throw new Tool_Error( esc_html( 'You are not allowed to publish. Use status "draft" or "pending".' ) );
			}
			$data['post_status'] = $status;
		}

		return $data;
	}

	/**
	 * Apply terms and featured image after saving.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $args    Arguments.
	 * @throws Tool_Error On failure.
	 */
	private function apply_extras( $post_id, array $args ) {
		if ( isset( $args['terms'] ) && is_array( $args['terms'] ) ) {
			foreach ( $args['terms'] as $taxonomy => $terms ) {
				$tax = $this->require_taxonomy( sanitize_key( $taxonomy ) );
				if ( ! is_object_in_taxonomy( get_post_type( $post_id ), $tax->name ) ) {
					throw new Tool_Error( esc_html( sprintf( 'Taxonomy "%s" is not used by this post type.', $tax->name ) ) );
				}
				if ( ! current_user_can( $tax->cap->assign_terms ) ) {
					throw new Tool_Error( esc_html( sprintf( 'You are not allowed to assign terms of "%s".', $tax->name ) ) );
				}
				$terms  = array_map(
					static function ( $term ) {
						return is_numeric( $term ) ? (int) $term : sanitize_text_field( $term );
					},
					(array) $terms
				);
				$result = wp_set_object_terms( $post_id, $terms, $tax->name );
				if ( is_wp_error( $result ) ) {
					throw new Tool_Error( esc_html( $result->get_error_message() ) );
				}
			}
		}

		if ( array_key_exists( 'featured_media', $args ) ) {
			$media_id = absint( $args['featured_media'] );
			if ( 0 === $media_id ) {
				delete_post_thumbnail( $post_id );
			} elseif ( 'attachment' === get_post_type( $media_id ) ) {
				set_post_thumbnail( $post_id, $media_id );
			} else {
				throw new Tool_Error( esc_html( sprintf( 'Media item %d does not exist.', $media_id ) ) );
			}
		}
	}

	/**
	 * Update attachment fields.
	 *
	 * @param int   $id   Attachment ID.
	 * @param array $args Arguments.
	 */
	private function update_media_fields( $id, array $args ) {
		$data = array( 'ID' => $id );
		if ( isset( $args['title'] ) ) {
			$data['post_title'] = sanitize_text_field( $args['title'] );
		}
		if ( isset( $args['caption'] ) ) {
			$data['post_excerpt'] = wp_kses_post( $args['caption'] );
		}
		if ( isset( $args['description'] ) ) {
			$data['post_content'] = wp_kses_post( $args['description'] );
		}
		if ( count( $data ) > 1 ) {
			wp_update_post( wp_slash( $data ) );
		}
		if ( isset( $args['alt_text'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $args['alt_text'] ) );
		}
	}

	/**
	 * Format a post for output.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	private function format_post( $post ) {
		$terms = array();
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$assigned = wp_get_object_terms( $post->ID, $taxonomy );
			if ( ! is_wp_error( $assigned ) && $assigned ) {
				$terms[ $taxonomy ] = array_map( array( $this, 'format_term' ), $assigned );
			}
		}

		return array(
			'id'             => $post->ID,
			'type'           => $post->post_type,
			'title'          => $post->post_title,
			'slug'           => $post->post_name,
			'status'         => $post->post_status,
			'date'           => $post->post_date,
			'modified'       => $post->post_modified,
			'author'         => (int) $post->post_author,
			'parent'         => (int) $post->post_parent,
			'link'           => get_permalink( $post ),
			'excerpt'        => $post->post_excerpt,
			'content'        => $post->post_content,
			'featured_media' => (int) get_post_thumbnail_id( $post ),
			'terms'          => $terms,
		);
	}

	/**
	 * Format a term for output.
	 *
	 * @param \WP_Term $term Term.
	 * @return array
	 */
	private function format_term( $term ) {
		return array(
			'id'          => $term->term_id,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'taxonomy'    => $term->taxonomy,
			'parent'      => $term->parent,
			'count'       => $term->count,
			'description' => $term->description,
		);
	}

	/**
	 * Format an attachment for output.
	 *
	 * @param \WP_Post $post Attachment.
	 * @return array
	 */
	private function format_media( $post ) {
		return array(
			'id'        => $post->ID,
			'title'     => $post->post_title,
			'url'       => wp_get_attachment_url( $post->ID ),
			'mime_type' => $post->post_mime_type,
			'alt_text'  => (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
			'caption'   => $post->post_excerpt,
			'date'      => $post->post_date,
			'attached'  => (int) $post->post_parent,
		);
	}
}
