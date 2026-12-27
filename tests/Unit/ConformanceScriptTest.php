<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Runs scripts/conformance.sh with a stand-in suite, server and worker, so no database or Docker is needed.
 * The agent sandbox does not allow signalling other processes, so the stand-ins exit on their own after a few
 * seconds and `kill` and `pkill` are replaced by shell functions that record what the script tried to stop.
 */
class ConformanceScriptTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/conformance-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/spec/conformance', 0777, true);
        // Answers 200 for four seconds and exits. `php -S` cannot be used: it never ends on its own.
        file_put_contents($this->dir.'/server.php', <<<'PHP'
            <?php
            file_put_contents(__DIR__.'/server.pids', getmypid()."\n");
            $socket = stream_socket_server('tcp://127.0.0.1:'.$argv[1]);
            for ($end = microtime(true) + 4; $socket && microtime(true) < $end;) {
                if ($client = @stream_socket_accept($socket, 0.2)) {
                    fread($client, 4096);
                    fwrite($client, "HTTP/1.1 200 OK\r\nContent-Length: 2\r\nConnection: close\r\n\r\nok");
                    fclose($client);
                }
            }
            PHP);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
    }

    private static function script(): string
    {
        return dirname(__DIR__, 2).'/scripts/conformance.sh';
    }

    private function suite(int $exit): void
    {
        file_put_contents(
            $this->dir.'/spec/conformance/run.sh',
            "#!/bin/sh\nprintf '%s\\n%s\\n' \"\$1\" \"\$(pwd)\" > ".escapeshellarg($this->dir.'/suite.out')."\nexit $exit\n",
        );
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0') ?: $this->fail('no free port');
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    /** @return array{0: int, 1: string} */
    private function runScript(string $spec, int $port): array
    {
        $php = escapeshellarg(PHP_BINARY);
        $env = [
            'PHP' => PHP_BINARY,
            'PORT' => (string) $port,
            'KILL_LOG' => $this->dir.'/kill.log',
            'BOOTSTRAP_CMD' => 'echo bootstrapped > '.escapeshellarg($this->dir.'/bootstrapped'),
            'MIGRATE_CMD' => 'echo migrated > '.escapeshellarg($this->dir.'/migrated'),
            'SERVER_CMD' => "$php ".escapeshellarg($this->dir.'/server.php')." $port",
            'WORKER_CMD' => 'sh -c '.escapeshellarg('echo $$ > '.escapeshellarg($this->dir.'/worker.pid').'; exec sleep 3'),
        ];
        // `kill -0` only asks whether the server is still there; every other call is recorded.
        $stubs = 'kill() { [ "$1" = -0 ] && return 0; echo "kill $*" >> "$KILL_LOG"; }; pkill() { echo "pkill $*" >> "$KILL_LOG"; }; . "$0"';
        $process = proc_open(['sh', '-c', $stubs, self::script(), $spec], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env + getenv());
        $this->assertIsResource($process);
        $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);

        return [proc_close($process), $output];
    }

    public function test_it_runs_the_suite_there_with_the_base_url_and_keeps_its_exit_code(): void
    {
        $this->suite(7);
        $port = $this->freePort();

        [$status, $output] = $this->runScript($this->dir.'/spec', $port);

        $this->assertSame(7, $status, $output);
        $this->assertFileExists($this->dir.'/migrated');
        $this->assertFileExists($this->dir.'/bootstrapped');
        [$url, $cwd] = explode("\n", trim((string) file_get_contents($this->dir.'/suite.out')));
        $this->assertSame("http://127.0.0.1:$port", $url);
        $this->assertSame(realpath($this->dir.'/spec'), realpath($cwd));
    }

    public function test_it_exits_zero_when_the_suite_passes(): void
    {
        $this->suite(0);

        [$status, $output] = $this->runScript($this->dir.'/spec', $this->freePort());

        $this->assertSame(0, $status, $output);
    }

    public function test_it_stops_the_server_and_the_worker_when_it_finishes(): void
    {
        $this->suite(3);

        [$status, $output] = $this->runScript($this->dir.'/spec', $this->freePort());

        $this->assertSame(3, $status, $output);
        $log = (string) file_get_contents($this->dir.'/kill.log');
        foreach (['server.pids', 'worker.pid'] as $file) {
            $pid = explode("\n", trim((string) file_get_contents($this->dir.'/'.$file)))[0];
            $this->assertMatchesRegularExpression("/^kill $pid$/m", $log, "the script did not stop the process of $file");
        }
    }

    public function test_it_does_not_run_the_suite_when_the_migration_fails(): void
    {
        $this->suite(0);
        $port = $this->freePort();

        $process = proc_open(
            ['sh', self::script(), $this->dir.'/spec'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            ['PORT' => (string) $port, 'MIGRATE_CMD' => 'exit 5'] + getenv(),
        );
        $this->assertIsResource($process);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);

        $this->assertSame(1, proc_close($process));
        $this->assertFileDoesNotExist($this->dir.'/suite.out');
    }

    public function test_it_needs_the_spec_path_with_the_suite_inside(): void
    {
        [$status] = $this->runScript($this->dir.'/missing', $this->freePort());

        $this->assertSame(2, $status);
    }

    public function test_it_bootstraps_the_admin_after_migrating_and_before_serving(): void
    {
        $script = (string) file_get_contents(self::script());
        $migrate = strpos($script, 'sh -c "$MIGRATE_CMD"');
        $bootstrap = strpos($script, 'sh -c "$BOOTSTRAP_CMD"');
        $serve = strpos($script, 'sh -c "exec $SERVER_CMD"');
        $this->assertStringContainsString('BOOTSTRAP_CMD=${BOOTSTRAP_CMD:-"$PHP artisan auth:bootstrap-admin"}', $script);
        $this->assertNotFalse($migrate);
        $this->assertGreaterThan($migrate, (int) $bootstrap);
        $this->assertGreaterThan((int) $bootstrap, (int) $serve);
    }

    public function test_the_readme_documents_the_admin_bootstrap_step(): void
    {
        $readme = (string) file_get_contents(dirname(__DIR__, 2).'/README.md');
        $this->assertGreaterThanOrEqual(3, substr_count($readme, 'auth:bootstrap-admin'));
    }

    public function test_it_runs_the_suite_unchanged(): void
    {
        $script = (string) file_get_contents(self::script());
        $this->assertStringContainsString('sh conformance/run.sh "$BASE_URL"', $script);
        $this->assertStringNotContainsString('cp ', $script);
    }
}
