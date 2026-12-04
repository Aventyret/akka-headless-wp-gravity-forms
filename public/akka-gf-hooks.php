<?php

add_filter('akka_allowed_blocks', 'Akka\GravityFormsApi::allowed_blocks');

add_filter('pre_render_block', 'Akka\GravityFormsApi::pre_render_block', 10, 2);

add_filter('pre_do_shortcode_tag', 'Akka\GravityFormsApi::pre_do_shortcode_tag', 10, 3);

add_action('gform_after_save_form', 'Akka\Utils::flush_frontend_cache');
add_action('gform_post_form_trashed', 'Akka\Utils::flush_frontend_cache');
add_action('gform_post_form_restored', 'Akka\Utils::flush_frontend_cache');
add_action('gform_post_form_activated', 'Akka\Utils::flush_frontend_cache');
add_action('gform_post_form_deactivated', 'Akka\Utils::flush_frontend_cache');

add_action('rest_api_init', function () {
    if (!defined('AKKA_API_BASE')) {
        return;
    }

    register_rest_route(AKKA_API_BASE, '/gf/forms/(?P<form_id>[0-9]+)', [
        'methods' => 'GET',
        'callback' => 'Akka\GravityFormsApi::get_form',
        'permission_callback' => 'Akka\Router::require_proxy_header_or_editor',
    ]);

    register_rest_route(AKKA_API_BASE, '/gf/forms/(?P<form_id>[0-9]+)/submissions', [
        'methods' => 'POST',
        'callback' => 'Akka\GravityFormsApi::submit_form',
        'permission_callback' => 'Akka\Router::can_post_content',
    ]);

    register_rest_route(AKKA_API_BASE, '/gf/submit/(?P<form_id>[0-9]+)', [
        'methods' => 'POST',
        'callback' => 'Akka\GravityFormsApi::submit_form',
        'permission_callback' => 'Akka\Router::can_post_content',
    ]);
});
