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
 * Gestión del campo personalizado RUT en el perfil de usuario Moodle.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class profile_rut_manager {
    /** @var string Default shortname of the RUT profile field. */
    public const DEFAULT_SHORTNAME = 'rut';

    /**
     * Configured shortname of the RUT profile field.
     *
     * @return string
     */
    public static function get_config_shortname(): string {
        $shortname = (string) get_config('local_moodle_proctor', 'rutprofileshortname');
        if ($shortname === '') {
            $shortname = self::DEFAULT_SHORTNAME;
        }
        return clean_param($shortname, PARAM_ALPHANUMEXT);
    }

    /**
     * Busca un campo de perfil RUT existente en el sitio.
     *
     * @return \stdClass|null
     */
    public static function find_field(): ?\stdClass {
        global $DB;

        $preferred = self::get_config_shortname();
        $candidates = array_unique([$preferred, self::DEFAULT_SHORTNAME, 'run', 'RUT', 'Run']);

        foreach ($candidates as $shortname) {
            if ($shortname === '') {
                continue;
            }
            $field = $DB->get_record('user_info_field', ['shortname' => $shortname]);
            if ($field) {
                return $field;
            }
        }

        $fields = $DB->get_records('user_info_field', null, 'sortorder ASC');
        foreach ($fields as $field) {
            if (stripos($field->shortname, 'rut') !== false || stripos($field->name, 'rut') !== false) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Id of the plugin profile field category, created if missing.
     *
     * @return int
     */
    protected static function get_or_create_category_id(): int {
        global $DB;

        $name = get_string('profile_category', 'local_moodle_proctor');
        $category = $DB->get_record('user_info_category', ['name' => $name]);
        if ($category) {
            return (int) $category->id;
        }

        $maxsort = $DB->get_field_sql('SELECT MAX(sortorder) FROM {user_info_category}');
        $category = (object) [
            'name' => $name,
            'sortorder' => ($maxsort ?? 0) + 1,
        ];
        return (int) $DB->insert_record('user_info_category', $category);
    }

    /**
     * Crea el campo RUT si no existe y la opción está activa.
     *
     * @return \stdClass|null
     */
    public static function ensure_field(): ?\stdClass {
        return self::ensure_field_with_status()['field'];
    }

    /**
     * Ensure RUT profile field exists; report whether it was pre-existing or created.
     *
     * @return array{status: string, field: \stdClass|null}
     */
    public static function ensure_field_with_status(): array {
        global $DB;

        $existing = self::find_field();
        if ($existing) {
            return ['status' => 'existing', 'field' => $existing];
        }

        if (!get_config('local_moodle_proctor', 'createrutfield')) {
            return ['status' => 'missing', 'field' => null];
        }

        $shortname = self::get_config_shortname();
        $required = (int) get_config('local_moodle_proctor', 'requirerutprofile');

        $maxsort = $DB->get_field_sql('SELECT MAX(sortorder) FROM {user_info_field}');
        $field = (object) [
            'shortname' => $shortname,
            'name' => get_string('profile_field_rut', 'local_moodle_proctor'),
            'datatype' => 'text',
            'description' => get_string('profile_field_rut_desc', 'local_moodle_proctor'),
            'descriptionformat' => FORMAT_HTML,
            'categoryid' => self::get_or_create_category_id(),
            'sortorder' => ($maxsort ?? 0) + 1,
            'required' => $required ? 1 : 0,
            'locked' => 0,
            'visible' => 2,
            'forceunique' => 1,
            'signup' => 0,
            'defaultdata' => '',
            'defaultdataformat' => FORMAT_HTML,
            'param1' => 15,
            'param2' => 15,
            'param3' => 0,
            'param4' => '',
            'param5' => '',
        ];
        $field->id = $DB->insert_record('user_info_field', $field);
        return ['status' => 'created', 'field' => $field];
    }

    /**
     * RUT stored in the user profile.
     *
     * @param int $userid
     * @return string RUT normalizado 12345678-9 o vacío
     */
    public static function get_user_rut(int $userid): string {
        global $DB;

        $field = self::find_field();
        if (!$field) {
            return '';
        }

        $data = $DB->get_record('user_info_data', [
            'userid' => $userid,
            'fieldid' => $field->id,
        ]);
        if (!$data || trim($data->data) === '') {
            return '';
        }

        $parsed = rut_helper::parse($data->data);
        return $parsed ? rut_helper::format($data->data) : trim($data->data);
    }

    /**
     * Store a valid RUT in the user profile, creating the field if needed.
     *
     * @param int $userid
     * @param string $rut
     * @return bool
     */
    public static function set_user_rut(int $userid, string $rut): bool {
        global $DB;

        if (!rut_helper::validate($rut)) {
            return false;
        }

        $field = self::ensure_field();
        if (!$field) {
            $field = self::find_field();
        }
        if (!$field) {
            return false;
        }

        $value = rut_helper::format($rut);
        $record = $DB->get_record('user_info_data', [
            'userid' => $userid,
            'fieldid' => $field->id,
        ]);

        if ($record) {
            $record->data = $value;
            return (bool) $DB->update_record('user_info_data', $record);
        }

        $record = (object) [
            'userid' => $userid,
            'fieldid' => $field->id,
            'data' => $value,
            'dataformat' => FORMAT_HTML,
        ];
        return (bool) $DB->insert_record('user_info_data', $record);
    }

    /**
     * Whether two RUTs are the same once normalised.
     *
     * @param string $a
     * @param string $b
     * @return bool
     */
    public static function ruts_match(string $a, string $b): bool {
        if ($a === '' || $b === '') {
            return false;
        }
        return rut_helper::format($a) === rut_helper::format($b);
    }

    /**
     * HTML de estado del campo RUT para ajustes admin.
     *
     * @return string
     */
    public static function field_status_html(): string {
        $report = ['status' => 'missing', 'field' => null];
        if (get_config('local_moodle_proctor', 'createrutfield')) {
            $report = self::ensure_field_with_status();
        } else {
            $field = self::find_field();
            if ($field) {
                $report = ['status' => 'existing', 'field' => $field];
            }
        }

        $field = $report['field'];
        if ($field) {
            $profileurl = new \moodle_url('/user/profile/index.php');
            $stringkey = $report['status'] === 'created'
                ? 'settings_rutfield_created'
                : 'settings_rutfield_found';
            return get_string($stringkey, 'local_moodle_proctor', (object) [
                'name' => format_string($field->name),
                'shortname' => $field->shortname,
                'url' => $profileurl->out(false),
            ]);
        }
        if (get_config('local_moodle_proctor', 'createrutfield')) {
            return get_string('settings_rutfield_willcreate', 'local_moodle_proctor');
        }
        return get_string('settings_rutfield_missing', 'local_moodle_proctor');
    }
}
