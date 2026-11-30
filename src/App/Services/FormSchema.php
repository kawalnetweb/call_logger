<?php

namespace Lefroy\CallLogger\App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Forms the app draws from the CRM's description (follow-up form, ...): a list
 * of fields, each
 *   key, label, type (text|textarea|email|phone|number|select|multiselect|radio|date|datetime),
 *   required, min/max (length; for date/datetime 'today' = not in the past),
 *   options [[value, label, closes?]] (closes: the choice closes the enquiry; the
 *   app warns), suggestions [text] (textarea quick notes), default,
 *   show_if [key => value|[values]] (shown when all match),
 *   hide_if [key => value|[values]] (hidden when all match),
 *   value_when_hidden (sent instead when hidden, e.g. a fixed note),
 *   section (heading shown above the field when it changes), readonly,
 *   half (half width: the app puts two consecutive half fields in one row),
 *   depends_on (key of a select): only options whose `for` is its value are offered,
 *   multiselect: a list of option values (default too); no conditions on it.
 * Conditions on keys not in the form are ignored. The app applies the same rules.
 */
class FormSchema
{
    public static function visible(array $field, array $values, array $fields, int $depth = 0): bool
    {
        $byKey = array_column($fields, null, 'key');
        $matches = function (array $conditions) use ($values, $byKey, $fields, $depth): bool {
            foreach ($conditions as $key => $expected) {
                if (!isset($byKey[$key])) {
                    continue; // conditions on fields not in this form are ignored
                }
                // A hidden field counts as what it sends: value_when_hidden, else empty.
                $value = $depth < 10 && !static::visible($byKey[$key], $values, $fields, $depth + 1)
                    ? (string) ($byKey[$key]['value_when_hidden'] ?? '')
                    : static::value($values, $byKey[$key]);
                if (!in_array($value, array_map('strval', (array) $expected), true)) {
                    return false;
                }
            }
            return true;
        };
        if (!empty($field['show_if']) && !$matches($field['show_if'])) {
            return false;
        }
        return empty($field['hide_if']) || !$matches($field['hide_if']);
    }

    /** A field's value as entered (scalars only), or its default when left empty. */
    protected static function value(array $values, array $field): string
    {
        $value = $values[$field['key']] ?? null;
        $value = is_scalar($value) ? trim((string) $value) : '';
        return $value === '' ? (string) ($field['default'] ?? '') : $value;
    }

    /**
     * Phone / number length in digits: a phone is exactly max (10) unless min is set,
     * a number 1 to max (20). The app's DynamicForm uses the same rule.
     */
    public static function digits(array $field): array
    {
        $phone = ($field['type'] ?? '') === 'phone';
        $max = (int) ($field['max'] ?? ($phone ? 10 : 20));
        return [(int) ($field['min'] ?? ($phone ? $max : 1)), $max];
    }

    /**
     * Validates $input against $fields and returns the values to save: visible
     * fields as entered, hidden ones as value_when_hidden (or left out).
     */
    public static function validate(array $fields, array $input): array
    {
        // Scalars only (an array would not be a field value); a field left out takes
        // its default (e.g. "Close enquiry?" = No).
        foreach ($fields as $field) {
            $key = $field['key'];
            if (($field['type'] ?? '') === 'multiselect') {
                $input[$key] = array_values(array_filter((array) ($input[$key] ?? $field['default'] ?? []), 'is_scalar'));
                continue;
            }
            if (isset($input[$key]) && !is_scalar($input[$key])) {
                $input[$key] = '';
            }
            if (array_key_exists('default', $field) && trim((string) ($input[$key] ?? '')) === '') {
                $input[$key] = (string) $field['default'];
            }
        }
        $rules = [];
        $names = [];
        foreach ($fields as $field) {
            $key = $field['key'];
            $names[$key] = strtolower($field['label'] ?? $key);
            if (!static::visible($field, $input, $fields)) {
                continue;
            }
            $fieldRules = static::rules($field);
            // multiselect returns rules for the list and each item.
            $rules += isset($fieldRules[$key]) ? $fieldRules : [$key => $fieldRules];
        }
        $valid = Validator::make($input, $rules, [], $names)->validate();

        $values = [];
        foreach ($fields as $field) {
            $key = $field['key'];
            if (static::visible($field, $input, $fields)) {
                $value = $valid[$key] ?? static::default($fields, $key);
                if ($value !== null && $value !== '') {
                    $values[$key] = is_string($value) ? trim($value) : $value;
                }
            } elseif (array_key_exists('value_when_hidden', $field)) {
                $values[$key] = $field['value_when_hidden'];
            }
        }
        return $values;
    }

    protected static function rules(array $field): array
    {
        $rules = [!empty($field['required']) ? 'required' : 'nullable'];
        $type = $field['type'] ?? 'text';
        $min = $field['min'] ?? null;
        $max = $field['max'] ?? null;
        switch ($type) {
            case 'date':
            case 'datetime':
                $rules[] = 'date';
                if ($min === 'today') {
                    $rules[] = 'after_or_equal:today';
                }
                break;
            case 'number':
            case 'phone':
                // min / max: number of digits (FormSchema::digits, the app uses the same).
                [$minDigits, $maxDigits] = static::digits($field);
                $rules[] = 'regex:/^[0-9]{' . $minDigits . ',' . $maxDigits . '}$/';
                break;
            case 'email':
                $rules[] = 'email';
                break;
            case 'select':
            case 'radio':
                $rules[] = Rule::in(array_map(fn($o) => (string) $o['value'], $field['options'] ?? []));
                break;
            case 'multiselect':
                $rules[] = 'array';
                return [$field['key'] => $rules, $field['key'] . '.*' => [Rule::in(array_map(fn($o) => (string) $o['value'], $field['options'] ?? []))]];
        }
        if (in_array($type, ['text', 'textarea', 'email'], true)) {
            $rules[] = 'string';
            if ($min) {
                $rules[] = "min:{$min}";
            }
            if ($max) {
                $rules[] = "max:{$max}";
            }
        }
        return $rules;
    }

    protected static function default(array $fields, string $key)
    {
        foreach ($fields as $field) {
            if ($field['key'] === $key) {
                return $field['default'] ?? null;
            }
        }
        return null;
    }
}
