<?php

namespace AATG;

if (! defined('ABSPATH')) {
    exit;
}

class Auto_Upload
{

    public static function init(): void
    {
        add_action('add_attachment', [__CLASS__, 'handle_upload'], 20);
    }

    public static function handle_upload(int $post_id): void
    {
        $post = get_post($post_id);
        if (! $post || 'attachment' !== $post->post_type) {
            return;
        }

        $mime = get_post_mime_type($post_id);
        if (! preg_match('#^image/#', (string) $mime)) {
            return;
        }

        $options = Plugin::get_options();

        // From upload – respect overwrite_existing logic inside generate_for_attachment().
        Plugin::generate_for_attachment($post_id, $options, true);
    }
}
