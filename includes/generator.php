<?php

/**
 * Backwards–compat generator stub.
 *
 * All generation logic now lives in AATG\Plugin::generate_for_attachment().
 */

namespace AATG;

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Kept only for backward compatibility.
 */
class Generator
{

  public static function generate_for_attachment(int $attachment_id, array $options): bool
  {
    return Plugin::generate_for_attachment($attachment_id, $options);
  }
}
