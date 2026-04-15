<?php

if (!defined('ABSPATH')) exit;

function mychat_admin_menu() {
    add_menu_page(
        'Chat Messenger',
        'Chat Messenger',
        'manage_options',
        'mychat-admin',
        'mychat_render_admin_page',
        'dashicons-format-chat',
        58
    );
}
add_action('admin_menu', 'mychat_admin_menu');

function mychat_admin_redirect() {
    wp_safe_redirect(admin_url('admin.php?page=mychat-admin'));
    exit;
}

function mychat_handle_add_user() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }

    check_admin_referer('mychat_add_user');

    global $wpdb;

    $table = $wpdb->prefix . 'chat_users';
    $username = sanitize_user(wp_unslash($_POST['username'] ?? ''), true);
    $password = (string) wp_unslash($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        mychat_admin_redirect();
    }

    $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE username = %s", $username));

    if (!$exists) {
        $wpdb->insert(
            $table,
            array(
                'username' => $username,
                'password' => wp_hash_password($password),
                'last_token' => '',
                'created_at' => current_time('mysql'),
            ),
            array('%s', '%s', '%s', '%s')
        );
    }

    mychat_admin_redirect();
}
add_action('admin_post_mychat_add_user', 'mychat_handle_add_user');

function mychat_handle_reset_password() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }

    check_admin_referer('mychat_reset_password');

    global $wpdb;

    $table = $wpdb->prefix . 'chat_users';
    $user_id = absint($_POST['user_id'] ?? 0);
    $password = (string) wp_unslash($_POST['password'] ?? '');

    if ($user_id && $password !== '') {
        $wpdb->update(
            $table,
            array(
                'password' => wp_hash_password($password),
                'last_token' => '',
            ),
            array('id' => $user_id),
            array('%s', '%s'),
            array('%d')
        );
    }

    mychat_admin_redirect();
}
add_action('admin_post_mychat_reset_password', 'mychat_handle_reset_password');

function mychat_handle_delete_user() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }

    check_admin_referer('mychat_delete_user');

    global $wpdb;

    $users_table = $wpdb->prefix . 'chat_users';
    $messages_table = $wpdb->prefix . 'chat_messages';
    $user_id = absint($_POST['user_id'] ?? 0);

    if ($user_id) {
        $wpdb->delete($messages_table, array('user_id' => $user_id), array('%d'));
        $wpdb->delete($users_table, array('id' => $user_id), array('%d'));
    }

    mychat_admin_redirect();
}
add_action('admin_post_mychat_delete_user', 'mychat_handle_delete_user');

function mychat_render_admin_page() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }

    global $wpdb;

    $users_table = $wpdb->prefix . 'chat_users';
    $messages_table = $wpdb->prefix . 'chat_messages';
    $users = $wpdb->get_results(
        "SELECT u.*, COUNT(m.id) AS message_count
        FROM {$users_table} u
        LEFT JOIN {$messages_table} m ON m.user_id = u.id
        GROUP BY u.id
        ORDER BY u.username ASC"
    );
    ?>
    <div class="wrap">
        <h1>Chat Messenger</h1>
        <p>شورت‌کد نمایش رابط کاربری: <code>[my_chatroom]</code></p>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:24px;max-width:1200px;">
            <div style="background:#fff;padding:20px;border:1px solid #dcdcde;border-radius:12px;">
                <h2 style="margin-top:0;">افزودن کاربر</h2>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="mychat_add_user">
                    <?php wp_nonce_field('mychat_add_user'); ?>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="mychat-username">نام کاربری</label></th>
                            <td><input id="mychat-username" name="username" type="text" class="regular-text" required></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="mychat-password">رمز عبور</label></th>
                            <td><input id="mychat-password" name="password" type="password" class="regular-text" required></td>
                        </tr>
                    </table>
                    <?php submit_button('ایجاد کاربر'); ?>
                </form>
            </div>

            <div style="background:#fff;padding:20px;border:1px solid #dcdcde;border-radius:12px;">
                <h2 style="margin-top:0;">کاربران</h2>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th>شناسه</th>
                            <th>نام کاربری</th>
                            <th>پیام‌ها</th>
                            <th>بازنشانی رمز</th>
                            <th>حذف</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($users) : ?>
                        <?php foreach ($users as $user) : ?>
                            <tr>
                                <td><?php echo esc_html($user->id); ?></td>
                                <td><?php echo esc_html($user->username); ?></td>
                                <td><?php echo esc_html($user->message_count); ?></td>
                                <td>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex;gap:8px;align-items:center;">
                                        <input type="hidden" name="action" value="mychat_reset_password">
                                        <input type="hidden" name="user_id" value="<?php echo esc_attr($user->id); ?>">
                                        <?php wp_nonce_field('mychat_reset_password'); ?>
                                        <input type="password" name="password" placeholder="رمز جدید" required>
                                        <button type="submit" class="button button-secondary">ریست</button>
                                    </form>
                                </td>
                                <td>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('کاربر حذف شود؟');">
                                        <input type="hidden" name="action" value="mychat_delete_user">
                                        <input type="hidden" name="user_id" value="<?php echo esc_attr($user->id); ?>">
                                        <?php wp_nonce_field('mychat_delete_user'); ?>
                                        <button type="submit" class="button button-link-delete">حذف</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr>
                            <td colspan="5">هنوز کاربری ثبت نشده است.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php
}