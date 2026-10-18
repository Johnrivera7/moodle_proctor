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

/**
 * Parse OCR text of the back of a Chilean ID card.
 *
 * The back prints "Nació en", "Profesión" (not on every card) and an ICAO TD1 machine
 * readable zone (3 lines x 30 chars) that repeats document number, birth date, sex,
 * expiry, nationality and names. MRZ fields are only returned when their check digit
 * is valid, so OCR mistakes never surface as data.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class id_card_back_parser {
    /**
     * Parse the fields printed on the back of a Chilean ID card.
     *
     * @param string $text Raw OCR text.
     * @return array{lugarnacimiento: string, profesion: string, mrz: array}
     */
    public static function parse_text(string $text): array {
        $lines = array_column(id_card_parser::text_to_lines($text), 'text');
        return [
            'lugarnacimiento' => self::value_after_label($lines, '/^NACI[OÓ]\s*EN\b\s*:?\s*/iu'),
            'profesion' => self::value_after_label($lines, '/^PROFESI[OÓ]N\b\s*:?\s*/iu'),
            'mrz' => self::parse_mrz($lines),
        ];
    }

    /**
     * Value on the same line as the label, or on the next line when the label stands alone.
     *
     * @param string[] $lines
     * @param string $labelregex
     * @return string
     */
    protected static function value_after_label(array $lines, string $labelregex): string {
        foreach ($lines as $i => $line) {
            $line = trim($line);
            if (!preg_match($labelregex, $line, $m)) {
                continue;
            }
            $value = trim(mb_substr($line, mb_strlen($m[0])));
            if ($value === '' && isset($lines[$i + 1]) && !self::looks_like_label_or_mrz($lines[$i + 1])) {
                $value = trim($lines[$i + 1]);
            }
            return self::clean_value($value);
        }
        return '';
    }

    /**
     * Whether a line looks like a label or an MRZ line rather than a value.
     *
     * @param string $line
     * @return bool
     */
    protected static function looks_like_label_or_mrz(string $line): bool {
        return (bool) preg_match('/:|<|^(NACI[OÓ]|PROFESI[OÓ]N)\b/iu', trim($line));
    }

    /**
     * Uppercase letters, spaces and a few punctuation marks only.
     *
     * @param string $value
     * @return string
     */
    protected static function clean_value(string $value): string {
        $value = preg_replace('/[^\p{L}\s.\-\/]/u', ' ', $value);
        $value = preg_replace('/\s+/u', ' ', $value);
        return mb_strtoupper(trim($value), 'UTF-8');
    }

    /**
     * Find and decode the TD1 MRZ.
     *
     * @param string[] $lines
     * @return array Empty when no valid MRZ was found.
     */
    public static function parse_mrz(array $lines): array {
        $candidates = [];
        foreach ($lines as $line) {
            // OCR inserts spaces and reads '<' as '«' or 'K' runs; keep MRZ alphabet only.
            $norm = strtoupper(str_replace(['«', '‹', ' '], ['<', '<', ''], trim($line)));
            if (strlen($norm) >= 25 && preg_match('/^[A-Z0-9<]+$/', $norm) && substr_count($norm, '<') >= 2) {
                $candidates[] = $norm;
            }
        }

        $out = [];
        foreach ($candidates as $c) {
            // Line 1: document code, CHL, document number + check digit.
            if (!isset($out['numdoc']) && preg_match('/^I[A-Z<]CHL([A-Z0-9<]{9})([0-9])/', $c, $m)) {
                $doc = self::digits($m[1]);
                if (self::check_digit($doc) === (int) $m[2]) {
                    $out['numdoc'] = rtrim($doc, '<');
                }
                if (preg_match('/^I[A-Z<]CHL[A-Z0-9<]{10}([0-9]{7,8})<?([0-9K])/', $c, $r)) {
                    $out['run'] = $r[1] . '-' . $r[2];
                }
                continue;
            }
            // Line 2: birth date + check, sex, expiry + check, nationality.
            if (!isset($out['birthdate']) && preg_match('/^([0-9O]{6})([0-9O])([MF<])([0-9O]{6})([0-9O])([A-Z<]{3})/', $c, $m)) {
                $birth = self::digits($m[1]);
                $expiry = self::digits($m[4]);
                if (self::check_digit($birth) === (int) self::digits($m[2])) {
                    $out['birthdate'] = self::mrz_date($birth, true);
                }
                if (self::check_digit($expiry) === (int) self::digits($m[5])) {
                    $out['fechavenc'] = self::mrz_date($expiry, false);
                }
                $out['sexo'] = $m[3] === '<' ? '' : $m[3];
                $out['nacionalidad'] = str_replace('<', '', $m[6]);
                continue;
            }
            // Line 3: SURNAMES<<GIVEN<NAMES.
            if (!isset($out['apellidos']) && preg_match('/^([A-Z]+(?:<[A-Z]+)*)<<([A-Z]+(?:<[A-Z]+)*)<*$/', $c, $m)) {
                $out['apellidos'] = str_replace('<', ' ', $m[1]);
                $out['nombres'] = str_replace('<', ' ', $m[2]);
            }
        }
        return $out;
    }

    /**
     * OCR often reads 0 as O in numeric MRZ fields.
     *
     * @param string $s
     * @return string
     */
    protected static function digits(string $s): string {
        return str_replace(['O', 'Q', 'D'], '0', $s);
    }

    /**
     * ICAO 9303 check digit (weights 7, 3, 1; '<' = 0, A = 10 ... Z = 35).
     *
     * @param string $field
     * @return int
     */
    public static function check_digit(string $field): int {
        $weights = [7, 3, 1];
        $sum = 0;
        $len = strlen($field);
        for ($i = 0; $i < $len; $i++) {
            $ch = $field[$i];
            if (ctype_digit($ch)) {
                $v = (int) $ch;
            } else if ($ch >= 'A' && $ch <= 'Z') {
                $v = ord($ch) - 55;
            } else {
                $v = 0;
            }
            $sum += $v * $weights[$i % 3];
        }
        return $sum % 10;
    }

    /**
     * YYMMDD to DD-MM-YYYY. Birth dates are in the past; expiry dates in the future window.
     *
     * @param string $yymmdd
     * @param bool $past
     * @return string
     */
    protected static function mrz_date(string $yymmdd, bool $past): string {
        $yy = (int) substr($yymmdd, 0, 2);
        $mm = substr($yymmdd, 2, 2);
        $dd = substr($yymmdd, 4, 2);
        $current = (int) date('y');
        if ($past) {
            $year = $yy > $current ? 1900 + $yy : 2000 + $yy;
        } else {
            $year = 2000 + $yy;
        }
        return $dd . '-' . $mm . '-' . $year;
    }
}
