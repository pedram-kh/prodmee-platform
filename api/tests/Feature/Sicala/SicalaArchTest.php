<?php

/*
| P1-06 D2: the Sicala domain is the only code that talks to an AI provider. No file outside
| app/Domain/Sicala references the Anthropic SDK namespace or the provider's host.
*/

test('only the Sicala domain references the Anthropic SDK or api.anthropic.com', function () {
    $violations = [];
    foreach (appSources() as $path => $source) {
        if (str_starts_with($path, 'app/Domain/Sicala/')) {
            continue;
        }
        if (preg_match('/(?:^|[\s\\\\(])Anthropic\\\\/m', $source) === 1 || str_contains($source, 'api.anthropic.com')) {
            $violations[] = $path;
        }
    }
    expect($violations)->toBe([]);
});
