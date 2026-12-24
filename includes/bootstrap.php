<?php
/**
 * Plugin bootstrap.
 *
 * @package AIV_Contact
 */

defined( 'ABSPATH' ) || exit;

require_once AIV_CONTACT_PATH . 'includes/form-config.php';
require_once AIV_CONTACT_PATH . 'includes/post-type.php';
require_once AIV_CONTACT_PATH . 'includes/meta-boxes.php';
require_once AIV_CONTACT_PATH . 'includes/validation.php';
require_once AIV_CONTACT_PATH . 'includes/anti-spam.php';
require_once AIV_CONTACT_PATH . 'includes/captcha.php';
require_once AIV_CONTACT_PATH . 'includes/submissions.php';
require_once AIV_CONTACT_PATH . 'includes/mailer.php';
require_once AIV_CONTACT_PATH . 'includes/rest.php';
require_once AIV_CONTACT_PATH . 'includes/shortcode.php';
require_once AIV_CONTACT_PATH . 'includes/activation.php';

add_action( 'init', 'aiv_contact_load_textdomain' );
add_action( 'init', 'aiv_contact_register_post_type' );
add_action( 'init', 'aiv_contact_register_submissions' );
add_action( 'admin_menu', 'aiv_contact_add_captcha_settings_page' );
add_action( 'admin_init', 'aiv_contact_register_captcha_settings' );
add_action( 'init', 'aiv_contact_register_shortcode' );
add_action( 'add_meta_boxes', 'aiv_contact_register_meta_boxes' );
add_action( 'save_post_aiv_contact_form', 'aiv_contact_save_meta_boxes' );
add_action( 'admin_enqueue_scripts', 'aiv_contact_enqueue_admin_assets' );
add_action( 'rest_api_init', 'aiv_contact_register_rest_routes' );

/**
 * Load plugin translations.
 */
function aiv_contact_load_textdomain(): void {
	load_plugin_textdomain(
		'aiv-contact',
		false,
		dirname( plugin_basename( AIV_CONTACT_FILE ) ) . '/languages'
	);
}
