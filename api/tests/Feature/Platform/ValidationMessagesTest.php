<?php

use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| D9 (P1-03): validation `fields` messages follow Accept-Language in English and Spanish
| (closes TD-018).
*/

/**
 * @return list<class-string<FormRequest>>
 */
function formRequests(): array
{
    $root = dirname(__DIR__, 3);
    $classes = [];
    foreach (glob($root.'/app/Domain/*/Http/Requests/*.php') ?: [] as $path) {
        $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr($path, strlen($root.'/app/')));
        if (is_subclass_of($class, FormRequest::class)) {
            $classes[] = $class;
        }
    }

    return $classes;
}

test('validation field messages follow Accept-Language in English and Spanish', function () {
    postJson('/api/v1/auth/login-code', ['email' => 'not-an-email'], ['Accept-Language' => 'en'])
        ->assertStatus(422)
        ->assertJsonPath('error.fields.email.0', 'The email field must be a valid email address.');

    postJson('/api/v1/auth/login-code', ['email' => 'not-an-email'], ['Accept-Language' => 'es'])
        ->assertStatus(422)
        ->assertJsonPath('error.message', 'Algunos campos no son válidos.')
        ->assertJsonPath('error.fields.email.0', 'El campo correo electrónico debe ser una dirección de correo válida.');

    $user = User::factory()->create();
    $token = $user->createToken('web', ['*'], now()->addDays(30))->plainTextToken;
    patchJson('/api/v1/me', ['name' => str_repeat('x', 121), 'locale' => 'pt'], ['Authorization' => "Bearer $token", 'Accept-Language' => 'es'])
        ->assertStatus(422)
        ->assertJsonPath('error.fields.name.0', 'El campo nombre no debe tener más de 120 caracteres.')
        ->assertJsonPath('error.fields.locale.0', 'El valor seleccionado en idioma no es válido.');
});

test('validation messages in a company request are Spanish too', function () {
    Mail::fake();
    $company = makeCompany();
    $owner = memberOf($company, 'owner');

    postJson('/api/v1/company/invitations', ['email' => 'x@example.test', 'role' => 'member'], actingInCompany($owner, $company) + ['Accept-Language' => 'es'])
        ->assertStatus(422)
        ->assertJsonPath('error.fields.name.0', 'El campo nombre es obligatorio.');
});

test('every rule used by a form request has an English and a Spanish message, and every field a name', function () {
    $missing = [];
    foreach (formRequests() as $class) {
        $request = new $class;
        $rules = method_exists($request, 'rules') ? $request->rules() : [];
        assert(is_array($rules));
        foreach ($rules as $field => $fieldRules) {
            $field = (string) $field;
            foreach (['en', 'es'] as $locale) {
                // Attribute names are looked up flattened, as the validator does (Arr::dot), so
                // nested fields such as credits.*.year are found.
                $attributes = Lang::get('validation.attributes', [], $locale);
                if (! is_array($attributes) || ! array_key_exists($field, Arr::dot($attributes))) {
                    $missing[] = "$class: attribute '$field' ($locale)";
                }
            }
            foreach ((array) $fieldRules as $rule) {
                if (! is_string($rule)) {
                    continue;
                }
                $name = explode(':', $rule, 2)[0];
                if ($name === 'sometimes' || $name === 'nullable') {
                    continue; // has no message
                }
                foreach (['en', 'es'] as $locale) {
                    if (! Lang::hasForLocale("validation.$name", $locale)) {
                        $missing[] = "$class: rule '$name' ($locale)";
                    }
                }
            }
        }
    }

    expect(formRequests())->not->toBeEmpty()
        ->and(array_values(array_unique($missing)))->toBe([]);
});
