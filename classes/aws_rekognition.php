<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Amazon Rekognition CompareFaces client (SigV4 signed REST call, no SDK).
 *
 * Compares the face on the ID card with a live selfie and returns a similarity
 * score (0-100). Free tier: 1000 images/month for the first 12 months.
 *
 * @see https://docs.aws.amazon.com/rekognition/latest/APIReference/API_CompareFaces.html
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aws_rekognition {
    /** @var int Request timeout seconds. */
    public const TIMEOUT = 30;

    /** @var string Rekognition service name for SigV4. */
    protected const SERVICE = 'rekognition';

    /**
     * Whether the facial provider is set to Rekognition and credentials exist.
     *
     * @return bool
     */
    public static function is_configured(): bool {
        $config = local_moodle_proctor_get_config();
        return ($config->facematchprovider ?? 'local') === 'rekognition'
            && self::access_key() !== ''
            && self::secret_key() !== ''
            && self::region() !== '';
    }

    /**
     * Whether AWS credentials exist regardless of the active provider.
     *
     * @return bool
     */
    public static function has_credentials(): bool {
        return self::access_key() !== '' && self::secret_key() !== '' && self::region() !== '';
    }

    /**
     * Configured AWS access key id (trimmed).
     *
     * @return string
     */
    public static function access_key(): string {
        $v = get_config('local_moodle_proctor', 'awsaccesskey');
        return is_string($v) ? trim($v) : '';
    }

    /**
     * Configured AWS secret access key (trimmed).
     *
     * @return string
     */
    public static function secret_key(): string {
        $v = get_config('local_moodle_proctor', 'awssecretkey');
        return is_string($v) ? trim($v) : '';
    }

    /**
     * Configured AWS region, defaulting to us-east-1.
     *
     * @return string
     */
    public static function region(): string {
        $v = get_config('local_moodle_proctor', 'awsregion');
        $v = is_string($v) ? trim($v) : '';
        return $v !== '' ? $v : 'us-east-1';
    }

    /**
     * Configured similarity threshold (0-100).
     *
     * @return float
     */
    public static function similarity_threshold(): float {
        $v = get_config('local_moodle_proctor', 'rekognitionthreshold');
        $v = is_numeric($v) ? (float) $v : 80.0;
        return max(0.0, min(100.0, $v));
    }

    /**
     * Rekognition endpoint host for the configured region.
     *
     * @return string Rekognition regional endpoint host.
     */
    public static function host(): string {
        return 'rekognition.' . self::region() . '.amazonaws.com';
    }

    /**
     * Compare a source face against a target image.
     *
     * @param string $sourcebinary Raw bytes of the source image (ID card face).
     * @param string $targetbinary Raw bytes of the target image (live selfie).
     * @param float|null $threshold Optional similarity threshold override.
     * @return array{ok: bool, matched: bool, similarity: float, httpcode: int, error: string, facecount: int}
     *     facecount = faces found in the target (matched + unmatched), -1 when unknown.
     */
    public static function compare_faces(string $sourcebinary, string $targetbinary, ?float $threshold = null): array {
        $threshold = $threshold ?? self::similarity_threshold();
        $result = [
            'ok' => false,
            'matched' => false,
            'similarity' => 0.0,
            'httpcode' => 0,
            'error' => '',
            'facecount' => -1,
        ];

        if (!self::has_credentials()) {
            $result['error'] = get_string('rekognition_not_configured', 'local_moodle_proctor');
            return $result;
        }
        if (strlen($sourcebinary) < 100 || strlen($targetbinary) < 100) {
            $result['error'] = get_string('rekognition_bad_image', 'local_moodle_proctor');
            return $result;
        }

        $payload = json_encode([
            'SimilarityThreshold' => 0,
            'QualityFilter' => 'AUTO',
            'SourceImage' => ['Bytes' => base64_encode($sourcebinary)],
            'TargetImage' => ['Bytes' => base64_encode($targetbinary)],
        ]);

        $response = self::signed_post('CompareFaces', $payload, $result);
        if ($response === null) {
            return $result;
        }

        $json = json_decode($response, true);
        if (!is_array($json)) {
            $result['error'] = get_string('rekognition_bad_response', 'local_moodle_proctor');
            return $result;
        }

        $best = 0.0;
        if (!empty($json['FaceMatches']) && is_array($json['FaceMatches'])) {
            foreach ($json['FaceMatches'] as $match) {
                $sim = (float) ($match['Similarity'] ?? 0);
                if ($sim > $best) {
                    $best = $sim;
                }
            }
        }

        $result['ok'] = true;
        $result['facecount'] = count($json['FaceMatches'] ?? []) + count($json['UnmatchedFaces'] ?? []);
        $result['similarity'] = round($best, 2);
        $result['matched'] = $best >= $threshold;
        return $result;
    }

    /**
     * Perform a SigV4-signed POST to Rekognition.
     *
     * @param string $target Rekognition action (e.g. CompareFaces, DetectFaces).
     * @param string $payload JSON request body.
     * @param array $result Reference filled with error/httpcode on failure.
     * @return string|null Response body on success, null on failure.
     */
    protected static function signed_post(string $target, string $payload, array &$result): ?string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $host = self::host();
        $region = self::region();
        $amztarget = 'RekognitionService.' . $target;
        $contenttype = 'application/x-amz-json-1.1';

        $now = time();
        $amzdate = gmdate('Ymd\THis\Z', $now);
        $datestamp = gmdate('Ymd', $now);
        $payloadhash = hash('sha256', $payload);

        $canonicalheaders = 'content-type:' . $contenttype . "\n"
            . 'host:' . $host . "\n"
            . 'x-amz-content-sha256:' . $payloadhash . "\n"
            . 'x-amz-date:' . $amzdate . "\n"
            . 'x-amz-target:' . $amztarget . "\n";
        $signedheaders = 'content-type;host;x-amz-content-sha256;x-amz-date;x-amz-target';

        $canonicalrequest = "POST\n/\n\n"
            . $canonicalheaders . "\n"
            . $signedheaders . "\n"
            . $payloadhash;

        $scope = $datestamp . '/' . $region . '/' . self::SERVICE . '/aws4_request';
        $stringtosign = "AWS4-HMAC-SHA256\n"
            . $amzdate . "\n"
            . $scope . "\n"
            . hash('sha256', $canonicalrequest);

        $signingkey = self::signing_key($datestamp, $region);
        $signature = hash_hmac('sha256', $stringtosign, $signingkey);

        $authorization = 'AWS4-HMAC-SHA256 '
            . 'Credential=' . self::access_key() . '/' . $scope . ', '
            . 'SignedHeaders=' . $signedheaders . ', '
            . 'Signature=' . $signature;

        $curl = new \curl();
        $curl->setHeader([
            'Content-Type: ' . $contenttype,
            'X-Amz-Date: ' . $amzdate,
            'X-Amz-Target: ' . $amztarget,
            'X-Amz-Content-Sha256: ' . $payloadhash,
            'Authorization: ' . $authorization,
        ]);
        $response = $curl->post('https://' . $host . '/', $payload, [
            'CURLOPT_TIMEOUT' => self::TIMEOUT,
            'CURLOPT_CONNECTTIMEOUT' => 10,
            'CURLOPT_RETURNTRANSFER' => true,
        ]);
        $info = $curl->get_info();
        $httpcode = (int) ($info['http_code'] ?? 0);
        $result['httpcode'] = $httpcode;

        if (!empty($curl->error) && ($response === false || $response === '')) {
            $result['error'] = self::sanitize_error($curl->error, $httpcode);
            return null;
        }
        if ($response === false || $httpcode < 200 || $httpcode >= 300) {
            $result['error'] = self::sanitize_error($response, $httpcode);
            return null;
        }
        return (string) $response;
    }

    /**
     * Derive the SigV4 signing key.
     *
     * @param string $datestamp YYYYMMDD
     * @param string $region
     * @return string Binary signing key.
     */
    protected static function signing_key(string $datestamp, string $region): string {
        $kdate = hash_hmac('sha256', $datestamp, 'AWS4' . self::secret_key(), true);
        $kregion = hash_hmac('sha256', $region, $kdate, true);
        $kservice = hash_hmac('sha256', self::SERVICE, $kregion, true);
        return hash_hmac('sha256', 'aws4_request', $kservice, true);
    }

    /**
     * Turn an AWS error body into a readable message.
     *
     * @param string|false $response
     * @param int $httpcode
     * @return string
     */
    protected static function sanitize_error($response, int $httpcode): string {
        $msg = is_string($response) ? trim($response) : '';
        if ($msg !== '') {
            $json = json_decode($msg, true);
            if (is_array($json)) {
                $type = (string) ($json['__type'] ?? '');
                $detail = (string) ($json['message'] ?? $json['Message'] ?? '');
                $msg = trim($type . ($type !== '' && $detail !== '' ? ': ' : '') . $detail);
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
     * Verify credentials/connectivity with a tiny CompareFaces ping.
     *
     * @return array{ok: bool, httpcode: int, error: string, latency_ms: int, endpoint: string}
     */
    public static function verify_access(): array {
        $endpoint = self::host();
        $out = [
            'ok' => false,
            'httpcode' => 0,
            'error' => '',
            'latency_ms' => 0,
            'endpoint' => $endpoint,
        ];
        if (!self::has_credentials()) {
            $out['error'] = get_string('rekognition_not_configured', 'local_moodle_proctor');
            return $out;
        }

        // Minimal 1x1 JPEG (no face). We only care whether auth/network works:
        // InvalidParameterException (no face) means credentials/endpoint are OK.
        $tiny = base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDABALDA4MChAODQ4SERATGCgaGBoWBwcKCj0dJy0/Pzk8QEB0dFRQUWpiY3N0d3eBh4mGk'
            . '5ycnZ+fn5eXn6ChoqKkpL//2wBDAQcHBwoIChMKChMoGhYaKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgo'
            . 'KCgoKCgoKCj/wAARCAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAAAv/EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAUEQEAA'
            . 'AAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCwAB//2Q==',
            true
        );
        $payload = json_encode([
            'SimilarityThreshold' => 0,
            'SourceImage' => ['Bytes' => base64_encode($tiny)],
            'TargetImage' => ['Bytes' => base64_encode($tiny)],
        ]);

        $start = microtime(true);
        $ref = ['httpcode' => 0, 'error' => ''];
        $response = self::signed_post('CompareFaces', $payload, $ref);
        $out['latency_ms'] = (int) round((microtime(true) - $start) * 1000);
        $out['httpcode'] = $ref['httpcode'];

        if ($response !== null) {
            $out['ok'] = true;
            return $out;
        }

        // A parameter error about missing faces still proves auth + endpoint work.
        if (
            stripos($ref['error'], 'InvalidParameterException') !== false
            || stripos($ref['error'], 'no face') !== false
            || stripos($ref['error'], 'detected in the image') !== false
        ) {
            $out['ok'] = true;
            $out['error'] = '';
            return $out;
        }

        $out['error'] = $ref['error'];
        return $out;
    }

    /**
     * Status line for admin pages.
     *
     * @return array{ok: bool, detail: string}
     */
    public static function status(): array {
        $config = local_moodle_proctor_get_config();
        $provider = $config->facematchprovider ?? 'local';
        if ($provider !== 'rekognition') {
            return [
                'ok' => false,
                'detail' => get_string('rekognition_disabled', 'local_moodle_proctor'),
            ];
        }
        if (!self::has_credentials()) {
            return [
                'ok' => false,
                'detail' => get_string('rekognition_pending', 'local_moodle_proctor'),
            ];
        }
        return [
            'ok' => true,
            'detail' => get_string('rekognition_ready', 'local_moodle_proctor', self::region()),
        ];
    }
}
