<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * HMAC-signed account token for guest order → customer account creation.
 *
 * Token format: base64(json{orderId,email,timestamp,action}).hmac_sha256(base64_payload, crypt_key)
 */
class Mage_Sales_Helper_AccountToken extends Mage_Core_Helper_Abstract
{
    #[\Override]
    protected ?string $_moduleName = 'Mage_Sales';

    /**
     * Generate an HMAC-signed account token
     */
    public function generate(int $orderId, #[\SensitiveParameter]
        string $email, string $action = 'create_account'): string
    {
        // JSON-encode the payload so no field value (e.g. an email containing a
        // delimiter) can shift parse boundaries and forge another field.
        $payload = (string) \Mage::helper('core')->jsonEncode([
            'orderId' => $orderId,
            'email' => $email,
            'timestamp' => time(),
            'action' => $action,
        ]);
        $payloadBase64 = base64_encode($payload);
        $signature = hash_hmac('sha256', $payloadBase64, $this->getCryptKey());

        return $payloadBase64 . '.' . $signature;
    }

    /**
     * Verify an HMAC-signed account token and return its parsed payload
     *
     * @return array{orderId: int, email: string, timestamp: int, action: string}
     *
     * @throws \Mage_Core_Exception on invalid or expired tokens
     */
    public function verify(#[\SensitiveParameter]
        string $token, int $maxAgeSeconds = 86400): array
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2) {
            throw new \Mage_Core_Exception('Invalid account token format.');
        }

        [$payloadBase64, $signature] = $parts;
        $expectedSignature = hash_hmac('sha256', $payloadBase64, $this->getCryptKey());

        if (!hash_equals($expectedSignature, $signature)) {
            throw new \Mage_Core_Exception('Invalid or expired account token.');
        }

        $payload = base64_decode($payloadBase64, true);
        if ($payload === false) {
            throw new \Mage_Core_Exception('Invalid token payload.');
        }

        try {
            $data = (array) \Mage::helper('core')->jsonDecode($payload);
        } catch (\JsonException $e) {
            throw new \Mage_Core_Exception('Invalid token payload.', previous: $e);
        }

        if (!isset($data['orderId'], $data['email'], $data['timestamp'], $data['action'])) {
            throw new \Mage_Core_Exception('Invalid token payload.');
        }

        $orderId = (int) $data['orderId'];
        $email = (string) $data['email'];
        $timestamp = (int) $data['timestamp'];
        $action = (string) $data['action'];

        if (time() - $timestamp > $maxAgeSeconds) {
            throw new \Mage_Core_Exception('Account creation token has expired.');
        }

        return [
            'orderId' => $orderId,
            'email' => $email,
            'timestamp' => $timestamp,
            'action' => $action,
        ];
    }

    /**
     * Derive a purpose-specific signing key from the install crypt key via HKDF.
     *
     * Using the raw crypt key directly would overload a single secret across
     * many security-critical operations, multiplying the blast radius of any
     * leak. HKDF scopes the signing material to this token's purpose without
     * requiring a separate config value.
     */
    private function getCryptKey(): string
    {
        $cryptKey = (string) \Mage::app()->getConfig()->getNode('global/crypt/key');

        return hash_hkdf('sha256', $cryptKey, 32, 'maho-account-token-v1');
    }
}
