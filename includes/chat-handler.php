<?php

if (!defined('ABSPATH')) exit;

function mychat_api_send_message(WP_REST_Request $request) {
    global $wpdb;

    $user = mychat_get_authenticated_user($request);

    if (is_wp_error($user)) {
        return $user;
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
            'message' => $message,
            'file_url' => $file_url,
            'file_type' => $file_type,
            'created_at' => current_time('mysql'),
        ),
        array('%d', '%s', '%s', '%s', '%s')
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

    $messages_table = $wpdb->prefix . 'chat_messages';
    $users_table = $wpdb->prefix . 'chat_users';
    $last_id = absint($request->get_param('last_id'));
    $timeout = min(20, max(0, absint($request->get_param('timeout'))));

    if ($last_id > 0 && $timeout > 0) {
        $started = time();

        while ((time() - $started) < $timeout) {
            $has_new = (int) $wpdb->get_var(
                $wpdb->prepare("SELECT id FROM {$messages_table} WHERE id > %d ORDER BY id DESC LIMIT 1", $last_id)
            );

            if ($has_new > 0) {
                break;
            }

            sleep(1);
        }
    }

    if ($last_id > 0) {
        $query = $wpdb->prepare(
            "SELECT m.id, m.user_id, u.username, m.message, m.file_url, m.file_type, m.created_at
            FROM {$messages_table} m
            LEFT JOIN {$users_table} u ON u.id = m.user_id
            WHERE m.id > %d
            ORDER BY m.id ASC
            LIMIT 50",
            $last_id
        );
    } else {
        $query = "SELECT * FROM (
            SELECT m.id, m.user_id, u.username, m.message, m.file_url, m.file_type, m.created_at
            FROM {$messages_table} m
            LEFT JOIN {$users_table} u ON u.id = m.user_id
            ORDER BY m.id DESC
            LIMIT 50
        ) recent_messages ORDER BY id ASC";
    }

    $rows = $wpdb->get_results($query);

    return new WP_REST_Response(array(
        'status' => 'success',
        'messages' => json_decode(wp_json_encode($rows, JSON_UNESCAPED_UNICODE), true),
    ), 200);
}