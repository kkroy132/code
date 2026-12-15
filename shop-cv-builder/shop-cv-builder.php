<?php
/**
 * Plugin Name:       Shop CV Builder
 * Description:       Build, edit and export modern CVs for your customers. Import an old CV from a photo or PDF (AI via OpenRouter), pick a template, save, and export to PDF or DOCX.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       shop-cv-builder
 */

defined( 'ABSPATH' ) || exit;

define( 'SCB_VERSION', '1.0.0' );
define( 'SCB_FILE', __FILE__ );
define( 'SCB_DIR', plugin_dir_path( __FILE__ ) );
define( 'SCB_URL', plugin_dir_url( __FILE__ ) );

require_once SCB_DIR . 'includes/class-scb-plugin.php';
require_once SCB_DIR . 'includes/class-scb-data.php';
require_once SCB_DIR . 'includes/class-scb-photo.php';
require_once SCB_DIR . 'includes/class-scb-image.php';
require_once SCB_DIR . 'includes/class-scb-ai-log.php';
require_once SCB_DIR . 'includes/class-scb-storage.php';
require_once SCB_DIR . 'includes/class-scb-renderer.php';
require_once SCB_DIR . 'includes/class-scb-export.php';
require_once SCB_DIR . 'includes/class-scb-ai-import.php';
require_once SCB_DIR . 'includes/class-scb-admin.php';

register_activation_hook( __FILE__, array( 'SCB_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SCB_Plugin', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'SCB_Plugin', 'init' ) );
