<?php

namespace Jevo\JForms;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SubmissionService
{
    private TokenService $tokens;
    private SubmissionGuard $guard;

    public function __construct(?TokenService $tokens = null, ?SubmissionGuard $guard = null)
    {
        $this->tokens = $tokens ?? new TokenService();
        $this->guard = $guard ?? new SubmissionGuard();
    }

    public function issueToken(string $formKey): string
    {
        return $this->tokens->issue($formKey);
    }

    /** @return array<string, mixed> */
    public function submit(string $formKey, array $input, string $ip): array
    {
        $form = $this->form($formKey);
        return $this->submitDefinition(
            $formKey,
            (string) ($form['name'] ?? $formKey),
            $input,
            (array) ($form['rules'] ?? []),
            $ip,
            $form
        );
    }

    /**
     * Let a site controller define a form without relying on package config.
     * Rules must be application code, never request data.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $rules
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function submitDefinition(
        string $formKey,
        string $formName,
        array $input,
        array $rules,
        string $ip,
        array $options = []
    ): array {
        $limitKey = 'jforms:v2:' . $formKey . ':' . hash('sha256', $ip);
        $maxAttempts = max(1, (int) ($options['rate_limit']['attempts'] ?? 10));
        $decaySeconds = max(60, (int) ($options['rate_limit']['decay_seconds'] ?? 60));

        if (RateLimiter::tooManyAttempts($limitKey, $maxAttempts)) {
            Log::warning('jForms: per-IP rate limit exceeded', ['form' => $formKey]);
            throw new HttpException(429, 'Too many submissions. Please try again later.');
        }
        RateLimiter::hit($limitKey, $decaySeconds);

        $globalAttempts = (int) ($options['rate_limit']['global_attempts'] ?? 120);
        $globalDecay = max(60, (int) ($options['rate_limit']['global_decay_seconds'] ?? 60));

        $maxPayloadBytes = max(1024, (int) ($options['max_payload_bytes'] ?? 16384));
        $this->guard->assertPayload($input, $maxPayloadBytes);

        $honeypot = (string) ($options['honeypot'] ?? 'website');
        if ($honeypot !== '' && (
            !array_key_exists($honeypot, $input)
            || !is_scalar($input[$honeypot])
            || trim((string) $input[$honeypot]) !== ''
        )) {
            Log::warning('jForms: honeypot triggered', [
                'event' => 'honeypot_triggered',
                'form' => $formKey,
                'field' => $honeypot,
            ]);
            throw new HttpException(422, 'Unable to process this submission.');
        }

        $validatedToken = $this->tokens->validate(
            $formKey,
            $input['_jforms_token'] ?? null,
            (int) ($options['token_ttl_seconds'] ?? 3600)
        );
        $tokenHash = $validatedToken->hash;

        $minSeconds = max(0, (int) ($options['min_seconds'] ?? 0));
        if ($minSeconds > 0 && (time() - $validatedToken->issuedAt) < $minSeconds) {
            Log::warning('jForms: form submitted too quickly (anti-bot triggered)', [
                'form' => $formKey,
                'elapsed_seconds' => time() - $validatedToken->issuedAt,
                'min_seconds' => $minSeconds,
            ]);
            throw new HttpException(422, 'Form submitted too quickly. Please wait a moment and try again.');
        }

        if (DB::table('jforms_responses')->where('form_key', $formKey)->where('submission_token_hash', $tokenHash)->exists()) {
            throw new HttpException(419, 'This form token has already been used. Reload the form and try again.');
        }

        $allowed = array_keys($rules);
        $submitted = array_intersect_key($input, array_flip($allowed));
        $validator = Validator::make($submitted, $rules, (array) ($options['messages'] ?? []));
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $data = $validator->validated();
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = strip_tags(trim($value));
            }
        }

        $globalLimitKey = 'jforms:v2:global:' . $formKey;
        if ($globalAttempts > 0 && RateLimiter::tooManyAttempts($globalLimitKey, $globalAttempts)) {
            Log::warning('jForms: global rate limit exceeded', ['form' => $formKey]);
            throw new HttpException(429, 'Service temporarily busy. Please try again later.');
        }

        $response = [
            'form_key' => $formKey,
            'form_name' => $formName,
            'submission_token_hash' => $tokenHash,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ];
        try {
            $responseId = (int) DB::table('jforms_responses')->insertGetId($response);
        } catch (QueryException $exception) {
            if (DB::table('jforms_responses')->where('form_key', $formKey)->where('submission_token_hash', $tokenHash)->exists()) {
                throw new HttpException(419, 'This form token has already been used. Reload the form and try again.');
            }
            throw $exception;
        }

        if ($globalAttempts > 0) {
            RateLimiter::hit($globalLimitKey, $globalDecay);
        }

        evo()->invokeEvent('OnJFormsSubmission', [
            'responseId' => $responseId,
            'formKey' => $formKey,
            'formName' => $formName,
            'data' => $data,
        ]);

        return [
            'message' => (string) ($options['success_message'] ?? 'Дякуємо! Дані надіслано.'),
            'next_token' => $this->issueToken($formKey),
        ];
    }

    /** @return array<string, mixed> */
    public function form(string $formKey): array
    {
        $customConfigPath = EVO_CORE_PATH . 'custom/config/jevo/jforms.php';
        $legacyConfigPath = EVO_CORE_PATH . 'custom/config/jforms.php';
        $forms = is_file($customConfigPath)
            ? config('jevo.jforms.forms', [])
            : (is_file($legacyConfigPath)
                ? config('jforms.forms', config('jevo.jforms.forms', []))
                : config('jevo.jforms.forms', []));
        if (!isset($forms[$formKey]) || !is_array($forms[$formKey])) {
            throw new HttpException(404);
        }
        return $forms[$formKey];
    }

}
