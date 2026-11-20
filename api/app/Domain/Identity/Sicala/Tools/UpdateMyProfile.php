<?php

namespace App\Domain\Identity\Sicala\Tools;

use App\Domain\Identity\Actions\SaveProfile;
use App\Domain\Identity\Http\Requests\UpdateProfileRequest;
use App\Domain\Identity\Services\ProfileDocument;
use App\Domain\Identity\Services\Profiles;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;

/**
 * Change fields of the person's own profile (P1-06, C6). A write: proposed, run only after the
 * person confirms. The given fields are merged into the current profile and the whole document is
 * validated by the profile page's own request (UpdateProfileRequest) and saved by its action
 * (SaveProfile), so an http link or an over-long headline is refused exactly as on the page.
 * Visibility, locations and credits are left to the profile page.
 */
final class UpdateMyProfile implements Tool
{
    private const FIELDS = ['displayName', 'headline', 'bio', 'availability', 'languages', 'skills', 'roles', 'links'];

    public function __construct(private readonly Profiles $profiles, private readonly SaveProfile $save) {}

    public function name(): string
    {
        return 'update_my_profile';
    }

    public function description(): string
    {
        return "Propose changes to the person's own profile. Only the fields given change. The person sees the change and must confirm it before it is saved. "
            .'languages are ISO 639-1 codes; links take keys imdb, linkedin, instagram, facebook, vimeo, website with https URLs (or null to remove).';
    }

    public function schema(): array
    {
        $text = fn (int $max): array => ['type' => ['string', 'null'], 'maxLength' => $max];
        $list = fn (int $items, int $max): array => ['type' => 'array', 'maxItems' => $items, 'items' => ['type' => 'string', 'maxLength' => $max]];
        $links = [];
        foreach (ProfileDocument::LINK_KEYS as $key) {
            $links[$key] = ['type' => ['string', 'null'], 'maxLength' => 300];
        }

        return ['type' => 'object', 'additionalProperties' => false, 'properties' => [
            'displayName' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
            'headline' => $text(120),
            'bio' => $text(2000),
            'availability' => $text(160),
            'languages' => $list(6, 8),
            'skills' => $list(20, 40),
            'roles' => $list(5, 60),
            'links' => ['type' => 'object', 'additionalProperties' => false, 'properties' => $links],
        ]];
    }

    public function rules(): array
    {
        // Shapes only; the full rules are the profile request's, applied to the merged document.
        return [
            'displayName' => ['sometimes', 'string'],
            'headline' => ['sometimes', 'nullable', 'string'],
            'bio' => ['sometimes', 'nullable', 'string'],
            'availability' => ['sometimes', 'nullable', 'string'],
            'languages' => ['sometimes', 'array'],
            'languages.*' => ['string'],
            'skills' => ['sometimes', 'array'],
            'skills.*' => ['string'],
            'roles' => ['sometimes', 'array'],
            'roles.*' => ['string'],
            'links' => ['sometimes', 'array:'.implode(',', ProfileDocument::LINK_KEYS)],
            'links.*' => ['nullable', 'string'],
        ];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Write;
    }

    public function doors(): array
    {
        return ['company', 'personal'];
    }

    public function allowed(ToolContext $context): bool
    {
        return true;
    }

    /** P2-06 (DC-2): nothing beyond allowed() and run()'s own checks for this tool. */
    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $lines = [];
        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $arguments)) {
                continue;
            }
            $value = $arguments[$field];
            if ($field === 'links' && is_array($value)) {
                foreach ($value as $key => $url) {
                    $lines['links.'.$key] = is_string($url) && $url !== '' ? $url : '—';
                }

                continue;
            }
            $lines[$field] = is_array($value)
                ? implode(', ', array_map(fn (mixed $v): string => is_string($v) ? $v : '', $value))
                : (is_string($value) && $value !== '' ? $value : '—');
        }

        return $lines;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $request = UpdateProfileRequest::create('/', 'PUT', $this->merged($arguments, $context->userId));
        $request->setContainer(app())->setRedirector(app('redirect'));
        // The profile page's own validation: throws ValidationException exactly as the page would.
        $request->validateResolved();
        ($this->save)($context->userId, $request->document());

        return ['saved' => true, 'changed' => array_values(array_filter(self::FIELDS, fn (string $f) => array_key_exists($f, $arguments)))];
    }

    /**
     * The current profile, as the page would send it, with the given fields replaced.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function merged(array $arguments, string $userId): array
    {
        $doc = $this->profiles->document($userId);
        $current = [
            'displayName' => $doc->displayName ?? '',
            'headline' => $doc?->headline,
            'bio' => $doc?->bio,
            'availability' => $doc?->availability,
            'visibility' => $doc->visibility ?? 'private',
            'languages' => $doc->languages ?? [],
            'skills' => $doc->skills ?? [],
            'links' => $doc->links ?? array_fill_keys(ProfileDocument::LINK_KEYS, null),
            'roles' => $doc->roles ?? [],
            'locations' => $doc->locations ?? [],
            'credits' => array_map(fn (array $c): array => ['title' => $c['title'], 'role' => $c['role'], 'year' => $c['year']], $doc->credits ?? []),
        ];
        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $arguments)) {
                continue;
            }
            if ($field === 'links' && is_array($arguments['links'])) {
                $current['links'] = array_replace($current['links'], $arguments['links']);

                continue;
            }
            $current[$field] = $arguments[$field];
        }

        return $current;
    }
}
