# jForms usage guide

jForms accepts server-validated form submissions, stores the validated values as JSON, and provides a manager module to review them. Forms are ordinary Blade/HTML; the browser never supplies the form name or validation rules.

## 1. Install and prepare the database

From the Evolution CMS `core/` directory:

```sh
php artisan package:installrequire jevo/jforms "^1.0"
php artisan migrate
php artisan vendor:publish --tag=jforms-config
php artisan vendor:publish --tag=jforms-assets
```

The configuration file is published to:

```text
core/custom/config/jevo/jforms.php
```

During `php artisan migrate`, jForms creates a random 256-bit signing secret at `core/storage/app/jforms-token-secret` only when neither `APP_KEY` nor a configured `token_secret` is available. Existing keys are preserved and continue to take precedence. Keep this file in backups; replacing it invalidates tokens issued with it.

If an older installation has `core/custom/config/jforms.php`, move its `forms` configuration into the new `jevo/jforms.php` file. The package temporarily supports the old path when the new file is absent.

## 2. Configure forms

Each array key is a form key. Use letters, numbers, `_`, or `-`; the key becomes part of the POST route `/jforms/{form}`.

```php
<?php

return [
    'forms' => [
        'appointment' => [
            'name' => 'Appointment request',
            'success_message' => 'Thank you. We will contact you soon.',
            'rules' => [
                'name' => ['required', 'string', 'max:120'],
                'phone' => ['required', 'string', 'max:40'],
                'email' => ['nullable', 'email:rfc', 'max:190'],
            ],
            'messages' => [
                'phone.required' => 'Enter a phone number.',
            ],
            'honeypot' => 'website',
            'rate_limit' => [
                'attempts' => 10,
                'decay_seconds' => 60,
            ],
            'token_ttl_seconds' => 3600,
        ],
    ],
];
```

Available settings:

| Setting | Purpose |
| --- | --- |
| `name` | Human-readable form name shown in the manager. |
| `success_message` | Message returned after the response is saved. |
| `rules` | Laravel validation rules. These keys are also the allowlist of stored fields. |
| `messages` | Optional Laravel validation messages, such as `phone.required`. |
| `honeypot` | Name of the hidden anti-bot field. Defaults to `website`. |
| `rate_limit.attempts` | Number of allowed attempts per IP address and form during the time window. Defaults to `10`. |
| `rate_limit.decay_seconds` | Rate-limit window in seconds for per-IP limit. Defaults to `60`; values below `60` are raised to `60`. |
| `rate_limit.global_attempts` | Maximum stored submissions across all IPs combined. Invalid requests do not count. Defaults to `120`. |
| `rate_limit.global_decay_seconds` | Window length in seconds for global limit. Defaults to `60`. |
| `max_payload_bytes` | Maximum request body size in bytes. Defaults to `16384` (16 KB). Inputs are also limited to 1,000 field entries and 16 nesting levels. |
| `token_ttl_seconds` | Lifetime of the signed one-time token. Defaults to `3600` seconds; allowed range is 60 seconds to 24 hours. |

Use standard Laravel validation rules. Fields absent from `rules` are discarded even if a browser submits them. A `name` change does not alter old responses; records retain the name saved at submission time.

## 3. Add a Blade form

The package accepts submissions at `POST /jforms/{form}`. Its JavaScript sends JSON over AJAX; if JavaScript is unavailable, the HTML form is also processed and redirects back to the page. Include the configured form key and a CSRF token:

```blade
<form id="appointment-form" data-jforms-form data-jforms-token-url="{{ route('jForms.token', ['form' => 'appointment']) }}" action="{{ route('jForms.submit', ['form' => 'appointment']) }}" method="post">
    @csrf
    <input type="hidden" name="_jforms_token" value="{{ app(\Jevo\JForms\SubmissionService::class)->issueToken('appointment') }}">
    <label>
        Name
        <input name="name" autocomplete="name" required maxlength="120">
    </label>
    <label>
        Phone
        <input name="phone" type="tel" autocomplete="tel" required maxlength="40">
    </label>
    <label>
        Email
        <input name="email" type="email" autocomplete="email">
    </label>

    <div class="form-honeypot" aria-hidden="true">
        <label>Leave this field empty <input name="website" type="text" tabindex="-1" autocomplete="off"></label>
    </div>

    <button type="submit">Send</button>
    <p id="appointment-status" role="status" aria-live="polite"></p>
</form>
```

Use visually-hidden CSS for `.form-honeypot` rather than removing it from the HTML. The field must remain empty for a normal visitor.

```css
.form-honeypot {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}
```

## 4. Send with AJAX

Publish the package JavaScript with `php artisan vendor:publish --tag=jforms-assets`. Source is in `resources/js/jforms.js`; the minified build is `resources/js/jforms.min.js`. When a Blade template contains a form marked with `data-jforms-form`, the package automatically adds `/assets/modules/jforms/jforms.min.js`; there is no need to include it manually. The script has no dependency on the theme or jQuery; before posting, it obtains a fresh `_jforms_token`, sends JSON with the CSRF token and displays the result in `[data-jforms-status]`:

```blade
<p id="appointment-status" data-jforms-status role="status" aria-live="polite"></p>
```

### Third-party notifications

After submission, the form dispatches `jforms:success` or `jforms:error`. Both events bubble to `document`; the message is available as `event.detail.message`, and an error's HTTP code is available as `event.detail.status`. Connect your notification library in your own JavaScript:

```js
document.addEventListener('jforms:success', (event) => {
    Swal.fire({ icon: 'success', text: event.detail.message });
});

document.addEventListener('jforms:error', (event) => {
    Swal.fire({ icon: 'error', text: event.detail.message });
});
```

`Swal.fire()` is an example using SweetAlert2. For Toastify, Notyf, or another library, replace it with that library's notification method. Load the library and your listener separately; jForms does not add third-party dependencies.

### Evolution CMS server-side event

The package migration registers the native `OnJFormsSubmission` plugin event. It runs only after a response is saved and exposes `$responseId`, `$formKey`, `$formName`, and validated/sanitized `$data` to the plugin:

```php
// In an Evolution CMS plugin subscribed to OnJFormsSubmission:
if ($formKey === 'contact') {
    $phone = $data['phone'] ?? '';
    // Send an email, SMS, Telegram message, or trigger another integration.
}
```

Subscribe a plugin to `OnJFormsSubmission` in the Manager. The event works for both config-driven forms and forms submitted through `submitDefinition()`.

## 5. Protection and response behavior

- **CSRF:** the endpoint runs in the `web` middleware group. The form must include `@csrf`; send its token as `X-CSRF-TOKEN`.
- **One-time token:** the server signs a random token with the configured or generated jForms signing key and binds it to the form key and expiry. After a successful save, its hash is recorded under a unique database key; replay and parallel reuse are rejected. The JS obtains the next token after success.
- **AJAX:** the package script sends `Content-Type: application/json` and `Accept: application/json`. Standard HTML form submission is also supported as a fallback.
- **Server-side allowlist:** only fields named in `rules` are validated and stored. Never build rules or form names from request input.
- **Validation:** Laravel validates values before insertion and trims string values. Invalid data returns HTTP `422` with JSON validation errors.
- **Honeypot:** the hidden field must be present and empty; a filled or missing field is rejected with HTTP `422`.
- **Rate limiting:** requests are limited independently by form and client IP; invalid attempts count toward this per-IP limit. The global limit counts only stored submissions after validation. Exceeding either limit returns HTTP `429`.
- **Request size:** the submission middleware checks the declared and actual body size before controller parsing. Requests larger than `max_payload_bytes`, or with more than 1,000 field entries or 16 nesting levels, are rejected with HTTP `413`. Configure the web server and PHP body-size limits too.
- **Storage:** only validated values are saved in the JSON `data` column of `jforms_responses`, along with the form key/name and timestamp. File uploads are not supported.
- **Data privacy:** values are stored in the database as JSON and are not encrypted by jForms. Store only the information the site needs, restrict manager/database access, and remove records when they are no longer needed.

The honeypot and rate limit reduce automated abuse but are not a CAPTCHA or a guarantee that every bot will be blocked.

A form key that is not configured returns `404`. An expired or already-used `_jforms_token` returns `419`; reload the form.

## 6. Define validation and storage in your controller instead

For controller-owned forms, use `submitDefinition()`. Its rules and form name must still be constants or trusted server-side values. ```php
$result = $jForms->submitDefinition(
    'appointment',
    'Appointment request',
    $request->all(),
    [
        'phone' => ['required', 'string', 'max:40'],
        'email' => ['nullable', 'email:rfc', 'max:190'],
    ],
    (string) $request->ip(),
    [
        'honeypot' => 'website',
        'rate_limit' => ['attempts' => 5, 'decay_seconds' => 600],
        'success_message' => 'Thank you. We will contact you soon.',
    ]
);

return response()->json(['ok' => true] + $result, 201);
```

Register the controller's POST route inside `web` middleware. This method uses the same validation, honeypot, rate limit, and JSON storage behavior.

## 7. Review saved responses

Open **Form responses** in the Evolution manager. Select a form to view its submissions, open an individual response for all fields, or delete a record. If Evo UI is installed, jForms uses the manager's Evo UI theme. Without it, jForms uses its built-in Blade interface.

## Troubleshooting

- **The module says its table is missing:** from the site's `core/` directory run `php artisan migrate` against the same database used by the website.
- **A form key returns 404:** check that the key exists under `forms` in `core/custom/config/jevo/jforms.php` and clear the application configuration cache if enabled.
- **The request returns 419:** check the CSRF token and `_jforms_token` expiry, reload the page, and confirm the POST route uses `web` middleware.
- **The manager layout did not change after a package update:** clear compiled views with `php artisan view:clear` from `core/`.

