<?php
/**
 * WordPress Abilities API integration: lets AI agents (Angie, MCP clients such as Claude or ChatGPT
 * through the MCP Adapter, and the WordPress AI plugin) use Wordloom AI tools.
 *
 * Requires WordPress 6.9+. On older versions nothing is registered.
 *
 * @package WordloomAITools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abilities.
 */
class Wordloom_AI_Tools_Abilities {

	const CATEGORY = 'wordloom-ai';

	/**
	 * Singleton.
	 *
	 * @var Wordloom_AI_Tools_Abilities|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return Wordloom_AI_Tools_Abilities
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	private function __construct() {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Ability category.
	 */
	public function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Wordloom AI', 'wordloom-ai-tools' ),
				'description' => __( 'AI writing, SEO, translation and image alt text tools from Wordloom AI.', 'wordloom-ai-tools' ),
			)
		);
	}

	/**
	 * Shared meta: public for REST, MCP and agents, plus behaviour hints.
	 *
	 * @param bool $readonly    Does not change the site.
	 * @param bool $destructive May overwrite existing content.
	 * @return array
	 */
	private function meta( $readonly, $destructive = false ) {
		return array(
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
			'annotations'  => array(
				'readonly'    => $readonly,
				'destructive' => $destructive,
				'idempotent'  => false,
			),
		);
	}

	/**
	 * JSON schema for a post ID input.
	 *
	 * @return array
	 */
	private function post_id_schema() {
		return array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'ID of the post or page.', 'wordloom-ai-tools' ),
		);
	}

	/**
	 * JSON schema for the allowance that is left after a request.
	 *
	 * @return array
	 */
	private function allowance_schema() {
		return array(
			'type'        => array( 'object', 'null' ),
			'description' => __( 'AI actions left after this request: the free monthly allowance, or Pro credits.', 'wordloom-ai-tools' ),
			'properties'  => array(
				'plan'      => array( 'type' => 'string' ),
				'left'      => array( 'type' => 'integer' ),
				'allowance' => array( 'type' => 'integer' ),
				'month'     => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * Register all abilities.
	 */
	public function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$cost = __( 'Uses one Wordloom AI action from the site\'s free monthly allowance or Pro credits.', 'wordloom-ai-tools' );

		wp_register_ability(
			'wordloom/get-allowance',
			array(
				'label'               => __( 'Get Wordloom AI allowance', 'wordloom-ai-tools' ),
				'description'         => __( 'Returns how many Wordloom AI actions this site has left: the free monthly allowance or the Pro credit balance. Free of charge. Check this before large batches.', 'wordloom-ai-tools' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => $this->allowance_schema(),
				'execute_callback'    => array( $this, 'run_allowance' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'meta'                => $this->meta( true ),
			)
		);

		wp_register_ability(
			'wordloom/find-images-missing-alt',
			array(
				'label'               => __( 'Find images missing alt text', 'wordloom-ai-tools' ),
				'description'         => __( 'Lists media library images that have no alt text yet, newest first, with the post or product each one belongs to. Does not use AI or allowance. Use the IDs with wordloom/generate-alt-text.', 'wordloom-ai-tools' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'items' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'      => array( 'type' => 'integer' ),
									'file'    => array( 'type' => 'string' ),
									'context' => array( 'type' => 'string' ),
								),
							),
						),
						'total' => array( 'type' => 'integer' ),
						'pages' => array( 'type' => 'integer' ),
					),
				),
				'execute_callback'    => array( $this, 'run_find_images' ),
				'permission_callback' => array( $this, 'can_upload' ),
				'meta'                => $this->meta( true ),
			)
		);

		wp_register_ability(
			'wordloom/generate-alt-text',
			array(
				'label'               => __( 'Generate image alt text', 'wordloom-ai-tools' ),
				'description'         => __( 'Looks at up to 10 media library images and writes short, specific alt text for accessibility and image SEO, using the title of the post or product each image belongs to. Saves it by default. Images that already have alt text are skipped unless overwrite is true. Decorative images get an empty alt text. Up to 10 images use one Wordloom AI action.', 'wordloom-ai-tools' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'attachment_ids' => array(
							'type'        => 'array',
							'items'       => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'minItems'    => 1,
							'maxItems'    => Wordloom_AI_Tools_Alt::MAX_BATCH,
							'description' => __( 'Media library attachment IDs, at most 10.', 'wordloom-ai-tools' ),
						),
						'save'           => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => __( 'Save the alt text to the images.', 'wordloom-ai-tools' ),
						),
						'overwrite'      => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'Also replace alt text that already exists.', 'wordloom-ai-tools' ),
						),
					),
					'required'             => array( 'attachment_ids' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'results'   => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'    => array( 'type' => 'integer' ),
									'alt'   => array( 'type' => 'string' ),
									'saved' => array( 'type' => 'boolean' ),
								),
							),
						),
						'skipped'   => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
						'errors'    => array( 'type' => 'object' ),
						'allowance' => $this->allowance_schema(),
					),
				),
				'execute_callback'    => array( $this, 'run_alt' ),
				'permission_callback' => array( $this, 'can_edit_attachments' ),
				'meta'                => $this->meta( false ),
			)
		);

		wp_register_ability(
			'wordloom/write-excerpt',
			array(
				'label'               => __( 'Write a post excerpt', 'wordloom-ai-tools' ),
				'description'         => __( 'Writes an inviting excerpt of at most 45 words for a post, in the post\'s language. Set save to true to store it as the post excerpt.', 'wordloom-ai-tools' ) . ' ' . $cost,
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id' => $this->post_id_schema(),
						'save'    => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'excerpt'   => array( 'type' => 'string' ),
						'saved'     => array( 'type' => 'boolean' ),
						'allowance' => $this->allowance_schema(),
					),
				),
				'execute_callback'    => array( $this, 'run_excerpt' ),
				'permission_callback' => array( $this, 'can_edit_post' ),
				'meta'                => $this->meta( false ),
			)
		);

		wp_register_ability(
			'wordloom/seo-meta',
			array(
				'label'               => __( 'Write SEO title and meta description', 'wordloom-ai-tools' ),
				'description'         => __( 'Writes an SEO title (60 characters or fewer) and meta description (155 characters or fewer) for a post. Set save to true to store them in Yoast SEO, Rank Math or SEOPress when one of them is active.', 'wordloom-ai-tools' ) . ' ' . $cost,
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id' => $this->post_id_schema(),
						'save'    => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'title'       => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
						'saved_to'    => array( 'type' => array( 'string', 'null' ) ),
						'allowance'   => $this->allowance_schema(),
					),
				),
				'execute_callback'    => array( $this, 'run_seo' ),
				'permission_callback' => array( $this, 'can_edit_post' ),
				'meta'                => $this->meta( false ),
			)
		);

		wp_register_ability(
			'wordloom/refresh-post',
			array(
				'label'               => __( 'Refresh a post with AI', 'wordloom-ai-tools' ),
				'description'         => __( 'Improves the clarity, grammar and flow of a post while keeping its meaning, facts, names, numbers and links. Returns the improved text. With save set to true it replaces the post content (as paragraphs) and WordPress keeps the previous version as a revision; review the text before saving.', 'wordloom-ai-tools' ) . ' ' . $cost,
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id' => $this->post_id_schema(),
						'save'    => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'text'      => array( 'type' => 'string' ),
						'saved'     => array( 'type' => 'boolean' ),
						'allowance' => $this->allowance_schema(),
					),
				),
				'execute_callback'    => array( $this, 'run_refresh' ),
				'permission_callback' => array( $this, 'can_edit_post' ),
				'meta'                => $this->meta( false, true ),
			)
		);

		wp_register_ability(
			'wordloom/translate-post',
			array(
				'label'               => __( 'Translate a post', 'wordloom-ai-tools' ),
				'description'         => __( 'Translates a post into another language, keeping tone, headings and proper names. Returns the translation. Set create_draft to true to save it as a new draft post; the original post is never changed.', 'wordloom-ai-tools' ) . ' ' . $cost,
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id'         => $this->post_id_schema(),
						'target_language' => array(
							'type'        => 'string',
							'minLength'   => 2,
							'maxLength'   => 40,
							'description' => __( 'Language to translate into, for example English, Simplified Chinese, Japanese, Spanish, French, German, Portuguese or Korean.', 'wordloom-ai-tools' ),
						),
						'create_draft'    => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'required'             => array( 'post_id', 'target_language' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'text'          => array( 'type' => 'string' ),
						'draft_id'      => array( 'type' => array( 'integer', 'null' ) ),
						'draft_edit_url' => array( 'type' => array( 'string', 'null' ) ),
						'allowance'     => $this->allowance_schema(),
					),
				),
				'execute_callback'    => array( $this, 'run_translate' ),
				'permission_callback' => array( $this, 'can_translate' ),
				'meta'                => $this->meta( false ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Permissions
	 * ------------------------------------------------------------------- */

	/**
	 * Any author.
	 *
	 * @return bool
	 */
	public function can_edit_posts() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Media library access.
	 *
	 * @return bool
	 */
	public function can_upload() {
		return current_user_can( 'upload_files' );
	}

	/**
	 * Edit every requested attachment.
	 *
	 * @param array $input Input.
	 * @return bool
	 */
	public function can_edit_attachments( $input = array() ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return false;
		}

		foreach ( (array) ( $input['attachment_ids'] ?? array() ) as $id ) {
			if ( ! current_user_can( 'edit_post', (int) $id ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Edit the requested post.
	 *
	 * @param array $input Input.
	 * @return bool
	 */
	public function can_edit_post( $input = array() ) {
		$id = (int) ( $input['post_id'] ?? 0 );

		return $id > 0 && current_user_can( 'edit_post', $id );
	}

	/**
	 * Read the post, and create posts when a draft is requested.
	 *
	 * @param array $input Input.
	 * @return bool
	 */
	public function can_translate( $input = array() ) {
		$id = (int) ( $input['post_id'] ?? 0 );

		if ( $id <= 0 || ! current_user_can( 'edit_post', $id ) ) {
			return false;
		}

		if ( ! empty( $input['create_draft'] ) ) {
			$type = get_post_type_object( (string) get_post_type( $id ) );

			return $type && current_user_can( $type->cap->create_posts );
		}

		return true;
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------- */

	/**
	 * A post as plain text with blank lines between blocks, ready for the AI.
	 *
	 * @param int $id Post ID.
	 * @return string|WP_Error
	 */
	private function post_text( $id ) {
		$post = get_post( $id );

		if ( ! $post || 'attachment' === $post->post_type ) {
			return new WP_Error( 'wordloom_post_not_found', __( 'That post does not exist.', 'wordloom-ai-tools' ), array( 'status' => 404 ) );
		}

		$html = (string) $post->post_content;
		$html = preg_replace( '/<!--.*?-->/s', '', $html );
		$html = preg_replace( '#<br\s*/?>#i', "\n", $html );
		$html = preg_replace( '#</(p|h[1-6]|li|blockquote|pre|figcaption|div)>#i', "\n\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$text = trim( preg_replace( "/\n{3,}/", "\n\n", preg_replace( "/[ \t]+\n/", "\n", $text ) ) );

		if ( mb_strlen( $text ) < 20 ) {
			return new WP_Error( 'wordloom_post_too_short', __( 'This post has too little text for the AI to work with.', 'wordloom-ai-tools' ), array( 'status' => 422 ) );
		}

		if ( mb_strlen( $text ) > 16000 ) {
			return new WP_Error( 'wordloom_post_too_long', __( 'This post is too long for one AI request (16,000 characters at most).', 'wordloom-ai-tools' ), array( 'status' => 413 ) );
		}

		return $text;
	}

	/**
	 * Run a text task for a post.
	 *
	 * @param string $task  refresh | summary | seo | translate.
	 * @param int    $id    Post ID.
	 * @param array  $extra Extra request fields.
	 * @return array{result:string,allowance:array|null}|WP_Error
	 */
	private function text_task( $task, $id, array $extra = array() ) {
		$text = $this->post_text( $id );

		if ( is_wp_error( $text ) ) {
			return $text;
		}

		$response = Wordloom_AI_Tools_API::request(
			array_merge(
				array(
					'task' => $task,
					'text' => $text,
				),
				$extra
			)
		);

		if ( 200 !== $response['status'] || ! isset( $response['body']['result'] ) ) {
			return Wordloom_AI_Tools_API::to_error( $response );
		}

		return array(
			'result'    => trim( (string) $response['body']['result'] ),
			'allowance' => Wordloom_AI_Tools_API::allowance( $response['body'] ),
		);
	}

	/**
	 * Plain text with blank lines to paragraph blocks.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function to_blocks( $text ) {
		$parts = preg_split( "/\n{2,}/", trim( $text ) );
		$out   = array();

		foreach ( $parts as $part ) {
			$part = trim( $part );

			if ( '' !== $part ) {
				$out[] = "<!-- wp:paragraph -->\n<p>" . nl2br( esc_html( $part ), false ) . "</p>\n<!-- /wp:paragraph -->";
			}
		}

		return implode( "\n\n", $out );
	}

	/* ---------------------------------------------------------------------
	 * Callbacks
	 * ------------------------------------------------------------------- */

	/**
	 * Allowance.
	 *
	 * @return array|null|WP_Error
	 */
	public function run_allowance() {
		$response = Wordloom_AI_Tools_API::request(
			array(
				'task' => 'balance',
				'text' => '',
			),
			20
		);

		if ( 200 !== $response['status'] ) {
			return Wordloom_AI_Tools_API::to_error( $response );
		}

		return Wordloom_AI_Tools_API::allowance( $response['body'] );
	}

	/**
	 * Images missing alt text.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function run_find_images( $input = array() ) {
		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'page', max( 1, (int) ( $input['page'] ?? 1 ) ) );
		$request->set_param( 'per_page', min( 100, max( 1, (int) ( $input['per_page'] ?? 50 ) ) ) );

		$data = Wordloom_AI_Tools_Alt::instance()->rest_missing( $request )->get_data();

		return array(
			'items' => array_map(
				static function ( $item ) {
					return array(
						'id'      => (int) $item['id'],
						'file'    => (string) $item['file'],
						'context' => (string) $item['context'],
					);
				},
				$data['items']
			),
			'total' => (int) $data['total'],
			'pages' => (int) $data['pages'],
		);
	}

	/**
	 * Alt text.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public function run_alt( $input = array() ) {
		$ids       = array_slice( array_values( array_unique( array_map( 'absint', (array) ( $input['attachment_ids'] ?? array() ) ) ) ), 0, Wordloom_AI_Tools_Alt::MAX_BATCH );
		$save      = ! isset( $input['save'] ) || (bool) $input['save'];
		$overwrite = ! empty( $input['overwrite'] );
		$skipped   = array();
		$todo      = array();

		foreach ( $ids as $id ) {
			if ( ! $overwrite && '' !== (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) {
				$skipped[] = $id;
			} else {
				$todo[] = $id;
			}
		}

		if ( ! $todo ) {
			return array(
				'results'   => array(),
				'skipped'   => $skipped,
				'errors'    => (object) array(),
				'allowance' => null,
			);
		}

		$alt      = Wordloom_AI_Tools_Alt::instance();
		$response = $alt->generate( $todo );

		if ( 200 !== $response['status'] || empty( $response['body']['results'] ) ) {
			if ( isset( $response['body']['errors'] ) && empty( $response['body']['code'] ) && 422 === $response['status'] ) {
				return new WP_Error( 'wordloom_images_unreadable', __( 'None of the images could be read.', 'wordloom-ai-tools' ), array( 'errors' => $response['body']['errors'] ) );
			}

			return Wordloom_AI_Tools_API::to_error( $response );
		}

		$results = array();

		foreach ( $response['body']['results'] as $id => $text ) {
			$id    = (int) $id;
			$saved = false;

			if ( $save ) {
				$alt->save_alt( $id, (string) $text );
				$saved = true;
			}

			$results[] = array(
				'id'    => $id,
				'alt'   => (string) $text,
				'saved' => $saved,
			);
		}

		return array(
			'results'   => $results,
			'skipped'   => $skipped,
			'errors'    => (object) ( $response['body']['errors'] ?? array() ),
			'allowance' => Wordloom_AI_Tools_API::allowance( $response['body'] ),
		);
	}

	/**
	 * Excerpt.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public function run_excerpt( $input = array() ) {
		$id  = (int) $input['post_id'];
		$out = $this->text_task( 'summary', $id );

		if ( is_wp_error( $out ) ) {
			return $out;
		}

		$saved = false;

		if ( ! empty( $input['save'] ) ) {
			$saved = ! is_wp_error(
				wp_update_post(
					array(
						'ID'           => $id,
						'post_excerpt' => sanitize_textarea_field( $out['result'] ),
					),
					true
				)
			);
		}

		return array(
			'excerpt'   => $out['result'],
			'saved'     => $saved,
			'allowance' => $out['allowance'],
		);
	}

	/**
	 * SEO title and description.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public function run_seo( $input = array() ) {
		$id  = (int) $input['post_id'];
		$out = $this->text_task( 'seo', $id );

		if ( is_wp_error( $out ) ) {
			return $out;
		}

		$raw  = trim( preg_replace( '/^```(?:json)?\s*|\s*```$/', '', $out['result'] ) );
		$json = json_decode( $raw, true );

		if ( ! is_array( $json ) || empty( $json['title'] ) ) {
			return new WP_Error( 'wordloom_bad_seo', __( 'The AI did not return a usable SEO title. Please try again.', 'wordloom-ai-tools' ), array( 'status' => 502 ) );
		}

		$title       = sanitize_text_field( (string) $json['title'] );
		$description = sanitize_text_field( (string) ( $json['description'] ?? '' ) );
		$saved_to    = null;

		if ( ! empty( $input['save'] ) ) {
			$saved_to = $this->save_seo( $id, $title, $description );
		}

		return array(
			'title'       => $title,
			'description' => $description,
			'saved_to'    => $saved_to,
			'allowance'   => $out['allowance'],
		);
	}

	/**
	 * Store SEO meta in the active SEO plugin.
	 *
	 * @param int    $id          Post ID.
	 * @param string $title       Title.
	 * @param string $description Description.
	 * @return string|null Name of the SEO plugin, or null when none is active.
	 */
	private function save_seo( $id, $title, $description ) {
		if ( defined( 'WPSEO_VERSION' ) ) {
			update_post_meta( $id, '_yoast_wpseo_title', $title );
			update_post_meta( $id, '_yoast_wpseo_metadesc', $description );
			return 'Yoast SEO';
		}

		if ( defined( 'RANK_MATH_VERSION' ) ) {
			update_post_meta( $id, 'rank_math_title', $title );
			update_post_meta( $id, 'rank_math_description', $description );
			return 'Rank Math';
		}

		if ( defined( 'SEOPRESS_VERSION' ) ) {
			update_post_meta( $id, '_seopress_titles_title', $title );
			update_post_meta( $id, '_seopress_titles_desc', $description );
			return 'SEOPress';
		}

		return null;
	}

	/**
	 * Refresh.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public function run_refresh( $input = array() ) {
		$id  = (int) $input['post_id'];
		$out = $this->text_task( 'refresh', $id );

		if ( is_wp_error( $out ) ) {
			return $out;
		}

		$saved = false;

		if ( ! empty( $input['save'] ) ) {
			$saved = ! is_wp_error(
				wp_update_post(
					array(
						'ID'           => $id,
						'post_content' => $this->to_blocks( $out['result'] ),
					),
					true
				)
			);
		}

		return array(
			'text'      => $out['result'],
			'saved'     => $saved,
			'allowance' => $out['allowance'],
		);
	}

	/**
	 * Translate.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public function run_translate( $input = array() ) {
		$id       = (int) $input['post_id'];
		$language = sanitize_text_field( (string) $input['target_language'] );
		$out      = $this->text_task( 'translate', $id, array( 'target' => $language ) );

		if ( is_wp_error( $out ) ) {
			return $out;
		}

		$draft_id = null;
		$edit_url = null;

		if ( ! empty( $input['create_draft'] ) ) {
			$original = get_post( $id );
			$new_id   = wp_insert_post(
				array(
					'post_type'    => $original->post_type,
					'post_status'  => 'draft',
					/* translators: 1: original post title, 2: language name. */
					'post_title'   => sprintf( __( '%1$s (%2$s)', 'wordloom-ai-tools' ), $original->post_title, $language ),
					'post_content' => $this->to_blocks( $out['result'] ),
					'post_author'  => get_current_user_id() ? get_current_user_id() : (int) $original->post_author,
				),
				true
			);

			if ( ! is_wp_error( $new_id ) ) {
				$draft_id = (int) $new_id;
				$edit_url = get_edit_post_link( $draft_id, 'raw' );
			}
		}

		return array(
			'text'           => $out['result'],
			'draft_id'       => $draft_id,
			'draft_edit_url' => $edit_url,
			'allowance'      => $out['allowance'],
		);
	}
}
