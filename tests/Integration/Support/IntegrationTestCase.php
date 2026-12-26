<?php

namespace Tests\Integration\Support;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Runs the application in a real PHP server with several workers against PostgreSQL, so that concurrent requests are
 * really concurrent. Each test class starts from an empty, migrated database.
 */
abstract class IntegrationTestCase extends TestCase
{
    /** @var resource|null */
    private static $server = null;

    protected static string $baseUrl;

    protected static PDO $db;

    public static function setUpBeforeClass(): void
    {
        $url = getenv('DATABASE_URL') ?: throw new RuntimeException('DATABASE_URL is required: run scripts/integration.sh');
        $parts = (array) parse_url($url);
        self::$db = new PDO(
            sprintf('pgsql:host=%s;port=%d;dbname=%s', $parts['host'] ?? '', $parts['port'] ?? 5432, ltrim($parts['path'] ?? '', '/')),
            $parts['user'] ?? '',
            $parts['pass'] ?? '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
        );
        self::artisan('migrate:fresh', '--force');

        $socket = stream_socket_server('tcp://127.0.0.1:0') ?: throw new RuntimeException('no free port');
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        self::$baseUrl = "http://127.0.0.1:{$port}";

        $root = dirname(__DIR__, 3);
        $log = $root.'/storage/logs/integration-server.log';
        self::$server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', 'public', 'public/index.php'],
            [1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']],
            $pipes,
            $root,
            ['PHP_CLI_SERVER_WORKERS' => '8'] + getenv(),
        ) ?: throw new RuntimeException('the server did not start');

        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen('127.0.0.1', $port);
            if ($connection !== false) {
                fclose($connection);

                return;
            }
            usleep(100_000);
        }
        throw new RuntimeException('the server did not answer');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server === null) {
            return;
        }
        // The workers are children of the server and outlive it unless they are stopped too.
        $pid = proc_get_status(self::$server)['pid'];
        exec('pkill -TERM -P '.(int) $pid);
        proc_terminate(self::$server);
        proc_close(self::$server);
        self::$server = null;
    }

    protected static function artisan(string ...$arguments): void
    {
        $command = implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, dirname(__DIR__, 3).'/artisan', ...$arguments]));
        exec($command.' 2>&1', $output, $status);
        if ($status !== 0) {
            throw new RuntimeException("artisan failed:\n".implode("\n", $output));
        }
    }

    /**
     * @param  non-empty-string  $method
     * @param  array<string, mixed>|string|null  $body  an array is sent as JSON, a string as it is
     * @return array{status: int, headers: array<string, string>, body: mixed, raw: string}
     */
    protected function request(string $method, string $path, array|string|null $body = null, ?string $token = null): array
    {
        return $this->requestAll([[$method, $path, $body, $token]])[0];
    }

    /**
     * Sends every request at the same time.
     *
     * @param  list<array{0: non-empty-string, 1: string, 2?: array<string, mixed>|string|null, 3?: string|null}>  $requests
     * @param  (callable(): void)|null  $whileInFlight  runs once, after the requests were sent, until they finish
     * @return list<array{status: int, headers: array<string, string>, body: mixed, raw: string}>
     */
    protected function requestAll(array $requests, ?callable $whileInFlight = null): array
    {
        $multi = curl_multi_init();
        $handles = [];
        $headers = [];
        foreach ($requests as $i => $request) {
            [$method, $path] = $request;
            $body = $request[2] ?? null;
            $token = $request[3] ?? null;
            $handle = curl_init(self::$baseUrl.$path);
            $sent = ['Accept: application/json'];
            if ($token !== null) {
                $sent[] = "Authorization: Bearer {$token}";
            }
            if ($body !== null) {
                $sent[] = 'Content-Type: application/json';
                curl_setopt($handle, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR));
            }
            $headers[$i] = [];
            curl_setopt_array($handle, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $sent,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HEADERFUNCTION => function ($curl, string $line) use (&$headers, $i): int {
                    if (str_contains($line, ':')) {
                        [$name, $value] = explode(':', $line, 2);
                        $headers[$i][strtolower($name)] = trim($value);
                    }

                    return strlen($line);
                },
            ]);
            curl_multi_add_handle($multi, $handle);
            $handles[$i] = $handle;
        }

        do {
            curl_multi_exec($multi, $running);
            if ($whileInFlight !== null) {
                for ($i = 0; $i < 10; $i++) {
                    curl_multi_exec($multi, $running);
                    usleep(20_000);
                }
                $whileInFlight();
                $whileInFlight = null;
            }
            if ($running > 0) {
                curl_multi_select($multi, 0.1);
            }
        } while ($running > 0);

        $responses = [];
        foreach ($handles as $i => $handle) {
            $raw = (string) curl_multi_getcontent($handle);
            $responses[] = [
                'status' => (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
                'headers' => $headers[$i],
                'body' => json_decode($raw, true),
                'raw' => $raw,
            ];
            curl_multi_remove_handle($multi, $handle);
        }

        return $responses;
    }

    /** Waits until `count` other backends of this database are blocked on a lock. */
    protected function waitForBlocked(int $count): void
    {
        for ($i = 0; $i < 600; $i++) {
            self::$db->query('SELECT pg_stat_clear_snapshot()');
            $statement = self::$db->query(
                "SELECT count(*) FROM pg_stat_activity WHERE datname = current_database() AND pid <> pg_backend_pid() AND wait_event_type = 'Lock'"
            );
            if ($statement !== false && (int) $statement->fetchColumn() >= $count) {
                return;
            }
            usleep(25_000);
        }
        $this->fail("fewer than {$count} requests blocked on a lock");
    }
}
