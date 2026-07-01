<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Google Cloud Vision API — DOCUMENT_TEXT_DETECTION for Chilean ID cards.
 *
 * @see https://cloud.google.com/vision/docs/ocr
 */
class google_vision_ocr {

    /** @var int Request timeout seconds. */
    public const TIMEOUT = 45;

    /**
     * Whether Vision OCR is enabled and has an API key.
     *
     * @return bool
     */
    public static function is_configured(): bool {
        $config = local_moodle_proctor_get_config();
        return !empty($config->enablegooglevision) && self::api_key() !== '';
    }

    /**
     * @return string
     */
    public static function api_key(): string {
        $key = get_config('local_moodle_proctor', 'googlevisionapikey');
        return is_string($key) ? trim($key) : '';
    }

    /**
     * @return string API base URL without trailing slash.
     */
    public static function api_base_url(): string {
        $config = local_moodle_proctor_get_config();
        $region = $config->googlevisionregion ?? '';
        return match ($region) {
            'eu' => 'https://eu-vision.googleapis.com',
            'us' => 'https://us-vision.googleapis.com',
            default => 'https://vision.googleapis.com',
        };
    }

    /**
     * OCR an image file and return parsed ID card fields.
     *
     * @param string $imagepath Absolute path to JPEG/PNG.
     * @return array{success: bool, data: array, error: string, rawtext: string, httpcode: int}
     */
    public static function parse_id_card_file(string $imagepath): array {
        $fail = [
            'success' => false,
            'data' => [],
            'error' => '',
            'rawtext' => '',
            'httpcode' => 0,
        ];

        if (!self::is_configured()) {
            $fail['error'] = get_string('googlevision_not_configured', 'local_moodle_proctor');
            return $fail;
        }

        if (!is_file($imagepath) || !is_readable($imagepath)) {
            $fail['error'] = 'image not readable';
            return $fail;
        }

        $binary = file_get_contents($imagepath);
        if ($binary === false || strlen($binary) < 100) {
            $fail['error'] = 'invalid image';
            return $fail;
        }

        return self::parse_image_binary($binary);
    }

    /**
     * @param string $binary Raw image bytes.
     * @return array{success: bool, data: array, error: string, rawtext: string, httpcode: int}
     */
    public static function parse_image_binary(string $binary): array {
        $fail = [
            'success' => false,
            'data' => [],
            'error' => '',
            'rawtext' => '',
            'httpcode' => 0,
        ];

        $apikey = self::api_key();
        if ($apikey === '') {
            $fail['error'] = get_string('googlevision_not_configured', 'local_moodle_proctor');
            return $fail;
        }

        $payload = [
            'requests' => [[
                'image' => [
                    'content' => base64_encode($binary),
                ],
                'features' => [[
                    'type' => 'DOCUMENT_TEXT_DETECTION',
                ]],
                'imageContext' => [
                    'languageHints' => ['es'],
                ],
            ]],
        ];

        $url = self::api_base_url() . '/v1/images:annotate?key=' . rawurlencode($apikey);

        $curl = new \curl();
        $curl->setHeader(['Content-Type: application/json']);
        $response = $curl->post($url, json_encode($payload));
        $info = $curl->get_info();
        $httpcode = (int) ($info['http_code'] ?? 0);
        $fail['httpcode'] = $httpcode;

        if ($response === false || $httpcode < 200 || $httpcode >= 300) {
            $fail['error'] = self::sanitize_api_error($response, $httpcode);
            return $fail;
        }

        $json = json_decode($response, true);
        if (!is_array($json)) {
            $fail['error'] = 'invalid vision response';
            return $fail;
        }

        if (!empty($json['error']['message'])) {
            $fail['error'] = self::sanitize_api_error((string) $json['error']['message'], $httpcode);
            return $fail;
        }

        $text = self::extract_text_from_response($json);
        $fail['rawtext'] = $text;

        if ($text === '') {
            $fail['error'] = get_string('googlevision_no_text', 'local_moodle_proctor');
            return $fail;
        }

        $parsed = id_card_parser::parse_text($text);
        $parsed['engine'] = 'google-vision';

        return [
            'success' => true,
            'data' => $parsed,
            'error' => '',
            'rawtext' => $text,
            'httpcode' => $httpcode,
        ];
    }

    /**
     * @param array $json Decoded Vision API response.
     * @return string
     */
    protected static function extract_text_from_response(array $json): string {
        $responses = $json['responses'][0] ?? null;
        if (!is_array($responses)) {
            return '';
        }
        if (!empty($responses['fullTextAnnotation']['text'])) {
            return trim((string) $responses['fullTextAnnotation']['text']);
        }
        if (!empty($responses['textAnnotations'][0]['description'])) {
            return trim((string) $responses['textAnnotations'][0]['description']);
        }
        if (!empty($responses['error']['message'])) {
            return '';
        }
        return '';
    }

    /**
     * @param string|false $response
     * @param int $httpcode
     * @return string
     */
    protected static function sanitize_api_error($response, int $httpcode): string {
        $msg = is_string($response) ? trim($response) : '';
        if ($msg !== '') {
            $json = json_decode($msg, true);
            if (is_array($json) && !empty($json['error']['message'])) {
                $msg = (string) $json['error']['message'];
            }
        }
        if ($msg === '') {
            $msg = 'HTTP ' . $httpcode;
        }
        if (strlen($msg) > 500) {
            $msg = substr($msg, 0, 500);
        }
        return $msg;
    }

    /**
     * Status line for admin checklist.
     *
     * @return array{ok: bool, detail: string}
     */
    public static function status(): array {
        if (!self::is_configured()) {
            return [
                'ok' => false,
                'detail' => get_string('googlevision_pending', 'local_moodle_proctor'),
            ];
        }
        return [
            'ok' => true,
            'detail' => get_string('googlevision_ready', 'local_moodle_proctor'),
        ];
    }
}
