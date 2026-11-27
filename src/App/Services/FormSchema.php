<?php

namespace Netweb\CallLogger\App\Services;

use Illuminate\Support\Facades\Validator;

/**
 * Forms the app draws from the CRM's description (follow-up form, ...): a list
 * of fields, each
 *   key, label, type (text|textarea|email|phone|number|select|radio|date|datetime),
 *   required, min/max (length; for date/datetime 'today' = not in the past),
 *   options [[value, label, closes?]] (closes: the choice closes the enquiry; the
 *   app warns), suggestions [text] (textarea quick notes), default,
 *   show_if [key => value|[values]] (shown when all match),
 *   hide_if [key => value|[values]] (hidden when all match),
 *   value_when_hidden (sent instead when hidden, e.g. a fixed note).
 * Conditions on keys not in the form are ignored. The app applies the same rules.
 */
class FormSchema
{
    public static function visible(array $field, array $values, array $fields): bool
    {
        $keys = array_column($fields, 'key');
        $matches = function (array $conditions) use ($values, $keys, $fields): bool {
            foreach ($conditions as $key => $expected) {
                if (!in_array($key, $keys, true)) {
                    continue;
                }
                $value = (string) ($values[$key] ?? static::default($fields, $key) ?? '');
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

    /**
     * Validates $input against $fields and returns the values to save: visible
     * fields as entered, hidden ones as value_when_hidden (or left out).
     */
    public static function validate(array $fields, array $input): array
    {
        // A field left out takes its default (e.g. "Close enquiry?" = No).
        foreach ($fields as $field) {
            if (array_key_exists('default', $field) && ($input[$field['key']] ?? '') === '') {
                $input[$field['key']] = (string) $field['default'];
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
            $rules[$key] = static::rules($field);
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
                $rules[] = 'numeric';
                break;
            case 'phone':
                $rules[] = 'regex:/^[0-9]{' . ($min ?? 10) . ',' . ($max ?? 10) . '}$/';
                break;
            case 'email':
                $rules[] = 'email';
                break;
            case 'select':
            case 'radio':
                $rules[] = 'in:' . implode(',', array_map(fn($o) => (string) $o['value'], $field['options'] ?? []));
                break;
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
