<?php

if (!defined('ABSPATH')) exit;



function mychat_install() {

    global $wpdb;



    $charset = $wpdb->get_charset_collate();



    // users table

    $table_users = $wpdb->prefix . "chat_users";

    $sql_users = "CREATE TABLE $table_users (

        id mediumint(9) NOT NULL AUTO_INCREMENT,

        username varchar(50) NOT NULL,

        password varchar(255) NOT NULL,

        created_at datetime DEFAULT CURRENT_TIMESTAMP,

        PRIMARY KEY (id)

    ) $charset;";



    // messages table

    $table_messages = $wpdb->prefix . "chat_messages";

    $sql_messages = "CREATE TABLE $table_messages (

        id mediumint(9) NOT NULL AUTO_INCREMENT,

        user_id mediumint(9) NOT NULL,

        message text NOT NULL,

        created_at datetime DEFAULT CURRENT_TIMESTAMP,

        PRIMARY KEY (id)

    ) $charset;";



    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

    dbDelta($sql_users);

    dbDelta($sql_messages);

}

