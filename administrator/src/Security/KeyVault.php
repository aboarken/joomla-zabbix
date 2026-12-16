<?php

/**
 * @license GNU General Public License version 2 or later
 */

namespace ZabbixPortal\Component\Zabbix\Administrator\Security;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Encrypts the Zabbix API token at rest with AES-256-GCM.
 *
 * The encryption key is derived (HKDF-SHA256) from a master secret that never lives in the
 * database (see SecretProvider). Each ciphertext is bound to a context string through GCM
 * associated data, so a value copied to another setting fails to decrypt.
 *
 * Format: "v2:" . key id . ":" . base64(nonce[12] . tag[16] . ciphertext). The key id (16 hex
 * characters, derived from the master secret with its own HKDF label, so it reveals nothing about
 * the key) tells a changed master secret apart from a damaged value. "v1:" . base64(...) values,
 * written before 1.7.0, have no key id and are still read.
 */
final class KeyVault
{
    public const CONTEXT_API_TOKEN = 'api-token';

    private const VERSION = 'v2';
    private const CIPHER  = 'aes-256-gcm';
    private const INFO    = 'com_zabbix/secret-encryption/v1';
    private const KID     = 'com_zabbix/key-id/v1';

    private string $key;

    private string $keyId;

    public function __construct(#[\SensitiveParameter] string $masterSecret)
    {
        if (\strlen($masterSecret) < 16) {
            throw new KeyVaultException('The encryption secret is too short');
        }

        $this->key   = hash_hkdf('sha256', $masterSecret, 32, self::INFO);
        $this->keyId = bin2hex(hash_hkdf('sha256', $masterSecret, 8, self::KID));
    }

    /** Identifies the master secret (not the key): 16 hex characters. */
    public function keyId(): string
    {
        return $this->keyId;
    }

    /**
     * Whether a stored value was encrypted with this master secret: true or false for values with a
     * key id, null for older values without one.
     */
    public function isOwnKey(string $blob): ?bool
    {
        $parts = explode(':', $blob, 3);

        return $parts[0] === self::VERSION && \count($parts) === 3 ? hash_equals($this->keyId, $parts[1]) : null;
    }

    public function encrypt(#[\SensitiveParameter] string $plaintext, string $context): string
    {
        $nonce = random_bytes(12);
        $tag   = '';
        $ct    = openssl_encrypt($plaintext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $nonce, $tag, $context, 16);

        if ($ct === false || \strlen($tag) !== 16) {
            throw new KeyVaultException('Encryption failed');
        }

        return self::VERSION . ':' . $this->keyId . ':' . base64_encode($nonce . $tag . $ct);
    }

    /**
     * @throws KeyVaultException  with code KeyVaultException::KEY_CHANGED when the value was
     *                            encrypted with another master secret
     */
    public function decrypt(string $blob, string $context): string
    {
        $parts = explode(':', $blob, 3);

        if ($parts[0] === self::VERSION && \count($parts) === 3) {
            if (!hash_equals($this->keyId, $parts[1])) {
                throw new KeyVaultException('Encrypted with another secret', KeyVaultException::KEY_CHANGED);
            }

            $payload = $parts[2];
        } elseif ($parts[0] === 'v1' && \count($parts) === 2) {
            $payload = $parts[1];
        } else {
            throw new KeyVaultException('Unsupported ciphertext version');
        }

        $raw = base64_decode($payload, true);

        if ($raw === false || \strlen($raw) < 29) {
            throw new KeyVaultException('Malformed ciphertext');
        }

        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $this->key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $context);

        if ($plain === false) {
            throw new KeyVaultException('Decryption failed (wrong secret or context)');
        }

        return $plain;
    }

    public function __debugInfo(): array
    {
        return ['key' => '[redacted]', 'keyId' => $this->keyId];
    }

    public function __serialize(): array
    {
        throw new \LogicException('KeyVault cannot be serialised');
    }
}
