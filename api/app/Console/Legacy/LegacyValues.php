<?php

namespace App\Console\Legacy;

/**
 * The old platform's values and the new codes (LEGACY-01, MIGRATION-PLAN §3). The old server stored
 * any string for format and genre: a value matches when it equals, ignoring case and spaces around
 * it, a built-in label in English or Spanish, or one of the words the old Slate filter knew
 * (`prodmee-slate-web/src/views/SlateView.vue:21-29`). Anything else becomes a company option.
 */
final class LegacyValues
{
    public const STAGES = [
        'idea' => 'idea', 'desarrollo' => 'development', 'empaquetado' => 'packaging', 'financiacion' => 'financing',
        'preproduccion' => 'preproduction', 'produccion' => 'production', 'postproduccion' => 'postproduction', 'delivered' => 'delivered',
    ];

    public const PITCH_STATUSES = [
        'preparando' => 'preparing', 'enviado' => 'sent', 'revision' => 'in_review', 'negociacion' => 'negotiation', 'cerrado' => 'closed', 'pasado' => 'passed',
    ];

    public const ORIGINS = ['interno' => 'internal', 'externo' => 'external'];

    public const BUDGET_TIERS = ['$0–1M' => '0_1m', '$1–3M' => '1_3m', '$3–5M' => '3_5m', '$5–10M' => '5_10m', '$10–20M' => '10_20m', '$20M+' => '20m_plus'];

    /** The old file slots and the new collections (MIGRATION-PLAN §3; `cover` is the project's cover). */
    public const SLOTS = ['file' => 'general', 'script' => 'scripts', 'bible' => 'bible', 'budget' => 'budget'];

    /** Old roles and the new company roles; `admin` becomes `owner` for the owner (ruling Q7). */
    public const ROLES = ['admin' => 'admin', 'member' => 'member', 'external' => 'external'];

    /** The words the old filter matched for a format, beyond the labels. */
    private const FORMAT_WORDS = [
        'feature' => 'film', 'films' => 'film', 'pelicula' => 'film', 'largometraje' => 'film',
        'docu-series' => 'docuseries', 'docu series' => 'docuseries', 'docu-follow' => 'docufollow', 'docu follow' => 'docufollow',
    ];

    /** Extensions and the types the new platform knows, for a file whose MIME type is missing or odd. */
    public const EXTENSIONS = [
        'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'key' => 'application/vnd.apple.keynote', 'csv' => 'text/csv', 'mp4' => 'video/mp4', 'mov' => 'video/quicktime',
    ];

    /** The built-in format code for an old value, or null. */
    public static function format(string $value): ?string
    {
        $key = self::key($value);
        foreach ((array) config('prodmee.slate.formats') as $code) {
            if (is_string($code) && in_array($key, [self::key(__('slate.format.'.$code, [], 'en')), self::key(__('slate.format.'.$code, [], 'es')), $code], true)) {
                return $code;
            }
        }

        return self::FORMAT_WORDS[$key] ?? null;
    }

    /** The built-in genre code for an old value, or null. */
    public static function genre(string $value): ?string
    {
        $key = self::key($value);
        foreach ((array) config('prodmee.slate.genres') as $code) {
            if (is_string($code) && in_array($key, [self::key(__('slate.genre.'.$code, [], 'en')), self::key(__('slate.genre.'.$code, [], 'es')), $code], true)) {
                return $code;
            }
        }

        return null;
    }

    /** The type a file is taken as: its MIME type when the platform knows it, else its extension's. */
    public static function fileType(?string $mime, ?string $name): ?string
    {
        if (is_string($mime) && in_array($mime, self::EXTENSIONS, true)) {
            return $mime;
        }
        $extension = is_string($name) && str_contains($name, '.') ? mb_strtolower((string) substr($name, (int) strrpos($name, '.') + 1)) : '';

        return self::EXTENSIONS[$extension] ?? null;
    }

    /** A file's extension as the report shows it (never its name). */
    public static function extension(?string $name): string
    {
        return is_string($name) && str_contains($name, '.') ? mb_strtolower((string) substr($name, (int) strrpos($name, '.') + 1)) : '(none)';
    }

    private static function key(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
