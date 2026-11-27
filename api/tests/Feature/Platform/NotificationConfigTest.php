<?php

use App\Domain\Platform\Services\NotificationType;

/*
| C3 (P3): every notification type has its defaults row and its mail strings in every language. A type
| without a config row made `defaults()` return null and broke everyone's preferences (the gap the P3
| inventory found, `Notifications.php:60`).
*/

test('every notification type has an in-app and an email default', function (NotificationType $type) {
    /** @var array{in_app: bool, email: bool} $defaults */
    $defaults = config('prodmee.notifications.types.'.$type->value);

    expect($defaults)->toBeArray()
        ->and(array_keys($defaults))->toBe(['in_app', 'email'])
        ->and($defaults['in_app'])->toBeBool()
        ->and($defaults['email'])->toBeBool()
        ->and($type->defaults())->toBe($defaults);
})->with(NotificationType::cases());

test('every notification type has a mail subject and line in English and Spanish', function (NotificationType $type) {
    foreach (['en', 'es'] as $locale) {
        expect(trans("notifications.mail.{$type->value}.subject", [], $locale))->not->toBe("notifications.mail.{$type->value}.subject")
            ->and(trans("notifications.mail.{$type->value}.line", [], $locale))->not->toBe("notifications.mail.{$type->value}.line");
    }
})->with(NotificationType::cases());

test('the config lists no type the enum does not have', function () {
    /** @var array<string, mixed> $types */
    $types = config('prodmee.notifications.types');

    expect(array_keys($types))->toEqualCanonicalizing(array_map(fn (NotificationType $t) => $t->value, NotificationType::cases()));
});
