<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

/**
 * Parse Chilean ID card OCR plain text into structured fields.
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
        $numdoc = self::pick($label['numdoc'], self::extract_document_number($fulltext));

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
        ];
    }

    /**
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
     * @param string $text
     * @return string
     */
    protected static function extract_document_number(string $text): string {
        if (preg_match('/\d{1,2}\s*(?:' . self::MONTHS . ')[A-Z]*\s*\d{4}\s+([\d\.]{8,15})/u', mb_strtoupper($text, 'UTF-8'), $m)) {
            $digits = preg_replace('/[^0-9]/', '', $m[1]);
            if (strlen($digits) >= 8) {
                return $digits;
            }
        }
        if (preg_match('/\b(\d{3}\.\d{3}\.\d{3})\b/u', $text, $m)) {
            return preg_replace('/[^0-9]/', '', $m[1]);
        }
        return '';
    }

    /**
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
     * @param array<int, array{text: string, top: int}> $lines
     * @return array<string, string>
     */
    protected static function parse_from_labels(array $lines): array {
        $names = self::extract_names($lines);
        $apellidos = $names[0];
        $nombres = $names[1];
        $natline = self::value_after($lines, ['NACIONALIDAD'], 1);
        $nacionalidad = self::clean_letters($natline, 2);
        $sexo = '';
        $sexoline = self::value_after($lines, ['SEXO'], 1);
        if (preg_match('/\b([MF])\b/u', mb_strtoupper($sexoline, 'UTF-8'), $sm)) {
            $sexo = $sm[1];
        }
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
            if (preg_match('/\bNOMBRES?\b/u', mb_strtoupper($lines[$i]['text'], 'UTF-8'))) {
                $nomidx = $i;
                break;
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
                if (self::is_label_line($lines[$j]['text'])) {
                    if ($down !== []) {
                        break;
                    }
                    continue;
                }
                $down[] = $lines[$j]['text'];
            }
        }

        // Surnames: the value line directly above the NOMBRES label (Chilean IDs
        // print all surnames on a single line under the APELLIDOS label).
        $up = [];
        for ($k = $nomidx - 1; $k >= 0 && count($up) < 1; $k--) {
            if (self::is_label_line($lines[$k]['text'])) {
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
     * @param string $text
     * @return bool
     */
    protected static function is_label_line(string $text): bool {
        $stripped = self::strip_labels($text);
        return strlen(preg_replace('/[^A-Za-zÁÉÍÓÚÑáéíóúñ]/u', '', $stripped)) < 2;
    }

    /**
     * @param string $text
     * @return string
     */
    protected static function strip_labels(string $text): string {
        $out = $text;
        foreach (self::LABELS as $label) {
            $out = preg_replace('/\b' . preg_quote($label, '/') . '\b/iu', ' ', $out);
        }
        return trim(preg_replace('/\s+/u', ' ', $out));
    }

    /**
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
