<?php
/**
 * Plugin Name: Riot Contact Form
 * Plugin URI: https://github.com/riotrequest/riot-contact-form
 * Description: Build simple contact forms and route submissions to the WordPress inbox, email, or both.
 * Version: 1.0.2
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: riotrequest
 * Author URI: https://github.com/riotrequest
 * Update URI: https://github.com/riotrequest/riot-contact-form
 * Text Domain: riot-contact-form
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RIOTCF_VERSION', '1.0.2' );
define( 'RIOTCF_FILE', __FILE__ );
define( 'RIOTCF_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/frontend.php';
require_once __DIR__ . '/includes/updates.php';

register_activation_hook( __FILE__, 'riotcf_install_schema' );
register_deactivation_hook( __FILE__, 'riotcf_clear_scheduled_tasks' );
add_action( 'init', 'riotcf_maybe_install_schema', 5 );
riotcf_register_frontend();
riotcf_register_updates();

if ( is_admin() ) {
	require_once __DIR__ . '/includes/admin.php';
	riotcf_register_admin();
}

function riotcf_clear_scheduled_tasks(): void {
	wp_clear_scheduled_hook( 'riotcf_prune_frontend_guards' );
}
