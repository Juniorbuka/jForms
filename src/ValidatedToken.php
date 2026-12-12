<?php

namespace Jevo\JForms;

final readonly class ValidatedToken
{
    public function __construct(
        public string $hash,
        public int $issuedAt
    ) {
    }
}
