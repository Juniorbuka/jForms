<?php

namespace Jevo\JForms;

use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class SubmissionGuard
{
    public const INPUT_ATTRIBUTE = 'jforms.request_input';

    private const MAX_INPUT_FIELDS = 1000;
    private const MAX_NESTING_DEPTH = 16;

    public function readRequestBody(Request $request, int $maxPayloadBytes): string
    {
        $contentLength = $request->headers->get('Content-Length');
        if ($contentLength !== null) {
            if (!ctype_digit($contentLength)) {
                throw new HttpException(400, 'Invalid request content length.');
            }
            if ((int) $contentLength > $maxPayloadBytes) {
                throw new HttpException(413, 'The submitted form is too large.');
            }
        }

        $content = $request->getContent();
        if (strlen($content) > $maxPayloadBytes) {
            throw new HttpException(413, 'The submitted form is too large.');
        }

        return $content;
    }

    /** @return array<string|int, mixed> */
    public function decodeJson(string $content): array
    {
        try {
            $input = json_decode($content, true, self::MAX_NESTING_DEPTH + 1, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            if ($exception->getCode() === JSON_ERROR_DEPTH) {
                throw new HttpException(413, 'The submitted form is too deeply nested.', $exception);
            }
            throw new HttpException(400, 'Invalid JSON request body.', $exception);
        }

        if (!is_array($input)) {
            throw new HttpException(400, 'The JSON request body must be an object or array.');
        }

        return $input;
    }

    /** @param array<string|int, mixed> $input */
    public function assertPayload(array $input, int $maxPayloadBytes): void
    {
        $fieldCount = 0;
        $this->assertStructure($input, 0, $fieldCount);

        $encodedInput = json_encode($input);
        if ($encodedInput === false || strlen($encodedInput) > $maxPayloadBytes) {
            throw new HttpException(413, 'The submitted form is too large.');
        }
    }

    /** @param array<string|int, mixed> $input */
    private function assertStructure(array $input, int $depth, int &$fieldCount): void
    {
        if ($depth > self::MAX_NESTING_DEPTH) {
            throw new HttpException(413, 'The submitted form is too deeply nested.');
        }

        foreach ($input as $value) {
            $fieldCount++;
            if ($fieldCount > self::MAX_INPUT_FIELDS) {
                throw new HttpException(413, 'The submitted form has too many fields.');
            }
            if (is_array($value)) {
                $this->assertStructure($value, $depth + 1, $fieldCount);
            }
        }
    }
}
