<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

/**
 * Utilidades RUT chileno (validación módulo 11).
 */
class rut_helper {

    /**
     * @param string $raw
     * @return array{num:int,dv:string}|null
     */
    public static function parse(string $raw): ?array {
        $clean = preg_replace('/[^0-9kK]/', '', $raw);
        if ($clean === '' || strlen($clean) < 2) {
            return null;
        }
        $dv = strtolower(substr($clean, -1));
        $num = (int) substr($clean, 0, -1);
        if ($num <= 0) {
            return null;
        }
        return ['num' => $num, 'dv' => $dv];
    }

    /**
     * @param string $raw
     * @return string Formato 12345678-9
     */
    public static function format(string $raw): string {
        $parsed = self::parse($raw);
        if (!$parsed) {
            return trim($raw);
        }
        return $parsed['num'] . '-' . $parsed['dv'];
    }

    /**
     * @param string $raw
     * @return string Formato 12.345.678-9
     */
    public static function format_display(string $raw): string {
        $parsed = self::parse($raw);
        if (!$parsed) {
            return trim($raw);
        }
        $num = (string) $parsed['num'];
        $formatted = number_format((int) $num, 0, '', '.');
        return $formatted . '-' . $parsed['dv'];
    }

    /**
     * Valida dígito verificador (módulo 11).
     *
     * @param string $raw
     * @return bool
     */
    public static function validate(string $raw): bool {
        $parsed = self::parse($raw);
        if (!$parsed) {
            return false;
        }
        $num = (string) $parsed['num'];
        $sum = 0;
        $mult = 2;
        for ($i = strlen($num) - 1; $i >= 0; $i--) {
            $sum += (int) $num[$i] * $mult;
            $mult = ($mult === 7) ? 2 : $mult + 1;
        }
        $expected = 11 - ($sum % 11);
        if ($expected === 11) {
            $check = '0';
        } else if ($expected === 10) {
            $check = 'k';
        } else {
            $check = (string) $expected;
        }
        return $check === $parsed['dv'];
    }
}
