<?php

if (!defined('ABSPATH')) exit;

function mychat_get_room_recipient_id($room_type, $recipient_id = 0) {
    return $room_type === 'direct' ? absint($recipient_id) : 0;
}

function mychat_get_unread_count($user_id, $room_type, $recipient_id, $last_seen_id) {
    global $wpdb;

    $messages_table = $wpdb->prefix . 'chat_messages';
    $recipient_id = mychat_get_room_recipient_id($room_type, $recipient_id);
    $last_seen_id = absint($last_seen_id);

    if ($room_type === 'direct') {
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                FROM {$messages_table}
                WHERE room_type = %s
                    AND user_id = %d
                    AND recipient_id = %d
                    AND id > %d",
                'direct',
                $recipient_id,
                $user_id,
                $last_seen_id
            )
        );
    }

    return (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*)
            FROM {$messages_table}
            WHERE room_type = %s
                AND user_id != %d
                AND id > %d",
            'global',
            $user_id,
            $last_seen_id
        )
    );
}

function mychat_get_last_seen_map($user_id) {
    global $wpdb;

    $reads_table = $wpdb->prefix . 'chat_reads';
    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT room_type, recipient_id, last_seen_id FROM {$reads_table} WHERE user_id = %d",
            $user_id
        )
    );

    $map = array();

    foreach ($rows as $row) {
        $recipient_id = mychat_get_room_recipient_id((string) $row->room_type, (int) $row->recipient_id);
        $key = $row->room_type === 'direct' ? 'direct:' . $recipient_id : 'global';
        $map[$key] = (int) $row->last_seen_id;
    }

    return $map;
}

function mychat_mark_room_seen($user_id, $room_type, $recipient_id, $last_seen_id) {
    global $wpdb;

    $reads_table = $wpdb->prefix . 'chat_reads';
    $room_type = $room_type === 'direct' ? 'direct' : 'global';
    $recipient_id = mychat_get_room_recipient_id($room_type, $recipient_id);
    $last_seen_id = absint($last_seen_id);

    $wpdb->query(
        $wpdb->prepare(
            "INSERT INTO {$reads_table} (user_id, room_type, recipient_id, last_seen_id, updated_at)
            VALUES (%d, %s, %d, %d, %s)
            ON DUPLICATE KEY UPDATE
                last_seen_id = GREATEST(last_seen_id, VALUES(last_seen_id)),
                updated_at = VALUES(updated_at)",
            $user_id,
            $room_type,
            $recipient_id,
            $last_seen_id,
            current_time('mysql')
        )
    );
}

function mychat_get_seen_snapshot($room_context, $current_user_id) {
    global $wpdb;

    $reads_table = $wpdb->prefix . 'chat_reads';
    $users_table = $wpdb->prefix . 'chat_users';

    if ($room_context['room_type'] === 'direct') {
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT u.id AS user_id, u.username, COALESCE(r.last_seen_id, 0) AS last_seen_id, COALESCE(r.updated_at, '') AS updated_at
                FROM {$users_table} u
                LEFT JOIN {$reads_table} r
                    ON r.user_id = u.id
                    AND r.room_type = %s
                    AND r.recipient_id = %d
                WHERE u.id = %d
                LIMIT 1",
                'direct',
                (int) $current_user_id,
                (int) $room_context['recipient_id']
            )
        );
    } else {
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT u.id AS user_id, u.username, COALESCE(r.last_seen_id, 0) AS last_seen_id, COALESCE(r.updated_at, '') AS updated_at
                FROM {$users_table} u
                LEFT JOIN {$reads_table} r
                    ON r.user_id = u.id
                    AND r.room_type = %s
                    AND r.recipient_id = 0
                WHERE u.id != %d
                ORDER BY u.username ASC",
                'global',
                (int) $current_user_id
            )
        );
    }

    $readers = array();
    $marker_parts = array();

    foreach ($rows as $row) {
        $reader = array(
            'user_id' => (int) $row->user_id,
            'username' => (string) $row->username,
            'last_seen_id' => (int) $row->last_seen_id,
            'updated_at' => (string) $row->updated_at,
        );

        $readers[] = $reader;
        $marker_parts[] = implode(':', array(
            $reader['user_id'],
            $reader['last_seen_id'],
            $reader['updated_at'],
        ));
    }

    return array(
        'readers' => $readers,
        'marker' => md5(implode('|', $marker_parts)),
    );
}

function mychat_get_message_seen_data($message, $room_context, $current_user_id, $seen_snapshot) {
    $message_id = (int) $message['id'];
    $author_id = (int) $message['user_id'];

    if ($author_id !== (int) $current_user_id) {
        return array(
            'is_seen' => false,
            'seen_count' => 0,
            'seen_by' => array(),
            'seen_label' => '',
        );
    }

    $seen_by = array();

    foreach ($seen_snapshot['readers'] as $reader) {
        if ((int) $reader['last_seen_id'] >= $message_id) {
            $seen_by[] = array(
                'user_id' => (int) $reader['user_id'],
                'username' => (string) $reader['username'],
                'seen_at' => (string) $reader['updated_at'],
            );
        }
    }

    $seen_names = wp_list_pluck($seen_by, 'username');
    $seen_count = count($seen_by);
    $seen_label = '';

    if ($room_context['room_type'] === 'direct') {
        $seen_label = $seen_count > 0 ? 'دیده شد' : 'ارسال شد';
    } elseif ($seen_count > 0) {
        $seen_label = sprintf('دیده شده توسط %d نفر', $seen_count);
    }

    return array(
        'is_seen' => $seen_count > 0,
        'seen_count' => $seen_count,
        'seen_by' => $seen_by,
        'seen_label' => $seen_label,
    );
}

function mychat_attach_seen_data_to_messages($messages, $room_context, $current_user_id, $seen_snapshot) {
    foreach ($messages as &$message) {
        $message = array_merge(
            $message,
            mychat_get_message_seen_data($message, $room_context, $current_user_id, $seen_snapshot)
        );
    }

    return $messages;
}

function mychat_get_message_receipts_for_range($room_context, $current_user_id, $range_start_id, $range_end_id, $seen_snapshot) {
    global $wpdb;

    $range_start_id = absint($range_start_id);
    $range_end_id = absint($range_end_id);

    if ($range_start_id <= 0 || $range_end_id <= 0 || $range_start_id > $range_end_id) {
        return array();
    }

    $messages_table = $wpdb->prefix . 'chat_messages';
    $sql_parts = mychat_get_messages_sql_parts($room_context, (int) $current_user_id);
    $message_ids = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT m.id
            FROM {$messages_table} m
            WHERE {$sql_parts['where']}
                AND m.user_id = %d
                AND m.id BETWEEN %d AND %d
            ORDER BY m.id ASC",
            (int) $current_user_id,
            $range_start_id,
            $range_end_id
        )
    );

    $receipts = array();

    foreach ($message_ids as $message_id) {
        $message = array(
            'id' => (int) $message_id,
            'user_id' => (int) $current_user_id,
        );
        $receipts[(string) $message_id] = mychat_get_message_seen_data($message, $room_context, $current_user_id, $seen_snapshot);
    }

    return $receipts;
}

function mychat_get_room_context(WP_REST_Request $request, $user) {
    global $wpdb;

    $room_type = sanitize_key((string) $request->get_param('room_type'));
    $room_type = $room_type === 'direct' ? 'direct' : 'global';
    $recipient_id = absint($request->get_param('recipient_id'));

    if ($room_type === 'direct') {
        if (!$recipient_id) {
            return new WP_Error(
                'mychat_invalid_recipient',
                'کاربر مقصد نامعتبر است.',
                array('status' => 400)
            );
        }

        $exists = (int) $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$wpdb->prefix}chat_users WHERE id = %d LIMIT 1", $recipient_id)
        );

        if (!$exists) {
            return new WP_Error(
                'mychat_recipient_not_found',
                'کاربر مقصد پیدا نشد.',
                array('status' => 404)
            );
        }
    } else {
        $recipient_id = 0;
    }

    return array(
        'room_type' => $room_type,
        'recipient_id' => $recipient_id,
    );
}

function mychat_get_messages_sql_parts($room_context, $current_user_id) {
    global $wpdb;

    if ($room_context['room_type'] === 'direct') {
        return array(
            'where' => $wpdb->prepare(
                "m.room_type = %s AND ((m.user_id = %d AND m.recipient_id = %d) OR (m.user_id = %d AND m.recipient_id = %d))",
                'direct',
                $current_user_id,
                $room_context['recipient_id'],
                $room_context['recipient_id'],
                $current_user_id
            ),
            'label' => 'گفتگوی خصوصی',
        );
    }

    return array(
        'where' => $wpdb->prepare("m.room_type = %s", 'global'),
        'label' => 'دورهمی',
    );
}

function mychat_api_get_contacts(WP_REST_Request $request) {
    global $wpdb;

    $user = mychat_get_authenticated_user($request);

    if (is_wp_error($user)) {
        return $user;
    }

    $online_cutoff = gmdate('Y-m-d H:i:s', time() - (5 * MINUTE_IN_SECONDS));
    $users = $wpdb->get_results(
        "SELECT id, username, last_active_at, last_token FROM {$wpdb->prefix}chat_users ORDER BY CASE WHEN id = " . (int) $user->id . " THEN 0 ELSE 1 END, username ASC"
    );

    $last_seen_map = mychat_get_last_seen_map((int) $user->id);
    $users_payload = array();
    $online_count = 0;

    foreach ($users as $contact) {
        $recipient_id = (int) $contact->id;
        $room_key = 'direct:' . $recipient_id;
        $is_online = !empty($contact->last_token) && !empty($contact->last_active_at) && strcmp((string) $contact->last_active_at, $online_cutoff) >= 0;

        if ($is_online) {
            $online_count++;
        }

        $users_payload[] = array(
            'id' => $recipient_id,
            'username' => $contact->username,
            'is_self' => $recipient_id === (int) $user->id,
            'is_online' => $is_online,
            'last_active_at' => $contact->last_active_at,
            'unread_count' => mychat_get_unread_count((int) $user->id, 'direct', $recipient_id, $last_seen_map[$room_key] ?? 0),
        );
    }

    return new WP_REST_Response(array(
        'status' => 'success',
        'rooms' => array(
            array(
                'id' => 'global',
                'type' => 'global',
                'title' => 'دورهمی',
                'member_count' => count($users_payload),
                'online_count' => $online_count,
                'unread_count' => mychat_get_unread_count((int) $user->id, 'global', 0, $last_seen_map['global'] ?? 0),
            ),
        ),
        'users' => $users_payload,
    ), 200);
}

function mychat_api_mark_seen(WP_REST_Request $request) {
    global $wpdb;

    $user = mychat_get_authenticated_user($request);

    if (is_wp_error($user)) {
        return $user;
    }

    $room_context = mychat_get_room_context($request, $user);

    if (is_wp_error($room_context)) {
        return $room_context;
    }

    $last_seen_id = absint($request->get_param('last_seen_id'));

    if ($last_seen_id <= 0) {
        return new WP_REST_Response(array(
            'status' => 'success',
            'last_seen_id' => 0,
        ), 200);
    }

    $max_message_id = 0;
    $messages_table = $wpdb->prefix . 'chat_messages';

    if ($room_context['room_type'] === 'direct') {
        $max_message_id = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT MAX(id)
                FROM {$messages_table}
                WHERE room_type = %s
                    AND ((user_id = %d AND recipient_id = %d) OR (user_id = %d AND recipient_id = %d))",
                'direct',
                (int) $user->id,
                (int) $room_context['recipient_id'],
                (int) $room_context['recipient_id'],
                (int) $user->id
            )
        );
    } else {
        $max_message_id = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT MAX(id) FROM {$messages_table} WHERE room_type = %s",
                'global'
            )
        );
    }

    $last_seen_id = min($last_seen_id, $max_message_id);
    mychat_mark_room_seen((int) $user->id, $room_context['room_type'], (int) $room_context['recipient_id'], $last_seen_id);

    return new WP_REST_Response(array(
        'status' => 'success',
        'last_seen_id' => $last_seen_id,
    ), 200);
}

function mychat_api_send_message(WP_REST_Request $request) {
    global $wpdb;

    $user = mychat_get_authenticated_user($request);

    if (is_wp_error($user)) {
        return $user;
    }

    $room_context = mychat_get_room_context($request, $user);

    if (is_wp_error($room_context)) {
        return $room_context;
    }

    $sql_parts = mychat_get_messages_sql_parts($room_context, (int) $user->id);
    $message = wp_unslash($request->get_param('message'));
    $message = trim(wp_kses($message, array()));
    $message = preg_replace("/\r\n?|\n/", "\n", $message);
    $reply_to_id = absint($request->get_param('reply_to_id'));
    $file_url = '';
    $file_type = 'text';

    if ($reply_to_id > 0) {
        $reply_exists = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT m.id FROM {$wpdb->prefix}chat_messages m WHERE {$sql_parts['where']} AND m.id = %d LIMIT 1",
                $reply_to_id
            )
        );

        if (!$reply_exists) {
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'پیام مرجع برای ریپلای پیدا نشد.',
            ), 400);
        }
    }

    if (!empty($_FILES['attachment']) && is_array($_FILES['attachment']) && !empty($_FILES['attachment']['name'])) {
        require_once ABSPATH . 'wp-admin/includes/file.php';

        $uploaded = wp_handle_upload(
            $_FILES['attachment'],
            array(
                'test_form' => false,
                'mimes' => array(
                    'jpg|jpeg|jpe' => 'image/jpeg',
                    'png' => 'image/png',
                    'gif' => 'image/gif',
                    'webp' => 'image/webp',
                    'bmp' => 'image/bmp',
                    'avif' => 'image/avif',
                    'mp4|m4v' => 'video/mp4',
                    'mov' => 'video/quicktime',
                    'webm' => 'video/webm',
                    'mkv' => 'video/x-matroska',
                    'avi' => 'video/x-msvideo',
                    '3gp|3gpp' => 'video/3gpp',
                    'mp3' => 'audio/mpeg',
                    'wav' => 'audio/wav',
                    'ogg|oga' => 'audio/ogg',
                    'm4a' => 'audio/mp4',
                    'aac' => 'audio/aac',
                    'flac' => 'audio/flac',
                    'opus' => 'audio/ogg',
                    'pdf' => 'application/pdf',
                    'txt' => 'text/plain',
                    'csv' => 'text/csv',
                    'json' => 'application/json',
                    'zip' => 'application/zip',
                    'rar' => 'application/vnd.rar',
                    '7z' => 'application/x-7z-compressed',
                    'doc' => 'application/msword',
                    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'xls' => 'application/vnd.ms-excel',
                    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'ppt' => 'application/vnd.ms-powerpoint',
                    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                ),
            )
        );

        if (isset($uploaded['error'])) {
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => $uploaded['error'],
            ), 400);
        }

        $file_url = esc_url_raw($uploaded['url']);
        $mime_type = (string) ($uploaded['type'] ?? '');

        if (strpos($mime_type, 'image/') === 0) {
            $file_type = 'image';
        } elseif (strpos($mime_type, 'video/') === 0) {
            $file_type = 'video';
        } elseif (strpos($mime_type, 'audio/') === 0) {
            $file_type = 'audio';
        } else {
            $file_type = 'file';
        }
    }

    if ($message === '' && $file_url === '') {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'Invalid data',
        ), 400);
    }

    $table = $wpdb->prefix . 'chat_messages';

    $wpdb->insert(
        $table,
        array(
            'user_id' => $user->id,
            'room_type' => $room_context['room_type'],
            'recipient_id' => $room_context['recipient_id'] ?: null,
            'reply_to_id' => $reply_to_id ?: null,
            'message' => $message,
            'file_url' => $file_url,
            'file_type' => $file_type,
            'edited_at' => null,
            'created_at' => current_time('mysql'),
        ),
        array('%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s')
    );

    return new WP_REST_Response(array(
        'status' => 'success',
        'message' => 'Message stored',
        'last_id' => (int) $wpdb->insert_id,
    ), 200);
}

function mychat_api_update_message(WP_REST_Request $request) {
    global $wpdb;

    $user = mychat_get_authenticated_user($request);

    if (is_wp_error($user)) {
        return $user;
    }

    $room_context = mychat_get_room_context($request, $user);

    if (is_wp_error($room_context)) {
        return $room_context;
    }

    $message_id = absint($request->get_param('message_id'));
    $message = wp_unslash($request->get_param('message'));
    $message = trim(wp_kses($message, array()));
    $message = preg_replace("/\r\n?|\n/", "\n", $message);
    $sql_parts = mychat_get_messages_sql_parts($room_context, (int) $user->id);
    $messages_table = $wpdb->prefix . 'chat_messages';

    if ($message_id <= 0) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'پیام برای ویرایش نامعتبر است.',
        ), 400);
    }

    $existing_message = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT m.id, m.message, m.file_url
            FROM {$messages_table} m
            WHERE {$sql_parts['where']}
                AND m.id = %d
                AND m.user_id = %d
            LIMIT 1",
            $message_id,
            (int) $user->id
        ),
        ARRAY_A
    );

    if (!$existing_message) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'فقط پیام‌های خودت در همین گفتگو قابل ویرایش هستند.',
        ), 404);
    }

    if ($message === '' && empty($existing_message['file_url'])) {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'پیام نمی‌تواند خالی باشد.',
        ), 400);
    }

    $wpdb->update(
        $messages_table,
        array(
            'message' => $message,
            'edited_at' => current_time('mysql'),
        ),
        array(
            'id' => $message_id,
            'user_id' => (int) $user->id,
        ),
        array('%s', '%s'),
        array('%d', '%d')
    );

    return new WP_REST_Response(array(
        'status' => 'success',
        'message' => 'پیام با موفقیت ویرایش شد.',
        'message_id' => $message_id,
        'edited_at' => current_time('mysql'),
        'text' => $message,
    ), 200);
}

function mychat_api_get_messages(WP_REST_Request $request) {
    global $wpdb;

    $user = mychat_get_authenticated_user($request);

    if (is_wp_error($user)) {
        return $user;
    }

    $room_context = mychat_get_room_context($request, $user);

    if (is_wp_error($room_context)) {
        return $room_context;
    }

    $messages_table = $wpdb->prefix . 'chat_messages';
    $users_table = $wpdb->prefix . 'chat_users';
    $last_id = absint($request->get_param('last_id'));
    $before_id = absint($request->get_param('before_id'));
    $loaded_from_id = absint($request->get_param('loaded_from_id'));
    $loaded_to_id = absint($request->get_param('loaded_to_id'));
    $timeout = min(20, max(0, absint($request->get_param('timeout'))));
    $sql_parts = mychat_get_messages_sql_parts($room_context, (int) $user->id);
    $limit = 50;
    $seen_snapshot = mychat_get_seen_snapshot($room_context, (int) $user->id);
    $request_seen_marker = sanitize_text_field((string) $request->get_param('seen_marker'));

    if ($last_id > 0 && $before_id <= 0 && $timeout > 0) {
        $started = time();

        while ((time() - $started) < $timeout) {
            $has_new = (int) $wpdb->get_var(
                "SELECT m.id
                FROM {$messages_table} m
                WHERE {$sql_parts['where']} AND m.id > {$last_id}
                ORDER BY m.id DESC
                LIMIT 1"
            );

            if ($has_new > 0) {
                break;
            }

            if ($request_seen_marker !== '' && !hash_equals($request_seen_marker, $seen_snapshot['marker'])) {
                break;
            }

            sleep(1);
            $seen_snapshot = mychat_get_seen_snapshot($room_context, (int) $user->id);
        }
    }

    if ($before_id > 0) {
        $query = "SELECT * FROM (
            SELECT m.id, m.user_id, m.room_type, m.recipient_id, m.reply_to_id, u.username, m.message, m.file_url, m.file_type, m.edited_at, m.created_at,
                ru.username AS reply_username, rm.message AS reply_message, rm.file_url AS reply_file_url, rm.file_type AS reply_file_type
            FROM {$messages_table} m
            LEFT JOIN {$users_table} u ON u.id = m.user_id
            LEFT JOIN {$messages_table} rm ON rm.id = m.reply_to_id
            LEFT JOIN {$users_table} ru ON ru.id = rm.user_id
            WHERE {$sql_parts['where']} AND m.id < {$before_id}
            ORDER BY m.id DESC
            LIMIT {$limit}
        ) previous_messages ORDER BY id ASC";
    } elseif ($last_id > 0) {
        $query = "SELECT m.id, m.user_id, m.room_type, m.recipient_id, m.reply_to_id, u.username, m.message, m.file_url, m.file_type, m.edited_at, m.created_at,
            ru.username AS reply_username, rm.message AS reply_message, rm.file_url AS reply_file_url, rm.file_type AS reply_file_type
            FROM {$messages_table} m
            LEFT JOIN {$users_table} u ON u.id = m.user_id
            LEFT JOIN {$messages_table} rm ON rm.id = m.reply_to_id
            LEFT JOIN {$users_table} ru ON ru.id = rm.user_id
            WHERE {$sql_parts['where']} AND m.id > {$last_id}
            ORDER BY m.id ASC
            LIMIT {$limit}";
    } else {
        $query = "SELECT * FROM (
            SELECT m.id, m.user_id, m.room_type, m.recipient_id, m.reply_to_id, u.username, m.message, m.file_url, m.file_type, m.edited_at, m.created_at,
                ru.username AS reply_username, rm.message AS reply_message, rm.file_url AS reply_file_url, rm.file_type AS reply_file_type
            FROM {$messages_table} m
            LEFT JOIN {$users_table} u ON u.id = m.user_id
            LEFT JOIN {$messages_table} rm ON rm.id = m.reply_to_id
            LEFT JOIN {$users_table} ru ON ru.id = rm.user_id
            WHERE {$sql_parts['where']}
            ORDER BY m.id DESC
            LIMIT {$limit}
        ) recent_messages ORDER BY id ASC";
    }

    $rows = $wpdb->get_results($query);
    $has_more = false;

    if ($before_id > 0 && !empty($rows)) {
        $oldest_loaded_id = (int) $rows[0]->id;
        $has_more = (bool) $wpdb->get_var(
            "SELECT m.id
            FROM {$messages_table} m
            WHERE {$sql_parts['where']} AND m.id < {$oldest_loaded_id}
            ORDER BY m.id DESC
            LIMIT 1"
        );
    } elseif ($before_id <= 0 && !empty($rows)) {
        $oldest_loaded_id = (int) $rows[0]->id;
        $has_more = (bool) $wpdb->get_var(
            "SELECT m.id
            FROM {$messages_table} m
            WHERE {$sql_parts['where']} AND m.id < {$oldest_loaded_id}
            ORDER BY m.id DESC
            LIMIT 1"
        );
    }

    $messages = json_decode(wp_json_encode($rows, JSON_UNESCAPED_UNICODE), true);
    $messages = mychat_attach_seen_data_to_messages($messages, $room_context, (int) $user->id, $seen_snapshot);

    if ($loaded_from_id <= 0 && !empty($messages)) {
        $loaded_from_id = (int) $messages[0]['id'];
    }

    if ($loaded_to_id <= 0) {
        if (!empty($messages)) {
            $loaded_to_id = (int) $messages[count($messages) - 1]['id'];
        } elseif ($last_id > 0) {
            $loaded_to_id = $last_id;
        }
    }

    $receipts = mychat_get_message_receipts_for_range(
        $room_context,
        (int) $user->id,
        $loaded_from_id,
        $loaded_to_id,
        $seen_snapshot
    );

    return new WP_REST_Response(array(
        'status' => 'success',
        'room_type' => $room_context['room_type'],
        'recipient_id' => $room_context['recipient_id'],
        'has_more' => $has_more,
        'seen_marker' => $seen_snapshot['marker'],
        'receipts' => $receipts,
        'messages' => $messages,
    ), 200);
}