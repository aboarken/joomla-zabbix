<?php

/**
 * @license GNU General Public License version 2 or later
 */

namespace ZabbixPortal\Component\Zabbix\Administrator\Api;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Psr\Log\LoggerInterface;
use ZabbixPortal\Component\Zabbix\Administrator\Cache\CacheInterface;

/**
 * Zabbix 7.4 JSON-RPC 2.0 client.
 *
 * - Authenticates with an API token in the "Authorization: Bearer" header (Zabbix 7.2 removed
 *   the "auth" property of the request body).
 * - apiinfo.version and user.checkAuthentication are sent without the header, as Zabbix requires.
 * - Error objects become ZabbixException with a kind (auth, permission, api, ...).
 * - Read-only: methods other than *.get and the two above are refused before anything is sent.
 * - Answers of the live read methods in SHARED are kept for SHARED_TTL seconds in the component's
 *   cache, keyed by the exact parameters: the widgets of a dashboard refreshed together ask once.
 *   They are the token's answers (the same for every portal user); each user's limits are applied
 *   afterwards, as for a call sent to Zabbix. With Cache (minutes) 0, nothing is kept.
 */
final class JsonRpcClient
{
    /** Methods that are sent without the Authorization header. */
    public const UNAUTHENTICATED = ['apiinfo.version', 'user.checkAuthentication'];

    /** Methods whose answers are shared for SHARED_TTL seconds. */
    public const SHARED = ['problem.get', 'trigger.get', 'host.get', 'hostgroup.get', 'item.get'];

    public const SHARED_TTL = 15;

    private int $id = 0;

    private int $calls = 0;

    private float $elapsedMs = 0.0;

    public function __construct(
        private readonly string $url,
        #[\SensitiveParameter] private readonly string $token,
        private readonly TransportInterface $transport,
        private readonly TransportOptions $options = new TransportOptions(),
        private readonly ?LoggerInterface $logger = null,
        private readonly ?CacheInterface $shared = null
    ) {
    }

    /** The same client without the shared answers, for diagnostics that must reach Zabbix. */
    public function withoutSharedCache(): self
    {
        return new self($this->url, $this->token, $this->transport, $this->options, $this->logger);
    }

    /**
     * @param  array<string, mixed>|list<mixed>  $params
     *
     * @throws ZabbixException
     */
    public function call(string $method, #[\SensitiveParameter] array $params = []): mixed
    {
        if (!self::isReadOnly($method)) {
            throw new ZabbixException(ZabbixException::PERMISSION, 'Only read methods are used', 'Refused locally: ' . $method, $method);
        }

        if ($this->shared !== null && \in_array($method, self::SHARED, true)) {
            $key = 'live|' . $method . '|' . hash('sha256', json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            return $this->shared->remember(0, $key, fn (): array => ['r' => $this->send($method, $params)], self::SHARED_TTL)['r'] ?? null;
        }

        return $this->send($method, $params);
    }

    /**
     * @param  array<string, mixed>|list<mixed>  $params
     *
     * @throws ZabbixException
     */
    private function send(string $method, #[\SensitiveParameter] array $params): mixed
    {
        $authenticated = !\in_array($method, self::UNAUTHENTICATED, true);

        if ($this->url === '' || ($authenticated && $this->token === '')) {
            throw new ZabbixException(ZabbixException::NOT_CONFIGURED, 'Zabbix connection is not set up', '', $method);
        }

        $headers = [
            'Content-Type' => 'application/json-rpc',
            'Accept'       => 'application/json',
        ];

        if ($authenticated) {
            $headers['Authorization'] = 'Bearer ' . $this->token;
        }

        $body = json_encode(
            ['jsonrpc' => '2.0', 'method' => $method, 'params' => $params === [] ? new \stdClass() : $params, 'id' => ++$this->id],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        $started = hrtime(true);

        try {
            $response = $this->transport->post($this->url, $headers, $body, $this->options);
        } catch (ZabbixException $e) {
            $this->logger?->warning(\sprintf('Zabbix %s failed: %s %s', $method, $e->getKind(), $e->getDetail()));

            throw new ZabbixException($e->getKind(), $e->getMessage(), $e->getDetail(), $method, $e);
        } finally {
            $this->calls++;
            $this->elapsedMs += (hrtime(true) - $started) / 1e6;
        }

        return $this->decode($method, $response['status'], $response['body']);
    }

    /**
     * The token's own user (user.checkAuthentication with the token).
     *
     * @return array<string, mixed>
     */
    public function tokenUser(): array
    {
        if ($this->token === '') {
            throw new ZabbixException(ZabbixException::NOT_CONFIGURED, 'Zabbix connection is not set up', '', 'user.checkAuthentication');
        }

        $user = $this->call('user.checkAuthentication', ['token' => $this->token]);

        return \is_array($user) ? $user : [];
    }

    public function version(): string
    {
        $version = $this->call('apiinfo.version', []);

        return \is_string($version) ? $version : '';
    }

    /** Number of calls sent on this page load. */
    public function callCount(): int
    {
        return $this->calls;
    }

    public function elapsedMs(): int
    {
        return (int) round($this->elapsedMs);
    }

    public function url(): string
    {
        return $this->url;
    }

    public static function isReadOnly(string $method): bool
    {
        return \in_array($method, self::UNAUTHENTICATED, true) || (bool) preg_match('/^[a-z]+\.get$/i', $method);
    }

    public function __debugInfo(): array
    {
        return ['url' => $this->url, 'token' => '[redacted]', 'calls' => $this->calls];
    }

    private function decode(string $method, int $status, string $body): mixed
    {
        // Depth limit: Zabbix answers are a few levels deep; anything deeper is not an answer.
        $data = json_decode($body, true, 64);

        if ($status !== 200 && !\is_array($data)) {
            throw new ZabbixException(ZabbixException::HTTP, 'Unexpected HTTP status', 'HTTP ' . $status, $method);
        }

        if (!\is_array($data) || ($data['jsonrpc'] ?? null) !== '2.0') {
            throw new ZabbixException(ZabbixException::INVALID_RESPONSE, 'Not a Zabbix API answer', 'HTTP ' . $status . ', ' . \strlen($body) . ' bytes', $method);
        }

        if (isset($data['error']) && \is_array($data['error'])) {
            $message = \is_scalar($data['error']['message'] ?? null) ? (string) $data['error']['message'] : '';
            $detail  = \is_scalar($data['error']['data'] ?? null) ? (string) $data['error']['data'] : '';
            $text    = trim($message . ' ' . $detail);

            $kind = match (true) {
                (bool) preg_match('/no permissions to call|no permissions to referred object|permission denied/i', $text) => ZabbixException::PERMISSION,
                (bool) preg_match('/not authori[sz]ed|session terminated|api token expired|login name or password|account is blocked|re-login/i', $text) => ZabbixException::AUTH,
                default => ZabbixException::API,
            };

            $this->logger?->warning(\sprintf('Zabbix %s: %s', $method, ZabbixException::clean($text)));

            throw new ZabbixException($kind, 'Zabbix refused the request', $text, $method);
        }

        if (!\array_key_exists('result', $data)) {
            throw new ZabbixException(ZabbixException::INVALID_RESPONSE, 'No result in the answer', '', $method);
        }

        return $data['result'];
    }
}
