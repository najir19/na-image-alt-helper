<?php

namespace AATG;

defined('ABSPATH') || exit;

class Plugin
{

  private static $instance = null;

  /** @var array */
  private $options = array();

  private function __construct()
  {
    $this->get_options(true);

    add_action('wp_ajax_aatg_generate', array($this, 'ajax_generate'));
    add_action('wp_ajax_aatg_revert', array($this, 'ajax_revert'));
  }

  public static function instance()
  {
    if (null === self::$instance) {
      self::$instance = new self();
    }
    return self::$instance;
  }

  /* -------------------------------------------------------------------------
   * Options
   * ---------------------------------------------------------------------- */

  public function get_options($force = false)
  {
    if (! empty($this->options) && ! $force) {
      return $this->options;
    }

    $defaults = array(
      'extra_keywords'     => '',
      'pattern_default'    => '{title} | {keywords} | {site}',
      'pattern_product'    => '{product_cat} | {title} | {site}',
      'pattern_unattached' => '{filename} | {site}',
      'max_length'         => 120,
      'language'           => 'en_US',
      'overwrite'          => false,
      'use_seo_focus'      => true,
      'use_auto_keywords'  => true,
    );

    $saved         = get_option('aatg_settings', array());
    $this->options = wp_parse_args($saved, $defaults);

    return $this->options;
  }

  public function save_options($raw)
  {
    $clean                       = array();
    $clean['extra_keywords']     = isset($raw['extra_keywords']) ? sanitize_text_field($raw['extra_keywords']) : '';
    $clean['pattern_default']    = isset($raw['pattern_default']) ? sanitize_text_field($raw['pattern_default']) : '';
    $clean['pattern_product']    = isset($raw['pattern_product']) ? sanitize_text_field($raw['pattern_product']) : '';
    $clean['pattern_unattached'] = isset($raw['pattern_unattached']) ? sanitize_text_field($raw['pattern_unattached']) : '';
    $clean['max_length']         = isset($raw['max_length']) ? (int) $raw['max_length'] : 120;
    $clean['language']           = isset($raw['language']) ? sanitize_text_field($raw['language']) : 'en_US';
    $clean['overwrite']          = ! empty($raw['overwrite']);
    $clean['use_seo_focus']      = ! empty($raw['use_seo_focus']);
    $clean['use_auto_keywords']  = ! empty($raw['use_auto_keywords']);

    update_option('aatg_settings', $clean);
    $this->options = $clean;
  }

  /* -------------------------------------------------------------------------
   * Stats helpers
   * ---------------------------------------------------------------------- */

  public function get_stats()
  {
    global $wpdb;

    $like_image = $wpdb->esc_like('image/') . '%';

    // Total image attachments.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $total = (int) $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(ID)
         FROM {$wpdb->posts}
         WHERE post_type = %s
           AND post_mime_type LIKE %s
           AND post_status IN ('inherit','publish')",
        'attachment',
        $like_image
      )
    );

    // Attachments missing ALT.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $missing = (int) $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(p.ID)
         FROM {$wpdb->posts} p
         LEFT JOIN {$wpdb->postmeta} m
           ON p.ID = m.post_id
          AND m.meta_key = %s
         WHERE p.post_type = %s
           AND p.post_mime_type LIKE %s
           AND p.post_status IN ('inherit','publish')
           AND (m.meta_id IS NULL OR m.meta_value = '')",
        '_wp_attachment_image_alt',
        'attachment',
        $like_image
      )
    );

    // Attachments that we generated ALT for.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $generated = (int) $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(post_id)
         FROM {$wpdb->postmeta}
         WHERE meta_key = %s",
        '_aatg_generated_alt'
      )
    );

    return array(
      'total'     => $total,
      'missing'   => $missing,
      'generated' => $generated,
    );
  }

  /* -------------------------------------------------------------------------
   * AJAX
   * ---------------------------------------------------------------------- */

  public function ajax_generate()
  {
    check_ajax_referer('aatg_nonce', 'nonce');

    if (! current_user_can('manage_options')) {
      wp_send_json_error(array('message' => 'Permission denied.'));
    }

    $after  = isset($_POST['after']) ? (int) $_POST['after'] : 0;
    $result = $this->process_generate_batch($after);

    wp_send_json_success($result);
  }

  public function ajax_revert()
  {
    check_ajax_referer('aatg_nonce', 'nonce');

    if (! current_user_can('manage_options')) {
      wp_send_json_error(array('message' => 'Permission denied.'));
    }

    $after  = isset($_POST['after']) ? (int) $_POST['after'] : 0;
    $result = $this->process_revert_batch($after);

    wp_send_json_success($result);
  }

  private function process_generate_batch($after)
  {
    $limit = 25;
    $ids   = $this->get_generate_batch($after, $limit);

    if (empty($ids)) {
      return array(
        'done'      => true,
        'after'     => $after,
        'processed' => 0,
        'stats'     => $this->get_stats(),
        'message'   => 'Nothing left to generate.',
      );
    }

    $last  = 0;
    $count = 0;

    foreach ($ids as $id) {
      $last = $id;
      if ($this->generate_for_attachment($id)) {
        ++$count;
      }
    }

    return array(
      'done'      => false,
      'after'     => $last,
      'processed' => $count,
      'stats'     => $this->get_stats(),
      'message'   => 'Processing images…',
    );
  }

  private function process_revert_batch($after)
  {
    $limit = 25;
    $ids   = $this->get_revert_batch($after, $limit);

    if (empty($ids)) {
      return array(
        'done'      => true,
        'after'     => $after,
        'processed' => 0,
        'stats'     => $this->get_stats(),
        'message'   => 'Nothing left to revert.',
      );
    }

    $last  = 0;
    $count = 0;

    foreach ($ids as $id) {
      $last = $id;
      if ($this->revert_attachment($id)) {
        ++$count;
      }
    }

    return array(
      'done'      => false,
      'after'     => $last,
      'processed' => $count,
      'stats'     => $this->get_stats(),
      'message'   => 'Reverting images…',
    );
  }

  private function get_generate_batch($after, $limit)
  {
    global $wpdb;

    $limit = max(1, min(50, (int) $limit));
    $after = (int) $after;

    $like_image = $wpdb->esc_like('image/') . '%';

    if (! empty($this->options['overwrite'])) {
      // All image attachments after the given ID.
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
      $rows = $wpdb->get_col(
        $wpdb->prepare(
          "SELECT ID
           FROM {$wpdb->posts}
           WHERE post_type = %s
             AND post_mime_type LIKE %s
             AND post_status IN ('inherit','publish')
             AND ID > %d
           ORDER BY ID ASC
           LIMIT %d",
          'attachment',
          $like_image,
          $after,
          $limit
        )
      );
    } else {
      // Only attachments that are missing ALT text.
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
      $rows = $wpdb->get_col(
        $wpdb->prepare(
          "SELECT p.ID
           FROM {$wpdb->posts} p
           LEFT JOIN {$wpdb->postmeta} m
             ON p.ID = m.post_id
            AND m.meta_key = '_wp_attachment_image_alt'
           WHERE p.post_type = %s
             AND p.post_mime_type LIKE %s
             AND p.post_status IN ('inherit','publish')
             AND p.ID > %d
             AND (m.meta_id IS NULL OR m.meta_value = '')
           ORDER BY p.ID ASC
           LIMIT %d",
          'attachment',
          $like_image,
          $after,
          $limit
        )
      );
    }

    return array_map('intval', (array) $rows);
  }

  private function get_revert_batch($after, $limit)
  {
    global $wpdb;

    $limit = max(1, min(50, (int) $limit));
    $after = (int) $after;

    // _aatg_generated_alt 
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_col(
      $wpdb->prepare(
        "SELECT post_id
         FROM {$wpdb->postmeta}
         WHERE meta_key = %s
           AND post_id > %d
         ORDER BY post_id ASC
         LIMIT %d",
        '_aatg_generated_alt',
        $after,
        $limit
      )
    );

    return array_map('intval', (array) $rows);
  }

  /* -------------------------------------------------------------------------
   * Per-attachment generate / revert
   * ---------------------------------------------------------------------- */

  public function generate_for_attachment($attachment_id, $upload_context = false)
  {
    $attachment = get_post($attachment_id);

    if (! $attachment || 'attachment' !== $attachment->post_type) {
      return false;
    }

    $mime = get_post_mime_type($attachment);
    if (strpos((string) $mime, 'image/') !== 0) {
      return false;
    }

    $current_alt = (string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true);

    // Respect overwrite flag for bulk runs (upload_context = true always generates).
    if (! $upload_context && empty($this->options['overwrite']) && '' !== $current_alt) {
      return false;
    }

    $context = $this->build_context($attachment);
    $pattern = $this->choose_pattern($attachment);

    if ('' === $pattern) {
      $pattern = '{title}';
    }

    $new_alt = $this->fill_pattern($pattern, $context);
    $new_alt = $this->clean_alt($new_alt);

    if ('' === $new_alt) {
      return false;
    }

    // Store previous ALT for revert.
    if ('' !== $current_alt) {
      update_post_meta($attachment_id, '_aatg_previous_alt', $current_alt);
    } else {
      delete_post_meta($attachment_id, '_aatg_previous_alt');
    }

    update_post_meta($attachment_id, '_wp_attachment_image_alt', $new_alt);
    update_post_meta($attachment_id, '_aatg_generated_alt', 1);

    return true;
  }

  private function revert_attachment($attachment_id)
  {
    $prev = get_post_meta($attachment_id, '_aatg_previous_alt', true);

    if ('' === $prev) {
      delete_post_meta($attachment_id, '_wp_attachment_image_alt');
    } else {
      update_post_meta($attachment_id, '_wp_attachment_image_alt', (string) $prev);
    }

    delete_post_meta($attachment_id, '_aatg_previous_alt');
    delete_post_meta($attachment_id, '_aatg_generated_alt');

    return true;
  }

  /* -------------------------------------------------------------------------
   * Pattern + context
   * ---------------------------------------------------------------------- */

  private function choose_pattern(\WP_Post $attachment)
  {
    $parent_id = (int) $attachment->post_parent;

    if ($parent_id && 'product' === get_post_type($parent_id) && ! empty($this->options['pattern_product'])) {
      return $this->options['pattern_product'];
    }

    if (! $parent_id && ! empty($this->options['pattern_unattached'])) {
      return $this->options['pattern_unattached'];
    }

    return $this->options['pattern_default'];
  }

  private function build_context(\WP_Post $attachment)
  {
    $ctx       = array();
    $ctx['id'] = $attachment->ID;

    $file = get_attached_file($attachment->ID);
    $name = $file ? pathinfo($file, PATHINFO_FILENAME) : '';

    $parent_id    = (int) $attachment->post_parent;
    $parent_title = $parent_id ? get_the_title($parent_id) : '';

    $ctx['title']        = $attachment->post_title;
    $ctx['filename']     = $name;
    $ctx['parent']       = $parent_title;
    $ctx['parent_title'] = $parent_title;
    $ctx['site']         = get_bloginfo('name');
    $ctx['keywords']     = $this->options['extra_keywords'];

    // Parent tax data.
    $ctx['parent_category'] = '';
    $ctx['parent_tags']     = '';

    if ($parent_id) {
      $cats = get_the_terms($parent_id, 'category');
      if ($cats && ! is_wp_error($cats)) {
        $ctx['parent_category'] = $cats[0]->name;
      }
      $tags = get_the_terms($parent_id, 'post_tag');
      if ($tags && ! is_wp_error($tags)) {
        $names              = wp_list_pluck($tags, 'name');
        $ctx['parent_tags'] = implode(', ', $names);
      }
    }

    // WooCommerce product data.
    $ctx['product_cat'] = '';
    $ctx['product_sku'] = '';

    if ($parent_id && 'product' === get_post_type($parent_id)) {
      $terms = get_the_terms($parent_id, 'product_cat');
      if ($terms && ! is_wp_error($terms)) {
        $ctx['product_cat'] = $terms[0]->name;
      }
      $sku = get_post_meta($parent_id, '_sku', true);
      if ($sku) {
        $ctx['product_sku'] = $sku;
      }
    }

    // SEO focus keyword.
    $ctx['seo_focus'] = '';
    if (! empty($this->options['use_seo_focus']) && $parent_id) {
      $ctx['seo_focus'] = $this->get_seo_focus_keyword($parent_id);
    }

    // Auto keywords from content.
    $ctx['auto_keywords'] = '';
    if (! empty($this->options['use_auto_keywords']) && $parent_id) {
      $ctx['auto_keywords'] = $this->get_auto_keywords($parent_id);
    }

    return $ctx;
  }

  private function fill_pattern($pattern, $context)
  {
    return preg_replace_callback(
      '/\{([a-z0-9_]+)\}/i',
      function ($m) use ($context) {
        $key = $m[1];
        return isset($context[$key]) ? $context[$key] : '';
      },
      $pattern
    );
  }

  private function clean_alt($text)
  {
    $text = wp_strip_all_tags((string) $text);
    $text = trim(preg_replace('/\s+/', ' ', $text));

    $max = (int) $this->options['max_length'];
    if ($max > 0 && strlen($text) > $max) {
      $text = mb_substr($text, 0, $max);
    }

    return $text;
  }

  private function get_seo_focus_keyword($post_id)
  {
    $post_id = (int) $post_id;

    // Yoast.
    $yoast = get_post_meta($post_id, '_yoast_wpseo_focuskw', true);
    if (! $yoast) {
      $yoast = get_post_meta($post_id, '_yoast_wpseo_focuskw_text_input', true);
    }
    if ($yoast) {
      return (string) $yoast;
    }

    // Rank Math.
    $rank_math = get_post_meta($post_id, 'rank_math_focus_keyword', true);
    if ($rank_math) {
      if (is_array($rank_math)) {
        $rank_math = reset($rank_math);
      }
      return (string) $rank_math;
    }

    return '';
  }

  private function get_auto_keywords($post_id)
  {
    $content = get_post_field('post_content', $post_id);
    if (! $content) {
      return '';
    }

    $content = strtolower(wp_strip_all_tags($content));
    $content = preg_replace('/[^a-z0-9\s]/', ' ', $content);
    $words   = preg_split('/\s+/', $content);

    $stop = array(
      'the',
      'and',
      'for',
      'with',
      'this',
      'that',
      'from',
      'your',
      'you',
      'are',
      'our',
      'was',
      'have',
      'has',
      'will',
      'not',
      'but',
      'can',
      'all',
      'any',
      'get',
      'more',
      'into',
      'onto',
      'then',
      'than',
      'also',
      'about',
      'shop',
      'cart',
      'product',
      'products',
      'page',
      'read',
      'here',
    );

    $freq = array();

    foreach ($words as $w) {
      if ('' === $w || strlen($w) < 4) {
        continue;
      }
      if (in_array($w, $stop, true)) {
        continue;
      }
      if (! isset($freq[$w])) {
        $freq[$w] = 0;
      }
      ++$freq[$w];
    }

    if (empty($freq)) {
      return '';
    }

    arsort($freq);
    $top = array_slice(array_keys($freq), 0, 3);

    return implode(', ', $top);
  }
}
