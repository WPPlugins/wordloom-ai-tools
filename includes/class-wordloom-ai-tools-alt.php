<?php
/**
 * AI image alt text: find images without alt text, generate it in batches of up to 10, save it.
 *
 * @package WordloomAITools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Alt text feature.
 */
class Wordloom_AI_Tools_Alt {

	const REST_NS   = 'wordloom-ai-tools/v1';
	const MAX_BATCH = 10;
	const MAX_SIDE  = 512;

	/**
	 * Singleton.
	 *
	 * @var Wordloom_AI_Tools_Alt|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return Wordloom_AI_Tools_Alt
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
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'wp_enqueue_media', array( $this, 'media_assets' ) );
		add_filter( 'attachment_fields_to_edit', array( $this, 'attachment_field' ), 10, 2 );
	}

	/**
	 * REST routes used by the media button and the AI Tools screen.
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NS,
			'/alt/missing',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_missing' ),
				'permission_callback' => array( $this, 'can_upload' ),
				'args'                => array(
					'page'     => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'default' => 20,
						'minimum' => 1,
						'maximum' => 100,
					),
				),
			)
		);

		register_rest_route(
			self::REST_NS,
			'/alt/generate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_generate' ),
				'permission_callback' => array( $this, 'can_upload' ),
				'args'                => array(
					'ids' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'integer' ),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NS,
			'/alt/save',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_save' ),
				'permission_callback' => array( $this, 'can_upload' ),
				'args'                => array(
					'items' => array(
						'type'     => 'array',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public function can_upload() {
		return current_user_can( 'upload_files' );
	}

	/**
	 * Image MIME types the AI can read.
	 *
	 * @return string[]
	 */
	private function image_mimes() {
		return array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );
	}

	/**
	 * List images with an empty or missing alt text.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function rest_missing( $request ) {
		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => $this->image_mimes(),
				'posts_per_page' => (int) $request['per_page'],
				'paged'          => (int) $request['page'],
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only screen, paginated.
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'relation' => 'OR',
						array(
							'key'     => '_wp_attachment_image_alt',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_wp_attachment_image_alt',
							'value'   => '',
							'compare' => '=',
						),
					),
					array(
						'key'     => '_wordloom_alt_decorative',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		$items = array();

		foreach ( $query->posts as $post ) {
			$thumb   = wp_get_attachment_image_src( $post->ID, 'thumbnail' );
			$items[] = array(
				'id'      => $post->ID,
				'thumb'   => $thumb ? $thumb[0] : '',
				'file'    => wp_basename( (string) get_attached_file( $post->ID ) ),
				'title'   => get_the_title( $post->ID ),
				'context' => $this->context_for( $post->ID ),
				'edit'    => get_edit_post_link( $post->ID, 'raw' ),
			);
		}

		return rest_ensure_response(
			array(
				'items' => $items,
				'total' => (int) $query->found_posts,
				'pages' => (int) $query->max_num_pages,
			)
		);
	}

	/**
	 * Title of the post or product the image belongs to.
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	public function context_for( $id ) {
		$parent = (int) wp_get_post_parent_id( $id );

		if ( $parent > 0 ) {
			$type  = get_post_type( $parent );
			$label = 'product' === $type ? 'Product' : ( 'page' === $type ? 'Page' : 'Post' );

			return $label . ': ' . wp_strip_all_tags( get_the_title( $parent ) );
		}

		$title = trim( (string) get_the_title( $id ) );

		// Titles WordPress derived from file names ("IMG_1234") carry no meaning.
		if ( '' !== $title && ! preg_match( '/^(img|dsc|pxl|screenshot|photo|image)?[\s_\-]*\d[\d\s_\-]*$/i', $title ) ) {
			return 'Image title: ' . $title;
		}

		return '';
	}

	/**
	 * Downscaled JPEG copy of an attachment, base64 encoded.
	 *
	 * @param int $id Attachment ID.
	 * @return array{mime:string,data:string}|WP_Error
	 */
	public function prepare_image( $id ) {
		$mime = (string) get_post_mime_type( $id );

		if ( ! in_array( $mime, $this->image_mimes(), true ) ) {
			return new WP_Error( 'wl_alt_type', __( 'This file type is not supported.', 'wordloom-ai-tools' ) );
		}

		$path = get_attached_file( $id );

		if ( ! $path || ! file_exists( $path ) ) {
			return $this->prepare_remote( $id );
		}

		$editor = wp_get_image_editor( $path );

		if ( ! is_wp_error( $editor ) ) {
			$size = $editor->get_size();

			if ( ! empty( $size['width'] ) && ( $size['width'] > self::MAX_SIDE || $size['height'] > self::MAX_SIDE ) ) {
				$editor->resize( self::MAX_SIDE, self::MAX_SIDE, false );
			}

			$editor->set_quality( 70 );

			$tmp   = trailingslashit( get_temp_dir() ) . 'wordloom-alt-' . wp_generate_password( 12, false ) . '.jpg';
			$saved = $editor->save( $tmp, 'image/jpeg' );

			if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) && file_exists( $saved['path'] ) ) {
				$bin = file_get_contents( $saved['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local temp file.
				wp_delete_file( $saved['path'] );

				if ( false !== $bin && '' !== $bin ) {
					return array(
						'mime' => 'image/jpeg',
						'data' => base64_encode( $bin ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Image transport to the AI API.
					);
				}
			}
		}

		// No image editor on this host: send the smallest stored size instead.
		$small = image_get_intermediate_size( $id, 'medium' );

		if ( $small && ! empty( $small['path'] ) ) {
			$uploads = wp_get_upload_dir();
			$file    = trailingslashit( $uploads['basedir'] ) . $small['path'];

			if ( file_exists( $file ) && filesize( $file ) <= 600 * 1024 ) {
				return array(
					'mime' => $mime,
					'data' => base64_encode( (string) file_get_contents( $file ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local upload file.
				);
			}
		}

		return $this->prepare_remote( $id );
	}

	/**
	 * Fallback for offloaded media: download the medium size.
	 *
	 * @param int $id Attachment ID.
	 * @return array{mime:string,data:string}|WP_Error
	 */
	private function prepare_remote( $id ) {
		$src = wp_get_attachment_image_src( $id, 'medium' );

		if ( ! $src ) {
			return new WP_Error( 'wl_alt_missing', __( 'The image file could not be found.', 'wordloom-ai-tools' ) );
		}

		$response = wp_safe_remote_get( $src[0], array( 'timeout' => 20 ) );
		$body     = wp_remote_retrieve_body( $response );
		$type     = strtolower( strtok( (string) wp_remote_retrieve_header( $response, 'content-type' ), ';' ) );

		if ( is_wp_error( $response ) || '' === $body || strlen( $body ) > 600 * 1024 || ! in_array( $type, $this->image_mimes(), true ) ) {
			return new WP_Error( 'wl_alt_missing', __( 'The image file could not be read.', 'wordloom-ai-tools' ) );
		}

		return array(
			'mime' => $type,
			'data' => base64_encode( $body ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Image transport to the AI API.
		);
	}

	/**
	 * Language instruction for the AI.
	 *
	 * @return string
	 */
	private function language() {
		$locale = determine_locale();

		/**
		 * Filter the language used for generated alt text. Return "Auto" to follow the context.
		 *
		 * @param string $language Language name or instruction.
		 * @param string $locale   Current locale.
		 */
		return (string) apply_filters( 'wordloom_ai_tools_alt_language', 'the language of the WordPress locale ' . $locale, $locale );
	}

	/**
	 * Ask the Wordloom AI API for alt text.
	 *
	 * @param int[] $ids        Attachment IDs, at most 10.
	 * @param bool  $check_caps Check that the current user may edit each image. Pass false only from trusted background jobs.
	 * @return array{status:int,body:array}
	 */
	public function generate( array $ids, $check_caps = true ) {
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, self::MAX_BATCH );

		$images = array();
		$errors = array();

		foreach ( $ids as $id ) {
			if ( 'attachment' !== get_post_type( $id ) || ( $check_caps && ! current_user_can( 'edit_post', $id ) ) ) {
				$errors[ $id ] = __( 'You cannot edit this image.', 'wordloom-ai-tools' );
				continue;
			}

			$prepared = $this->prepare_image( $id );

			if ( is_wp_error( $prepared ) ) {
				$errors[ $id ] = $prepared->get_error_message();
				continue;
			}

			$images[] = array(
				'id'      => (string) $id,
				'mime'    => $prepared['mime'],
				'data'    => $prepared['data'],
				'context' => $this->context_for( $id ),
			);
		}

		if ( array() === $images ) {
			return array(
				'status' => 422,
				'body'   => array(
					'error'  => __( 'None of the selected images could be read.', 'wordloom-ai-tools' ),
					'errors' => $errors,
				),
			);
		}

		/**
		 * Filter the authentication sent to the AI API. Wordloom AI Pro adds its license key here.
		 *
		 * @param array $auth Default: the site URL for the free allowance.
		 */
		$auth = (array) apply_filters( 'wordloom_ai_tools_auth', array( 'site' => home_url() ) );

		$response = wp_remote_post(
			WORDLOOM_AI_TOOLS_ENDPOINT,
			array(
				'timeout' => 90,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array_merge(
						$auth,
						array(
							'task'     => 'alt',
							'language' => $this->language(),
							'images'   => $images,
						)
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'status' => 502,
				'body'   => array( 'error' => __( 'Could not reach the Wordloom AI service. Please try again.', 'wordloom-ai-tools' ) ),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			$body = array( 'error' => __( 'The AI service returned an unexpected response.', 'wordloom-ai-tools' ) );
		}

		if ( $errors ) {
			$body['errors'] = $errors;
		}

		return array(
			'status' => $status ? $status : 502,
			'body'   => $body,
		);
	}

	/**
	 * REST: generate alt text (does not save it).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function rest_generate( $request ) {
		$ids = (array) $request['ids'];

		if ( count( $ids ) > self::MAX_BATCH ) {
			return new WP_REST_Response( array( 'error' => __( 'Select at most 10 images at a time.', 'wordloom-ai-tools' ) ), 413 );
		}

		$result = $this->generate( $ids );

		return new WP_REST_Response( $result['body'], $result['status'] );
	}

	/**
	 * Store alt text. An empty alt on purpose marks a decorative image, which is then no longer listed as missing.
	 *
	 * @param int    $id  Attachment ID.
	 * @param string $alt Alt text.
	 */
	public function save_alt( $id, $alt ) {
		$alt = sanitize_text_field( (string) $alt );

		update_post_meta( $id, '_wp_attachment_image_alt', $alt );

		if ( '' === $alt ) {
			update_post_meta( $id, '_wordloom_alt_decorative', 1 );
		} else {
			delete_post_meta( $id, '_wordloom_alt_decorative' );
		}
	}

	/**
	 * REST: save reviewed alt text.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function rest_save( $request ) {
		$saved = array();

		foreach ( (array) $request['items'] as $item ) {
			$id  = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			$alt = isset( $item['alt'] ) ? sanitize_text_field( wp_unslash( (string) $item['alt'] ) ) : '';

			if ( ! $id || 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}

			$this->save_alt( $id, $alt );
			$saved[] = $id;
		}

		return rest_ensure_response( array( 'saved' => $saved ) );
	}

	/**
	 * Markup for the "Images missing alt text" list. Shared with Wordloom AI Pro.
	 */
	public function render_section() {
		?>
			<h2 class="wl-section-title"><?php esc_html_e( 'Images missing alt text', 'wordloom-ai-tools' ); ?> <span class="wl-count" id="wl-alt-count"></span></h2>

			<p class="description"><?php esc_html_e( 'AI looks at each image and writes a short description for accessibility and image SEO. Up to 10 images count as one AI action. Review the text, then save.', 'wordloom-ai-tools' ); ?></p>

			<div class="wl-toolbar wl-alt-toolbar">
				<button type="button" class="button button-primary" id="wl-alt-generate" disabled><?php esc_html_e( 'Generate for selected', 'wordloom-ai-tools' ); ?></button>
				<button type="button" class="button" id="wl-alt-save" disabled><?php esc_html_e( 'Save alt text', 'wordloom-ai-tools' ); ?></button>
				<span id="wl-alt-status" class="wl-status" aria-live="polite"></span>
			</div>

			<table class="widefat striped wl-table wl-alt-table">
				<thead>
					<tr>
						<td class="check-column"><input type="checkbox" id="wl-alt-all" aria-label="<?php esc_attr_e( 'Select up to 10 images', 'wordloom-ai-tools' ); ?>"></td>
						<th class="wl-alt-thumb-col"><?php esc_html_e( 'Image', 'wordloom-ai-tools' ); ?></th>
						<th><?php esc_html_e( 'Alt text', 'wordloom-ai-tools' ); ?></th>
					</tr>
				</thead>
				<tbody id="wl-alt-rows">
					<tr><td colspan="3"><?php esc_html_e( 'Loading…', 'wordloom-ai-tools' ); ?></td></tr>
				</tbody>
			</table>

			<div class="wl-alt-pager" id="wl-alt-pager" hidden>
				<button type="button" class="button" id="wl-alt-prev"><?php esc_html_e( 'Previous', 'wordloom-ai-tools' ); ?></button>
				<span id="wl-alt-page"></span>
				<button type="button" class="button" id="wl-alt-next"><?php esc_html_e( 'Next', 'wordloom-ai-tools' ); ?></button>
			</div>

			<?php if ( ! Wordloom_AI_Tools::instance()->pro_active() ) : ?>
				<p class="description wl-alt-pro"><?php esc_html_e( 'Wordloom AI Pro fills the whole media library in one click and writes alt text automatically when you upload new images.', 'wordloom-ai-tools' ); ?></p>
			<?php endif; ?>
		<?php
	}

	/**
	 * Add a "Generate alt text" button under the attachment fields.
	 *
	 * @param array   $fields Fields.
	 * @param WP_Post $post   Attachment.
	 * @return array
	 */
	public function attachment_field( $fields, $post ) {
		if ( ! in_array( (string) $post->post_mime_type, $this->image_mimes(), true ) || ! current_user_can( 'upload_files' ) ) {
			return $fields;
		}

		$fields['wordloom_ai_alt'] = array(
			'label' => __( 'Wordloom AI', 'wordloom-ai-tools' ),
			'input' => 'html',
			'html'  => '<button type="button" class="button wl-alt-generate" data-id="' . esc_attr( (string) $post->ID ) . '">' .
				esc_html__( 'Generate alt text', 'wordloom-ai-tools' ) .
				'</button><span class="wl-alt-msg" aria-live="polite" style="display:block;margin-top:6px;color:#646970;"></span>',
		);

		return $fields;
	}

	/**
	 * Script for the media button, loaded wherever the media library is used.
	 */
	public function media_assets() {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}

		wp_enqueue_script(
			'wordloom-ai-free-media',
			WORDLOOM_AI_TOOLS_URL . 'assets/ai-media.js',
			array( 'wp-api-fetch' ),
			WORDLOOM_AI_TOOLS_VERSION,
			true
		);

		wp_localize_script(
			'wordloom-ai-free-media',
			'wordloomAIFreeMedia',
			array(
				'upgradeUrl' => WORDLOOM_AI_TOOLS_UPGRADE_URL,
			)
		);
	}
}
