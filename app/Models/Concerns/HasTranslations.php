<?php

declare(strict_types=1);

namespace App\Models\Concerns;

/**
 * For jsonb columns holding {"en": "...", "km": "..."}. List them in $translatable
 * and cast them to 'array'. translate() picks the current locale, then the
 * fallback locale, then any non-empty value.
 *
 * @property-read list<string> $translatable
 */
trait HasTranslations
{
    public function translate(string $attribute, ?string $locale = null): ?string
    {
        $value = $this->getAttribute($attribute);

        if (! is_array($value)) {
            return is_string($value) ? $value : null;
        }

        foreach ([$locale ?? app()->getLocale(), config('app.fallback_locale')] as $candidate) {
            if (is_string($candidate) && isset($value[$candidate]) && is_string($value[$candidate]) && $value[$candidate] !== '') {
                return $value[$candidate];
            }
        }

        foreach ($value as $text) {
            if (is_string($text) && $text !== '') {
                return $text;
            }
        }

        return null;
    }
}
