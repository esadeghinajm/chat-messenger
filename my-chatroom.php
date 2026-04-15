<?php
/**
 * Plugin Name: My Chatroom
 * Description: A custom chatroom plugin.
 * Version: 1.0
 * Author: You
 */

if (!defined('ABSPATH')) exit;

// Load includes
require_once plugin_dir_path(__FILE__) . 'includes/install.php';
require_once plugin_dir_path(__FILE__) . 'includes/rest-api.php';
require_once plugin_dir_path(__FILE__) . 'includes/login-handler.php';
require_once plugin_dir_path(__FILE__) . 'includes/chat-handler.php';

// Activation hook
register_activation_hook(__FILE__, 'mychat_install');
