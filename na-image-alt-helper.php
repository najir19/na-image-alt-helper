<?php

/**
 * Plugin Name: NA Image ALT Helper
 * Description: Auto-generate clean alternative text for images on upload or in bulk.
 * Version: 1.0.0
 * Author: Najir Ahamed
 * Author URI: https://najirahamed.com
 * Plugin URI: https://github.com/najir19/na-na-image-alt-helper
 * Requires at least: 6.0
 * Tested up to: 6.8
 * Requires PHP: 7.4
 * Text Domain: na-image-alt-helper
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */



defined('ABSPATH') || exit;

define('AATG_VERSION', '1.4.0');
define('AATG_PLUGIN_FILE', __FILE__);
define('AATG_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('AATG_PLUGIN_URL', plugin_dir_url(__FILE__));

// Core + admin.
require_once AATG_PLUGIN_DIR . 'includes/class-aatg.php';
require_once AATG_PLUGIN_DIR . 'admin/class-aatg-admin.php';

// Bootstrap.
add_action(
  'plugins_loaded',
  function () {
    \AATG\Plugin::instance();
    \AATG\Admin::instance();
  }
);

// Auto ALT on upload.
add_action(
  'add_attachment',
  function ($post_id) {
    if (get_post_type($post_id) !== 'attachment') {
      return;
    }
    \AATG\Plugin::instance()->generate_for_attachment($post_id, true);
  }
);
