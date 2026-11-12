<?php

/*
| Backend translations: every locale under lang/ has exactly the same keys, none empty
| (STANDARDS §4.7; the web app has its own i18n:check).
*/

/**
 * @param  array<mixed>  $messages
 * @return array<string, string>
 */
function flattenTranslations(array $messages, string $prefix = ''): array
{
    $flat = [];
    foreach ($messages as $key => $value) {
        $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
        if (is_array($value)) {
            $flat += flattenTranslations($value, $path);
        } else {
            $flat[$path] = is_string($value) ? $value : '';
        }
    }

    return $flat;
}

test('backend translations have the same keys in every locale', function () {
    $langPath = dirname(__DIR__, 2).'/lang';
    $locales = array_values(array_filter(scandir($langPath) ?: [], fn ($d) => $d[0] !== '.' && is_dir("$langPath/$d")));
    expect($locales)->toContain('en')->toContain('es');

    $keys = [];
    foreach ($locales as $locale) {
        foreach (glob("$langPath/$locale/*.php") ?: [] as $file) {
            $group = basename($file, '.php');
            $messages = require $file;
            expect($messages)->toBeArray();
            foreach (flattenTranslations((array) $messages, $group) as $key => $value) {
                expect(trim($value))->not->toBe('', "$locale: empty value for $key");
                $keys[$locale][] = $key;
            }
        }
        sort($keys[$locale]);
    }

    foreach ($locales as $locale) {
        expect($keys[$locale])->toBe($keys['en'], "$locale differs from en");
    }
});
