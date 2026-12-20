<?php
/**
 * Editor panel and AI Tools screen for the free plugin.
 *
 * @package WordloomAITools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the editor sidebar, the AI tools screen and their assets.
 */
final class Wordloom_AI_Tools {

	/**
	 * Singleton instance.
	 *
	 * @var Wordloom_AI_Tools|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton.
	 *
	 * @return Wordloom_AI_Tools
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Hook everything up.
	 */
	private function __construct() {
		add_action( 'enqueue_block_editor_assets', array( $this, 'editor_assets' ) );
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WORDLOOM_AI_TOOLS_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Shared settings passed to both scripts.
	 *
	 * @return array<string,string>
	 */
	private function script_settings() {
		return array(
			'endpoint'   => WORDLOOM_AI_TOOLS_ENDPOINT,
			'site'       => home_url(),
			'upgradeUrl' => WORDLOOM_AI_TOOLS_UPGRADE_URL,
			'proUrl'     => 'https://wordloom.xingke888.com/',
		);
	}

	/**
	 * Load the block editor sidebar.
	 */
	public function editor_assets() {
		wp_enqueue_script(
			'wordloom-ai-free-panel',
			WORDLOOM_AI_TOOLS_URL . 'assets/ai-panel.js',
			array(
				'wp-plugins',
				'wp-edit-post',
				'wp-element',
				'wp-components',
				'wp-data',
				'wp-blocks',
				'wp-block-editor',
				'wp-api-fetch',
				'wp-i18n',
			),
			WORDLOOM_AI_TOOLS_VERSION,
			true
		);

		wp_localize_script( 'wordloom-ai-free-panel', 'wordloomAIFree', $this->script_settings() );
	}

	/**
	 * Add the Wordloom AI menu.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Wordloom AI', 'wordloom-ai-tools' ),
			__( 'Wordloom AI', 'wordloom-ai-tools' ),
			'manage_options',
			'wordloom-ai-free',
			array( $this, 'render_tools' ),
			'dashicons-edit',
			58
		);

		add_submenu_page(
			'wordloom-ai-free',
			__( 'AI Tools', 'wordloom-ai-tools' ),
			__( 'AI Tools', 'wordloom-ai-tools' ),
			'manage_options',
			'wordloom-ai-free',
			array( $this, 'render_tools' )
		);

		add_submenu_page(
			'wordloom-ai-free',
			__( 'Upgrade to Pro', 'wordloom-ai-tools' ),
			__( 'Upgrade to Pro', 'wordloom-ai-tools' ),
			'manage_options',
			'wordloom-ai-free-upgrade',
			array( $this, 'render_upgrade' )
		);
	}

	/**
	 * Whether Wordloom AI Pro is installed with an active license.
	 *
	 * @return bool
	 */
	public function pro_active() {
		return function_exists( 'wordloom_ai_pro_render_tools' ) && function_exists( 'wordloom_ai_pro_is_active' ) && wordloom_ai_pro_is_active();
	}

	/**
	 * Load assets on the Wordloom AI screens only.
	 *
	 * @param string $hook Current admin page.
	 */
	public function admin_assets( $hook ) {
		if ( 'toplevel_page_wordloom-ai-free' !== $hook && 'wordloom-ai-free_page_wordloom-ai-free-upgrade' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'wordloom-ai-free-admin',
			WORDLOOM_AI_TOOLS_URL . 'assets/ai-admin.css',
			array(),
			WORDLOOM_AI_TOOLS_VERSION
		);

		if ( 'toplevel_page_wordloom-ai-free' !== $hook ) {
			return;
		}

		// Pro brings its own tools script; only the shared alt text list is loaded from here.
		if ( ! $this->pro_active() ) {
			wp_enqueue_script(
				'wordloom-ai-free-admin',
				WORDLOOM_AI_TOOLS_URL . 'assets/ai-admin.js',
				array( 'wp-api-fetch', 'wp-i18n' ),
				WORDLOOM_AI_TOOLS_VERSION,
				true
			);

			wp_localize_script( 'wordloom-ai-free-admin', 'wordloomAIFreeAdmin', $this->script_settings() );
		}

		wp_enqueue_script(
			'wordloom-ai-free-alt-admin',
			WORDLOOM_AI_TOOLS_URL . 'assets/ai-alt-admin.js',
			array( 'wp-api-fetch' ),
			WORDLOOM_AI_TOOLS_VERSION,
			true
		);

		wp_localize_script( 'wordloom-ai-free-alt-admin', 'wordloomAIFreeAlt', $this->script_settings() );
	}

	/**
	 * Add a settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=wordloom-ai-free' ) ) . '">' . esc_html__( 'AI Tools', 'wordloom-ai-tools' ) . '</a>';
		$links[] = '<a href="' . esc_url( WORDLOOM_AI_TOOLS_UPGRADE_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Pro plans', 'wordloom-ai-tools' ) . '</a>';

		return $links;
	}

	/**
	 * Render the AI Tools screen shell. The table is built by ai-admin.js.
	 */
	public function render_tools() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// With an active Wordloom AI Pro license, Pro renders the full tools screen here.
		if ( $this->pro_active() ) {
			wordloom_ai_pro_render_tools();
			return;
		}
		?>
		<div class="wrap wl-ai-wrap">
			<h1><?php esc_html_e( 'Wordloom AI Tools', 'wordloom-ai-tools' ); ?></h1>

			<p class="wl-lede"><?php esc_html_e( 'Refresh old posts, write excerpts and SEO copy, translate articles and write image alt text — free, without a license key.', 'wordloom-ai-tools' ); ?></p>

			<div class="wl-credits" id="wl-credits" aria-live="polite">
				<span class="wl-credits-dot" aria-hidden="true"></span>
				<span id="wl-credits-text"><?php esc_html_e( 'Checking the free allowance…', 'wordloom-ai-tools' ); ?></span>
				<a class="button button-small" id="wl-credits-upgrade" href="<?php echo esc_url( WORDLOOM_AI_TOOLS_UPGRADE_URL ); ?>" target="_blank" rel="noopener" hidden>
					<?php esc_html_e( 'See Pro plans', 'wordloom-ai-tools' ); ?>
				</a>
			</div>

			<div class="wl-toolbar">
				<span id="wl-status" class="wl-status" aria-live="polite"></span>
			</div>

			<p class="description"><?php esc_html_e( 'AI rewrites the post to improve clarity and flow, keeping facts, links and headings. Every change creates a revision, so you can roll back.', 'wordloom-ai-tools' ); ?></p>

			<table class="widefat striped wl-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Post', 'wordloom-ai-tools' ); ?></th>
						<th><?php esc_html_e( 'Date', 'wordloom-ai-tools' ); ?></th>
						<th><?php esc_html_e( 'Status', 'wordloom-ai-tools' ); ?></th>
						<th><?php esc_html_e( 'Action', 'wordloom-ai-tools' ); ?></th>
					</tr>
				</thead>
				<tbody id="wl-posts">
					<tr><td colspan="4"><?php esc_html_e( 'Loading…', 'wordloom-ai-tools' ); ?></td></tr>
				</tbody>
			</table>

			<?php Wordloom_AI_Tools_Alt::instance()->render_section(); ?>

			<div class="wl-upgrade-card">
				<div>
					<strong><?php esc_html_e( 'Need more AI actions?', 'wordloom-ai-tools' ); ?></strong>
					<p><?php esc_html_e( 'Pro gives your site 30, 80 or 200 actions a month, credit packs when the month runs out, new-article writing with AI images, bulk refresh, whole-library alt text and the full layout library. From $49/year.', 'wordloom-ai-tools' ); ?></p>
				</div>
				<a class="button button-primary" href="<?php echo esc_url( WORDLOOM_AI_TOOLS_UPGRADE_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See Pro plans', 'wordloom-ai-tools' ); ?></a>
			</div>

			<div class="wl-modal" id="wl-modal" hidden>
				<div class="wl-modal-box" role="dialog" aria-modal="true">
					<h2 id="wl-modal-title"><?php esc_html_e( 'Review the update', 'wordloom-ai-tools' ); ?></h2>
					<textarea id="wl-modal-text" rows="14"></textarea>
					<div class="wl-modal-actions">
						<button type="button" class="button" id="wl-modal-cancel"><?php esc_html_e( 'Cancel', 'wordloom-ai-tools' ); ?></button>
						<button type="button" class="button button-primary" id="wl-modal-apply"><?php esc_html_e( 'Apply update', 'wordloom-ai-tools' ); ?></button>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the upgrade screen.
	 */
	public function render_upgrade() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap wl-ai-wrap">
			<h1><?php esc_html_e( 'Wordloom AI Pro', 'wordloom-ai-tools' ); ?></h1>
			<p class="wl-lede"><?php esc_html_e( 'The free plan includes 10 AI actions a month for this site. Pro raises the allowance and adds the full toolkit — from $49/year.', 'wordloom-ai-tools' ); ?></p>

			<div class="wl-upgrade-grid">
				<div class="wl-upgrade-card wl-upgrade-card--stack">
					<h2><?php esc_html_e( 'What Pro adds', 'wordloom-ai-tools' ); ?></h2>
					<ul>
						<li><?php esc_html_e( '30, 80 or 200 AI actions a month — pick the plan that matches your publishing pace', 'wordloom-ai-tools' ); ?></li>
						<li><?php esc_html_e( 'Credit packs when the month runs out — buy 50 or 150 more actions instead of waiting for the reset', 'wordloom-ai-tools' ); ?></li>
						<li><?php esc_html_e( 'New articles from one sentence — AI writes the title, sections and excerpt, generates images and saves a ready-to-edit draft', 'wordloom-ai-tools' ); ?></li>
						<li><?php esc_html_e( 'Bulk refresh — update a whole archive in one pass, every change kept as a revision', 'wordloom-ai-tools' ); ?></li>
						<li><?php esc_html_e( 'Layout library — finished, polished pages without designing from scratch', 'wordloom-ai-tools' ); ?></li>
					</ul>
					<p class="wl-upgrade-prices"><?php esc_html_e( '1 site $49/year · 3 sites $99/year · Unlimited sites $199/year. Lifetime licenses are available too.', 'wordloom-ai-tools' ); ?></p>
					<p>
						<a class="button button-primary button-hero" href="<?php echo esc_url( WORDLOOM_AI_TOOLS_UPGRADE_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See plans and pricing', 'wordloom-ai-tools' ); ?></a>
					</p>
					<p class="description"><?php esc_html_e( 'Pro is a separate plugin. These free tools keep working with or without it.', 'wordloom-ai-tools' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}
}
