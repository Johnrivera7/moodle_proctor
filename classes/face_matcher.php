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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

use local_moodle_proctor\external\compare_faces;

/**
 * Compare a live face with an enrolled reference using the configured engine.
 *
 * Engines (setting "facematchprovider"):
 *  - local: YuNet + SFace on the server (python/models), free, ~0.1 s.
 *  - rekognition: AWS Rekognition CompareFaces, billed per call.
 *  - hybrid: local first; only a local mismatch (or unreadable face) is confirmed with
 *    Rekognition, so the paid call is used just when something looks wrong.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class face_matcher {
    /** @var string */
    public const ENGINE_LOCAL = 'local';
    /** @var string */
    public const ENGINE_REKOGNITION = 'rekognition';
    /** @var string */
    public const ENGINE_HYBRID = 'hybrid';

    /**
     * Configured engine.
     *
     * @return string
     */
    public static function configured_engine(): string {
        $engine = (string) (local_moodle_proctor_get_config()->facematchprovider ?? self::ENGINE_LOCAL);
        return in_array($engine, [self::ENGINE_LOCAL, self::ENGINE_REKOGNITION, self::ENGINE_HYBRID], true)
            ? $engine : self::ENGINE_LOCAL;
    }

    /**
     * Whether the local Python face engine is ready to use.
     *
     * @return bool
     */
    public static function local_available(): bool {
        return python_runner::local_face_engine_ready();
    }

    /**
     * Rekognition configured and under its monthly quota.
     *
     * @return bool
     */
    public static function rekognition_available(): bool {
        return aws_rekognition::is_configured() && face_usage_manager::assert_can_use() === '';
    }

    /**
     * Whether any engine can compare right now.
     *
     * @return bool
     */
    public static function available(): bool {
        return self::local_available() || (self::configured_engine() !== self::ENGINE_LOCAL && self::rekognition_available());
    }

    /**
     * Local SFace threshold (cosine x100).
     *
     * @return float
     */
    public static function local_threshold(): float {
        $value = (float) (local_moodle_proctor_get_config()->facematchthreshold ?? 36);
        return $value > 0 ? $value : 36.0;
    }

    /**
     * Compare a reference face with a live image.
     *
     * @param string $reference JPEG bytes of the enrolled face (ID card or frontal photo).
     * @param string $live JPEG bytes of the live camera frame.
     * @param \stdClass $logctx Usage-log context for Rekognition (userid, courseid, quizid, attemptid, sessionid, source).
     * @return array{ok: bool, matched: bool, similarity: float, threshold: float, provider: string,
     *     facecount: int, faces: array, imagewidth: int, imageheight: int, confirmed: bool, error: string}
     *     facecount: faces in the live image (-1 unknown). ok=false means no engine could decide.
     */
    public static function compare(string $reference, string $live, \stdClass $logctx): array {
        $engine = self::configured_engine();
        $out = self::empty_result();

        if ($engine === self::ENGINE_REKOGNITION) {
            return self::rekognition($reference, $live, $logctx) ?? self::local($reference, $live) ?? $out;
        }

        $local = self::local($reference, $live);
        if ($engine === self::ENGINE_LOCAL) {
            return $local ?? (self::rekognition_available() ? (self::rekognition($reference, $live, $logctx) ?? $out) : $out);
        }

        // Hybrid: trust a local match; confirm anything suspicious with Rekognition.
        if ($local !== null && $local['matched'] && $local['facecount'] === 1) {
            return $local;
        }
        if ($local !== null && $local['facecount'] === 0) {
            // Nobody in front of the camera: nothing for Rekognition to confirm.
            return $local;
        }
        $remote = self::rekognition($reference, $live, $logctx);
        if ($remote === null) {
            return $local ?? $out;
        }
        $remote['confirmed'] = true;
        if ($local !== null) {
            // Keep the local face boxes (Rekognition CompareFaces does not return them here).
            $remote['faces'] = $local['faces'];
            $remote['imagewidth'] = $local['imagewidth'];
            $remote['imageheight'] = $local['imageheight'];
            if ($remote['facecount'] < 0) {
                $remote['facecount'] = $local['facecount'];
            }
        }
        return $remote;
    }

    /**
     * Default face comparison result with every field unset.
     *
     * @return array
     */
    protected static function empty_result(): array {
        return [
            'ok' => false,
            'matched' => false,
            'similarity' => 0.0,
            'threshold' => 0.0,
            'provider' => '',
            'facecount' => -1,
            'faces' => [],
            'imagewidth' => 0,
            'imageheight' => 0,
            'confirmed' => false,
            'error' => '',
        ];
    }

    /**
     * Local YuNet + SFace. Null when unavailable or it failed.
     *
     * @param string $reference
     * @param string $live
     * @return array|null
     */
    protected static function local(string $reference, string $live): ?array {
        if (!self::local_available()) {
            return null;
        }
        $threshold = self::local_threshold();
        $r = python_runner::compare_live_to_reference($reference, $live, (int) round($threshold));
        if (empty($r['ok']) || ($r['engine'] ?? '') !== 'sface') {
            return null;
        }
        $out = self::empty_result();
        $out['ok'] = true;
        $out['provider'] = self::ENGINE_LOCAL;
        $out['threshold'] = $threshold;
        $out['facecount'] = (int) $r['facecount'];
        $out['faces'] = $r['faces'];
        $out['imagewidth'] = (int) $r['imagewidth'];
        $out['imageheight'] = (int) $r['imageheight'];
        $out['similarity'] = round((float) $r['similarity'], 2);
        // Same person = the largest live face matches, even if someone else is also visible.
        $out['matched'] = $out['facecount'] >= 1 && $out['similarity'] >= $threshold;
        return $out;
    }

    /**
     * AWS Rekognition. Null when unavailable (not configured, quota reached, request failed).
     *
     * @param string $reference
     * @param string $live
     * @param \stdClass $logctx
     * @return array|null
     */
    protected static function rekognition(string $reference, string $live, \stdClass $logctx): ?array {
        if (!self::rekognition_available()) {
            return null;
        }
        $threshold = aws_rekognition::similarity_threshold();
        $r = aws_rekognition::compare_faces($reference, $live, $threshold);
        $ctx = clone $logctx;
        $ctx->provider = self::ENGINE_REKOGNITION;
        $ctx->threshold = $threshold;
        $storage = new storage_manager();
        face_usage_manager::record($r, $ctx, $storage->is_ready() ? $storage : null, $reference, $live);

        $out = self::empty_result();
        $out['provider'] = self::ENGINE_REKOGNITION;
        $out['threshold'] = $threshold;
        if (empty($r['ok'])) {
            if (compare_faces::is_no_face_error((string) $r['error'])) {
                // Rekognition rejects images without a face: that is a decision, not a failure.
                $out['ok'] = true;
                $out['facecount'] = 0;
                return $out;
            }
            return null;
        }
        $out['ok'] = true;
        $out['similarity'] = (float) $r['similarity'];
        $out['matched'] = !empty($r['matched']);
        $out['facecount'] = (int) ($r['facecount'] ?? -1);
        return $out;
    }
}
