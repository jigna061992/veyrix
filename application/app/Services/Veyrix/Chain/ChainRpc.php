<?php

namespace App\Services\Veyrix\Chain;

use GuzzleHttp\Client;
use RuntimeException;

/**
 * Minimal read-only JSON-RPC client (eth_call, eth_getLogs, ...).
 * Laravel never signs or sends a transaction: members and the admin do
 * that from their own wallet (MetaMask).
 */
class ChainRpc
{
    protected ?Client $http = null;

    protected int $id = 0;

    public function __construct(protected string $url)
    {
    }

    public function call(string $method, array $params = [])
    {
        $this->http ??= new Client(['timeout' => 20, 'connect_timeout' => 5]);

        try {
            $res = $this->http->post($this->url, [
                'json' => ['jsonrpc' => '2.0', 'id' => ++$this->id, 'method' => $method, 'params' => $params],
            ]);
        } catch (\Throwable $e) {
            throw new RuntimeException('Blockchain node not reachable ('.$this->url.'). Is it running?', 0, $e);
        }

        $body = json_decode((string) $res->getBody(), true);
        if (!is_array($body)) {
            throw new RuntimeException('Bad response from blockchain node.');
        }
        if (isset($body['error'])) {
            throw new RuntimeException('RPC '.$method.': '.($body['error']['message'] ?? 'error'));
        }

        return $body['result'] ?? null;
    }

    public function blockNumber(): int
    {
        return (int) hexdec((string) $this->call('eth_blockNumber'));
    }

    public function chainId(): int
    {
        return (int) hexdec((string) $this->call('eth_chainId'));
    }

    public function getBlock(int $number): ?array
    {
        $b = $this->call('eth_getBlockByNumber', ['0x'.dechex($number), false]);

        return is_array($b) ? $b : null;
    }

    public function ethCall(string $to, string $data): string
    {
        return (string) $this->call('eth_call', [['to' => $to, 'data' => $data], 'latest']);
    }

    public function getLogs(array $filter): array
    {
        return (array) $this->call('eth_getLogs', [$filter]);
    }

    public function getTransactionReceipt(string $hash): ?array
    {
        $r = $this->call('eth_getTransactionReceipt', [$hash]);

        return is_array($r) ? $r : null;
    }

    public function getCode(string $address): string
    {
        return (string) $this->call('eth_getCode', [$address, 'latest']);
    }
}
