<?php

if (!defined('ABSPATH')) exit;

function mychat_get_default_allowed_admin_usernames() {
    return array('ebrahim', 'nazanin');
}

function mychat_get_allowed_admin_usernames() {
    $stored = get_option('mychat_allowed_admin_usernames', mychat_get_default_allowed_admin_usernames());

    if (!is_array($stored)) {
        $stored = mychat_get_default_allowed_admin_usernames();
    }

    $stored = array_values(array_unique(array_filter(array_map('sanitize_user', $stored))));

    return !empty($stored) ? $stored : mychat_get_default_allowed_admin_usernames();
}

function mychat_get_admin_notice_messages() {
    return array(
        'user_created' => array('type' => 'success', 'text' => 'کاربر جدید با موفقیت ایجاد شد.'),
        'user_exists' => array('type' => 'warning', 'text' => 'این نام کاربری از قبل وجود دارد.'),
        'user_deleted' => array('type' => 'success', 'text' => 'کاربر با موفقیت حذف شد.'),
        'password_reset' => array('type' => 'success', 'text' => 'رمز عبور کاربر با موفقیت ریست شد.'),
        'username_updated' => array('type' => 'success', 'text' => 'نام کاربری با موفقیت ویرایش شد.'),
        'settings_saved' => array('type' => 'success', 'text' => 'تنظیمات دسترسی پنل ذخیره شد.'),
        'invalid_input' => array('type' => 'error', 'text' => 'اطلاعات واردشده کامل یا معتبر نیست.'),
        'no_admins' => array('type' => 'error', 'text' => 'حداقل یک نام کاربری ادمین باید ثبت شود.'),
        'invalid_admins' => array('type' => 'error', 'text' => 'بعضی از نام‌های کاربری وردپرس پیدا نشدند.'),
        'username_taken' => array('type' => 'error', 'text' => 'این نام کاربری قبلا برای یک کاربر چت ثبت شده است.'),
    );
}

function mychat_current_user_can_manage_panel() {
    if (!is_user_logged_in()) {
        return false;
    }

    $user = wp_get_current_user();

    if (!$user || !$user->exists()) {
        return false;
    }

    return in_array($user->user_login, mychat_get_allowed_admin_usernames(), true);
}

function mychat_assert_admin_access() {
    if (!mychat_current_user_can_manage_panel()) {
        wp_die('Unauthorized');
    }
}

function mychat_admin_menu() {
    if (!mychat_current_user_can_manage_panel()) {
        return;
    }

    add_menu_page(
        'بوگو',
        'بوگو',
        'read',
        'mychat-admin',
        'mychat_render_admin_page',
        'dashicons-format-chat',
        58
    );
}
add_action('admin_menu', 'mychat_admin_menu');

function mychat_admin_redirect($notice = '') {
    mychat_assert_admin_access();

    $url = admin_url('admin.php?page=mychat-admin');

    if ($notice !== '') {
        $url = add_query_arg('mychat_notice', rawurlencode($notice), $url);
    }

    wp_safe_redirect($url);
    exit;
}

function mychat_get_admin_notice() {
    $notice_key = sanitize_key(wp_unslash($_GET['mychat_notice'] ?? ''));
    $messages = mychat_get_admin_notice_messages();

    return $messages[$notice_key] ?? null;
}

function mychat_parse_admin_usernames_from_input($raw_value) {
    $parts = preg_split('/[\s,]+/', (string) $raw_value);
    $usernames = array();

    foreach ($parts as $part) {
        $username = sanitize_user($part, true);

        if ($username !== '') {
            $usernames[] = $username;
        }
    }

    return array_values(array_unique($usernames));
}

function mychat_handle_add_user() {
    mychat_assert_admin_access();

    check_admin_referer('mychat_add_user');

    global $wpdb;

    $table = $wpdb->prefix . 'chat_users';
    $username = sanitize_user(wp_unslash($_POST['username'] ?? ''), true);
    $password = (string) wp_unslash($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        mychat_admin_redirect('invalid_input');
    }

    $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE username = %s", $username));

    if ($exists) {
        mychat_admin_redirect('user_exists');
    }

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

    mychat_admin_redirect('user_created');
}
add_action('admin_post_mychat_add_user', 'mychat_handle_add_user');

function mychat_handle_reset_password() {
    mychat_assert_admin_access();

    check_admin_referer('mychat_reset_password');

    global $wpdb;

    $table = $wpdb->prefix . 'chat_users';
    $user_id = absint($_POST['user_id'] ?? 0);
    $password = (string) wp_unslash($_POST['password'] ?? '');

    if (!$user_id || $password === '') {
        mychat_admin_redirect('invalid_input');
    }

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

    mychat_admin_redirect('password_reset');
}
add_action('admin_post_mychat_reset_password', 'mychat_handle_reset_password');

function mychat_handle_update_username() {
    mychat_assert_admin_access();

    check_admin_referer('mychat_update_username');

    global $wpdb;

    $table = $wpdb->prefix . 'chat_users';
    $user_id = absint($_POST['user_id'] ?? 0);
    $username = sanitize_user(wp_unslash($_POST['username'] ?? ''), true);

    if (!$user_id || $username === '') {
        mychat_admin_redirect('invalid_input');
    }

    $exists = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT id FROM {$table} WHERE username = %s AND id != %d LIMIT 1",
            $username,
            $user_id
        )
    );

    if ($exists) {
        mychat_admin_redirect('username_taken');
    }

    $wpdb->update(
        $table,
        array('username' => $username),
        array('id' => $user_id),
        array('%s'),
        array('%d')
    );

    mychat_admin_redirect('username_updated');
}
add_action('admin_post_mychat_update_username', 'mychat_handle_update_username');

function mychat_handle_delete_user() {
    mychat_assert_admin_access();

    check_admin_referer('mychat_delete_user');

    global $wpdb;

    $users_table = $wpdb->prefix . 'chat_users';
    $messages_table = $wpdb->prefix . 'chat_messages';
    $reads_table = $wpdb->prefix . 'chat_reads';
    $user_id = absint($_POST['user_id'] ?? 0);

    if (!$user_id) {
        mychat_admin_redirect('invalid_input');
    }

    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$messages_table} WHERE user_id = %d OR recipient_id = %d",
            $user_id,
            $user_id
        )
    );
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$reads_table} WHERE user_id = %d OR recipient_id = %d",
            $user_id,
            $user_id
        )
    );
    $wpdb->delete($users_table, array('id' => $user_id), array('%d'));

    mychat_admin_redirect('user_deleted');
}
add_action('admin_post_mychat_delete_user', 'mychat_handle_delete_user');

function mychat_handle_save_admin_settings() {
    mychat_assert_admin_access();

    check_admin_referer('mychat_save_admin_settings');

    $requested = mychat_parse_admin_usernames_from_input(wp_unslash($_POST['allowed_admin_usernames'] ?? ''));

    if (empty($requested)) {
        mychat_admin_redirect('no_admins');
    }

    $valid_usernames = array();

    foreach ($requested as $username) {
        if (username_exists($username)) {
            $valid_usernames[] = $username;
        }
    }

    if (count($valid_usernames) !== count($requested)) {
        mychat_admin_redirect('invalid_admins');
    }

    update_option('mychat_allowed_admin_usernames', array_values($valid_usernames), false);
    mychat_admin_redirect('settings_saved');
}
add_action('admin_post_mychat_save_admin_settings', 'mychat_handle_save_admin_settings');

function mychat_render_admin_page() {
    mychat_assert_admin_access();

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
    $allowed_admin_usernames = mychat_get_allowed_admin_usernames();
    $notice = mychat_get_admin_notice();
    $total_messages = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$messages_table}");
    ?>
    <div class="wrap">
        <style>
            .mychat-admin-shell {
                max-width: 1240px;
                display: grid;
                gap: 24px;
            }

            .mychat-admin-hero {
                display: grid;
                gap: 12px;
                padding: 24px 28px;
                border-radius: 20px;
                background: linear-gradient(135deg, #7fabc1 0%, #597f94 100%);
                color: #fff8ea;
                box-shadow: 0 16px 40px rgba(46, 67, 79, 0.18);
            }

            .mychat-admin-hero h1,
            .mychat-admin-hero p {
                margin: 0;
            }

            .mychat-admin-stats {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
                gap: 16px;
            }

            .mychat-admin-stat,
            .mychat-admin-card {
                background: #fff;
                border: 1px solid #dcdcde;
                border-radius: 18px;
                box-shadow: 0 10px 24px rgba(46, 67, 79, 0.06);
            }

            .mychat-admin-stat {
                padding: 18px 20px;
            }

            .mychat-admin-stat strong {
                display: block;
                font-size: 28px;
                line-height: 1.2;
                color: #2e434f;
            }

            .mychat-admin-stat span {
                display: block;
                margin-top: 6px;
                color: #607888;
            }

            .mychat-admin-grid {
                display: grid;
                grid-template-columns: minmax(320px, 380px) minmax(0, 1fr);
                gap: 24px;
            }

            .mychat-admin-card {
                padding: 20px;
            }

            .mychat-admin-card h2 {
                margin-top: 0;
                margin-bottom: 16px;
            }

            .mychat-admin-card p {
                color: #607888;
            }

            .mychat-admin-inline-form {
                display: flex;
                gap: 8px;
                align-items: center;
                flex-wrap: wrap;
            }

            .mychat-admin-inline-form input {
                min-width: 160px;
            }

            .mychat-admin-toolbar {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                margin-bottom: 16px;
                flex-wrap: wrap;
            }

            .mychat-admin-search {
                width: min(100%, 320px);
                min-height: 42px;
                padding: 0 14px;
                border: 1px solid #c9d3db;
                border-radius: 12px;
            }

            .mychat-admin-user-badge {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                padding: 6px 10px;
                border-radius: 999px;
                background: rgba(127, 171, 193, 0.12);
                color: #2e434f;
                font-weight: 600;
                margin: 4px 8px 0 0;
            }

            .mychat-admin-users-table th,
            .mychat-admin-users-table td {
                vertical-align: middle;
            }

            .mychat-admin-users-table .button-link-delete {
                color: #b32d2e;
            }

            .mychat-admin-empty-state {
                display: none;
                padding: 18px;
                border: 1px dashed #c9d3db;
                border-radius: 14px;
                color: #607888;
                text-align: center;
                margin-top: 16px;
            }

            .mychat-admin-confirm.is-hidden {
                display: none;
            }

            .mychat-admin-confirm {
                position: fixed;
                inset: 0;
                z-index: 1000;
                display: grid;
                place-items: center;
            }

            .mychat-admin-confirm-backdrop {
                position: absolute;
                inset: 0;
                background: rgba(15, 23, 42, 0.38);
            }

            .mychat-admin-confirm-dialog {
                position: relative;
                z-index: 1;
                width: min(92vw, 420px);
                padding: 22px;
                border-radius: 18px;
                background: #fff;
                box-shadow: 0 20px 48px rgba(15, 23, 42, 0.2);
                display: grid;
                gap: 16px;
            }

            .mychat-admin-confirm-dialog h3,
            .mychat-admin-confirm-dialog p {
                margin: 0;
            }

            .mychat-admin-confirm-actions {
                display: flex;
                justify-content: flex-end;
                gap: 10px;
                flex-wrap: wrap;
            }

            @media (max-width: 960px) {
                .mychat-admin-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>

        <div class="mychat-admin-shell">
            <section class="mychat-admin-hero">
                <h1>پنل مدیریت بوگو</h1>
                <p>مدیریت کاربران چت، ریست رمز عبور، حذف حساب‌ها و تعیین اینکه کدام کاربران وردپرس این پنل را ببینند.</p>
                <p>شورت‌کد نمایش رابط کاربری: <code>[my_chatroom]</code></p>
            </section>

            <?php if ($notice) : ?>
                <div class="notice notice-<?php echo esc_attr($notice['type'] === 'error' ? 'error' : ($notice['type'] === 'warning' ? 'warning' : 'success')); ?> is-dismissible"><p><?php echo esc_html($notice['text']); ?></p></div>
            <?php endif; ?>

            <section class="mychat-admin-stats">
                <div class="mychat-admin-stat">
                    <strong><?php echo esc_html(count($users)); ?></strong>
                    <span>کاربر چت</span>
                </div>
                <div class="mychat-admin-stat">
                    <strong><?php echo esc_html($total_messages); ?></strong>
                    <span>کل پیام‌ها</span>
                </div>
                <div class="mychat-admin-stat">
                    <strong><?php echo esc_html(count($allowed_admin_usernames)); ?></strong>
                    <span>ادمین مجاز پنل</span>
                </div>
            </section>

            <div class="mychat-admin-grid">
                <div style="display:grid;gap:24px;">
                    <div class="mychat-admin-card">
                        <h2>افزودن کاربر</h2>
                        <p>برای ساخت حساب جدید در چت، نام کاربری و رمز اولیه را وارد کنید.</p>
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

                    <div class="mychat-admin-card">
                        <h2>دسترسی پنل</h2>
                        <p>فقط این کاربران وردپرس منوی بوگو را در پیشخوان می‌بینند و می‌توانند از آن استفاده کنند.</p>
                        <div>
                            <?php foreach ($allowed_admin_usernames as $allowed_username) : ?>
                                <span class="mychat-admin-user-badge"><?php echo esc_html($allowed_username); ?></span>
                            <?php endforeach; ?>
                        </div>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:16px;">
                            <input type="hidden" name="action" value="mychat_save_admin_settings">
                            <?php wp_nonce_field('mychat_save_admin_settings'); ?>
                            <table class="form-table" role="presentation">
                                <tr>
                                    <th scope="row"><label for="mychat-allowed-admins">نام‌های کاربری مجاز</label></th>
                                    <td>
                                        <textarea id="mychat-allowed-admins" name="allowed_admin_usernames" rows="4" class="large-text"><?php echo esc_textarea(implode(', ', $allowed_admin_usernames)); ?></textarea>
                                        <p class="description">نام‌های کاربری وردپرس را با ویرگول یا فاصله جدا کنید. مثال: <code>ebrahim, nazanin</code></p>
                                    </td>
                                </tr>
                            </table>
                            <?php submit_button('ذخیره دسترسی پنل', 'secondary'); ?>
                        </form>
                    </div>
                </div>

                <div class="mychat-admin-card">
                    <h2>کاربران</h2>
                    <p>در این بخش می‌توانید رمز عبور هر کاربر را ریست کنید یا حساب او را به‌طور کامل حذف کنید.</p>
                    <div class="mychat-admin-toolbar">
                        <input type="search" id="mychat-admin-user-search" class="mychat-admin-search" placeholder="جستجو بر اساس نام کاربری یا شناسه">
                    </div>
                    <table class="widefat striped mychat-admin-users-table">
                        <thead>
                            <tr>
                                <th>شناسه</th>
                                <th>نام کاربری</th>
                                <th>پیام‌ها</th>
                                <th>ویرایش نام</th>
                                <th>بازنشانی رمز</th>
                                <th>حذف</th>
                            </tr>
                        </thead>
                        <tbody id="mychat-admin-users-body">
                        <?php if ($users) : ?>
                            <?php foreach ($users as $user) : ?>
                                <tr data-user-row data-user-id="<?php echo esc_attr($user->id); ?>" data-username="<?php echo esc_attr(mb_strtolower($user->username)); ?>">
                                    <td><?php echo esc_html($user->id); ?></td>
                                    <td><strong><?php echo esc_html($user->username); ?></strong></td>
                                    <td><?php echo esc_html($user->message_count); ?></td>
                                    <td>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="mychat-admin-inline-form" data-confirm-message="نام کاربری این کاربر ویرایش شود؟">
                                            <input type="hidden" name="action" value="mychat_update_username">
                                            <input type="hidden" name="user_id" value="<?php echo esc_attr($user->id); ?>">
                                            <?php wp_nonce_field('mychat_update_username'); ?>
                                            <input type="text" name="username" value="<?php echo esc_attr($user->username); ?>" required>
                                            <button type="submit" class="button">ذخیره</button>
                                        </form>
                                    </td>
                                    <td>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="mychat-admin-inline-form">
                                            <input type="hidden" name="action" value="mychat_reset_password">
                                            <input type="hidden" name="user_id" value="<?php echo esc_attr($user->id); ?>">
                                            <?php wp_nonce_field('mychat_reset_password'); ?>
                                            <input type="password" name="password" placeholder="رمز جدید" required>
                                            <button type="submit" class="button button-secondary" data-confirm-message="رمز عبور این کاربر ریست شود؟ با این کار نشست فعلی او هم باطل می‌شود.">ریست</button>
                                        </form>
                                    </td>
                                    <td>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-confirm-message="این کاربر حذف شود؟ همه پیام‌ها و وضعیت‌های seen مرتبط با او هم پاک می‌شود.">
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
                    <div id="mychat-admin-empty-state" class="mychat-admin-empty-state">کاربری با این جستجو پیدا نشد.</div>
                </div>
            </div>
        </div>

        <div id="mychat-admin-confirm" class="mychat-admin-confirm is-hidden">
            <button type="button" class="mychat-admin-confirm-backdrop" data-confirm-cancel aria-label="بستن"></button>
            <div class="mychat-admin-confirm-dialog" role="dialog" aria-modal="true" aria-label="تایید عملیات">
                <h3>تایید عملیات</h3>
                <p id="mychat-admin-confirm-message">آیا مطمئن هستید؟</p>
                <div class="mychat-admin-confirm-actions">
                    <button type="button" class="button" data-confirm-cancel>انصراف</button>
                    <button type="button" class="button button-primary" id="mychat-admin-confirm-submit">ادامه</button>
                </div>
            </div>
        </div>

        <script>
            (function () {
                const searchInput = document.getElementById('mychat-admin-user-search');
                const rows = Array.from(document.querySelectorAll('[data-user-row]'));
                const emptyState = document.getElementById('mychat-admin-empty-state');
                const confirmModal = document.getElementById('mychat-admin-confirm');
                const confirmMessage = document.getElementById('mychat-admin-confirm-message');
                const confirmSubmit = document.getElementById('mychat-admin-confirm-submit');
                const confirmCancelButtons = Array.from(document.querySelectorAll('[data-confirm-cancel]'));
                let pendingForm = null;

                if (searchInput) {
                    searchInput.addEventListener('input', function () {
                        const query = String(searchInput.value || '').trim().toLowerCase();
                        let visibleCount = 0;

                        rows.forEach(function (row) {
                            const username = String(row.dataset.username || '');
                            const userId = String(row.dataset.userId || '');
                            const matches = query === '' || username.includes(query) || userId.includes(query);
                            row.style.display = matches ? '' : 'none';

                            if (matches) {
                                visibleCount += 1;
                            }
                        });

                        if (emptyState) {
                            emptyState.style.display = visibleCount === 0 ? 'block' : 'none';
                        }
                    });
                }

                function closeConfirmModal() {
                    if (!confirmModal) {
                        return;
                    }

                    confirmModal.classList.add('is-hidden');
                    pendingForm = null;
                }

                document.querySelectorAll('form[data-confirm-message], form .button[data-confirm-message]').forEach(function (node) {
                    const form = node.tagName === 'FORM' ? node : node.closest('form');

                    if (!form) {
                        return;
                    }

                    form.addEventListener('submit', function (event) {
                        const message = event.submitter?.dataset.confirmMessage || form.dataset.confirmMessage;

                        if (!message) {
                            return;
                        }

                        event.preventDefault();
                        pendingForm = form;
                        confirmMessage.textContent = message;
                        confirmModal.classList.remove('is-hidden');
                    });
                });

                confirmCancelButtons.forEach(function (button) {
                    button.addEventListener('click', closeConfirmModal);
                });

                if (confirmSubmit) {
                    confirmSubmit.addEventListener('click', function () {
                        if (!pendingForm) {
                            closeConfirmModal();
                            return;
                        }

                        const form = pendingForm;
                        pendingForm = null;
                        confirmModal.classList.add('is-hidden');
                        form.submit();
                    });
                }

                document.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape' && confirmModal && !confirmModal.classList.contains('is-hidden')) {
                        closeConfirmModal();
                    }
                });
            }());
        </script>
    </div>
    <?php
}