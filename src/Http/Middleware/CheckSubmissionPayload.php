<?php

namespace Jevo\JForms\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Jevo\JForms\SubmissionGuard;
use Jevo\JForms\SubmissionService;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CheckSubmissionPayload
{
    public function __construct(
        private SubmissionService $submissions,
        private SubmissionGuard $guard
    ) {
    }

    public function handle(Request $request, Closure $next): mixed
    {
        $formKey = $request->route('form');
        if (!is_string($formKey)) {
            throw new HttpException(404);
        }

        $form = $this->submissions->form($formKey);
        $maxPayloadBytes = max(1024, (int) ($form['max_payload_bytes'] ?? 16384));
        $content = $this->guard->readRequestBody($request, $maxPayloadBytes);
        $input = $request->isJson() ? $this->guard->decodeJson($content) : $request->all();
        $this->guard->assertPayload($input, $maxPayloadBytes);
        $request->attributes->set(SubmissionGuard::INPUT_ATTRIBUTE, $input);

        return $next($request);
    }
}
