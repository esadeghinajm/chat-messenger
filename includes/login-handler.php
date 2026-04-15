<?php

// جلوگیری از دسترسی مستقیم
if (!defined('ABSPATH')) exit;

function mychat_api_login(WP_REST_Request $request) {
    global $wpdb;

    $params   = $request->get_json_params();
    $username = isset($params['username']) ? sanitize_text_field($params['username']) : '';
    $password = isset($params['password']) ? sanitize_text_field($params['password']) : '';

    if (!$username || !$password) {
        return new WP_REST_Response([
            'status'  => 'error',
            'message' => 'username or password missing'
        ], 400);
    }

    // نام جدول
    $table = $wpdb->prefix . 'chat_users';

    // گرفتن یوزر
    $user = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM $table WHERE username = %s LIMIT 1", $username)
    );

    // اگر یوزر پیدا نشود
    if (!$user) {
        return new WP_REST_Response([
            'status'  => 'error',
            'message' => 'user not found'
        ], 403);
    }

    // مقایسه رمز ساده (مرحله ساده‌سازی)
    if ($password !== $user->password) {
        return new WP_REST_Response([
            'status'  => 'error',
            'message' => 'wrong password'
        ], 403);
    }

    // تولید توکن
    $token = bin2hex(random_bytes(16));

    return new WP_REST_Response([
        'status'  => 'success',
        'message' => 'login ok',
        'token'   => $token,
        'user_id' => $user->id
    ], 200);
}
