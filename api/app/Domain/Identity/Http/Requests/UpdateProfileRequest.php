<?php

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Identity\Enums\ProfileVisibility;
use App\Domain\Identity\Rules\LinkOnHost;
use App\Domain\Identity\Services\ProfileDocument;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The whole profile (P9 = A) with its limits (P10 = A). Credits take title, role and year only:
 * `source` and `verified` are refused (D2). `connections` is refused until phase 5 (P7 = A).
 */
final class UpdateProfileRequest extends FormRequest
{
    /** @return array<string, list<string|ValidationRule>> */
    public function rules(): array
    {
        /** @var list<string> $countries */
        $countries = config('prodmee.locales.countries');
        /** @var list<string> $languages */
        $languages = config('prodmee.locales.languages');
        $hosts = ['imdb' => 'imdb.com', 'linkedin' => 'linkedin.com', 'instagram' => 'instagram.com',
            'facebook' => 'facebook.com', 'vimeo' => 'vimeo.com', 'website' => null];

        $rules = [
            'displayName' => ['required', 'string', 'min:1', 'max:120'],
            'headline' => ['nullable', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'availability' => ['nullable', 'string', 'max:160'],
            'visibility' => ['required', 'string', 'in:'.implode(',', ProfileVisibility::choosable())],
            'languages' => ['present', 'array', 'max:6'],
            'languages.*' => ['required', 'string', 'distinct', 'in:'.implode(',', $languages)],
            'skills' => ['present', 'array', 'max:20'],
            'skills.*' => ['required', 'string', 'min:1', 'max:40', 'distinct:ignore_case'],
            'links' => ['present', 'array:'.implode(',', ProfileDocument::LINK_KEYS)],
            'roles' => ['present', 'array', 'max:5'],
            'roles.*' => ['required', 'string', 'min:1', 'max:60'],
            'locations' => ['present', 'array', 'max:3'],
            'locations.*' => ['required', 'array:country,city'],
            'locations.*.country' => ['required', 'string', 'in:'.implode(',', $countries)],
            'locations.*.city' => ['nullable', 'string', 'max:80'],
            'credits' => ['present', 'array', 'max:50'],
            'credits.*' => ['required', 'array:title,role,year'],
            'credits.*.title' => ['required', 'string', 'min:1', 'max:150'],
            'credits.*.role' => ['required', 'string', 'min:1', 'max:80'],
            'credits.*.year' => ['nullable', 'integer', 'min:1900', 'max:'.((int) date('Y') + 5)],
        ];
        foreach ($hosts as $key => $host) {
            $rules['links.'.$key] = ['nullable', 'string', 'max:300', new LinkOnHost($host)];
        }

        return $rules;
    }

    /**
     * @return array{displayName: string, headline: string|null, bio: string|null, availability: string|null, visibility: string, languages: list<string>, skills: list<string>, links: array<string, string|null>, roles: list<string>, locations: list<array{country: string, city: string|null}>, credits: list<array{title: string, role: string, year: int|null}>}
     */
    public function document(): array
    {
        $v = $this->validated();

        $links = [];
        $sentLinks = self::arr($v['links'] ?? null);
        foreach (ProfileDocument::LINK_KEYS as $key) {
            $links[$key] = self::text($sentLinks[$key] ?? null);
        }

        return [
            'displayName' => self::plain($v['displayName'] ?? ''),
            'headline' => self::text($v['headline'] ?? null),
            'bio' => self::text($v['bio'] ?? null),
            'availability' => self::text($v['availability'] ?? null),
            'visibility' => self::plain($v['visibility'] ?? 'private'),
            'languages' => array_map(self::plain(...), self::items($v['languages'] ?? null)),
            'skills' => array_map(self::plain(...), self::items($v['skills'] ?? null)),
            'links' => $links,
            'roles' => array_map(self::plain(...), self::items($v['roles'] ?? null)),
            'locations' => array_map(function (mixed $location): array {
                $l = self::arr($location);

                return ['country' => self::plain($l['country'] ?? ''), 'city' => self::text($l['city'] ?? null)];
            }, self::items($v['locations'] ?? null)),
            'credits' => array_map(function (mixed $credit): array {
                $c = self::arr($credit);
                $year = $c['year'] ?? null;

                return ['title' => self::plain($c['title'] ?? ''), 'role' => self::plain($c['role'] ?? ''), 'year' => is_numeric($year) ? (int) $year : null];
            }, self::items($v['credits'] ?? null)),
        ];
    }

    private static function plain(mixed $value): string
    {
        return is_string($value) ? trim($value) : (is_int($value) ? (string) $value : '');
    }

    private static function text(mixed $value): ?string
    {
        $text = self::plain($value);

        return $text === '' ? null : $text;
    }

    /** @return array<array-key, mixed> */
    private static function arr(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** @return list<mixed> */
    private static function items(mixed $value): array
    {
        return array_values(self::arr($value));
    }
}
