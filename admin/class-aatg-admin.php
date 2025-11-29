<?php

namespace AATG;

defined('ABSPATH') || exit;

class Admin
{

  private static $instance = null;

  public static function instance()
  {
    if (null === self::$instance) {
      self::$instance = new self();
    }
    return self::$instance;
  }

  private function __construct()
  {
    add_action('admin_menu', array($this, 'add_menu'));
    add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
  }

  public function add_menu()
  {
    add_media_page(
      __('Auto ALT Text Generator', 'na-image-alt-helper'),
      __('Auto ALT Text', 'na-image-alt-helper'),
      'manage_options',
      'aatg',
      array($this, 'render_page')
    );
  }

  public function enqueue_assets($hook)
  {
    if ('media_page_aatg' !== $hook) {
      return;
    }

    wp_enqueue_style(
      'aatg-admin',
      AATG_PLUGIN_URL . 'assets/admin.css',
      array(),
      AATG_VERSION
    );

    wp_enqueue_script(
      'aatg-admin',
      AATG_PLUGIN_URL . 'assets/admin.js',
      array('jquery'),
      AATG_VERSION,
      true
    );

    $plugin = Plugin::instance();

    wp_localize_script(
      'aatg-admin',
      'AATG',
      array(
        'nonce'            => wp_create_nonce('aatg_nonce'),
        'stats'            => $plugin->get_stats(),
        'i18nGenerateDone' => __('ALT generation completed.', 'na-image-alt-helper'),
        'i18nRevertDone'   => __('Revert completed.', 'na-image-alt-helper'),
        'i18nError'        => __('Something went wrong. Please try again.', 'na-image-alt-helper'),
      )
    );
  }

  public function render_page()
  {
    if (! current_user_can('manage_options')) {
      return;
    }

    $plugin = Plugin::instance();

    // ---- নিরাপদভাবে POST ডাটা নেওয়া ----.
    $nonce_raw = filter_input(INPUT_POST, 'aatg_settings_nonce', FILTER_UNSAFE_RAW);
    $nonce     = $nonce_raw ? sanitize_text_field(wp_unslash($nonce_raw)) : '';

    if ($nonce && wp_verify_nonce($nonce, 'aatg_save_settings')) {
      $raw = array();

      // settings array টাও সরাসরি $_POST থেকে না নিয়ে filter_input দিয়ে আছি.
      $settings_post = filter_input(
        INPUT_POST,
        'aatg_settings',
        FILTER_DEFAULT,
        FILTER_REQUIRE_ARRAY
      );

      if (is_array($settings_post)) {
        foreach ($settings_post as $key => $value) {
          if (is_scalar($value)) {
            // প্রতিটা ভ্যালু আলাদা করে sanitize.
            $raw[$key] = sanitize_text_field(wp_unslash((string) $value));
          }
        }
      }

      $plugin->save_options($raw);

      echo '<div class="notice notice-success"><p>' . esc_html__('Settings saved.', 'na-image-alt-helper') . '</p></div>';
    }

    $options = $plugin->get_options(true);
    $stats   = $plugin->get_stats();
?>
    <div class="wrap aatg-wrap">
      <h1><?php esc_html_e('Auto ALT Text Generator', 'na-image-alt-helper'); ?></h1>

      <form method="post">
        <?php wp_nonce_field('aatg_save_settings', 'aatg_settings_nonce'); ?>

        <h2 class="title"><?php esc_html_e('Settings', 'na-image-alt-helper'); ?></h2>

        <table class="form-table" role="presentation">
          <tbody>
            <tr>
              <th scope="row">
                <label for="aatg-extra-keywords"><?php esc_html_e('Extra Keywords (comma-separated)', 'na-image-alt-helper'); ?></label>
              </th>
              <td>
                <input type="text" class="regular-text" id="aatg-extra-keywords"
                  name="aatg_settings[extra_keywords]"
                  value="<?php echo esc_attr($options['extra_keywords']); ?>" />
                <p class="description">
                  <?php esc_html_e('Optional extra words to blend into ALT text when relevant.', 'na-image-alt-helper'); ?>
                </p>
              </td>
            </tr>

            <tr>
              <th scope="row">
                <label for="aatg-pattern-default"><?php esc_html_e('Default ALT pattern', 'na-image-alt-helper'); ?></label>
              </th>
              <td>
                <input type="text" class="regular-text code" id="aatg-pattern-default"
                  name="aatg_settings[pattern_default]"
                  value="<?php echo esc_attr($options['pattern_default']); ?>" />
                <p class="description">
                  <?php esc_html_e('Used for most images. Tokens will be replaced automatically.', 'na-image-alt-helper'); ?>
                </p>
              </td>
            </tr>

            <tr>
              <th scope="row">
                <label for="aatg-pattern-product"><?php esc_html_e('ALT pattern for WooCommerce products', 'na-image-alt-helper'); ?></label>
              </th>
              <td>
                <input type="text" class="regular-text code" id="aatg-pattern-product"
                  name="aatg_settings[pattern_product]"
                  value="<?php echo esc_attr($options['pattern_product']); ?>" />
                <p class="description">
                  <?php esc_html_e('Used when the image is attached to a WooCommerce product.', 'na-image-alt-helper'); ?>
                </p>
              </td>
            </tr>

            <tr>
              <th scope="row">
                <label for="aatg-pattern-unattached"><?php esc_html_e('ALT pattern for unattached images', 'na-image-alt-helper'); ?></label>
              </th>
              <td>
                <input type="text" class="regular-text code" id="aatg-pattern-unattached"
                  name="aatg_settings[pattern_unattached]"
                  value="<?php echo esc_attr($options['pattern_unattached']); ?>" />
                <p class="description">
                  <?php esc_html_e('Used when the image is not attached to any post or page.', 'na-image-alt-helper'); ?>
                </p>
              </td>
            </tr>

            <tr>
              <th scope="row">
                <label for="aatg-max-length"><?php esc_html_e('Max Length', 'na-image-alt-helper'); ?></label>
              </th>
              <td>
                <input type="number" min="30" max="200" id="aatg-max-length"
                  name="aatg_settings[max_length]"
                  value="<?php echo esc_attr((int) $options['max_length']); ?>" />
                <p class="description">
                  <?php esc_html_e('Maximum characters for generated ALT text.', 'na-image-alt-helper'); ?>
                </p>
              </td>
            </tr>

            <tr>
              <th scope="row">
                <label for="aatg-language"><?php esc_html_e('Language', 'na-image-alt-helper'); ?></label>
              </th>
              <td>
                <input type="text" id="aatg-language"
                  name="aatg_settings[language]"
                  value="<?php echo esc_attr($options['language']); ?>" />
                <p class="description">
                  <?php esc_html_e('Locale code (e.g. en_US, bn_BD). Used for minor tweaks in phrasing.', 'na-image-alt-helper'); ?>
                </p>
              </td>
            </tr>

            <tr>
              <th scope="row"><?php esc_html_e('Overwrite existing ALT', 'na-image-alt-helper'); ?></th>
              <td>
                <label>
                  <input type="checkbox" name="aatg_settings[overwrite]" value="1"
                    <?php checked(! empty($options['overwrite'])); ?> />
                  <?php esc_html_e('When generating, replace existing ALT text as well', 'na-image-alt-helper'); ?>
                </label>
              </td>
            </tr>

            <tr>
              <th scope="row"><?php esc_html_e('Use SEO focus keyword', 'na-image-alt-helper'); ?></th>
              <td>
                <label>
                  <input type="checkbox" name="aatg_settings[use_seo_focus]" value="1"
                    <?php checked(! empty($options['use_seo_focus'])); ?> />
                  <?php esc_html_e('If Yoast or Rank Math is active, blend the focus keyword into ALT text.', 'na-image-alt-helper'); ?>
                </label>
              </td>
            </tr>

            <tr>
              <th scope="row"><?php esc_html_e('Auto keywords from content', 'na-image-alt-helper'); ?></th>
              <td>
                <label>
                  <input type="checkbox" name="aatg_settings[use_auto_keywords]" value="1"
                    <?php checked(! empty($options['use_auto_keywords'])); ?> />
                  <?php esc_html_e('Try to extract a few keywords from the parent post content.', 'na-image-alt-helper'); ?>
                </label>
              </td>
            </tr>

          </tbody>
        </table>

        <p class="submit">
          <button type="submit" class="button button-primary">
            <?php esc_html_e('Save Settings', 'na-image-alt-helper'); ?>
          </button>
        </p>
      </form>

      <h2><?php esc_html_e('Available tokens', 'na-image-alt-helper'); ?></h2>
      <p class="description">
        <?php esc_html_e('Use these tokens inside patterns. They will be replaced with image, post, product and SEO data.', 'na-image-alt-helper'); ?>
      </p>
      <p class="aatg-tokens">
        <code>{title}</code>
        <code>{filename}</code>
        <code>{parent}</code>
        <code>{parent_title}</code>
        <code>{parent_category}</code>
        <code>{parent_tags}</code>
        <code>{product_cat}</code>
        <code>{product_sku}</code>
        <code>{seo_focus}</code>
        <code>{auto_keywords}</code>
        <code>{site}</code>
        <code>{keywords}</code>
      </p>

      <hr />

      <h2><?php esc_html_e('Bulk ALT Tools', 'na-image-alt-helper'); ?></h2>
      <p><?php esc_html_e('Generate accessible, keyword-aware ALT text for all images. Existing ALT values are preserved unless you choose to overwrite.', 'na-image-alt-helper'); ?></p>

      <div class="aatg-bulk-actions">
        <button id="aatg-generate" class="button button-primary">
          <?php esc_html_e('Generate for All', 'na-image-alt-helper'); ?>
        </button>
        <button id="aatg-revert" class="button">
          <?php esc_html_e('Revert All (AATG)', 'na-image-alt-helper'); ?>
        </button>
      </div>

      <div id="aatg-status" class="notice inline" style="display:none;">
        <p></p>
      </div>

      <div class="aatg-metrics">
        <div class="aatg-metric aatg-metric-total">
          <span class="aatg-label"><?php esc_html_e('Total images', 'na-image-alt-helper'); ?></span>
          <span class="aatg-value" id="aatg-total"><?php echo esc_html($stats['total']); ?></span>
        </div>
        <div class="aatg-metric aatg-metric-missing">
          <span class="aatg-label"><?php esc_html_e('Missing ALT', 'na-image-alt-helper'); ?></span>
          <span class="aatg-value" id="aatg-missing"><?php echo esc_html($stats['missing']); ?></span>
        </div>
        <div class="aatg-metric aatg-metric-generated">
          <span class="aatg-label"><?php esc_html_e('Generated by AATG', 'na-image-alt-helper'); ?></span>
          <span class="aatg-value" id="aatg-generated"><?php echo esc_html($stats['generated']); ?></span>
        </div>
      </div>

    </div>
<?php
  }
}
