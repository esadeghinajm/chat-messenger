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

function mychat_get_activity_timestamp() {
    return current_time('mysql', true);
}

function mychat_touch_user_activity($user_id) {
    global $wpdb;

    $wpdb->update(
        $wpdb->prefix . 'chat_users',
        array('last_active_at' => mychat_get_activity_timestamp()),
        array('id' => (int) $user_id),
        array('%s'),
        array('%d')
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

    mychat_touch_user_activity((int) $user->id);
    $user->last_active_at = mychat_get_activity_timestamp();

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

    $update_data = array(
        'last_token' => $token,
        'last_active_at' => mychat_get_activity_timestamp(),
    );
    $update_format = array('%s', '%s');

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
        array(
            'last_token' => '',
            'last_active_at' => mychat_get_activity_timestamp(),
        ),
        array('id' => $user->id),
        array('%s', '%s'),
        array('%d')
    );

    return new WP_REST_Response(array(
        'status' => 'success',
        'message' => 'logout ok',
    ), 200);
}

function mychat_get_chat_admin_usernames() {
    return array('ebrahim', 'nazanin');
}

function mychat_is_chat_admin_username($username) {
    return in_array(
        sanitize_user((string) $username, true),
        mychat_get_chat_admin_usernames(),
        true
    );
}

function mychat_is_chat_admin_user($user) {
    return $user && isset($user->username) && mychat_is_chat_admin_username($user->username);
}

function mychat_require_chat_admin(WP_REST_Request $request) {
    $user = mychat_get_authenticated_user($request);

    if (is_wp_error($user)) {
        return $user;
    }

    if (!mychat_is_chat_admin_user($user)) {
        return new WP_Error(
            'mychat_forbidden',
            'دسترسی به پنل ادمین فقط برای کاربران مجاز امکان‌پذیر است.',
            array('status' => 403)
        );
    }

    return $user;
}

function mychat_get_admin_logs_table_name() {
    global $wpdb;

    return $wpdb->prefix . 'chat_admin_logs';
}

function mychat_record_admin_audit_log($admin_user_id, $action, $target_user_id = 0, $details = array()) {
    global $wpdb;

    $wpdb->insert(
        mychat_get_admin_logs_table_name(),
        array(
            'admin_user_id' => absint($admin_user_id),
            'target_user_id' => absint($target_user_id),
            'action' => sanitize_key($action),
            'details' => wp_json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => current_time('mysql'),
        ),
        array('%d', '%d', '%s', '%s', '%s')
    );
}

function mychat_get_chat_user_by_id($user_id) {
    global $wpdb;

    if (!$user_id) {
        return null;
    }

    return $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}chat_users WHERE id = %d LIMIT 1",
            absint($user_id)
        )
    );
}

function mychat_validate_manageable_target_user($target_user, $current_admin, $operation) {
    if (!$target_user) {
        return new WP_Error(
            'mychat_user_not_found',
            'کاربر موردنظر پیدا نشد.',
            array('status' => 404)
        );
    }

    if ($operation === 'delete' && absint($target_user->id) === absint($current_admin->id)) {
        return new WP_Error(
            'mychat_cannot_delete_self',
            'امکان حذف حسابی که با آن وارد شده‌اید وجود ندارد.',
            array('status' => 400)
        );
    }

    if (in_array($operation, array('delete', 'update'), true) && mychat_is_chat_admin_username($target_user->username)) {
        return new WP_Error(
            'mychat_protected_admin',
            'برای حفظ دسترسی مدیریتی، این کاربر از این عملیات محافظت می‌شود.',
            array('status' => 400)
        );
    }

    return $target_user;
}

function mychat_api_admin_get_users(WP_REST_Request $request) {
    global $wpdb;

    $admin_user = mychat_require_chat_admin($request);

    if (is_wp_error($admin_user)) {
        return $admin_user;
    }

    $params = mychat_get_request_data($request);
    $page = max(1, absint($params['page'] ?? 1));
    $per_page = min(20, max(1, absint($params['per_page'] ?? 8)));
    $search = sanitize_text_field((string) ($params['search'] ?? ''));
    $table = $wpdb->prefix . 'chat_users';

    $where_sql = '1=1';
    $where_args = array();

    if ($search !== '') {
        $where_sql .= ' AND username LIKE %s';
        $where_args[] = '%' . $wpdb->esc_like($search) . '%';
    }

    $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
    $total = $where_args
        ? (int) $wpdb->get_var($wpdb->prepare($count_sql, $where_args))
        : (int) $wpdb->get_var($count_sql);

    $total_pages = max(1, (int) ceil($total / $per_page));
    $page = min($page, $total_pages);
    $offset = ($page - 1) * $per_page;

    $users_sql = "SELECT id, username, created_at FROM {$table} WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
    $users_args = array_merge($where_args, array($per_page, $offset));
    $users = $wpdb->get_results($wpdb->prepare($users_sql, $users_args));

    $items = array_map(function ($user) {
        return array(
            'id' => (int) $user->id,
            'username' => $user->username,
            'created_at' => $user->created_at,
            'is_protected_admin' => mychat_is_chat_admin_username($user->username),
        );
    }, $users ?: array());

    return new WP_REST_Response(array(
        'status' => 'success',
        'users' => $items,
        'pagination' => array(
            'page' => $page,
            'per_page' => $per_page,
            'total' => $total,
            'total_pages' => $total_pages,
        ),
        'allowed_admin_usernames' => mychat_get_chat_admin_usernames(),
    ), 200);
}

function mychat_api_admin_create_user(WP_REST_Request $request) {
    global $wpdb;

    $admin_user = mychat_require_chat_admin($request);

    if (is_wp_error($admin_user)) {
        return $admin_user;
    }

    $params = mychat_get_request_data($request);
    $username = sanitize_user((string) ($params['username'] ?? ''), true);
    $password = (string) ($params['password'] ?? '');
    $table = $wpdb->prefix . 'chat_users';

    if ($username === '') {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'نام کاربری معتبر وارد نشده است.',
        ), 400);
    }

    if (mychat_is_chat_admin_username($username)) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'این نام کاربری برای دسترسی ادمین رزرو شده است.',
        ), 400);
    }

    if ($password === '') {
        $password = wp_generate_password(12, false, false);
    }

    if (strlen($password) < 6) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'رمز عبور باید حداقل 6 کاراکتر باشد.',
        ), 400);
    }

    $existing_user_id = (int) $wpdb->get_var(
        $wpdb->prepare("SELECT id FROM {$table} WHERE username = %s LIMIT 1", $username)
    );

    if ($existing_user_id) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'این نام کاربری قبلا ثبت شده است.',
        ), 409);
    }

    $inserted = $wpdb->insert(
        $table,
        array(
            'username' => $username,
            'password' => wp_hash_password($password),
            'last_token' => '',
            'theme_preference' => 'light',
            'created_at' => current_time('mysql'),
        ),
        array('%s', '%s', '%s', '%s', '%s')
    );

    if (!$inserted) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'کاربر جدید ایجاد نشد. دوباره تلاش کنید.',
        ), 500);
    }

    $created_user_id = (int) $wpdb->insert_id;

    mychat_record_admin_audit_log($admin_user->id, 'create_user', $created_user_id, array(
        'username' => $username,
    ));

    return new WP_REST_Response(array(
        'status' => 'success',
        'message' => 'کاربر جدید ساخته شد.',
        'user' => array(
            'id' => $created_user_id,
            'username' => $username,
            'created_at' => current_time('mysql'),
            'is_protected_admin' => false,
        ),
        'generated_password' => $password,
    ), 200);
}

function mychat_api_admin_update_username(WP_REST_Request $request) {
    global $wpdb;

    $admin_user = mychat_require_chat_admin($request);

    if (is_wp_error($admin_user)) {
        return $admin_user;
    }

    $params = mychat_get_request_data($request);
    $target_user_id = absint($params['target_user_id'] ?? 0);
    $new_username = sanitize_user((string) ($params['username'] ?? ''), true);
    $table = $wpdb->prefix . 'chat_users';
    $target_user = mychat_get_chat_user_by_id($target_user_id);
    $target_user = mychat_validate_manageable_target_user($target_user, $admin_user, 'update');

    if (is_wp_error($target_user)) {
        return $target_user;
    }

    if ($new_username === '') {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'نام کاربری جدید معتبر نیست.',
        ), 400);
    }

    if (mychat_is_chat_admin_username($new_username)) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'این نام کاربری برای دسترسی ادمین رزرو شده است.',
        ), 400);
    }

    $existing_user_id = (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT id FROM {$table} WHERE username = %s AND id != %d LIMIT 1",
            $new_username,
            $target_user_id
        )
    );

    if ($existing_user_id) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'این نام کاربری قبلا ثبت شده است.',
        ), 409);
    }

    if (hash_equals((string) $target_user->username, $new_username)) {
        return new WP_REST_Response(array(
            'status' => 'success',
            'message' => 'نام کاربری تغییری نکرد.',
        ), 200);
    }

    $wpdb->update(
        $table,
        array('username' => $new_username),
        array('id' => $target_user_id),
        array('%s'),
        array('%d')
    );

    mychat_record_admin_audit_log($admin_user->id, 'update_username', $target_user_id, array(
        'old_username' => $target_user->username,
        'new_username' => $new_username,
    ));

    return new WP_REST_Response(array(
        'status' => 'success',
        'message' => 'نام کاربری کاربر به‌روزرسانی شد.',
    ), 200);
}

function mychat_api_admin_reset_password(WP_REST_Request $request) {
    global $wpdb;

    $admin_user = mychat_require_chat_admin($request);

    if (is_wp_error($admin_user)) {
        return $admin_user;
    }

    $params = mychat_get_request_data($request);
    $target_user_id = absint($params['target_user_id'] ?? 0);
    $new_password = (string) ($params['password'] ?? '');
    $target_user = mychat_get_chat_user_by_id($target_user_id);

    if (!$target_user) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'کاربر موردنظر پیدا نشد.',
        ), 404);
    }

    if ($new_password === '') {
        $new_password = wp_generate_password(12, false, false);
    }

    if (strlen($new_password) < 6) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'رمز عبور باید حداقل 6 کاراکتر باشد.',
        ), 400);
    }

    $wpdb->update(
        $wpdb->prefix . 'chat_users',
        array(
            'password' => wp_hash_password($new_password),
            'last_token' => '',
        ),
        array('id' => $target_user_id),
        array('%s', '%s'),
        array('%d')
    );

    mychat_record_admin_audit_log($admin_user->id, 'reset_password', $target_user_id, array(
        'username' => $target_user->username,
    ));

    return new WP_REST_Response(array(
        'status' => 'success',
        'message' => 'رمز عبور کاربر ریست شد و نشست‌های قبلی او بسته شد.',
        'generated_password' => $new_password,
        'target_username' => $target_user->username,
    ), 200);
}

function mychat_api_admin_delete_user(WP_REST_Request $request) {
    global $wpdb;

    $admin_user = mychat_require_chat_admin($request);

    if (is_wp_error($admin_user)) {
        return $admin_user;
    }

    $params = mychat_get_request_data($request);
    $target_user_id = absint($params['target_user_id'] ?? 0);
    $target_user = mychat_get_chat_user_by_id($target_user_id);
    $target_user = mychat_validate_manageable_target_user($target_user, $admin_user, 'delete');

    if (is_wp_error($target_user)) {
        return $target_user;
    }

    $messages_table = $wpdb->prefix . 'chat_messages';
    $reads_table = $wpdb->prefix . 'chat_reads';

    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$messages_table} WHERE user_id = %d OR recipient_id = %d",
            $target_user_id,
            $target_user_id
        )
    );

    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$reads_table} WHERE user_id = %d OR recipient_id = %d",
            $target_user_id,
            $target_user_id
        )
    );

    $wpdb->delete(
        $wpdb->prefix . 'chat_users',
        array('id' => $target_user_id),
        array('%d')
    );

    mychat_record_admin_audit_log($admin_user->id, 'delete_user', $target_user_id, array(
        'username' => $target_user->username,
    ));

    return new WP_REST_Response(array(
        'status' => 'success',
        'message' => 'کاربر و داده‌های وابسته‌اش حذف شد.',
    ), 200);
}

function mychat_api_admin_get_logs(WP_REST_Request $request) {
    global $wpdb;

    $admin_user = mychat_require_chat_admin($request);

    if (is_wp_error($admin_user)) {
        return $admin_user;
    }

    $params = mychat_get_request_data($request);
    $page = max(1, absint($params['page'] ?? 1));
    $per_page = min(20, max(1, absint($params['per_page'] ?? 8)));
    $logs_table = mychat_get_admin_logs_table_name();
    $users_table = $wpdb->prefix . 'chat_users';

    $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$logs_table}");
    $total_pages = max(1, (int) ceil($total / $per_page));
    $page = min($page, $total_pages);
    $offset = ($page - 1) * $per_page;

    $logs = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT logs.id, logs.action, logs.details, logs.created_at, logs.admin_user_id, logs.target_user_id,
                    admin_user.username AS admin_username,
                    target_user.username AS target_username
             FROM {$logs_table} logs
             LEFT JOIN {$users_table} admin_user ON admin_user.id = logs.admin_user_id
             LEFT JOIN {$users_table} target_user ON target_user.id = logs.target_user_id
             ORDER BY logs.created_at DESC, logs.id DESC
             LIMIT %d OFFSET %d",
            $per_page,
            $offset
        )
    );

    $items = array_map(function ($log) {
        $details = json_decode((string) $log->details, true);

        if (!is_array($details)) {
            $details = array();
        }

        return array(
            'id' => (int) $log->id,
            'action' => $log->action,
            'details' => $details,
            'created_at' => $log->created_at,
            'admin_username' => $log->admin_username ?: '-',
            'target_username' => $log->target_username ?: ($details['username'] ?? '-'),
        );
    }, $logs ?: array());

    return new WP_REST_Response(array(
        'status' => 'success',
        'logs' => $items,
        'pagination' => array(
            'page' => $page,
            'per_page' => $per_page,
            'total' => $total,
            'total_pages' => $total_pages,
        ),
    ), 200);
}