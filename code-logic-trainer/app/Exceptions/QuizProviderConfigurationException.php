<?php

namespace App\Exceptions;

use RuntimeException;

class QuizProviderConfigurationException extends RuntimeException
{
    public function __construct(
        public readonly string $providerName,
        public readonly string $reasonCode = 'provider_not_configured',
        public readonly ?string $settingName = null,
    ) {
        parent::__construct('The quiz provider is not configured.');
    }
}
