<?php

declare(strict_types=1);

namespace DedicatedCart\Security;

/**
 * Small rule-based validator. Rules are pipe-delimited, e.g.
 *   ['email' => 'required|email', 'qty' => 'required|int|min:1']
 *
 * It returns a clean array of validated values; errors are collected and can
 * be inspected via passes()/errors().
 */
final class Validator
{
    /** @var array<string,mixed> */
    private array $data;
    /** @var array<string,string> */
    private array $rules;
    /** @var array<string,string> */
    private array $errors = [];
    /** @var array<string,mixed> */
    private array $validated = [];

    /**
     * @param array<string,mixed> $data
     * @param array<string,string> $rules
     */
    public function __construct(array $data, array $rules)
    {
        $this->data = $data;
        $this->rules = $rules;
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,string> $rules
     */
    public static function make(array $data, array $rules): self
    {
        $v = new self($data, $rules);
        $v->run();
        return $v;
    }

    private function run(): void
    {
        foreach ($this->rules as $field => $ruleString) {
            $value = $this->data[$field] ?? null;
            $rules = explode('|', $ruleString);
            $isRequired = in_array('required', $rules, true);

            if (!$isRequired && ($value === null || $value === '')) {
                continue;
            }

            foreach ($rules as $rule) {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                if (!$this->applyRule($field, (string) $name, $param, $value)) {
                    break; // stop at first failing rule for this field
                }
            }

            if (!isset($this->errors[$field])) {
                $this->validated[$field] = is_string($value) ? trim($value) : $value;
            }
        }
    }

    private function applyRule(string $field, string $rule, ?string $param, mixed $value): bool
    {
        $label = ucwords(str_replace(['_', '-'], ' ', $field));
        $str = is_scalar($value) ? trim((string) $value) : '';

        switch ($rule) {
            case 'required':
                if ($value === null || $str === '' || (is_array($value) && count($value) === 0)) {
                    return $this->fail($field, "{$label} is required.");
                }
                return true;
            case 'email':
                if (!filter_var($str, FILTER_VALIDATE_EMAIL)) {
                    return $this->fail($field, "{$label} must be a valid email address.");
                }
                return true;
            case 'int':
                if (!preg_match('/^-?\d+$/', $str)) {
                    return $this->fail($field, "{$label} must be a whole number.");
                }
                return true;
            case 'numeric':
                if (!is_numeric($str)) {
                    return $this->fail($field, "{$label} must be numeric.");
                }
                return true;
            case 'min':
                // A field's "size" is its numeric value only when it is
                // explicitly declared numeric/int; otherwise it is the string
                // length. We must NOT switch on whether the *input* happens to
                // look numeric, or a numeric-looking postcode/password would be
                // compared by value instead of length (e.g. "712416" failing
                // "max:20", or the 4-digit "1234" wrongly passing "min:8").
                if ($this->isNumericField($field)) {
                    if ((float) $str < (float) $param) {
                        return $this->fail($field, "{$label} must be at least {$param}.");
                    }
                } elseif (mb_strlen($str) < (int) $param) {
                    return $this->fail($field, "{$label} must be at least {$param} characters.");
                }
                return true;
            case 'max':
                if ($this->isNumericField($field)) {
                    if ((float) $str > (float) $param) {
                        return $this->fail($field, "{$label} must not exceed {$param}.");
                    }
                } elseif (mb_strlen($str) > (int) $param) {
                    return $this->fail($field, "{$label} must not exceed {$param} characters.");
                }
                return true;
            case 'alpha_num':
                if (!preg_match('/^[a-z0-9]+$/i', $str)) {
                    return $this->fail($field, "{$label} may only contain letters and numbers.");
                }
                return true;
            case 'phone':
                if (!preg_match('/^[0-9+\-\s().]{6,20}$/', $str)) {
                    return $this->fail($field, "{$label} must be a valid phone number.");
                }
                return true;
            case 'in':
                $options = explode(',', (string) $param);
                if (!in_array($str, $options, true)) {
                    return $this->fail($field, "{$label} is invalid.");
                }
                return true;
            case 'same':
                if ($str !== (string) ($this->data[(string) $param] ?? '')) {
                    return $this->fail($field, "{$label} confirmation does not match.");
                }
                return true;
            case 'regex':
                if ($param !== null && !preg_match($param, $str)) {
                    return $this->fail($field, "{$label} format is invalid.");
                }
                return true;
            default:
                return true;
        }
    }

    private function fail(string $field, string $message): bool
    {
        $this->errors[$field] = $message;
        return false;
    }

    /**
     * A field is compared numerically by min/max only when it is explicitly
     * declared as int/numeric. This keeps length rules (e.g. postcode max:20)
     * working for inputs that merely look like numbers.
     */
    private function isNumericField(string $field): bool
    {
        $ruleString = $this->rules[$field] ?? '';
        foreach (explode('|', $ruleString) as $rule) {
            $name = explode(':', $rule, 2)[0];
            if ($name === 'int' || $name === 'numeric') {
                return true;
            }
        }
        return false;
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }

    public function fails(): bool
    {
        return !$this->passes();
    }

    /**
     * @return array<string,string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): ?string
    {
        return $this->errors === [] ? null : reset($this->errors);
    }

    /**
     * @return array<string,mixed>
     */
    public function validated(): array
    {
        return $this->validated;
    }
}
