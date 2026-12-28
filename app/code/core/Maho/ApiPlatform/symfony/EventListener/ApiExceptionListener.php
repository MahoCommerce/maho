<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\EventListener;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Exception\AccessDeniedException as MetadataAccessDeniedException;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Validator\Exception\ConstraintViolationListAwareExceptionInterface;
use Maho\ApiPlatform\Exception\ApiException;
use Maho\ApiPlatform\Http\RequestPath;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\InsufficientAuthenticationException;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Serializer\Exception\NotEncodableValueException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Exception\UnexpectedValueException as SerializerUnexpectedValueException;

/**
 * API Exception Listener.
 *
 * Converts API exceptions to standardized JSON error responses.
 */
class ApiExceptionListener implements EventSubscriberInterface
{
    public function __construct(private bool $debug = false) {}

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => ['onKernelException', 10],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        $request = $event->getRequest();

        // Only handle API requests (JSON or /api/ path)
        if (!$this->isApiRequest($request)) {
            return;
        }

        $response = $this->createErrorResponse($exception, $request);
        $event->setResponse($response);
    }

    private function isApiRequest(\Symfony\Component\HttpFoundation\Request $request): bool
    {
        // Check if request expects JSON
        if ($request->getPreferredFormat() === 'json') {
            return true;
        }

        // Check if it's an API path
        $path = RequestPath::of($request);
        if (str_starts_with($path, '/api/') || str_starts_with($path, '/rest.php/')) {
            return true;
        }

        // Check Accept header
        $accept = $request->headers->get('Accept', '');
        if (str_contains($accept, 'application/json')) {
            return true;
        }

        return false;
    }

    private function createErrorResponse(\Throwable $exception, ?\Symfony\Component\HttpFoundation\Request $request = null): JsonResponse
    {
        // Handle our custom API exceptions
        if ($exception instanceof ApiException) {
            $data = $exception->toArray();

            if ($this->showDebug() && $exception->getPrevious()) {
                $data['debug'] = [
                    'previous' => $exception->getPrevious()->getMessage(),
                    'trace' => $exception->getTraceAsString(),
                ];
            }

            return new JsonResponse($data, $exception->getHttpStatusCode());
        }

        // Handle Symfony Security exceptions - authentication required
        if ($exception instanceof AuthenticationException) {
            $statusCode = 401;
            $data = [
                'error' => 'unauthorized',
                'message' => 'Authentication required',
                'code' => $statusCode,
            ];

            if ($this->showDebug()) {
                $data['debug'] = [
                    'class' => $exception::class,
                    'trace' => $exception->getTraceAsString(),
                ];
            }

            return new JsonResponse($data, $statusCode, ['WWW-Authenticate' => \Mage::helper('apiplatform')->getBearerChallenge()]);
        }

        // Handle Symfony Security exceptions - access denied (authenticated but not authorized)
        if ($exception instanceof AccessDeniedException || $exception instanceof MetadataAccessDeniedException) {
            // If user is not authenticated at all, return 401
            // Check for Bearer token specifically (Basic auth is site-level, not API auth)
            $hasBearerToken = $this->hasCredentials($request);
            // Use the exception class to recognize "not authenticated" rather
            // than matching on the message string (Symfony has rephrased it
            // before; a security-component upgrade silently flips 401 ↔ 403).
            // For AccessDeniedException, Symfony chains the original
            // InsufficientAuthenticationException as the `previous`.
            $isNotAuthenticated = $exception->getPrevious() instanceof InsufficientAuthenticationException
                || !$hasBearerToken;

            // Honor the operation's exceptionToStatus mapping (e.g. row-level
            // ownership denials mapped to 404 so a foreign id is
            // indistinguishable from a missing one), but only for authenticated
            // callers: an unauthenticated caller must keep the 401 +
            // WWW-Authenticate affordance below. is_a() matching mirrors API
            // Platform's own ErrorListener. API Platform 5 throws the Symfony
            // AccessDeniedException subclass with the Metadata one chained; 6.0
            // throws only the Metadata one, so both are mapped.
            if (!$isNotAuthenticated) {
                $operation = $request?->attributes->get('_api_operation');
                if ($operation instanceof HttpOperation) {
                    foreach ($operation->getExceptionToStatus() ?? [] as $class => $mappedStatus) {
                        if (is_a($exception::class, $class, true)) {
                            // A 404-mapped denial must match a missing row's body
                            // (ReadProvider's 'Not Found') or the masking leaks.
                            return new JsonResponse([
                                'error' => $this->getErrorCodeFromStatusCode($mappedStatus),
                                'message' => $mappedStatus === 404 ? 'Not Found' : $this->getDefaultMessageForStatusCode($mappedStatus),
                                'code' => $mappedStatus,
                            ], $mappedStatus);
                        }
                    }
                }
            }

            $statusCode = $isNotAuthenticated ? 401 : 403;
            $error = $isNotAuthenticated ? 'unauthorized' : 'forbidden';
            $message = $isNotAuthenticated ? 'Authentication required' : 'Access denied';

            $data = [
                'error' => $error,
                'message' => $message,
                'code' => $statusCode,
            ];

            if ($this->showDebug()) {
                $data['debug'] = [
                    'class' => $exception::class,
                    'trace' => $exception->getTraceAsString(),
                ];
            }

            $headers = $isNotAuthenticated ? ['WWW-Authenticate' => \Mage::helper('apiplatform')->getBearerChallenge()] : [];
            return new JsonResponse($data, $statusCode, $headers);
        }

        // Handle Symfony HTTP exceptions
        if ($exception instanceof HttpExceptionInterface) {
            $statusCode = $exception->getStatusCode();

            // Convert 403 → 401 when no Bearer token present
            // (correct HTTP semantics: 401 = "provide credentials", 403 = "credentials insufficient")
            // Basic auth is site-level access (dev/staging), not API authentication
            // Endpoints that need a domain-specific error code (e.g. the OAuth2
            // token endpoint returning invalid_client / unsupported_grant_type)
            // set the X-Api-Error-Code header on the thrown exception. When
            // present it overrides the generic status-derived code, and the
            // exception's own message is preserved (even for 401).
            $customErrorCode = $exception->getHeaders()['X-Api-Error-Code'] ?? null;

            $hasBearerToken = $this->hasCredentials($request);
            // A bare 403 with no Bearer token usually means "authenticate"
            // (Basic auth is site-level, not API auth), so surface it as 401.
            // But an endpoint that deliberately chose 403 — e.g. a public,
            // URL-key-authenticated download rejecting a wrong key — signals that
            // by setting X-Api-Error-Code; honour its status instead of downgrading.
            if ($statusCode === 403 && !$hasBearerToken && $customErrorCode === null) {
                $statusCode = 401;
            }

            $data = [
                'error' => $customErrorCode ?: $this->getErrorCodeFromStatusCode($statusCode),
                'message' => $customErrorCode
                    ? ($exception->getMessage() ?: $this->getDefaultMessageForStatusCode($statusCode))
                    : ($statusCode === 401
                        ? 'Authentication required'
                        : ($exception->getMessage() ?: $this->getDefaultMessageForStatusCode($statusCode))),
                'code' => $statusCode,
            ];
            if ($exception instanceof ConstraintViolationListAwareExceptionInterface) {
                $data['details'] = ['errors' => []];
                foreach ($exception->getConstraintViolationList() as $violation) {
                    $data['details']['errors'][] = ['field' => $violation->getPropertyPath(), 'message' => (string) $violation->getMessage()];
                }
            }

            if ($this->showDebug()) {
                $data['debug'] = [
                    'class' => $exception::class,
                    'trace' => $exception->getTraceAsString(),
                ];
            }

            $headers = $statusCode === 401 ? ['WWW-Authenticate' => \Mage::helper('apiplatform')->getBearerChallenge()] : [];
            return new JsonResponse($data, $statusCode, $headers);
        }

        // Request bodies the Symfony Serializer rejects while deserializing into
        // an input DTO (API Platform's DeserializeProvider) are client errors.
        // NotEncodableValueException = unparseable JSON; the other subclasses
        // (NotNormalizableValueException, PartialDenormalizationException, the
        // base class itself) = parseable JSON that doesn't fit the DTO shape.
        // Their messages are serializer-generated and client-actionable ("The
        // type of the "email" attribute must be ..."), safe to pass through.
        // Processor::parseRequestBody() already maps its own JSON errors to 400;
        // this mirrors that for the DTO path, which otherwise surfaced as 500.
        // ExtraAttributesException = a field that the DTO does not accept (see StrictBodyResourceMetadataCollectionFactory).
        if ($exception instanceof SerializerUnexpectedValueException || $exception instanceof ExtraAttributesException) {
            $statusCode = 400;
            $errors = self::serializerErrors($exception, $request?->attributes->getString('_api_resource_class'));
            $data = [
                'error' => 'bad_request',
                'message' => $exception instanceof NotEncodableValueException
                    ? 'Invalid JSON in request body'
                    : self::serializerMessage($exception, $request?->attributes->getString('_api_resource_class')),
                'code' => $statusCode,
            ];
            if ($errors !== []) {
                $data['details'] = ['errors' => $errors];
            }

            if ($this->showDebug()) {
                $data['debug'] = [
                    'class' => $exception::class,
                    'trace' => $exception->getTraceAsString(),
                ];
            }

            return new JsonResponse($data, $statusCode);
        }

        // Mage_Core_Exception is the canonical user-facing validation/business
        // rule signal in Maho models (Mage::throwException()). Treat it as a
        // client error with the model's message instead of a 500.
        // The trust assumption is that callers of Mage::throwException() pass
        // safe, translated messages, log every 422 to api.log so
        // anomalous leaks (DB error fragments, internal IDs, file paths) can
        // be detected post-hoc by reviewing the channel.
        if ($exception instanceof \Mage_Core_Exception) {
            $statusCode = self::mageExceptionStatus($exception);
            if ($statusCode === 422) {
                \Mage::log(
                    'API 422 Mage_Core_Exception: ' . $exception->getMessage(),
                    \Mage::LOG_INFO,
                    'api.log',
                );
            }
            $data = [
                'error' => self::mageExceptionError($exception),
                'message' => $exception->getMessage(),
                'code' => $statusCode,
            ];
            if ($exception instanceof \Mage_Core_Exception_Input) {
                $data['details'] = self::mageExceptionDetails($exception);
            }

            if ($this->showDebug()) {
                $data['debug'] = [
                    'class' => $exception::class,
                    'trace' => $exception->getTraceAsString(),
                ];
            }

            $headers = [];
            if ($statusCode === 401) {
                $headers['WWW-Authenticate'] = \Mage::helper('apiplatform')->getBearerChallenge();
            }
            $retryAfter = $exception instanceof \Mage_Core_Exception_TooManyRequests ? $exception->getRetryAfter() : null;
            if ($retryAfter !== null) {
                $headers['Retry-After'] = (string) $retryAfter;
            }
            return new JsonResponse($data, $statusCode, $headers);
        }

        // Handle generic exceptions
        $statusCode = 500;
        $data = [
            'error' => 'internal_server_error',
            'message' => $this->showDebug() ? $exception->getMessage() : 'An internal error occurred',
            'code' => $statusCode,
        ];

        if ($this->showDebug()) {
            $data['debug'] = [
                'class' => $exception::class,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => $exception->getTraceAsString(),
            ];
        }

        // Log the exception
        \Mage::logException($exception);

        return new JsonResponse($data, $statusCode);
    }

    /**
     * Return the HTTP status of a Mage_Core_Exception. GraphQL uses the same status.
     */
    public static function mageExceptionStatus(\Mage_Core_Exception $exception): int
    {
        return match (true) {
            $exception instanceof \Mage_Core_Exception_Unauthorized => 401,
            $exception instanceof \Mage_Core_Exception_Forbidden => 403,
            $exception instanceof \Mage_Core_Exception_NoSuchEntity => 404,
            $exception instanceof \Mage_Core_Exception_Conflict => 409,
            $exception instanceof \Mage_Core_Exception_TooManyRequests => 429,
            default => 422,
        };
    }

    /**
     * Return the name of the fault of a Mage_Core_Exception, the `error` of the response. GraphQL uses the same name.
     */
    public static function mageExceptionError(\Mage_Core_Exception $exception): string
    {
        if ($exception instanceof \Mage_Core_Exception_Unauthorized && $exception->getErrorCode() !== null) {
            return $exception->getErrorCode();
        }
        return match (self::mageExceptionStatus($exception)) {
            401 => 'unauthorized',
            403 => 'forbidden',
            404 => 'not_found',
            409 => 'conflict',
            429 => 'too_many_requests',
            default => 'unprocessable_entity',
        };
    }

    /**
     * Return the `details` of the response for $exception: each error with the API name of its field, and the first field,
     * as ValidationException gives it. GraphQL uses the same details.
     *
     * @return array{field: ?string, errors: list<array{field: string, message: string}>}
     */
    public static function mageExceptionDetails(\Mage_Core_Exception_Input $exception): array
    {
        $errors = array_map(
            fn(array $error): array => ['field' => self::apiFieldName($error['field']), 'message' => $error['message']],
            $exception->getErrors(),
        );
        return ['field' => $errors[0]['field'] ?? null, 'errors' => $errors];
    }

    /**
     * Whether the caller presented credentials, so a refusal is a 403 and not a 401. A
     * bearer token counts, and so does the admin session cookie that the bridge verified
     * on an `/api/admin/` request.
     */
    private function hasCredentials(?Request $request): bool
    {
        if ($request === null) {
            return false;
        }
        if (str_starts_with($request->headers->get('Authorization', ''), 'Bearer ')) {
            return true;
        }

        return str_contains(RequestPath::of($request), '/api/admin/')
            && ($_SERVER['MAHO_IS_ADMIN'] ?? '') === '1'
            && isset($_SERVER['MAHO_API_BRIDGE_TOKEN']);
    }

    /**
     * Return the text for the client, with one line for each field that the serializer refused.
     */
    public static function serializerMessage(SerializerUnexpectedValueException|ExtraAttributesException $exception, ?string $resourceClass = null): string
    {
        $errors = self::serializerErrors($exception, $resourceClass);
        return implode("\n", array_column($errors, 'message')) ?: $exception->getMessage() ?: 'Invalid request body';
    }

    /**
     * Return one error for each field that the serializer refused: a value of a wrong type, or a field that the DTO does not accept.
     *
     * @return list<array{field: string, message: string}>
     */
    private static function serializerErrors(\Throwable $exception, ?string $resourceClass = null): array
    {
        $typeErrors = match (true) {
            $exception instanceof PartialDenormalizationException => $exception->getNotNormalizableValueErrors(),
            $exception instanceof NotNormalizableValueException => [$exception],
            default => [],
        };
        $extra = match (true) {
            $exception instanceof PartialDenormalizationException => $exception->getExtraAttributesError(),
            $exception instanceof ExtraAttributesException => $exception,
            default => null,
        };

        $errors = [];
        foreach ($typeErrors as $error) {
            if ($error->getPath() !== null) {
                $errors[] = ['field' => $error->getPath(), 'message' => $error->getMessage()];
            }
        }
        foreach ($extra?->getExtraAttributes() ?? [] as $field) {
            $writeAs = $resourceClass !== null && $resourceClass !== '' ? self::writableField($resourceClass, (string) $field) : null;
            $errors[] = ['field' => (string) $field, 'message' => $writeAs !== null
                ? sprintf('The field "%s" is read-only. Write "%s" instead.', $field, $writeAs)
                : sprintf('The field "%s" is unknown or read-only.', $field)];
        }
        return $errors;
    }

    /**
     * Return the writable field that a read-only property names with `extraProperties: ['writeAs' => ...]`, or null.
     */
    private static function writableField(string $resourceClass, string $field): ?string
    {
        if (!property_exists($resourceClass, $field)) {
            return null;
        }
        foreach (new \ReflectionProperty($resourceClass, $field)->getAttributes(ApiProperty::class) as $attribute) {
            $writeAs = $attribute->newInstance()->getExtraProperties()['writeAs'] ?? null;
            if (is_string($writeAs)) {
                return $writeAs;
            }
        }
        return null;
    }

    /**
     * Return the API name of a model field: an API property is the camel case form of its column, website_ids is websiteIds.
     * Return a path such as conditions.conditions[0].is_value_parsed as it is, because it names the keys that the client sent.
     */
    private static function apiFieldName(string $field): string
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $field)) {
            return $field;
        }
        return lcfirst(str_replace('_', '', ucwords($field, '_')));
    }

    /**
     * Only show debug info when both Symfony debug mode AND Maho developer mode are active
     */
    private function showDebug(): bool
    {
        return $this->debug && \Mage::getIsDeveloperMode();
    }

    private function getErrorCodeFromStatusCode(int $statusCode): string
    {
        return match ($statusCode) {
            400 => 'bad_request',
            401 => 'unauthorized',
            403 => 'forbidden',
            404 => 'not_found',
            405 => 'method_not_allowed',
            409 => 'conflict',
            422 => 'unprocessable_entity',
            429 => 'too_many_requests',
            500 => 'internal_server_error',
            502 => 'bad_gateway',
            503 => 'service_unavailable',
            default => 'error',
        };
    }

    private function getDefaultMessageForStatusCode(int $statusCode): string
    {
        return match ($statusCode) {
            400 => 'Bad request',
            401 => 'Authentication required',
            403 => 'Access denied',
            404 => 'Resource not found',
            405 => 'Method not allowed',
            409 => 'Conflict with current state',
            422 => 'Unprocessable entity',
            429 => 'Too many requests',
            500 => 'Internal server error',
            502 => 'Bad gateway',
            503 => 'Service temporarily unavailable',
            default => 'An error occurred',
        };
    }
}
