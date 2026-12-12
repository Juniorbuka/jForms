<?php

namespace Jevo\JForms;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class TokenService
{
    public function issue(string $formKey): string
    {
        $tokenId = $this->uuidV4();
        $issuedAt = time();
        $signature = hash_hmac('sha256', $this->tokenPayload($formKey, $tokenId, $issuedAt), $this->applicationKey());

        return $tokenId . '.' . $issuedAt . '.' . $signature;
    }

    public function validate(string $formKey, mixed $token, int $ttlSeconds = 3600): ValidatedToken
    {
        if (!is_string($token) || !preg_match('/^([0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})\.([0-9]{10})\.([a-f0-9]{64})$/i', $token, $tokenParts)) {
            throw new HttpException(422, 'A valid form token is required. Reload the form and try again.');
        }

        $tokenId = strtolower($tokenParts[1]);
        $issuedAt = (int) $tokenParts[2];
        $issuedAtNow = time();
        $ttlSeconds = min(86400, max(60, $ttlSeconds));
        $expectedSignature = hash_hmac('sha256', $this->tokenPayload($formKey, $tokenId, $issuedAt), $this->applicationKey());
        if ($issuedAt > $issuedAtNow || $issuedAtNow - $issuedAt > $ttlSeconds || !hash_equals($expectedSignature, strtolower($tokenParts[3]))) {
            throw new HttpException(419, 'The form token is invalid or expired. Reload the form and try again.');
        }

        $canonicalToken = $tokenId . '.' . $issuedAt . '.' . strtolower($tokenParts[3]);

        return new ValidatedToken(hash('sha256', $canonicalToken), $issuedAt);
    }

    private function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    private function tokenPayload(string $formKey, string $tokenId, int $issuedAt): string
    {
        return implode('|', [$formKey, $tokenId, (string) $issuedAt]);
    }

    private function applicationKey(): string
    {
        $key = TokenSecret::configuredKey();
        if ($key === '') {
            $key = TokenSecret::generatedKey();
        }

        if ($key === '') {
            throw new HttpException(500, 'Run the jForms migrations or configure jevo.jforms.token_secret to sign form tokens.');
        }

        return $key;
    }
}
