<?php
/**
 * Template MCP abilities for Elementor.
 *
 * Registers 2 tools for saving and applying Elementor templates.
 *
 * @package EMCP_Tools
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the template abilities.
 *
 * @since 1.0.0
 */
class EMCP_Tools_Template_Abilities {

	/**
	 * @var EMCP_Tools_Data
	 */
	private $data;

	/**
	 * @var EMCP_Tools_Element_Factory
	 */
	private $factory;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param EMCP_Tools_Data            $data    The data access layer.
	 * @param EMCP_Tools_Element_Factory $factory The element factory.
	 */
	public function __construct( EMCP_Tools_Data $data, EMCP_Tools_Element_Factory $factory ) {
		$this->data    = $data;
		$this->factory = $factory;
	}

	/**
	 * Returns the ability names registered by this class.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		$names = array(
			'emcp-tools/save-as-template',
			'emcp-tools/apply-template',
		);

		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$names[] = 'emcp-tools/create-elementor-theme-template';
			$names[] = 'emcp-tools/set-elementor-template-conditions';
			$names[] = 'emcp-tools/list-dynamic-tags';
			$names[] = 'emcp-tools/set-dynamic-tag';
			$names[] = 'emcp-tools/create-popup';
			$names[] = 'emcp-tools/set-popup-settings';
		}

		return $names;
	}

	/**
	 * Registers all template abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_save_as_template();
		$this->register_apply_template();

		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$this->register_create_theme_template();
			$this->register_set_template_conditions();
			$this->register_list_dynamic_tags();
			$this->register_set_dynamic_tag();
			$this->register_create_popup();
			$this->register_set_popup_settings();
		}
	}

	/**
	 * Permission check for template operations.
	 *
	 * @since 1.0.0
	 *
	 * @param array|null $input The input data.
	 * @return bool
	 */
	public function check_edit_permission( $input = null ): bool {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return false;
		}

		$post_id = absint( $input['post_id'] ?? 0 );
		if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Sitewide Elementor output is reserved for users who can edit theme options.
	 *
	 * @param array|null $input The input data.
	 * @return bool
	 */
	public function check_sitewide_template_permission( $input = null ): bool {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return false;
		}

		$post_id = absint( $input['post_id'] ?? 0 );
		return ! $post_id || current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Repeat the sitewide capability check inside an execute callback.
	 *
	 * @param int $post_id Optional target post.
	 * @return true|WP_Error
	 */
	private function authorize_sitewide_template( int $post_id = 0 ) {
		if ( ! $this->check_sitewide_template_permission( $post_id ? array( 'post_id' => $post_id ) : array() ) ) {
			return new \WP_Error( 'cannot_manage_theme_templates', __( 'You do not have permission to manage sitewide templates.', 'emcp-tools' ) );
		}
		return true;
	}

	// -------------------------------------------------------------------------
	// save-as-template
	// -------------------------------------------------------------------------

	private function register_save_as_template(): void {
		emcp_tools_register_ability(
			'emcp-tools/save-as-template',
			array(
				'label'               => __( 'Save As Template', 'emcp-tools' ),
				'description'         => __( 'Saves a page or a specific element as a reusable Elementor template.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_save_as_template' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'       => array(
							'type'        => 'integer',
							'description' => __( 'The source post/page ID.', 'emcp-tools' ),
						),
						'element_id'    => array(
							'type'        => 'string',
							'description' => __( 'Specific element ID to save. Omit to save the entire page.', 'emcp-tools' ),
						),
						'title'         => array(
							'type'        => 'string',
							'description' => __( 'Template title.', 'emcp-tools' ),
						),
						'template_type' => array(
							'type'        => 'string',
							'enum'        => array( 'page', 'section', 'container' ),
							'description' => __( 'Template type. Default: page.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'post_id', 'title' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'template_id' => array( 'type' => 'integer' ),
						'title'       => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Executes the save-as-template ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input The input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_save_as_template( $input ) {
		$post_id       = absint( $input['post_id'] ?? 0 );
		$element_id    = sanitize_text_field( $input['element_id'] ?? '' );
		$title         = sanitize_text_field( $input['title'] ?? '' );
		$template_type = sanitize_key( $input['template_type'] ?? 'page' );

		if ( ! $post_id || empty( $title ) ) {
			return new \WP_Error( 'missing_params', __( 'post_id and title are required.', 'emcp-tools' ) );
		}

		$page_data = $this->data->get_page_data( $post_id );

		if ( is_wp_error( $page_data ) ) {
			return $page_data;
		}

		// Get the elements to save.
		if ( ! empty( $element_id ) ) {
			$element = $this->data->find_element_by_id( $page_data, $element_id );
			if ( null === $element ) {
				return new \WP_Error( 'element_not_found', __( 'Element not found.', 'emcp-tools' ) );
			}
			$elements_data = array( $element );
		} else {
			$elements_data = $page_data;
		}

		// Create the template post in Elementor's library CPT.
		$template_id = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_status' => 'publish',
				'post_type'   => 'elementor_library',
				'meta_input'  => array(
					'_elementor_edit_mode'     => 'builder',
					'_elementor_template_type' => $template_type,
				),
			),
			true
		);

		if ( is_wp_error( $template_id ) ) {
			return $template_id;
		}

		// Set the template type taxonomy.
		wp_set_object_terms( $template_id, $template_type, 'elementor_library_type' );

		// Save the element data to the template.
		$save_result = $this->data->save_page_data( $template_id, $elements_data );

		if ( is_wp_error( $save_result ) ) {
			return $save_result;
		}

		return array(
			'template_id' => $template_id,
			'title'       => $title,
		);
	}

	// -------------------------------------------------------------------------
	// apply-template
	// -------------------------------------------------------------------------

	private function register_apply_template(): void {
		emcp_tools_register_ability(
			'emcp-tools/apply-template',
			array(
				'label'               => __( 'Apply Template', 'emcp-tools' ),
				'description'         => __( 'Applies a saved Elementor template to a page at a given position, inserting its elements with fresh IDs.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_apply_template' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'     => array(
							'type'        => 'integer',
							'description' => __( 'The target post/page ID.', 'emcp-tools' ),
						),
						'template_id' => array(
							'type'        => 'integer',
							'description' => __( 'The template post ID to apply.', 'emcp-tools' ),
						),
						'parent_id'   => array(
							'type'        => 'string',
							'description' => __( 'Parent container ID. Empty for top-level.', 'emcp-tools' ),
						),
						'position'    => array(
							'type'        => 'integer',
							'description' => __( 'Insert position. -1 = append.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'post_id', 'template_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'        => array( 'type' => 'boolean' ),
						'elements_added' => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Executes the apply-template ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input The input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_apply_template( $input ) {
		$post_id     = absint( $input['post_id'] ?? 0 );
		$template_id = absint( $input['template_id'] ?? 0 );
		$parent_id   = sanitize_text_field( $input['parent_id'] ?? '' );
		$position    = intval( $input['position'] ?? -1 );

		if ( ! $post_id || ! $template_id ) {
			return new \WP_Error( 'missing_params', __( 'post_id and template_id are required.', 'emcp-tools' ) );
		}

		// The shared checks cover post_id only; the source may be another user's private page.
		if ( false === EMCP_Tools_Post_Read_Access::can_read( $template_id ) ) {
			return new \WP_Error( 'cannot_read_post', __( 'You are not allowed to read this template.', 'emcp-tools' ), array( 'status' => 403 ) );
		}

		// Get the template elements.
		$template_data = $this->data->get_page_data( $template_id );

		if ( is_wp_error( $template_data ) ) {
			return $template_data;
		}

		if ( empty( $template_data ) ) {
			return new \WP_Error( 'empty_template', __( 'Template has no elements.', 'emcp-tools' ) );
		}

		// Get the target page data.
		$page_data = $this->data->get_page_data( $post_id );

		if ( is_wp_error( $page_data ) ) {
			return $page_data;
		}

		// Reassign IDs to prevent collisions.
		$template_data = $this->data->reassign_ids( $template_data );
		$count         = $this->data->count_elements( $template_data );

		// Insert template elements.
		if ( ! empty( $parent_id ) ) {
			// Insert each template element into the parent.
			foreach ( $template_data as $i => $element ) {
				$pos      = ( $position >= 0 ) ? $position + $i : -1;
				$inserted = $this->data->insert_element( $page_data, $parent_id, $element, $pos );

				if ( ! $inserted ) {
					return new \WP_Error(
						'parent_not_found',
						sprintf(
							/* translators: %s: parent element ID */
							__( 'Parent element "%s" not found.', 'emcp-tools' ),
							$parent_id
						)
					);
				}
			}
		} else {
			// Top-level insertion.
			if ( $position < 0 || $position >= count( $page_data ) ) {
				$page_data = array_merge( $page_data, $template_data );
			} else {
				array_splice( $page_data, $position, 0, $template_data );
			}
		}

		$result = $this->data->save_page_data( $post_id, $page_data );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'        => true,
			'elements_added' => $count,
		);
	}

	// ── Phase 6: Theme Builder Template Tools ─────────────────────────

	private function register_create_theme_template(): void {
		emcp_tools_register_ability(
			'emcp-tools/create-elementor-theme-template',
			array(
				'label'               => __( 'Create Theme Template', 'emcp-tools' ),
				'description'         => __( 'Creates a new Elementor Pro theme builder template (header, footer, single, archive, 404, etc.).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_create_theme_template' ),
				'permission_callback' => array( $this, 'check_sitewide_template_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'title'         => array(
							'type'        => 'string',
							'description' => __( 'Template title.', 'emcp-tools' ),
						),
						'template_type' => array(
							'type'        => 'string',
							'enum'        => array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'loop-item' ),
							'description' => __( 'Theme template type.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'title', 'template_type' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'  => array( 'type' => 'integer' ),
						'title'    => array( 'type' => 'string' ),
						'edit_url' => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_create_theme_template( $input ) {
		$title         = sanitize_text_field( $input['title'] ?? '' );
		$template_type = sanitize_key( $input['template_type'] ?? '' );
		$authorization = $this->authorize_sitewide_template();
		if ( is_wp_error( $authorization ) ) {
			return $authorization;
		}

		if ( empty( $title ) || empty( $template_type ) ) {
			return new \WP_Error( 'missing_params', __( 'title and template_type are required.', 'emcp-tools' ) );
		}
		if ( ! in_array( $template_type, array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'loop-item' ), true ) ) {
			return new \WP_Error( 'invalid_template_type', __( 'Invalid theme template type.', 'emcp-tools' ) );
		}

		// Create the template post.
		$post_id = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_status' => 'publish',
				'post_type'   => 'elementor_library',
				'meta_input'  => array(
					'_elementor_edit_mode'     => 'builder',
					'_elementor_template_type' => $template_type,
				),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		wp_set_object_terms( $post_id, $template_type, 'elementor_library_type' );

		// Initialize with empty Elementor data.
		$this->data->save_page_data( $post_id, array() );

		return array(
			'post_id'  => $post_id,
			'title'    => $title,
			'edit_url' => admin_url( "post.php?post={$post_id}&action=elementor" ),
		);
	}

	private function register_set_template_conditions(): void {
		emcp_tools_register_ability(
			'emcp-tools/set-elementor-template-conditions',
			array(
				'label'               => __( 'Set Template Conditions', 'emcp-tools' ),
				'description'         => __( 'Sets display conditions for a theme builder template (e.g., Entire Site, specific pages, post types).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_set_template_conditions' ),
				'permission_callback' => array( $this, 'check_sitewide_template_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'    => array(
							'type'        => 'integer',
							'description' => __( 'The template post ID.', 'emcp-tools' ),
						),
						'conditions' => array(
							'type'        => 'array',
							'description' => __( 'Array of condition rules. Each is an array like ["include", "general"] for Entire Site, or ["include", "singular", "post"] for all posts.', 'emcp-tools' ),
							'items'       => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
						),
					),
					'required'   => array( 'post_id', 'conditions' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
					),
				),
				'meta'                => array(
					'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_set_template_conditions( $input ) {
		$post_id    = absint( $input['post_id'] ?? 0 );
		$conditions = $input['conditions'] ?? array();

		if ( ! $post_id || empty( $conditions ) ) {
			return new \WP_Error( 'missing_params', __( 'post_id and conditions are required.', 'emcp-tools' ) );
		}
		$authorization = $this->authorize_sitewide_template( $post_id );
		if ( is_wp_error( $authorization ) ) {
			return $authorization;
		}
		$post = get_post( $post_id );
		if ( ! $post || 'elementor_library' !== $post->post_type ) {
			return new \WP_Error( 'invalid_template', __( 'post_id must reference an Elementor template.', 'emcp-tools' ) );
		}

		$result = $this->save_elementor_conditions( $post_id, $conditions );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'    => true,
			'conditions' => $result,
		);
	}

	/**
	 * Saves theme-builder / display conditions the same way Elementor's own UI
	 * does: through the conditions manager, which writes the
	 * '_elementor_conditions' meta AND *regenerates* the location cache. Falls
	 * back to a plain meta-write (without nuking the global cache) when the Pro
	 * conditions manager isn't available.
	 *
	 * The previous approach — update_post_meta() + delete_option() on the global
	 * 'elementor_pro_theme_builder_conditions' cache — invalidated EVERY
	 * template's location without rebuilding it, so setting conditions on one
	 * template silently broke unrelated headers/footers until a full rebuild.
	 * (GitHub #38)
	 *
	 * @since 2.1.0
	 *
	 * @param int   $post_id    Template/popup post ID.
	 * @param array $conditions Conditions as arrays of parts (e.g.
	 *                          ['include','singular','post']) or slash strings.
	 * @return array|\WP_Error Normalized conditions on success, WP_Error on failure.
	 */
	private function save_elementor_conditions( int $post_id, array $conditions ) {
		$normalized = array();
		foreach ( $conditions as $condition ) {
			if ( is_string( $condition ) ) {
				$normalized[] = explode( '/', $condition );
			} elseif ( is_array( $condition ) ) {
				$normalized[] = array_values( $condition );
			}
		}

		if ( class_exists( '\ElementorPro\Plugin' ) ) {
			$theme_builder = \ElementorPro\Plugin::instance()->modules_manager->get_modules( 'theme-builder' );
			if ( $theme_builder && method_exists( $theme_builder, 'get_conditions_manager' ) ) {
				$manager = $theme_builder->get_conditions_manager();
				if ( $manager && method_exists( $manager, 'save_conditions' ) ) {
					$saved = $manager->save_conditions( $post_id, $normalized );
					if ( ! $saved ) {
						return new \WP_Error( 'conditions_save', __( 'Elementor could not save those conditions. Make sure post_id is an Elementor template.', 'emcp-tools' ) );
					}
					return $normalized;
				}
			}
		}

		// Fallback: Elementor's slash format, without deleting the global cache.
		$formatted = array();
		foreach ( $normalized as $parts ) {
			$formatted[] = rtrim( implode( '/', $parts ), '/' );
		}
		update_post_meta( $post_id, '_elementor_conditions', $formatted );

		return $normalized;
	}

	// ── Phase 6: Dynamic Tags ─────────────────────────────────────────

	private function register_list_dynamic_tags(): void {
		emcp_tools_register_ability(
			'emcp-tools/list-dynamic-tags',
			array(
				'label'               => __( 'List Dynamic Tags', 'emcp-tools' ),
				'description'         => __( 'Lists all available Elementor Pro dynamic tags with their names, groups, and categories.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_list_dynamic_tags' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'group' => array(
							'type'        => 'string',
							'description' => __( 'Filter by tag group (e.g., "post", "site", "author", "media", "action", "woocommerce"). Omit for all.', 'emcp-tools' ),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'tags'  => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
						'count' => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_list_dynamic_tags( $input ) {
		$filter_group = sanitize_text_field( $input['group'] ?? '' );

		$dynamic_tags_manager = \Elementor\Plugin::instance()->dynamic_tags;
		if ( ! $dynamic_tags_manager ) {
			return new \WP_Error( 'no_dynamic_tags', __( 'Dynamic tags manager not available.', 'emcp-tools' ) );
		}

		$tags_info = $dynamic_tags_manager->get_tags();
		$tags      = array();

		foreach ( $tags_info as $tag_name => $tag_info ) {
			if ( ! is_array( $tag_info ) || empty( $tag_info['instance'] ) ) {
				continue;
			}

			$tag_instance = $tag_info['instance'];
			$group        = method_exists( $tag_instance, 'get_group' ) ? $tag_instance->get_group() : '';

			if ( ! empty( $filter_group ) && $group !== $filter_group ) {
				continue;
			}

			$tags[] = array(
				'name'       => $tag_name,
				'title'      => method_exists( $tag_instance, 'get_title' ) ? $tag_instance->get_title() : $tag_name,
				'group'      => $group,
				'categories' => method_exists( $tag_instance, 'get_categories' ) ? $tag_instance->get_categories() : array(),
			);
		}

		return array(
			'tags'  => $tags,
			'count' => count( $tags ),
		);
	}

	private function register_set_dynamic_tag(): void {
		emcp_tools_register_ability(
			'emcp-tools/set-dynamic-tag',
			array(
				'label'               => __( 'Set Dynamic Tag', 'emcp-tools' ),
				'description'         => __( 'Sets a dynamic tag on a specific setting of an element. This makes the setting value dynamic (e.g., title becomes post title).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_set_dynamic_tag' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'     => array(
							'type'        => 'integer',
							'description' => __( 'The page/post ID.', 'emcp-tools' ),
						),
						'element_id'  => array(
							'type'        => 'string',
							'description' => __( 'The element ID to modify.', 'emcp-tools' ),
						),
						'setting_key' => array(
							'type'        => 'string',
							'description' => __( 'The setting key to make dynamic (e.g., "title", "url", "image").', 'emcp-tools' ),
						),
						'tag_name'    => array(
							'type'        => 'string',
							'description' => __( 'The dynamic tag name (e.g., "post-title", "site-title", "post-featured-image").', 'emcp-tools' ),
						),
						'tag_settings' => array(
							'type'        => 'object',
							'description' => __( 'Optional settings for the dynamic tag.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'post_id', 'element_id', 'setting_key', 'tag_name' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
					),
				),
				'meta'                => array(
					'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_set_dynamic_tag( $input ) {
		$post_id      = absint( $input['post_id'] ?? 0 );
		$element_id   = sanitize_text_field( $input['element_id'] ?? '' );
		$setting_key  = sanitize_text_field( $input['setting_key'] ?? '' );
		$tag_name     = sanitize_text_field( $input['tag_name'] ?? '' );
		$tag_settings = $input['tag_settings'] ?? array();

		if ( ! $post_id || empty( $element_id ) || empty( $setting_key ) || empty( $tag_name ) ) {
			return new \WP_Error( 'missing_params', __( 'post_id, element_id, setting_key, and tag_name are required.', 'emcp-tools' ) );
		}

		$page_data = $this->data->get_page_data( $post_id );
		if ( is_wp_error( $page_data ) ) {
			return $page_data;
		}

		// Find the element to read its current __dynamic__ settings.
		$element = $this->data->find_element_by_id( $page_data, $element_id );
		if ( null === $element ) {
			return new \WP_Error( 'element_not_found', __( 'Element not found.', 'emcp-tools' ) );
		}

		// Build the dynamic tag value in Elementor's format.
		$tag_id  = wp_rand( 1000000, 9999999 );
		$encoded = '[elementor-tag id="' . $tag_id . '" name="' . $tag_name . '" settings="' . urlencode( wp_json_encode( $tag_settings, JSON_FORCE_OBJECT ) ) . '"]';

		// Merge with existing __dynamic__ settings.
		$dynamic = $element['settings']['__dynamic__'] ?? array();
		$dynamic[ $setting_key ] = $encoded;

		// Use update_element_settings to write back (operates by reference on $page_data).
		$updated = $this->data->update_element_settings( $page_data, $element_id, array( '__dynamic__' => $dynamic ) );
		if ( ! $updated ) {
			return new \WP_Error( 'update_failed', __( 'Failed to update element settings.', 'emcp-tools' ) );
		}

		$result = $this->data->save_page_data( $post_id, $page_data );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array( 'success' => true );
	}

	// ── Phase 6: Popup Builder ────────────────────────────────────────

	private function register_create_popup(): void {
		emcp_tools_register_ability(
			'emcp-tools/create-popup',
			array(
				'label'               => __( 'Create Popup', 'emcp-tools' ),
				'description'         => __( 'Creates a new Elementor Pro popup template.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_create_popup' ),
				'permission_callback' => array( $this, 'check_sitewide_template_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'title' => array(
							'type'        => 'string',
							'description' => __( 'Popup title.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'title' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'  => array( 'type' => 'integer' ),
						'title'    => array( 'type' => 'string' ),
						'edit_url' => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_create_popup( $input ) {
		$title = sanitize_text_field( $input['title'] ?? '' );
		$authorization = $this->authorize_sitewide_template();
		if ( is_wp_error( $authorization ) ) {
			return $authorization;
		}

		if ( empty( $title ) ) {
			return new \WP_Error( 'missing_params', __( 'title is required.', 'emcp-tools' ) );
		}

		$post_id = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_status' => 'publish',
				'post_type'   => 'elementor_library',
				'meta_input'  => array(
					'_elementor_edit_mode'     => 'builder',
					'_elementor_template_type' => 'popup',
				),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$this->data->save_page_data( $post_id, array() );
		// Elementor's document save can normalize an empty library document to
		// its current default type. Assert the requested popup type afterwards so
		// subsequent settings writes cannot be redirected to another template.
		update_post_meta( $post_id, '_elementor_template_type', 'popup' );
		wp_set_object_terms( $post_id, 'popup', 'elementor_library_type' );

		return array(
			'post_id'  => $post_id,
			'title'    => $title,
			'edit_url' => admin_url( "post.php?post={$post_id}&action=elementor" ),
		);
	}

	private function register_set_popup_settings(): void {
		emcp_tools_register_ability(
			'emcp-tools/set-popup-settings',
			array(
				'label'               => __( 'Set Popup Settings', 'emcp-tools' ),
				'description'         => __( 'Configures popup triggers, timing, and display conditions for an Elementor Pro popup.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_set_popup_settings' ),
				'permission_callback' => array( $this, 'check_sitewide_template_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'    => array(
							'type'        => 'integer',
							'description' => __( 'The popup post ID.', 'emcp-tools' ),
						),
						'triggers'   => array(
							'type'        => 'object',
							'description' => __( 'What opens the popup. Triggers you leave out stay as they are; {"enabled": false} switches one off. { "on_page_load": {"delay": 3}, "on_scroll": {"direction": "down", "offset": 50}, "on_scroll_to": {"selector": ".my-class"}, "on_click": {"times": 1}, "on_inactivity": {"time": 30}, "on_exit_intent": true, "adblock_detection": {"delay": 0} }. Delay and time are seconds, offset is a percentage.', 'emcp-tools' ),
						),
						'conditions' => array(
							'type'        => 'array',
							'description' => __( 'Display conditions, same format as set-elementor-template-conditions.', 'emcp-tools' ),
							'items'       => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						),
						'timing'     => array(
							'type'        => 'object',
							'description' => __( 'Rules that must also match. Rules you leave out stay as they are. { "devices": ["desktop","tablet","mobile"], "show_after_x_page_views": 3, "show_after_x_sessions": 2, "show_up_to_x_times": 3, "url_contains": "google.com" }; 0, "" or [] switches a rule off. url_contains and url_not_contains look at the address the visitor came from, not the page they are on. Elementor\'s other rules go in by name: "times": {"times": 3, "period": "day"}, "sources": {"sources": ["search","external","internal"]}, "logged_in": {"users": "all"}, "browsers": {"browsers": "custom", "browsers_options": ["chrome"]}, "schedule": {"start_date": "2027-01-01 09:00", "end_date": "2027-01-31 18:00"}.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'post_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'   => array( 'type' => 'boolean' ),
						'triggers'  => array( 'type' => 'object' ),
						'timing'    => array( 'type' => 'object' ),
						'change_id' => array( 'type' => 'string' ),
						'warning'   => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_set_popup_settings( $input ) {
		$post_id    = absint( $input['post_id'] ?? 0 );
		$triggers   = $input['triggers'] ?? null;
		$conditions = $input['conditions'] ?? null;
		$timing     = $input['timing'] ?? null;

		if ( ! $post_id ) {
			return new \WP_Error( 'missing_params', __( 'post_id is required.', 'emcp-tools' ) );
		}
		$authorization = $this->authorize_sitewide_template( $post_id );
		if ( is_wp_error( $authorization ) ) {
			return $authorization;
		}
		$post = get_post( $post_id );
		if ( ! $post || 'elementor_library' !== $post->post_type || 'popup' !== get_post_meta( $post_id, '_elementor_template_type', true ) ) {
			return new \WP_Error( 'invalid_popup', __( 'post_id must reference an Elementor popup.', 'emcp-tools' ) );
		}
		foreach ( array( 'triggers' => $triggers, 'conditions' => $conditions, 'timing' => $timing ) as $name => $value ) {
			if ( null !== $value && ! is_array( $value ) ) {
				/* translators: %s: name of the input. */
				return new \WP_Error( 'invalid_popup_setting', sprintf( __( '%s must be an object or a list.', 'emcp-tools' ), $name ) );
			}
		}

		$controls = $this->popup_controls( $post_id );
		if ( is_wp_error( $controls ) ) {
			return $controls;
		}
		$key    = EMCP_Tools_Elementor_Popup_Settings::META;
		$before = get_post_meta( $post_id, $key, false );
		$stored = isset( $before[0] ) && is_array( $before[0] ) ? $before[0] : array();
		$after  = EMCP_Tools_Elementor_Popup_Settings::merge( $stored, $triggers, $timing, $controls );
		if ( is_wp_error( $after ) ) {
			return $after;
		}
		$open_editor = EMCP_Tools_Elementor_Editor_Sync::guard( $post_id );
		if ( $open_editor ) {
			return $open_editor;
		}

		if ( null !== $conditions ) {
			// Same conditions-cache-safe path as set-elementor-template-conditions (#38).
			$result = $this->save_elementor_conditions( $post_id, $conditions );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		$change_id = '';
		if ( ( null !== $triggers || null !== $timing ) && $after !== $stored ) {
			update_post_meta( $post_id, $key, wp_slash( $after ) );
			wp_cache_delete( $post_id, 'post_meta' );
			if ( get_post_meta( $post_id, $key, true ) !== $after ) {
				return new \WP_Error( 'save_failed', __( 'WordPress did not store the popup settings.', 'emcp-tools' ) );
			}
			if ( class_exists( 'EMCP_Tools_Change_Recorder' ) ) {
				$change_id = EMCP_Tools_Change_Recorder::record_post_fields(
					$post_id,
					array( 'meta_rows' => array( $key => $before ) ),
					sprintf( 'Updated popup settings #%d', $post_id ),
					'Elementor popup #' . $post_id,
					'elementor',
					'popup-settings'
				);
			}
			EMCP_Tools_Elementor_Editor_Sync::mark_changed( $post_id );
		}

		$out = array(
			'success'  => true,
			'triggers' => (object) $after['triggers'],
			'timing'   => (object) $after['timing'],
		);
		if ( '' !== $change_id ) {
			$out['change_id'] = $change_id;
		}
		if ( ! get_post_meta( $post_id, '_elementor_conditions', true ) ) {
			$out['warning'] = __( 'This popup has no display conditions, so Elementor shows it nowhere. Send conditions, for example [["include","general"]] for the whole site.', 'emcp-tools' );
		} elseif ( ! EMCP_Tools_Elementor_Popup_Settings::active( $after['triggers'], $controls['triggers'] ) ) {
			$out['warning'] = __( 'No trigger is on, so this popup does not open by itself.', 'emcp-tools' );
		}
		return $out;
	}

	/**
	 * Elementor Pro's own controls for a popup's triggers and timing.
	 *
	 * @param int $post_id Popup post ID.
	 * @return array|\WP_Error { triggers, timing }.
	 */
	protected function popup_controls( int $post_id ) {
		// Elementor builds these controls while it opens the popup, so all of it runs inside.
		$controls = EMCP_Tools_Elementor_Popup_Settings::with_options(
			static function () use ( $post_id ) {
				$document = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance->documents->get( $post_id, false ) : null;
				$settings = $document && method_exists( $document, 'get_display_settings' ) ? $document->get_display_settings() : null;
				return ! isset( $settings['triggers'], $settings['timing'] ) ? null : array(
					'triggers' => (array) $settings['triggers']->get_controls(),
					'timing'   => (array) $settings['timing']->get_controls(),
				);
			}
		);
		return $controls ?? new \WP_Error( 'popup_unavailable', __( 'Elementor Pro did not open this template as a popup.', 'emcp-tools' ) );
	}
}
