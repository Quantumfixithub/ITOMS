<?php
namespace ITOMS;
/** Minimal rule validator: required, max:n, min:n, email, in:a,b, int, date, url */
class Validator {
    public array $errors = []; public array $data = [];
    public static function make(array $input, array $rules): self {
        $v = new self();
        foreach ($rules as $field => $ruleStr) {
            $val = isset($input[$field]) && is_string($input[$field]) ? trim($input[$field]) : ($input[$field] ?? null);
            $v->data[$field] = $val;
            $required = str_contains($ruleStr, 'required');
            if ($val === null || $val === '') { if ($required) { $v->errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required.'; } continue; }
            foreach (explode('|', $ruleStr) as $r) {
                [$n, $arg] = array_pad(explode(':', $r, 2), 2, null);
                $bad = match ($n) {
                    'max' => mb_strlen((string)$val) > (int)$arg ? "too long (max $arg characters)" : null,
                    'min' => mb_strlen((string)$val) < (int)$arg ? "too short (min $arg characters)" : null,
                    'email' => !filter_var($val, FILTER_VALIDATE_EMAIL) ? 'must be a valid email address' : null,
                    'in' => !in_array((string)$val, explode(',', (string)$arg), true) ? 'has an invalid value' : null,
                    'int' => filter_var($val, FILTER_VALIDATE_INT) === false ? 'must be a whole number' : null,
                    'decimal' => !is_numeric($val) || $val < 0 ? 'must be a positive number' : null,
                    'date' => !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$val) || !strtotime((string)$val) ? 'must be a valid date' : null,
                    'url' => !preg_match('#^https?://#i', (string)$val) || !filter_var($val, FILTER_VALIDATE_URL) ? 'must be a valid http(s) URL' : null,
                    default => null,
                };
                if ($bad) { $v->errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' ' . $bad . '.'; break; }
            }
        }
        return $v;
    }
    public function fails(): bool { return (bool)$this->errors; }
}
