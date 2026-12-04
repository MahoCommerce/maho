<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Usa
 */

declare(strict_types=1);

class Mage_Usa_Model_Shipping_Carrier_Usps_RestClient
{
    private const string BASE_URL_PRODUCTION = 'https://apis.usps.com';
    private const string BASE_URL_TEST = 'https://apis-tem.usps.com';

    private const string ENDPOINT_SHIPPING_OPTIONS = '/shipments/v3/options/search';
    private const string ENDPOINT_TRACKING = '/tracking/v3/tracking';
    private const string ENDPOINT_DOMESTIC_LABEL = '/labels/v3/label';
    private const string ENDPOINT_INTERNATIONAL_LABEL = '/international-labels/v3/label';
    private const string ENDPOINT_PAYMENT_AUTH = '/payments/v3/payment-authorization';
    private string $baseUrl;
    private ?string $paymentAuthToken = null;

    public function __construct(
        private Mage_Usa_Model_Shipping_Carrier_Usps_OAuthClient $oauthClient,
        string $environment = 'production',
        private bool $debugMode = false,
    ) {
        $this->baseUrl = ($environment === 'test') ? self::BASE_URL_TEST : self::BASE_URL_PRODUCTION;
    }

    /**
     * Get shipping options (all available rates including flat-rate containers)
     *
     * @param array<string, mixed> $requestData The JSON body of the request
     * @return array<string, mixed> The decoded JSON response
     */
    public function getShippingOptions(array $requestData): array
    {
        return $this->makeRequest(
            'POST',
            self::ENDPOINT_SHIPPING_OPTIONS,
            $requestData,
        );
    }

    /**
     * Get tracking information with detailed events
     *
     * @return array<string, mixed> The decoded JSON response
     */
    public function getTracking(string $trackingNumber): array
    {
        return $this->makeRequest(
            'GET',
            self::ENDPOINT_TRACKING . '/' . urlencode($trackingNumber) . '?expand=DETAIL',
            null,
        );
    }

    /**
     * Create payment authorization token
     *
     * @param array<string, mixed> $paymentData The JSON body of the request
     */
    public function createPaymentAuthorization(array $paymentData): string
    {
        $response = $this->makeRequest(
            'POST',
            self::ENDPOINT_PAYMENT_AUTH,
            $paymentData,
        );

        if (empty($response['paymentAuthorizationToken'])) {
            throw new Exception('Failed to obtain payment authorization token');
        }

        $this->paymentAuthToken = $response['paymentAuthorizationToken'];
        return $this->paymentAuthToken;
    }

    /**
     * Set payment authorization token
     */
    public function setPaymentAuthToken(#[\SensitiveParameter]
        string $token): void
    {
        $this->paymentAuthToken = $token;
    }

    /**
     * Create domestic label
     *
     * @param array<string, mixed> $labelData The JSON body of the request
     * @return array<string, mixed> The decoded JSON response
     */
    public function createDomesticLabel(array $labelData): array
    {
        if (!$this->paymentAuthToken) {
            throw new Exception('Payment authorization token is required for label creation');
        }

        return $this->makeRequest(
            'POST',
            self::ENDPOINT_DOMESTIC_LABEL,
            $labelData,
            ['X-Payment-Authorization-Token' => $this->paymentAuthToken],
        );
    }

    /**
     * Create international label
     *
     * @param array<string, mixed> $labelData The JSON body of the request
     * @return array<string, mixed> The decoded JSON response
     */
    public function createInternationalLabel(array $labelData): array
    {
        if (!$this->paymentAuthToken) {
            throw new Exception('Payment authorization token is required for label creation');
        }

        return $this->makeRequest(
            'POST',
            self::ENDPOINT_INTERNATIONAL_LABEL,
            $labelData,
            ['X-Payment-Authorization-Token' => $this->paymentAuthToken],
        );
    }

    /**
     * Extract error message from USPS API error response
     *
     * @param array<string, mixed> $errorData The decoded JSON response
     */
    private function extractErrorMessage(array $errorData): string
    {
        // Handle nested error structure: response['error']['errors'][]
        if (isset($errorData['error']['errors']) && is_array($errorData['error']['errors'])) {
            $messages = [];
            foreach ($errorData['error']['errors'] as $error) {
                if (isset($error['message'])) {
                    $messages[] = $error['message'];
                } elseif (isset($error['detail'])) {
                    $messages[] = $error['detail'];
                }
            }
            if (!empty($messages)) {
                return 'USPS API Error: ' . implode('; ', $messages);
            }
        }

        // Handle simple error message
        if (isset($errorData['error']['message'])) {
            return 'USPS API Error: ' . $errorData['error']['message'];
        }

        // Fallback
        return 'USPS API Error: ' . (isset($errorData['error']) ? json_encode($errorData['error']) : 'Unknown error');
    }

    /**
     * Make HTTP request to USPS REST API
     *
     * @param array<string, mixed>|null $data The JSON body of the request
     * @param array<string, string> $additionalHeaders
     * @return array<string, mixed> The decoded JSON response
     */
    private function makeRequest(string $method, string $endpoint, ?array $data, array $additionalHeaders = []): array
    {
        $accessToken = $this->oauthClient->getAccessToken();

        $client = $this->_createHttpClient();

        $headers = [
            'Authorization' => 'Bearer ' . $accessToken,
            'Content-Type' => 'application/json',
        ];

        // Merge additional headers (like payment auth token)
        $headers = array_merge($headers, $additionalHeaders);

        $options = [
            'headers' => $headers,
        ];

        if ($data !== null && $method === 'POST') {
            $options['json'] = $data;
        }

        $debugData = [
            'request' => [
                'method' => $method,
                'url' => $this->baseUrl . $endpoint,
                'data' => $data,
                'headers' => array_keys($additionalHeaders), // Log header names only, not values
            ],
        ];

        try {
            $response = $client->request($method, $this->baseUrl . $endpoint, $options);
            $statusCode = $response->getStatusCode();

            // Validate successful response
            if ($statusCode !== 200 && $statusCode !== 201) {
                throw new Exception(
                    sprintf('USPS API returned unexpected status code: %d', $statusCode),
                );
            }

            $contentType = $response->getHeaders()['content-type'][0] ?? '';

            // Handle JSON responses
            if (str_contains($contentType, 'application/json')) {
                $responseData = Mage::helper('core')->jsonDecode($response->getContent());

                // Check for error responses in successful HTTP responses
                if (isset($responseData['error'])) {
                    throw new Exception($this->extractErrorMessage($responseData));
                }
            } else {
                // Handle binary responses (labels)
                $responseData = [
                    'content' => base64_encode($response->getContent()),
                    'contentType' => $contentType,
                ];
            }

            $debugData['response'] = is_array($responseData) && isset($responseData['content'])
                ? ['contentType' => $responseData['contentType'], 'size' => strlen($responseData['content'])]
                : $responseData;

            if ($this->debugMode) {
                Mage::log($debugData, Mage::LOG_DEBUG, 'usps_rest_api.log');
            }

            return $responseData;
        } catch (Exception $e) {
            $debugData['error'] = [
                'message' => $e->getMessage(),
                'code' => $e->getCode(),
            ];

            // The status check throws before the body is read. Read the body here to get the USPS error.
            $errorMessage = null;
            try {
                if (isset($response)) {
                    $errorContent = $response->getContent(false);
                    $debugData['error']['response_body'] = $errorContent;
                    $errorData = Mage::helper('core')->jsonDecode($errorContent);
                    if (isset($errorData['error'])) {
                        $errorMessage = $this->extractErrorMessage($errorData);
                    }
                }
            } catch (Exception) {
                // Keep the original exception when the response is unavailable or not JSON.
            }

            if ($this->debugMode) {
                Mage::log($debugData, Mage::LOG_ERROR, 'usps_rest_api.log');
            }

            if ($errorMessage !== null && $errorMessage !== $e->getMessage()) {
                throw new Exception($errorMessage, $e->getCode(), $e);
            }

            throw $e;
        }
    }

    protected function _createHttpClient(): \Symfony\Contracts\HttpClient\HttpClientInterface
    {
        return \Maho\Http\Client::create(['timeout' => 30]);
    }
}
