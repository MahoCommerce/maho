<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Usa
 */

declare(strict_types=1);

/**
 * The response aliases name only the keys that the carrier reads. Their types are the types of the FedEx API.
 * The other keys of a response go unread to the cache, the gateway response of the shipment and the debug log.
 * A request body holds values of the shipping request object of any type. The client gives it unread to json_encode().
 *
 * The JSON body of a request to the FedEx API
 * @phpstan-type FedexRequest array<string, mixed>
 * An error that the FedEx API returns
 * @phpstan-type FedexError array{code?: string, message?: string}
 * An address in a FedEx tracking result
 * @phpstan-type FedexAddress array{city?: string, stateOrProvinceCode?: string, countryCode?: string}
 * The charge of a rate of a FedEx shipping service, for one rate type such as the account rate or the list rate
 * @phpstan-type FedexCharge array{rateType?: string, totalNetCharge?: float|int, shipmentRateDetail?: array{totalNetCharge?: float|int}}
 * The rates of one FedEx shipping service
 * @phpstan-type FedexRateReply array{serviceType?: string, ratedShipmentDetails?: list<FedexCharge>}
 * One scan of a package in a FedEx tracking result
 * @phpstan-type FedexScanEvent array{eventDescription?: string, date?: string, scanLocation?: FedexAddress}
 * The tracking result of one FedEx tracking number
 * @phpstan-type FedexTrackResult array{
 *     error?: FedexError,
 *     latestStatusDetail?: array{statusByLocale?: string, description?: string},
 *     serviceDetail?: array{description?: string, type?: string},
 *     dateAndTimes?: list<array{type?: string, dateTime?: string}>,
 *     estimatedDeliveryTimeWindow?: array{window?: array{ends?: string}},
 *     deliveryDetails?: array{actualDeliveryAddress?: FedexAddress, receivedByName?: string},
 *     lastUpdatedDestinationAddress?: FedexAddress,
 *     packageDetails?: array{weightAndDimensions?: array{weight?: list<array{value?: string, unit?: string}>}},
 *     scanEvents?: list<FedexScanEvent>,
 * }
 * A shipment that the FedEx API created, with its tracking numbers and labels
 * @phpstan-type FedexShipment array{
 *     masterTrackingNumber?: string,
 *     pieceResponses?: list<array{trackingNumber?: string, packageDocuments?: list<array{encodedLabel?: string}>}>,
 * }
 * The decoded JSON body of a response of the FedEx API
 * @phpstan-type FedexResponse array{
 *     errors?: list<FedexError>,
 *     output?: array{
 *         rateReplyDetails?: list<FedexRateReply>,
 *         completeTrackResults?: list<array{trackResults?: list<FedexTrackResult>}>,
 *         transactionShipments?: list<FedexShipment>,
 *         cancelledShipment?: bool,
 *         message?: string,
 *     },
 *     ...<string, mixed>,
 * }
 */
class Mage_Usa_Model_Shipping_Carrier_Fedex_RestClient
{
    public const string BASE_URL_PRODUCTION = 'https://apis.fedex.com';
    public const string BASE_URL_SANDBOX = 'https://apis-sandbox.fedex.com';

    public const string ENDPOINT_RATES = '/rate/v1/rates/quotes';
    public const string ENDPOINT_RATES_COMPREHENSIVE = '/rate/v1/comprehensiverates/quotes';

    private const string ENDPOINT_TRACK = '/track/v1/trackingnumbers';
    private const string ENDPOINT_SHIP = '/ship/v1/shipments';
    private const string ENDPOINT_SHIP_CANCEL = '/ship/v1/shipments/cancel';
    private string $baseUrl;
    private string $rateEndpoint;
    private \Symfony\Contracts\HttpClient\HttpClientInterface $client;

    public static function getBaseUrl(bool $sandbox): string
    {
        return $sandbox ? self::BASE_URL_SANDBOX : self::BASE_URL_PRODUCTION;
    }

    public function __construct(
        private Mage_Usa_Model_Shipping_Carrier_Fedex_OAuthClient $oauthClient,
        bool $sandbox = false,
        private bool $debugMode = false,
        string $rateEndpoint = Mage_Usa_Model_Shipping_Carrier_Fedex::RATE_ENDPOINT_STANDARD,
    ) {
        $this->baseUrl = self::getBaseUrl($sandbox);
        $this->rateEndpoint = $rateEndpoint === Mage_Usa_Model_Shipping_Carrier_Fedex::RATE_ENDPOINT_COMPREHENSIVE
            ? self::ENDPOINT_RATES_COMPREHENSIVE
            : self::ENDPOINT_RATES;
        $this->client = \Maho\Http\Client::create(['timeout' => 30]);
    }

    public function getRateEndpoint(): string
    {
        return $this->rateEndpoint;
    }

    /**
     * @param FedexRequest $requestData
     * @return FedexResponse
     */
    public function getRates(array $requestData): array
    {
        return $this->makeRequest('POST', $this->rateEndpoint, $requestData);
    }

    /**
     * @return FedexResponse
     */
    public function track(string $trackingNumber): array
    {
        return $this->makeRequest('POST', self::ENDPOINT_TRACK, [
            'includeDetailedScans' => true,
            'trackingInfo' => [
                ['trackingNumberInfo' => ['trackingNumber' => $trackingNumber]],
            ],
        ]);
    }

    /**
     * @param FedexRequest $requestData
     * @return FedexResponse
     */
    public function createShipment(array $requestData): array
    {
        return $this->makeRequest('POST', self::ENDPOINT_SHIP, $requestData);
    }

    /**
     * @param FedexRequest $requestData
     * @return FedexResponse
     */
    public function cancelShipment(array $requestData): array
    {
        return $this->makeRequest('PUT', self::ENDPOINT_SHIP_CANCEL, $requestData);
    }

    /**
     * Flatten a FedEx REST error payload into a single message.
     *
     * FedEx answers both HTTP-error and HTTP-200 failures with a top-level
     * errors[] of {code, message}, so one extractor covers every path.
     *
     * @param FedexResponse $data
     */
    public static function extractErrorMessage(array $data): ?string
    {
        if (empty($data['errors']) || !is_array($data['errors'])) {
            return null;
        }

        $messages = [];
        foreach ($data['errors'] as $error) {
            if (!empty($error['message'])) {
                $messages[] = $error['message'];
            } elseif (!empty($error['code'])) {
                $messages[] = $error['code'];
            }
        }

        return $messages === [] ? null : implode('; ', $messages);
    }

    /**
     * Make an HTTP request to the FedEx REST API.
     *
     * Error payloads are returned rather than thrown so callers can surface them
     * through the carrier's own rate/tracking error results.
     *
     * @param FedexRequest $data
     * @return FedexResponse
     */
    private function makeRequest(string $method, string $endpoint, array $data): array
    {
        $url = $this->baseUrl . $endpoint;
        $debugData = ['request' => ['method' => $method, 'url' => $url, 'data' => $data]];

        try {
            $response = $this->send($method, $url, $data);

            // FedEx revokes outstanding tokens on credential rotation; retry once fresh
            if ($response->getStatusCode() === 401) {
                $this->oauthClient->invalidateToken();
                $response = $this->send($method, $url, $data);
            }

            // getContent(false) keeps 4xx/5xx bodies readable: FedEx puts the actionable
            // message in the body of an error response, not in the status line.
            $responseData = Mage::helper('core')->jsonDecode($response->getContent(false));
            if (!is_array($responseData)) {
                // Error-shaped, so callers never mistake a malformed body for a success
                $responseData = ['errors' => [[
                    'code' => 'MALFORMED.RESPONSE',
                    'message' => 'FedEx returned a malformed response',
                ]]];
            }
            $debugData['result'] = $responseData;
        } catch (Throwable $e) {
            $responseData = ['errors' => [['code' => (string) $e->getCode(), 'message' => $e->getMessage()]]];
            $debugData['result'] = $responseData;
            Mage::logException($e);
        }

        // FedEx-reported failures do not throw, so log them even with debug off
        $error = self::extractErrorMessage($responseData);
        if ($error !== null) {
            Mage::log(sprintf('FedEx API error on %s: %s', $endpoint, $error), Mage::LOG_WARNING);
        }

        if ($this->debugMode) {
            Mage::log($debugData, Mage::LOG_DEBUG, 'fedex_rest_api.log');
        }

        return $responseData;
    }

    /**
     * @param FedexRequest $data
     */
    private function send(
        string $method,
        string $url,
        array $data,
    ): \Symfony\Contracts\HttpClient\ResponseInterface {
        return $this->client->request($method, $url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->oauthClient->getAccessToken(),
                'Content-Type' => 'application/json',
                'X-locale' => 'en_US',
            ],
            'json' => $data,
        ]);
    }
}
