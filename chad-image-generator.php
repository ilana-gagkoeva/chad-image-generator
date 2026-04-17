<?php
/*
Plugin Name: Chad Image Generator
Description: WordPress integration with Chad Image API. Uses temporary image URLs without saving uploaded files to Media Library.
Version: 0.4.0
Author: Ilana Gagkoeva
*/

if (!defined('ABSPATH')) {
    exit;
}

define('CHAD_IMAGE_API_BASE_URL', 'https://ask.chadgpt.ru/api/public');
define('CHAD_IMAGE_TEMP_DIR_NAME', 'chad-temp');
define('CHAD_IMAGE_MAX_FILE_SIZE', 10 * 1024 * 1024); // 10 MB


add_action('admin_menu', function () {
    add_options_page(
        'Chad Image Generator',
        'Chad Image Generator',
        'manage_options',
        'chad-image-generator',
        'chad_image_render_settings_page'
    );
});

add_action('admin_init', function () {
    register_setting('chad_image_settings', 'chad_image_api_key');
});

function chad_image_render_settings_page() {
    ?>
    <div class="wrap">
        <h1>Chad Image Generator</h1>

        <form method="post" action="options.php">
            <?php settings_fields('chad_image_settings'); ?>

            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="chad_image_api_key">API Key</label>
                    </th>
                    <td>
                        <input
                            type="password"
                            id="chad_image_api_key"
                            name="chad_image_api_key"
                            value="<?php echo esc_attr(get_option('chad_image_api_key')); ?>"
                            class="regular-text"
                        >
                        <p class="description">
                            API key from Chad developer dashboard.
                        </p>
                    </td>
                </tr>
            </table>

            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}


add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style(
        'chad-image-generator-css',
        plugin_dir_url(__FILE__) . 'assets/css/chad-image-generator.css',
        [],
        '0.4.0'
    );

    wp_enqueue_script(
        'chad-image-generator-js',
        plugin_dir_url(__FILE__) . 'assets/js/chad-image-generator.js',
        [],
        '0.4.0',
        true
    );

    wp_localize_script('chad-image-generator-js', 'chadImageConfig', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('chad_image_nonce'),
    ]);
});


add_shortcode('chad_image_generator', function () {
    ob_start();
    ?>
    <div class="chad-image-box">
        <h3>Chad Image Generator</h3>

        <label for="chad-image-model">Модель</label>
        <select id="chad-image-model">
            <option value="gemini-2.5-flash-image">Gemini 2.5 Flash Image / Nano Banana</option>
            <option value="gemini-3-pro-image">Gemini 3 Pro Image / Nano Banana Pro</option>

            <option value="seededit-3">Seededit 3</option>
            <option value="seedream-4">Seedream 4</option>

            <option value="flux-kontext-pro">Flux Kontext Pro</option>
            <option value="flux-kontext-max">Flux Kontext Max</option>
            <option value="flux-kontext-multi">Flux Kontext Multi</option>

            <option value="imagen-4">Imagen 4</option>
            <option value="imagen-4-fast">Imagen 4 Fast</option>
            <option value="imagen-4-ultra">Imagen 4 Ultra</option>

            <option value="flux-1-schnell">Flux 1 Schnell</option>
            <option value="flux-1.1-pro">Flux 1.1 Pro</option>
            <option value="flux-1.1-pro-ultra">Flux 1.1 Pro Ultra</option>

            <option value="mj-5.2">Midjourney 5.2</option>
            <option value="mj-6">Midjourney 6</option>
            <option value="mj-6.1">Midjourney 6.1</option>
            <option value="mj-7">Midjourney 7</option>

            <option value="gpt-img-low">GPT Image Low</option>
            <option value="gpt-img-medium">GPT Image Medium</option>
            <option value="gpt-img-high">GPT Image High</option>

            <option value="recraft-v3-svg">Recraft V3 SVG</option>
        </select>

        <label for="chad-image-prompt">Prompt</label>
        <textarea
            id="chad-image-prompt"
            rows="5"
            maxlength="1000"
            placeholder="Например: сделай это фото в стиле рекламной съёмки..."
        ></textarea>

        <label for="chad-image-aspect-ratio">Aspect ratio</label>
        <select id="chad-image-aspect-ratio">
            <option value="1:1">1:1</option>
            <option value="16:9">16:9</option>
            <option value="9:16">9:16</option>
            <option value="4:3">4:3</option>
            <option value="3:4">3:4</option>
            <option value="3:2">3:2</option>
            <option value="2:3">2:3</option>
            <option value="21:9">21:9</option>
        </select>

        <label for="chad-image-size-preset">Size preset</label>
        <select id="chad-image-size-preset">
            <option value="">Default</option>
            <option value="1K">1K</option>
            <option value="2K">2K</option>
            <option value="4K">4K</option>
        </select>

        <label for="chad-image-files">Фото, необязательно</label>
        <input
            type="file"
            id="chad-image-files"
            name="images[]"
            accept="image/jpeg,image/png,image/webp"
            multiple
        >

        <p class="chad-image-help">
            Можно прикрепить до 5 фото. Каждое фото максимум 10 MB.
            Фото не сохраняются в медиабиблиотеку WordPress.
            Они временно кладутся в отдельную папку и удаляются после генерации.
        </p>

        <button type="button" id="chad-image-submit">
            Сгенерировать
        </button>

        <div id="chad-image-status"></div>
        <div id="chad-image-result"></div>
    </div>
    <?php
    return ob_get_clean();
});


add_action('wp_ajax_chad_image_generate', 'chad_image_generate');
add_action('wp_ajax_nopriv_chad_image_generate', 'chad_image_generate');

function chad_image_generate() {
    check_ajax_referer('chad_image_nonce', 'nonce');

    chad_image_cleanup_old_temp_files();

    $api_key = trim((string) get_option('chad_image_api_key'));

    if (empty($api_key)) {
        wp_send_json_error([
            'message' => 'API key is not configured.'
        ], 400);
    }

    $model = isset($_POST['model']) ? sanitize_text_field($_POST['model']) : 'gemini-2.5-flash-image';
    $prompt = isset($_POST['prompt']) ? sanitize_textarea_field($_POST['prompt']) : '';
    $aspect_ratio = isset($_POST['aspect_ratio']) ? sanitize_text_field($_POST['aspect_ratio']) : '1:1';
    $size_preset = isset($_POST['size_preset']) ? sanitize_text_field($_POST['size_preset']) : '';

    if (empty($prompt)) {
        wp_send_json_error([
            'message' => 'Prompt is required.'
        ], 400);
    }

    if (mb_strlen($prompt) > 1000) {
        wp_send_json_error([
            'message' => 'Prompt must be less than 1000 characters.'
        ], 400);
    }

    $allowed_models = [
        'imagen-4',
        'imagen-4-fast',
        'imagen-4-ultra',

        'mj-5.2',
        'mj-6',
        'mj-6.1',
        'mj-7',

        'gemini-2.5-flash-image',
        'gemini-3-pro-image',

        'flux-1-schnell',
        'flux-1.1-pro',
        'flux-1.1-pro-ultra',
        'flux-kontext-pro',
        'flux-kontext-max',
        'flux-kontext-multi',

        'recraft-v3-svg',

        'gpt-img-low',
        'gpt-img-medium',
        'gpt-img-high',

        'seedream-4',
        'seededit-3',
    ];

    if (!in_array($model, $allowed_models, true)) {
        wp_send_json_error([
            'message' => 'Invalid model.'
        ], 400);
    }

    $image_urls = [];
    $temp_file_paths = [];

    if (!empty($_FILES['images']['name'][0])) {
        if (count($_FILES['images']['name']) > 5) {
            wp_send_json_error([
                'message' => 'You can upload up to 5 images.'
            ], 400);
        }

        foreach ($_FILES['images']['name'] as $index => $name) {
            if (empty($name)) {
                continue;
            }

            $single_file = [
                'name'     => $_FILES['images']['name'][$index],
                'type'     => $_FILES['images']['type'][$index],
                'tmp_name' => $_FILES['images']['tmp_name'][$index],
                'error'    => $_FILES['images']['error'][$index],
                'size'     => $_FILES['images']['size'][$index],
            ];

            $temp_upload = chad_image_save_temp_upload($single_file);

            if (is_wp_error($temp_upload)) {
                chad_image_delete_temp_files($temp_file_paths);

                wp_send_json_error([
                    'message' => $temp_upload->get_error_message()
                ], 400);
            }

            $image_urls[] = $temp_upload['url'];
            $temp_file_paths[] = $temp_upload['path'];
        }
    }

    $body = chad_image_build_api_body(
        $api_key,
        $model,
        $prompt,
        $aspect_ratio,
        $size_preset,
        $image_urls
    );

    if (is_wp_error($body)) {
        chad_image_delete_temp_files($temp_file_paths);

        wp_send_json_error([
            'message' => $body->get_error_message()
        ], 400);
    }

    $api_url = CHAD_IMAGE_API_BASE_URL . '/' . rawurlencode($model) . '/imagine';

    $response = wp_remote_post($api_url, [
        'timeout' => 60,
        'headers' => [
            'Content-Type' => 'application/json',
        ],
        'body' => wp_json_encode($body),
    ]);

    if (is_wp_error($response)) {
        chad_image_delete_temp_files($temp_file_paths);

        wp_send_json_error([
            'message' => $response->get_error_message()
        ], 500);
    }

    $status_code = wp_remote_retrieve_response_code($response);
    $raw_body = wp_remote_retrieve_body($response);
    $data = json_decode($raw_body, true);

    if (!is_array($data)) {
        chad_image_delete_temp_files($temp_file_paths);

        wp_send_json_error([
            'message' => 'Invalid API response.',
            'raw' => $raw_body,
        ], 500);
    }

    if ($status_code < 200 || $status_code >= 300 || ($data['status'] ?? '') === 'failed') {
        chad_image_delete_temp_files($temp_file_paths);

        wp_send_json_error([
            'message' => $data['error_message'] ?? 'API request failed.',
            'error_code' => $data['error_code'] ?? '',
            'raw' => $data,
        ], 500);
    }

    $content_id = $data['content_id'] ?? '';

    if (!$content_id) {
        chad_image_delete_temp_files($temp_file_paths);

        wp_send_json_error([
            'message' => 'content_id not found in API response.',
            'raw' => $data,
        ], 500);
    }

    set_transient('chad_image_task_' . $content_id, [
        'status' => 'pending',
        'output' => [],
        'temp_file_paths' => $temp_file_paths,
        'created_at' => time(),
    ], DAY_IN_SECONDS);

    wp_send_json_success([
        'message' => 'Generation started.',
        'content_id' => $content_id,
        'raw' => $data,
    ]);
}


function chad_image_build_api_body($api_key, $model, $prompt, $aspect_ratio, $size_preset, $image_urls) {
    $body = [
        'api_key' => $api_key,
        'prompt' => $prompt,
    ];

    $imagen_models = [
        'imagen-4',
        'imagen-4-fast',
        'imagen-4-ultra',
    ];

    $midjourney_models = [
        'mj-5.2',
        'mj-6',
        'mj-6.1',
        'mj-7',
    ];

    $gemini_models = [
        'gemini-2.5-flash-image',
        'gemini-3-pro-image',
    ];

    $flux_basic_models = [
        'flux-1-schnell',
        'flux-1.1-pro',
        'flux-1.1-pro-ultra',
    ];

    $flux_kontext_models = [
        'flux-kontext-pro',
        'flux-kontext-max',
        'flux-kontext-multi',
    ];

    $gpt_image_models = [
        'gpt-img-low',
        'gpt-img-medium',
        'gpt-img-high',
    ];

    $allowed_aspect_ratios = [
        '1:1',
        '16:9',
        '9:16',
        '4:3',
        '3:4',
        '3:2',
        '2:3',
        '21:9',
    ];

    if (!in_array($aspect_ratio, $allowed_aspect_ratios, true)) {
        $aspect_ratio = '1:1';
    }

    if (
        in_array($model, $imagen_models, true) ||
        in_array($model, $midjourney_models, true) ||
        in_array($model, $flux_basic_models, true) ||
        in_array($model, $flux_kontext_models, true) ||
        in_array($model, $gpt_image_models, true) ||
        $model === 'seedream-4'
    ) {
        $body['aspect_ratio'] = $aspect_ratio;
    }

    if ($model === 'flux-1-schnell') {
        $body['images'] = 1;
    }

    if (($model === 'gemini-3-pro-image' || $model === 'seedream-4') && $size_preset) {
        $allowed_size_presets = ['1K', '2K', '4K'];

        if (in_array($size_preset, $allowed_size_presets, true)) {
            $body['size_preset'] = $size_preset;
        }
    }

  
    if (in_array($model, $gemini_models, true)) {
        if (!empty($image_urls)) {
            $body['image_urls'] = array_slice($image_urls, 0, 5);
        }
    }

  
    if ($model === 'seedream-4') {
        if (!empty($image_urls)) {
            $body['image_urls'] = array_slice($image_urls, 0, 5);
        }
    }


    if (in_array($model, $flux_kontext_models, true)) {
        if (!empty($image_urls)) {
            $body['image_url'] = $image_urls[0];
        } else {
            return new WP_Error(
                'no_image_provided',
                'This model requires one uploaded image.'
            );
        }
    }


    if ($model === 'seededit-3') {
        if (!empty($image_urls)) {
            $body['image_url'] = $image_urls[0];
        } else {
            return new WP_Error(
                'no_image_provided',
                'Seededit requires one uploaded image.'
            );
        }
    }


    $text_only_models = array_merge(
        $imagen_models,
        $midjourney_models,
        $flux_basic_models,
        $gpt_image_models,
        ['recraft-v3-svg']
    );

    if (in_array($model, $text_only_models, true) && !empty($image_urls)) {
        return new WP_Error(
            'model_does_not_support_uploaded_images_here',
            'This model does not support uploaded images. Use Gemini, Seededit, Seedream, or Flux Kontext for image uploads.'
        );
    }

    return $body;
}


function chad_image_save_temp_upload($file) {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return new WP_Error('upload_error', 'Upload failed.');
    }

    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return new WP_Error('invalid_upload', 'Invalid uploaded file.');
    }

    if (!isset($file['size']) || $file['size'] > CHAD_IMAGE_MAX_FILE_SIZE) {
        return new WP_Error('file_too_large', 'Image must be smaller than 10MB.');
    }

    $allowed_mimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    $mime_type = '';

    if (function_exists('mime_content_type')) {
        $mime_type = mime_content_type($file['tmp_name']);
    }

    if (!$mime_type && !empty($file['type'])) {
        $mime_type = $file['type'];
    }

    if (!isset($allowed_mimes[$mime_type])) {
        return new WP_Error('invalid_file_type', 'Only JPG, PNG and WEBP images are allowed.');
    }

    $upload_dir = wp_upload_dir();

    if (!empty($upload_dir['error'])) {
        return new WP_Error('upload_dir_error', $upload_dir['error']);
    }

    $temp_dir = trailingslashit($upload_dir['basedir']) . CHAD_IMAGE_TEMP_DIR_NAME;
    $temp_url = trailingslashit($upload_dir['baseurl']) . CHAD_IMAGE_TEMP_DIR_NAME;

    if (!wp_mkdir_p($temp_dir)) {
        return new WP_Error('mkdir_failed', 'Could not create temporary upload directory.');
    }

    chad_image_protect_temp_directory($temp_dir);

    $extension = $allowed_mimes[$mime_type];
    $filename = wp_generate_uuid4() . '.' . $extension;
    $destination = trailingslashit($temp_dir) . $filename;

    if (!copy($file['tmp_name'], $destination)) {
        return new WP_Error('copy_failed', 'Could not copy uploaded file.');
    }

    @chmod($destination, 0644);

    return [
        'url'  => trailingslashit($temp_url) . $filename,
        'path' => $destination,
    ];
}


function chad_image_protect_temp_directory($temp_dir) {
    $index_file = trailingslashit($temp_dir) . 'index.html';

    if (!file_exists($index_file)) {
        file_put_contents($index_file, '');
    }

    $htaccess_file = trailingslashit($temp_dir) . '.htaccess';

    if (!file_exists($htaccess_file)) {
        file_put_contents($htaccess_file, "Options -Indexes\n<FilesMatch \"\\.(php|php5|phtml)$\">\nDeny from all\n</FilesMatch>\n");
    }
}


function chad_image_delete_temp_files($paths) {
    if (!is_array($paths)) {
        return;
    }

    $upload_dir = wp_upload_dir();
    $temp_dir = realpath(trailingslashit($upload_dir['basedir']) . CHAD_IMAGE_TEMP_DIR_NAME);

    if (!$temp_dir) {
        return;
    }

    foreach ($paths as $path) {
        $real_path = realpath($path);

        if (!$real_path) {
            continue;
        }

        if (strpos($real_path, $temp_dir) !== 0) {
            continue;
        }

        if (file_exists($real_path)) {
            wp_delete_file($real_path);
        }
    }
}


function chad_image_cleanup_old_temp_files() {
    $upload_dir = wp_upload_dir();
    $temp_dir = trailingslashit($upload_dir['basedir']) . CHAD_IMAGE_TEMP_DIR_NAME;

    if (!is_dir($temp_dir)) {
        return;
    }

    $files = glob(trailingslashit($temp_dir) . '*');

    if (!$files) {
        return;
    }

    $max_age = 6 * HOUR_IN_SECONDS;

    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }

        $basename = basename($file);

        if (in_array($basename, ['index.html', '.htaccess'], true)) {
            continue;
        }

        if (time() - filemtime($file) > $max_age) {
            wp_delete_file($file);
        }
    }
}


add_action('wp_ajax_chad_image_check_status', 'chad_image_check_status');
add_action('wp_ajax_nopriv_chad_image_check_status', 'chad_image_check_status');

function chad_image_check_status() {
    check_ajax_referer('chad_image_nonce', 'nonce');

    $api_key = trim((string) get_option('chad_image_api_key'));
    $content_id = isset($_POST['content_id']) ? sanitize_text_field($_POST['content_id']) : '';

    if (empty($api_key)) {
        wp_send_json_error([
            'message' => 'API key is not configured.'
        ], 400);
    }

    if (empty($content_id)) {
        wp_send_json_error([
            'message' => 'Missing content_id.'
        ], 400);
    }

    $response = wp_remote_post(CHAD_IMAGE_API_BASE_URL . '/check', [
        'timeout' => 60,
        'headers' => [
            'Content-Type' => 'application/json',
        ],
        'body' => wp_json_encode([
            'api_key' => $api_key,
            'content_id' => $content_id,
        ]),
    ]);

    if (is_wp_error($response)) {
        wp_send_json_error([
            'message' => $response->get_error_message()
        ], 500);
    }

    $status_code = wp_remote_retrieve_response_code($response);
    $raw_body = wp_remote_retrieve_body($response);
    $data = json_decode($raw_body, true);

    if (!is_array($data)) {
        wp_send_json_error([
            'message' => 'Invalid check response.',
            'raw' => $raw_body,
        ], 500);
    }

    if ($status_code < 200 || $status_code >= 300) {
        wp_send_json_error([
            'message' => $data['error_message'] ?? 'Check request failed.',
            'error_code' => $data['error_code'] ?? '',
            'raw' => $data,
        ], 500);
    }

    if (
        isset($data['status']) &&
        in_array($data['status'], ['completed', 'failed', 'cancelled'], true)
    ) {
        $task = get_transient('chad_image_task_' . $content_id);

        if (is_array($task) && !empty($task['temp_file_paths'])) {
            chad_image_delete_temp_files($task['temp_file_paths']);
        }

        delete_transient('chad_image_task_' . $content_id);
    }

    wp_send_json_success($data);
}