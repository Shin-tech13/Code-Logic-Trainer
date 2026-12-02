<?php

namespace App\Exceptions;

class GeminiProviderException extends QuizProviderException
{
    public function __construct(
        ?int $httpStatus,
        ?string $providerErrorCode,
        ?int $retryAfterSeconds = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            'gemini',
            $httpStatus,
            $providerErrorCode,
            $httpStatus === null || $httpStatus === 429 || $httpStatus >= 500,
            $retryAfterSeconds,
            $previous,
        );
    }
}
