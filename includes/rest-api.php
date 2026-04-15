<?php
if (!defined('ABSPATH')) exit;

add_action('rest_api_init', function () {

    // login endpoint
    register_rest_route('chat/v1', '/login', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_login',
        'permission_callback' => '__return_true'
    ]);

    // send message endpoint
    register_rest_route('chat/v1', '/send', [
        'methods'  => 'POST',
        'callback' => 'mychat_api_send_message',
        'permission_callback' => '__return_true'
    ]);

    // get messages endpoint
    register_rest_route('chat/v1', '/messages', [
        'methods'  => 'GET',
        'callback' => 'mychat_api_get_messages',
        'permission_callback' => '__return_true'
    ]);

});
