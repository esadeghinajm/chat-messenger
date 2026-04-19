<?php
/**
 * Plugin Name: My Chatroom
 * Description: Mobile-first WordPress chat messenger with custom users, media support, and single-session tokens.
 * Version: 2.10.0
 * Author: You
 */

if (!defined('ABSPATH')) exit;

define('MYCHAT_VERSION', '2.10.0');
define('MYCHAT_FILE', __FILE__);
define('MYCHAT_PATH', plugin_dir_path(__FILE__));
define('MYCHAT_URL', plugin_dir_url(__FILE__));

require_once MYCHAT_PATH . 'includes/install.php';
require_once MYCHAT_PATH . 'includes/login-handler.php';
require_once MYCHAT_PATH . 'includes/chat-handler.php';
require_once MYCHAT_PATH . 'includes/rest-api.php';
require_once MYCHAT_PATH . 'includes/admin-panel.php';

register_activation_hook(__FILE__, 'mychat_install');

function mychat_maybe_upgrade() {
	$installed_version = get_option('mychat_db_version', '1.0.0');

	if (version_compare($installed_version, MYCHAT_VERSION, '<')) {
		mychat_install();
	}
}
add_action('init', 'mychat_maybe_upgrade');

function mychat_enqueue_assets() {
	wp_register_style(
		'mychat-style',
		MYCHAT_URL . 'public/css/style.css',
		array(),
		MYCHAT_VERSION
	);

	wp_register_script(
		'mychat-script',
		MYCHAT_URL . 'public/js/main.js',
		array(),
		MYCHAT_VERSION,
		true
	);

	wp_localize_script('mychat-script', 'MyChatSettings', array(
		'apiBase' => esc_url_raw(rest_url('chat/v1/')),
		'pollTimeout' => 20,
		'strings' => array(
			'loginError' => 'نام کاربری یا رمز عبور نادرست است.',
			'networkError' => 'ارتباط با سرور برقرار نشد.',
			'emptyMessage' => 'متن یا فایل را انتخاب کنید.',
			'sessionExpired' => 'نشست شما منقضی شد. دوباره وارد شوید.',
			'sending' => 'در حال ارسال...',
			'changePasswordSuccess' => 'رمز عبور با موفقیت تغییر کرد.',
			'changePasswordLoggedOut' => 'رمز عبور تغییر کرد و از همه دستگاه‌ها خارج شدید. دوباره وارد شوید.',
			'changePasswordConfirm' => 'با تغییر رمز از همه دستگاه‌ها خارج می‌شوید. ادامه می‌دهید؟',
			'changePasswordMismatch' => 'تکرار رمز عبور با رمز جدید یکسان نیست.',
			'changePasswordTooShort' => 'رمز عبور جدید باید حداقل 6 کاراکتر باشد.',
			'chatTitle' => 'بوگو',
		),
	));
}
add_action('wp_enqueue_scripts', 'mychat_enqueue_assets');

function mychat_render_app() {
	wp_enqueue_style('mychat-style');
	wp_enqueue_script('mychat-script');

	ob_start();
	include MYCHAT_PATH . 'public/partials/app.php';
	return ob_get_clean();
}
add_shortcode('my_chatroom', 'mychat_render_app');
