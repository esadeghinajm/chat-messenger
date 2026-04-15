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
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY username (username)
    ) {$charset};";

    $table_messages = $wpdb->prefix . 'chat_messages';
    $sql_messages = "CREATE TABLE {$table_messages} (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        user_id mediumint(9) NOT NULL,
        room_type varchar(20) NOT NULL DEFAULT 'global',
        recipient_id mediumint(9) DEFAULT NULL,
        message longtext NULL,
        file_url text NULL,
        file_type varchar(40) NOT NULL DEFAULT 'text',
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY user_id (user_id),
        KEY room_type (room_type),
        KEY recipient_id (recipient_id),
        KEY created_at (created_at)
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql_users);
    dbDelta($sql_messages);
    update_option('mychat_db_version', MYCHAT_VERSION);
}