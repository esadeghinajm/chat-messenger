<?php
if (!defined('ABSPATH')) exit;

add_action('rest_api_init', function () {
    register_rest_route('chat/v1', '/login', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_login',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/send', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_send_message',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/messages', [
        'methods'  => 'GET',
        'callback' => 'mychat_api_get_messages',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/messages/update', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_update_message',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/contacts', [
        'methods'  => 'GET',
        'callback' => 'mychat_api_get_contacts',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/logout', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_logout',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/seen', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_mark_seen',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/preferences', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_update_preferences',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/account/password', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_change_password',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/admin/users', [
        'methods'  => 'GET',
        'callback' => 'mychat_api_admin_get_users',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/admin/users', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_admin_create_user',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/admin/users/update', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_admin_update_username',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/admin/users/reset-password', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_admin_reset_password',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/admin/users/delete', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_admin_delete_user',
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('chat/v1', '/admin/logs', [
        'methods'  => 'GET',
        'callback' => 'mychat_api_admin_get_logs',
        'permission_callback' => '__return_true'
    ]);

});
