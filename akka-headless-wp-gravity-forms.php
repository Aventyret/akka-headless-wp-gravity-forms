<?php
/*
Plugin Name: Akka Headless WP – Gravity Forms
Plugin URI: https://github.com/aventyret/akka-wp/blob/main/plugins/akka-headless-wp-gravity-forms
Description: Gravity Forms plugin for Akka
Author: Mediakooperativet, Äventyret
Author URI: https://aventyret.com
Version: 3.0.0
*/

if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)){
    die('Invalid URL');
}

if (defined('AKKA_HEADLESS_WP_GF'))
{
    die('Invalid plugin access');
}

define('AKKA_HEADLESS_WP_GF',  __FILE__ );
define('AKKA_HEADLESS_WP_GF_DIR', plugin_dir_path( __FILE__ ));
define('AKKA_HEADLESS_WP_GF_URI', plugin_dir_url( __FILE__ ));
define('AKKA_HEADLESS_WP_GF_VER', "3.0.0");

require_once(AKKA_HEADLESS_WP_GF_DIR . 'includes/akka-gf-api.php');
require_once(AKKA_HEADLESS_WP_GF_DIR . 'public/akka-gf-hooks.php');
