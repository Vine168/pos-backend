<?php

declare(strict_types=1);

// Keys are lower-cased App\Enums\ErrorCode values.
return [
    'validation_failed' => 'The given data was invalid.',
    'unauthenticated' => 'Please sign in first.',
    'forbidden' => 'You are not allowed to do this.',
    'not_found' => 'The requested resource was not found.',
    'method_not_allowed' => 'This request method is not allowed.',
    'conflict' => 'This request conflicts with the current state.',
    'payload_too_large' => 'The request is too large.',
    'too_many_requests' => 'Too many requests. Please wait a moment and try again.',
    'service_unavailable' => 'The service is temporarily unavailable. Please try again later.',
    'http_error' => 'The request could not be processed.',
    'server_error' => 'Something went wrong on our side. Please try again.',
    'tenant_context_missing' => 'The shop for this request could not be determined.',
];
