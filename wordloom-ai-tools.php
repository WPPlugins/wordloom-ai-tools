<?php
/**
 * Plugin Name:       Wordloom AI – AI Writing Tools
 * Description:       Free AI tools for WordPress: refresh old posts, write excerpts and SEO copy, and translate articles. Includes 10 free AI actions every month.
 * Version:           1.0.2
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Wordloom
 * Author URI:        https://wordloom.xingke888.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wordloom-ai-tools
 *
 * @package WordloomAITools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WORDLOOM_AI_TOOLS_VERSION', '1.0.2' );
define( 'WORDLOOM_AI_TOOLS_FILE', __FILE__ );
define( 'WORDLOOM_AI_TOOLS_PATH', plugin_dir_path( __FILE__ ) );
define( 'WORDLOOM_AI_TOOLS_URL', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'WORDLOOM_AI_TOOLS_ENDPOINT' ) ) {
	define( 'WORDLOOM_AI_TOOLS_ENDPOINT', 'https://wordloom.xingke888.com/api/ai' );
}

if ( ! defined( 'WORDLOOM_AI_TOOLS_UPGRADE_URL' ) ) {
	define( 'WORDLOOM_AI_TOOLS_UPGRADE_URL', 'https://wordloom.xingke888.com/#pricing' );
}

require_once WORDLOOM_AI_TOOLS_PATH . 'includes/class-wordloom-ai-tools.php';

Wordloom_AI_Tools::instance();
