<?php

if (!defined('ABSPATH')) exit;



function mychat_api_send_message($request) {

    global $wpdb;

    $table = $wpdb->prefix . "chat_messages";



    $user_id = intval($request->get_param('user_id'));

    $message = sanitize_text_field($request->get_param('message'));



    if (!$user_id || !$message) {

        return array(

            'status' => 'error',

            'msg'    => 'Invalid data'

        );

    }



    $wpdb->insert(

        $table,

        array(

            'user_id'    => $user_id,

            'message'    => $message,

            'created_at' => current_time('mysql')

        )

    );



    return array(

        'status' => 'success',

        'msg'    => 'Message stored'

    );

}





function mychat_api_get_messages($request) {

    global $wpdb;

    $table = $wpdb->prefix . "chat_messages";



    $rows = $wpdb->get_results("SELECT * FROM $table ORDER BY id DESC LIMIT 50");



    // نمایش کاراکترهای فارسی بدون Unicode

    return json_decode(json_encode($rows, JSON_UNESCAPED_UNICODE));

}

