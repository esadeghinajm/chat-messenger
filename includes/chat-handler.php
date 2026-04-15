<?php

if (!defined('ABSPATH')) exit;

function mychat_get_room_context(WP_REST_Request $request, $user) {
    global $wpdb;

    $room_type = sanitize_key((string) $request->get_param('room_type'));
    $room_type = $room_type === 'direct' ? 'direct' : 'global';
    $recipient_id = absint($request->get_param('recipient_id'));

    if ($room_type === 'direct') {
        if (!$recipient_id || $recipient_id === (int) $user->id) {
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
        'label' => 'اتاق همگانی',
    );
}

function mychat_api_get_contacts(WP_REST_Request $request) {
    global $wpdb;

    $user = mychat_get_authenticated_user($request);

    if (is_wp_error($user)) {
        return $user;
    }

    $users = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, username FROM {$wpdb->prefix}chat_users WHERE id != %d ORDER BY username ASC",
            $user->id
        )
    );

    return new WP_REST_Response(array(
        'status' => 'success',
        'rooms' => array(
            array(
                'id' => 'global',
                'type' => 'global',
                'title' => 'اتاق همگانی',
            ),
        ),
        'users' => json_decode(wp_json_encode($users, JSON_UNESCAPED_UNICODE), true),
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

    $message = wp_kses_post(wp_unslash($request->get_param('message')));
    $message = trim(wp_strip_all_tags($message, true));
    $file_url = '';
    $file_type = 'text';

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
                    'mp4|m4v' => 'video/mp4',
                    'mov' => 'video/quicktime',
                    'webm' => 'video/webm',
                    'mp3' => 'audio/mpeg',
                    'wav' => 'audio/wav',
                    'ogg|oga' => 'audio/ogg',
                    'm4a' => 'audio/mp4',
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
            'message' => $message,
            'file_url' => $file_url,
            'file_type' => $file_type,
            'created_at' => current_time('mysql'),
        ),
        array('%d', '%s', '%d', '%s', '%s', '%s', '%s')
    );

    return new WP_REST_Response(array(
        'status' => 'success',
        'message' => 'Message stored',
        'last_id' => (int) $wpdb->insert_id,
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
    $timeout = min(20, max(0, absint($request->get_param('timeout'))));
    $sql_parts = mychat_get_messages_sql_parts($room_context, (int) $user->id);

    if ($last_id > 0 && $timeout > 0) {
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

            sleep(1);
        }
    }

    if ($last_id > 0) {
        $query = "SELECT m.id, m.user_id, m.room_type, m.recipient_id, u.username, m.message, m.file_url, m.file_type, m.created_at
            FROM {$messages_table} m
            LEFT JOIN {$users_table} u ON u.id = m.user_id
            WHERE {$sql_parts['where']} AND m.id > {$last_id}
            ORDER BY m.id ASC
            LIMIT 50";
    } else {
        $query = "SELECT * FROM (
            SELECT m.id, m.user_id, m.room_type, m.recipient_id, u.username, m.message, m.file_url, m.file_type, m.created_at
            FROM {$messages_table} m
            LEFT JOIN {$users_table} u ON u.id = m.user_id
            WHERE {$sql_parts['where']}
            ORDER BY m.id DESC
            LIMIT 50
        ) recent_messages ORDER BY id ASC";
    }

    $rows = $wpdb->get_results($query);

    return new WP_REST_Response(array(
        'status' => 'success',
        'room_type' => $room_context['room_type'],
        'recipient_id' => $room_context['recipient_id'],
        'messages' => json_decode(wp_json_encode($rows, JSON_UNESCAPED_UNICODE), true),
    ), 200);
}