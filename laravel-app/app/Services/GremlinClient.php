<?php

namespace App\Services;

use Brightzone\GremlinDriver\Connection;

class GremlinClient
{
    private Connection $client;
    /** @var array<string,mixed> */
    private array $connectionOptions;

    public function __construct()
    {
        $url = config('gremlin.url');
        $host = parse_url($url, PHP_URL_HOST) ?: 'janusgraph';
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: 8182);

        $this->connectionOptions = [
            'host' => $host,
            'port' => $port,
            'ssl' => false,
            'graphsonVersion' => 3,
            'timeout' => 5,
        ];
        

        $this->client = new Connection($this->connectionOptions);
    }

    private function recreateClientWithGraphson(int $version): void
    {
        $this->connectionOptions['graphsonVersion'] = $version;
        $this->client = new Connection($this->connectionOptions);
    }

    public function run(string $gremlinQuery, array $bindings = []): array
    {
        try {
            $this->client->open();
            $result = $this->client->send($gremlinQuery, '', 'eval', $bindings);
            $this->client->close();
            return is_array($result) ? $result : [];
        } catch (\Throwable $e) {
            try {
                $this->client->close();
            } catch (\Throwable) {
            }
            try {
                $this->recreateClientWithGraphson(2);
                $this->client->open();
                $result = $this->client->send($gremlinQuery, $bindings);
                $this->client->close();
                return is_array($result) ? $result : [];
            } catch (\Throwable $e2) {
                return ['error' => true, 'message' => $e2->getMessage()];
            }
        }
    }
}
