<?php

if (!defined('ABSPATH')) exit;

function mychat_install() {
    global $wpdb;

    $charset = $wpdb->get_charset_collate();

    $table_users = $wpdb->prefix . 'chat_users';
    $sql_users = "CREATE TABLE {$table_users} (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        username varchar(50) NOT NULL,
        password varchar(255) NOT NULL,
        last_token varchar(128) NOT NULL DEFAULT '',
        last_active_at datetime DEFAULT NULL,
        theme_preference varchar(20) NOT NULL DEFAULT 'light',
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY username (username),
        KEY last_active_at (last_active_at)
    ) {$charset};";

    $table_messages = $wpdb->prefix . 'chat_messages';
    $sql_messages = "CREATE TABLE {$table_messages} (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        user_id mediumint(9) NOT NULL,
        room_type varchar(20) NOT NULL DEFAULT 'global',
        recipient_id mediumint(9) DEFAULT NULL,
        reply_to_id mediumint(9) DEFAULT NULL,
        message longtext NULL,
        file_url text NULL,
        file_type varchar(40) NOT NULL DEFAULT 'text',
        edited_at datetime DEFAULT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY user_id (user_id),
        KEY room_type (room_type),
        KEY recipient_id (recipient_id),
        KEY reply_to_id (reply_to_id),
        KEY edited_at (edited_at),
        KEY created_at (created_at)
    ) {$charset};";

    $table_reads = $wpdb->prefix . 'chat_reads';
    $sql_reads = "CREATE TABLE {$table_reads} (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        user_id mediumint(9) NOT NULL,
        room_type varchar(20) NOT NULL DEFAULT 'global',
        recipient_id mediumint(9) NOT NULL DEFAULT 0,
        last_seen_id mediumint(9) NOT NULL DEFAULT 0,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY user_room (user_id, room_type, recipient_id),
        KEY last_seen_id (last_seen_id)
    ) {$charset};";

    $table_admin_logs = $wpdb->prefix . 'chat_admin_logs';
    $sql_admin_logs = "CREATE TABLE {$table_admin_logs} (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        admin_user_id mediumint(9) NOT NULL,
        target_user_id mediumint(9) NOT NULL DEFAULT 0,
        action varchar(40) NOT NULL,
        details longtext NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY admin_user_id (admin_user_id),
        KEY target_user_id (target_user_id),
        KEY action (action),
        KEY created_at (created_at)
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql_users);
    dbDelta($sql_messages);
    dbDelta($sql_reads);
    dbDelta($sql_admin_logs);
    update_option('mychat_db_version', MYCHAT_VERSION);
}