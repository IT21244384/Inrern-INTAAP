<?php
declare(strict_types=1);

namespace Vms;

/** Reads and checks posted values against field definitions (see Entities). */
final class Form
{
    /**
     * @param array $fields field definitions
     * @param array|null $current the row being edited, so a value that has since left its list can stay
     * @return array clean values ready for the database
     */
    public static function read(array $fields, array $in, int $company, Validator $v, ?array $current = null): array
    {
        $out = [];
        foreach ($fields as $f) {
            $name = $f['name'];
            $label = preg_replace('/ \(.*\)$/', '', $f['label']);
            $type = $f['type'];
            $raw = $in[$name] ?? '';
            $value = is_scalar($raw) ? trim((string) (is_bool($raw) ? (int) $raw : $raw)) : '';

            if (isset($f['showWhen']) && !in_array((string) ($in[$f['showWhen'][0]] ?? ''), $f['showWhen'][1], true)) {
                $value = ''; // hidden on screen, so it is cleared here too
            } elseif (!empty($f['required'])) {
                $v->required($name, $value, "$label is required.");
            }

            switch ($type) {
                case 'checkbox':
                    $out[$name] = in_array($value, ['1', 'true', 'on'], true) ? 1 : 0;
                    break;
                case 'number':
                case 'money':
                    $out[$name] = self::number($f, $value, $label, $v);
                    break;
                case 'date':
                    $v->date($name, $value, 'Enter a valid date.');
                    $out[$name] = $value === '' ? (empty($f['required']) ? null : '') : $value;
                    break;
                case 'relation':
                    $allowed = array_column(Entities::listOptions($f['list'], $company), 'value');
                    if ($value !== '' && !in_array($value, $allowed, true) && $value !== (string) ($current[$name] ?? '')) {
                        $v->add($name, 'Choose one of the options.');
                    }
                    $out[$name] = $value === '' ? null : (int) $value;
                    break;
                case 'select':
                    $allowed = $f['options'] ?? array_column(Entities::listOptions($f['list'], $company), 'value');
                    if ($value !== (string) ($current[$name] ?? '')) {
                        $v->oneOf($name, $value, $allowed, 'Choose one of the options.');
                    }
                    $out[$name] = $value;
                    break;
                case 'colour':
                    $v->pattern($name, $value === '' ? '#' : $value, '/^#[0-9a-fA-F]{6}$/', 'Pick a colour.');
                    $out[$name] = $value;
                    break;
                default:
                    if ($type === 'email') {
                        $value = strtolower($value);
                        $v->email($name, $value, 'Enter a valid email address, e.g. name@company.co.uk');
                    } elseif ($type === 'tel') {
                        $v->pattern($name, $value, '/^[0-9 +()\-]{0,30}$/', 'Use up to 30 digits, spaces, + ( ) and - only.');
                    }
                    $min = $f['minLength'] ?? 0;
                    $max = $f['maxLength'] ?? 200;
                    $v->length($name, $value, $min, $max, $min ? "Use between $min and $max characters." : "Use $max characters or fewer.");
                    $out[$name] = $value;
            }
        }
        return $out;
    }

    private static function number(array $f, string $value, string $label, Validator $v): float|int
    {
        $name = $f['name'];
        if ($value === '') {
            return 0;
        }
        if (!is_numeric($value)) {
            $v->add($name, "$label must be a number.");
            return 0;
        }
        $n = (float) $value;
        $min = $f['min'] ?? 0;
        $max = $f['max'] ?? 100000000;
        if ($n < $min) {
            $v->add($name, $min == 0 ? "$label can't be negative." : "$label must be at least $min.");
        } elseif ($n > $max) {
            $v->add($name, "$label must be at most $max.");
        }
        if (!empty($f['integer'])) {
            if (floor($n) !== $n) {
                $v->add($name, "$label must be a whole number.");
            }
            return (int) $n;
        }
        return round($n, 2);
    }
}

/** Small row helpers. */
final class DatabaseRows
{
    /** Option values are compared as strings on both sides. */
    public static function stringValues(array $rows): array
    {
        return array_map(fn ($r) => ['value' => (string) $r['value'], 'label' => $r['label']], $rows);
    }
}
