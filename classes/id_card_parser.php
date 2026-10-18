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

/**
 * Parse Chilean ID card OCR plain text into structured fields.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class id_card_parser {
    /** @var string */
    protected const MONTHS = 'ENE|FEB|MAR|ABR|MAY|JUN|JUL|AGO|SEP|OCT|NOV|DIC';

    /** @var string[] */
    protected const LABELS = [
        'APELLIDOS', 'APELLIDO', 'NOMBRES', 'NOMBRE', 'NACIONALIDAD', 'SEXO',
        'FECHA', 'NACIMIENTO', 'DOCUMENTO', 'EMISION', 'EMISIÓN', 'VENCIMIENTO',
        'RUN', 'RUT', 'REPUBLICA', 'REPÚBLICA', 'CHILE', 'CEDULA', 'CÉDULA',
        'IDENTIDAD', 'SERVICIO', 'REGISTRO', 'CIVIL', 'NUMERO', 'NÚMERO',
    ];

    /**
     * Build structured ID fields from OCR full text.
     *
     * @param string $fulltext Raw OCR text.
     * @return array<string, mixed>
     */
    public static function parse_text(string $fulltext): array {
        $lines = self::text_to_lines($fulltext);
        $label = self::parse_from_labels($lines);
        $rut = self::pick(
            self::extract_rut($fulltext),
            self::extract_rut(implode("\n", array_column($lines, 'text')))
        );
        $apellidos = $label['apellidos'];
        $nombres = $label['nombres'];
        $fullname = trim($apellidos . ' ' . $nombres);
        $dates = self::find_dates($fulltext);
        $numdoc = self::pick(self::extract_document_number($fulltext, $rut), $label['numdoc']);

        $birthdate = self::pick($label['birthdate'], $dates[0] ?? '');
        $emision = self::pick($label['fechaemision'], $dates[1] ?? '');
        $venc = self::pick($label['fechavenc'], $dates[2] ?? '');
        // Guard: the issue and expiry labels often precede both dates, so the
        // label parser can grab the issue date twice. The expiry is always the
        // latest distinct date printed on the card.
        if ($venc === '' || $venc === $emision) {
            $distinct = array_values(array_unique(array_filter($dates)));
            foreach (array_reverse($distinct) as $d) {
                if ($d !== $emision && $d !== $birthdate) {
                    $venc = $d;
                    break;
                }
            }
        }

        return [
            'rut' => $rut,
            'rutdisplay' => $rut !== '' ? rut_helper::format_display($rut) : '',
            'rutvalid' => $rut !== '' && rut_helper::validate($rut),
            'apellidos' => $apellidos,
            'nombres' => $nombres,
            'fullname' => $fullname !== '' ? $fullname : trim($nombres),
            'birthdate' => $birthdate,
            'nacionalidad' => $label['nacionalidad'],
            'sexo' => $label['sexo'],
            'numdoc' => $numdoc,
            'fechaemision' => $emision,
            'fechavenc' => $venc,
            'fechavenc_ts' => self::parse_card_date($venc),
        ];
    }

    /**
     * Parse a Chilean ID date string ("11 AGO 2031" or "11/08/2031") into a Unix
     * timestamp at midday. Returns 0 when it cannot be parsed.
     *
     * @param string $date
     * @return int
     */
    public static function parse_card_date(string $date): int {
        $date = trim(mb_strtoupper($date, 'UTF-8'));
        if ($date === '') {
            return 0;
        }
        $months = [
            'ENE' => 1, 'FEB' => 2, 'MAR' => 3, 'ABR' => 4, 'MAY' => 5, 'JUN' => 6,
            'JUL' => 7, 'AGO' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DIC' => 12,
        ];
        if (preg_match('/(\d{1,2})\s*(' . self::MONTHS . ')[A-Z]*\s*(\d{4})/u', $date, $m)) {
            $mon = $months[$m[2]] ?? 0;
            if ($mon > 0) {
                return (int) mktime(12, 0, 0, $mon, (int) $m[1], (int) $m[3]);
            }
        }
        if (preg_match('#(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{2,4})#', $date, $m)) {
            $day = (int) $m[1];
            $mon = (int) $m[2];
            $year = (int) $m[3];
            if ($year < 100) {
                $year += 2000;
            }
            if ($mon >= 1 && $mon <= 12) {
                return (int) mktime(12, 0, 0, $mon, $day, $year);
            }
        }
        return 0;
    }

    /**
     * Split OCR text into non-empty lines with a synthetic vertical position.
     *
     * @param string $text
     * @return array<int, array{text: string, top: int}>
     */
    public static function text_to_lines(string $text): array {
        $lines = [];
        $top = 0;
        foreach (preg_split('/\R/u', $text) as $row) {
            $row = trim($row);
            if ($row === '') {
                continue;
            }
            $lines[] = ['text' => $row, 'top' => $top];
            $top += 20;
        }
        return $lines;
    }

    /**
     * Extract the Chilean ID document number. On the card it is printed as
     * "NNN.NNN.NNN" (nine digits, no verifier digit), distinct from the RUN/RUT
     * which is "NN.NNN.NNN-V". The RUT is passed in so it can be excluded.
     *
     * @param string $text
     * @param string $rut Normalized RUT (e.g. "12345678-5") to exclude.
     * @return string
     */
    protected static function extract_document_number(string $text, string $rut = ''): string {
        $rutnum = preg_replace('/[^0-9]/', '', $rut);

        // Number that follows the DOCUMENTO label.
        if (preg_match('/DOCUMENTO[^0-9]{0,40}(\d{2,3}[\.\s]?\d{3}[\.\s]?\d{3})/us', mb_strtoupper($text, 'UTF-8'), $m)) {
            $cand = preg_replace('/[^0-9]/', '', $m[1]);
            if (self::is_valid_docnumber($cand, $rutnum)) {
                return $cand;
            }
        }

        // A grouped nine-digit number that is not the RUT. The RUT's first group
        // has two digits (NN.NNN.NNN) so it never matches this 3-3-3 pattern.
        if (preg_match_all('/\b(\d{3}[\.\s]\d{3}[\.\s]\d{3})(?![\d\-kK])/u', $text, $mm)) {
            foreach ($mm[1] as $group) {
                $cand = preg_replace('/[^0-9]/', '', $group);
                if (self::is_valid_docnumber($cand, $rutnum)) {
                    return $cand;
                }
            }
        }

        return '';
    }

    /**
     * Whether candidate digits can be the document number (right length and not the RUT).
     *
     * @param string $cand Candidate digits.
     * @param string $rutnum RUT digits (verifier included).
     * @return bool
     */
    protected static function is_valid_docnumber(string $cand, string $rutnum): bool {
        $len = strlen($cand);
        if ($len < 8 || $len > 12) {
            return false;
        }
        if ($rutnum !== '' && ($cand === $rutnum || $cand === substr($rutnum, 0, -1))) {
            return false;
        }
        return true;
    }

    /**
     * Find the first RUT in a text and return it as digits-verifier.
     *
     * @param string $text
     * @return string
     */
    public static function extract_rut(string $text): string {
        if ($text === '') {
            return '';
        }
        $normalized = str_replace(['O', 'o'], '0', $text);
        $patterns = [
            '/(\d{1,2})[\.\s]?(\d{3})[\.\s]?(\d{3})[-–]?([\dkK])/u',
            '/(\d{7,8})[-–]?([\dkK])/u',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized, $m)) {
                if (count($m) === 5) {
                    return $m[1] . $m[2] . $m[3] . '-' . strtolower($m[4]);
                }
                return $m[1] . '-' . strtolower($m[2]);
            }
        }
        return '';
    }

    /**
     * Find the dates in a text (textual month or numeric format).
     *
     * @param string $text
     * @return string[]
     */
    public static function find_dates(string $text): array {
        $up = mb_strtoupper($text, 'UTF-8');
        $dates = [];
        if (preg_match_all('/\d{1,2}\s*(?:' . self::MONTHS . ')[A-Z]*\s*\d{4}/u', $up, $m)) {
            $dates = $m[0];
        } else if (preg_match_all('/\d{1,2}[\/\-\.]\d{1,2}[\/\-\.]\d{2,4}/u', $up, $m)) {
            $dates = $m[0];
        }
        return array_values(array_map(static function (string $d): string {
            return trim(preg_replace('/\s+/u', ' ', $d));
        }, $dates));
    }

    /**
     * Parse the front ID card fields using the printed labels as anchors.
     *
     * @param array<int, array{text: string, top: int}> $lines
     * @return array<string, string>
     */
    protected static function parse_from_labels(array $lines): array {
        $names = self::extract_names($lines);
        $apellidos = $names[0];
        $nombres = $names[1];
        $natline = self::value_after($lines, ['NACIONALIDAD'], 1);
        $nacionalidad = self::clean_letters($natline, 2);
        $sexo = self::extract_sexo($lines);
        if ($sexo === '' && preg_match('/\b([MF])\b/u', mb_strtoupper($natline, 'UTF-8'), $sm)) {
            $sexo = $sm[1];
        }
        if (preg_match('/\s[MF]$/u', $nacionalidad)) {
            $nacionalidad = trim(mb_substr($nacionalidad, 0, -2));
        }
        $birthline = self::value_after($lines, ['NACIMIENTO'], 2);
        $birthdates = self::find_dates($birthline);
        $birthdate = $birthdates[0] ?? '';
        $numdoc = '';
        $docline = self::value_after($lines, ['DOCUMENTO', 'NÚMERO DOCUMENTO', 'NUMERO DOCUMENTO'], 1);
        $digits = preg_replace('/[^0-9]/', '', str_replace(['O', 'o'], '0', $docline));
        if ($digits !== '' && preg_match('/\d{8,12}/', $digits, $dm)) {
            $numdoc = $dm[0];
        }
        if ($numdoc === '') {
            $digits = preg_replace('/[^0-9]/', '', str_replace(['O', 'o'], '0', $birthline));
            if ($digits !== '' && preg_match('/\d{8,12}/', $digits, $dm)) {
                $numdoc = $dm[0];
            }
        }
        $emitline = self::value_after($lines, ['EMISION', 'EMISIÓN', 'EMISI'], 3);
        $emitdates = self::find_dates($emitline);
        $fechaemision = $emitdates[0] ?? '';
        $fechavenc = $emitdates[1] ?? '';
        if ($fechavenc === '' || $fechavenc === $fechaemision) {
            $vdates = self::find_dates(self::value_after($lines, ['VENCIMIENTO'], 3));
            foreach ($vdates as $d) {
                if ($d !== $fechaemision) {
                    $fechavenc = $d;
                    break;
                }
            }
        }
        return [
            'apellidos' => $apellidos,
            'nombres' => $nombres,
            'nacionalidad' => $nacionalidad,
            'sexo' => $sexo,
            'birthdate' => $birthdate,
            'numdoc' => $numdoc,
            'fechaemision' => $fechaemision,
            'fechavenc' => $fechavenc,
        ];
    }

    /**
     * Extract surnames and given names using their position relative to the
     * NOMBRES label. On a Chilean ID the surnames are printed above the given
     * names, so we look upward for surnames and downward for names. This is more
     * robust than a plain label lookup when OCR drops the APELLIDOS label.
     *
     * @param array<int, array{text: string, top: int}> $lines
     * @return array{0: string, 1: string}
     */
    protected static function extract_names(array $lines): array {
        $count = count($lines);
        $nomidx = -1;
        for ($i = 0; $i < $count; $i++) {
            $up = mb_strtoupper($lines[$i]['text'], 'UTF-8');
            if (preg_match('/\bNOMBRES?\b/u', $up)) {
                $nomidx = $i;
                break;
            }
            // NOMBRES label read with one wrong letter (e.g. "NOMBRFS", "N0MBRES").
            foreach (preg_split('/[^\p{L}0-9]+/u', $up, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                if (strlen($word) >= 6 && min(levenshtein($word, 'NOMBRES'), levenshtein($word, 'NOMBRE')) <= 1) {
                    $nomidx = $i;
                    break 2;
                }
            }
        }

        if ($nomidx < 0) {
            // No NOMBRES label: fall back to the legacy label lookup.
            return [
                self::clean_letters(self::value_after($lines, ['APELLIDOS', 'APELLIDO'], 2), 3),
                self::clean_letters(self::value_after($lines, ['NOMBRES', 'NOMBRE'], 2), 4),
            ];
        }

        // Given names: inline on the label line, else the lines below it.
        $inlinenom = self::strip_labels($lines[$nomidx]['text']);
        $down = [];
        if (strlen(preg_replace('/[^A-Za-zÁÉÍÓÚÑáéíóúñ]/u', '', $inlinenom)) >= 3) {
            $down[] = $inlinenom;
        } else {
            for ($j = $nomidx + 1; $j < $count && count($down) < 3; $j++) {
                if (self::contains_label($lines[$j]['text'])) {
                    if ($down !== []) {
                        break;
                    }
                    continue;
                }
                $down[] = $lines[$j]['text'];
            }
        }

        // Surnames: the value lines directly above the NOMBRES label, stopping at
        // the APELLIDOS label or any other card label (surnames may span two
        // lines, e.g. "RIVERA" then "GONZÁLEZ").
        $up = [];
        for ($k = $nomidx - 1; $k >= 0 && count($up) < 3; $k--) {
            if (self::contains_label($lines[$k]['text'])) {
                break;
            }
            $up[] = $lines[$k]['text'];
        }
        $up = array_reverse($up);

        $apellidos = trim(implode(' ', $up));
        $nombres = trim(implode(' ', $down));

        // If no surname was found above (OCR dropped the APELLIDOS block) but a
        // block of names was collected below, treat the first line as surnames.
        if ($apellidos === '' && count($down) >= 2) {
            $apellidos = $down[0];
            $nombres = trim(implode(' ', array_slice($down, 1)));
        }

        return [
            self::clean_letters($apellidos, 3),
            self::clean_letters($nombres, 4),
        ];
    }

    /**
     * Value for a label: text on the label line, or else the following non-label lines.
     *
     * @param array<int, array{text: string, top: int}> $lines
     * @param string[] $labels
     * @param int $maxlines
     * @return string
     */
    protected static function value_after(array $lines, array $labels, int $maxlines): string {
        $labelsup = array_map('mb_strtoupper', $labels);
        foreach ($lines as $i => $ln) {
            $up = mb_strtoupper($ln['text'], 'UTF-8');
            $found = false;
            foreach ($labelsup as $lbl) {
                if (mb_strpos($up, $lbl) !== false) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                continue;
            }
            $inline = self::strip_labels($ln['text']);
            if (strlen(preg_replace('/[^A-Za-z0-9]/u', '', $inline)) >= 3) {
                return $inline;
            }
            $collected = [];
            $j = $i + 1;
            while ($j < count($lines) && count($collected) < $maxlines) {
                if (!self::is_label_line($lines[$j]['text'])) {
                    $collected[] = $lines[$j]['text'];
                } else if ($collected !== []) {
                    break;
                }
                $j++;
            }
            if ($collected !== []) {
                return trim(implode(' ', $collected));
            }
        }
        return '';
    }

    /**
     * Whether a line contains only labels (fewer than two letters once labels are removed).
     *
     * @param string $text
     * @return bool
     */
    protected static function is_label_line(string $text): bool {
        $stripped = self::strip_labels($text);
        return strlen(preg_replace('/[^A-Za-zÁÉÍÓÚÑáéíóúñ]/u', '', $stripped)) < 2;
    }

    /**
     * Whether the line contains any known card label word (used as a boundary
     * when collecting multi-line values such as surnames).
     *
     * @param string $text
     * @return bool
     */
    protected static function contains_label(string $text): bool {
        $up = mb_strtoupper($text, 'UTF-8');
        foreach (self::LABELS as $label) {
            if (preg_match('/\b' . preg_quote(mb_strtoupper($label, 'UTF-8'), '/') . '\b/u', $up)) {
                return true;
            }
        }
        foreach (preg_split('/[^\p{L}]+/u', $up, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (self::is_misread_label($word)) {
                return true;
            }
        }
        return false;
    }

    /**
     * A printed label read with one wrong letter (e.g. "AFELLIDOS" for APELLIDOS, "NOMBRFS").
     * Only labels of 6+ letters, so short real surnames are never mistaken for labels.
     *
     * @param string $word Uppercase word.
     * @return bool
     */
    protected static function is_misread_label(string $word): bool {
        $plain = strtr($word, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
        if (strlen($plain) < 6) {
            return false;
        }
        foreach (self::LABELS as $label) {
            $l = strtr(mb_strtoupper($label, 'UTF-8'), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
            if (strlen($l) >= 6 && abs(strlen($l) - strlen($plain)) <= 1 && levenshtein($l, $plain) <= 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Extract the sex marker (M/F), which is often printed on the line following
     * the SEXO label as a single character.
     *
     * @param array<int, array{text: string, top: int}> $lines
     * @return string
     */
    protected static function extract_sexo(array $lines): string {
        $count = count($lines);
        for ($i = 0; $i < $count; $i++) {
            $up = mb_strtoupper($lines[$i]['text'], 'UTF-8');
            if (mb_strpos($up, 'SEXO') === false) {
                continue;
            }
            if (preg_match('/\bSEXO\b[^A-Z]*\b([MF])\b/u', $up, $m)) {
                return $m[1];
            }
            for ($j = $i + 1; $j < $count && $j <= $i + 3; $j++) {
                $t = trim(mb_strtoupper($lines[$j]['text'], 'UTF-8'));
                if (preg_match('/^([MF])$/u', $t)) {
                    return $t;
                }
            }
        }
        return '';
    }

    /**
     * Remove known card labels (including slightly misread ones) from a text.
     *
     * @param string $text
     * @return string
     */
    protected static function strip_labels(string $text): string {
        $out = $text;
        foreach (self::LABELS as $label) {
            $out = preg_replace('/\b' . preg_quote($label, '/') . '\b/iu', ' ', $out);
        }
        // Labels the OCR misread by one letter.
        $out = preg_replace_callback('/\p{L}+/u', static function (array $m): string {
            return self::is_misread_label(mb_strtoupper($m[0], 'UTF-8')) ? ' ' : $m[0];
        }, $out);
        return trim(preg_replace('/\s+/u', ' ', $out));
    }

    /**
     * Keep only the first words of at least two letters, uppercased, with labels removed.
     *
     * @param string $text
     * @param int $maxwords
     * @return string
     */
    protected static function clean_letters(string $text, int $maxwords): string {
        $text = self::strip_labels($text);
        $text = preg_replace('/[^A-Za-zÁÉÍÓÚÑáéíóúñ ]/u', ' ', $text);
        $text = trim(preg_replace('/\s+/u', ' ', mb_strtoupper($text, 'UTF-8')));
        $words = array_values(array_filter(explode(' ', $text), static function (string $w): bool {
            return mb_strlen($w) >= 2;
        }));
        return implode(' ', array_slice($words, 0, $maxwords));
    }

    /**
     * Return the first non-empty value.
     *
     * @param string ...$values
     * @return string
     */
    protected static function pick(string ...$values): string {
        foreach ($values as $v) {
            $v = trim($v);
            if ($v !== '') {
                return $v;
            }
        }
        return '';
    }
}
