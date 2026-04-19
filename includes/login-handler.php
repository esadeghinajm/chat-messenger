<?php

if (!defined('ABSPATH')) exit;

function mychat_normalize_theme_preference($theme) {
    return $theme === 'dark' ? 'dark' : 'light';
}

function mychat_get_request_data(WP_REST_Request $request) {
    $params = $request->get_json_params();

    if (!is_array($params) || $params === array()) {
        $params = $request->get_params();
    }

    return is_array($params) ? $params : array();
}

function mychat_is_password_valid($raw_password, $stored_password) {
    if ($raw_password === '' || $stored_password === '') {
        return false;
    }

    if (wp_check_password($raw_password, $stored_password)) {
        return true;
    }

    return hash_equals((string) $stored_password, (string) $raw_password);
}

function mychat_auth_error($message = 'نشست نامعتبر است.') {
    return new WP_Error(
        'mychat_invalid_session',
        $message,
        array('status' => 401)
    );
}

function mychat_get_authenticated_user(WP_REST_Request $request) {
    global $wpdb;

    $table = $wpdb->prefix . 'chat_users';
    $user_id = absint($request->get_param('user_id'));
    $token = sanitize_text_field($request->get_header('X-Chat-Token'));

    if (!$user_id || $token === '') {
        return mychat_auth_error();
    }

    $user = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $user_id)
    );

    if (!$user || $user->last_token === '' || !hash_equals($user->last_token, $token)) {
        return mychat_auth_error('نشست شما منقضی شده است.');
    }

    return $user;
}

function mychat_api_login(WP_REST_Request $request) {
    global $wpdb;

    $params = mychat_get_request_data($request);
    $username = sanitize_user($params['username'] ?? '', true);
    $password = (string) ($params['password'] ?? '');

    if ($username === '' || $password === '') {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'username or password missing',
        ), 400);
    }

    $table = $wpdb->prefix . 'chat_users';
    $user = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$table} WHERE username = %s LIMIT 1", $username)
    );

    if (!$user || !mychat_is_password_valid($password, $user->password)) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'invalid credentials',
        ), 403);
    }

    $token = wp_generate_password(64, false, false);

    $update_data = array('last_token' => $token);
    $update_format = array('%s');

    if (!wp_check_password($password, $user->password)) {
        $update_data['password'] = wp_hash_password($password);
        $update_format[] = '%s';
    }

    $wpdb->update(
        $table,
        $update_data,
        array('id' => $user->id),
        $update_format,
        array('%d')
    );

    return new WP_REST_Response(array(
        'status' => 'success',
        'message' => 'login ok',
        'token' => $token,
        'user_id' => (int) $user->id,
        'username' => $user->username,
        'theme_preference' => mychat_normalize_theme_preference($user->theme_preference ?? 'light'),
    ), 200);
}

function mychat_api_update_preferences(WP_REST_Request $request) {
    global $wpdb;

    $user = mychat_get_authenticated_user($request);

    if (is_wp_error($user)) {
        return $user;
    }

    $params = mychat_get_request_data($request);
    $theme_preference = mychat_normalize_theme_preference(sanitize_key((string) ($params['theme_preference'] ?? 'light')));

    $wpdb->update(
        $wpdb->prefix . 'chat_users',
        array('theme_preference' => $theme_preference),
        array('id' => $user->id),
        array('%s'),
        array('%d')
    );

    return new WP_REST_Response(array(
        'status' => 'success',
        'theme_preference' => $theme_preference,
    ), 200);
}

function mychat_api_change_password(WP_REST_Request $request) {
    global $wpdb;

    $user = mychat_get_authenticated_user($request);

    if (is_wp_error($user)) {
        return $user;
    }

    $params = mychat_get_request_data($request);
    $current_password = (string) ($params['current_password'] ?? '');
    $new_password = (string) ($params['new_password'] ?? '');
    $confirm_password = (string) ($params['confirm_password'] ?? '');

    if ($current_password === '' || $new_password === '' || $confirm_password === '') {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'همه فیلدهای رمز عبور الزامی هستند.',
        ), 400);
    }

    if (!mychat_is_password_valid($current_password, $user->password)) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'رمز عبور فعلی نادرست است.',
        ), 403);
    }

    if ($new_password !== $confirm_password) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'تکرار رمز عبور با رمز جدید یکسان نیست.',
        ), 400);
    }

    if (strlen($new_password) < 6) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'رمز عبور جدید باید حداقل 6 کاراکتر باشد.',
        ), 400);
    }

    if (hash_equals($current_password, $new_password)) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'رمز عبور جدید باید با رمز فعلی متفاوت باشد.',
        ), 400);
    }

    $wpdb->update(
        $wpdb->prefix . 'chat_users',
        array(
            'password' => wp_hash_password($new_password),
            'last_token' => '',
        ),
        array('id' => $user->id),
        array('%s', '%s'),
        array('%d')
    );

    return new WP_REST_Response(array(
        'status' => 'success',
        'message' => 'رمز عبور تغییر کرد و از همه دستگاه‌ها خارج شدید. دوباره وارد شوید.',
        'force_logout' => true,
    ), 200);
}

function mychat_api_logout(WP_REST_Request $request) {
    global $wpdb;

    $user = mychat_get_authenticated_user($request);

    if (is_wp_error($user)) {
        return $user;
    }

    $wpdb->update(
        $wpdb->prefix . 'chat_users',
        array('last_token' => ''),
        array('id' => $user->id),
        array('%s'),
        array('%d')
    );

    return new WP_REST_Response(array(
        'status' => 'success',
        'message' => 'logout ok',
    ), 200);
}