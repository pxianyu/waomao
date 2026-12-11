<?php

declare(strict_types=1);

namespace Tests\Rules;

use Harness\Verification\ProcessRunner;
use PHPUnit\Framework\TestCase;

/** The runner must preserve failures and omit ambient credentials. */
final class HarnessProcessRunnerTest extends TestCase
{
    public function testProcessStatusAndEnvironmentBoundaries(): void
    {
        $directory = sys_get_temp_dir() . '/harness-runner-test-' . bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        $runner = new ProcessRunner();
        putenv('HARNESS_FIXTURE_SECRET=synthetic');
        try {
            $ok = $runner->run([PHP_BINARY, '-r', 'echo getenv("HARNESS_FIXTURE_SECRET") === false ? "clean" : "leaked";'],
                $directory, 5, $directory . '/ok.log');
            self::assertSame('EXECUTED', $ok['status']);
            self::assertSame('clean', file_get_contents($directory . '/ok.log'));

            $failed = $runner->run([PHP_BINARY, '-r', 'exit(7);'], $directory, 5, $directory . '/failed.log');
            self::assertSame('FAIL', $failed['status']);
            self::assertSame(7, $failed['exitCode']);

            $timedOut = $runner->run([PHP_BINARY, '-r', 'sleep(4);'], $directory, 1, $directory . '/timeout.log');
            self::assertSame('ERROR', $timedOut['status']);
            self::assertSame('timeout', $timedOut['reason']);
        } finally {
            putenv('HARNESS_FIXTURE_SECRET');
            foreach (glob($directory . '/*.log') as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }

    public function testProcessOutputRemainsBounded(): void
    {
        $directory = sys_get_temp_dir() . '/harness-runner-output-test-' . bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        $log = $directory . '/output.log';

        try {
            $result = (new ProcessRunner())->run(
                [PHP_BINARY, '-r', 'fwrite(STDOUT, str_repeat("x", 5 * 1024 * 1024));'],
                $directory,
                10,
                $log,
            );

            self::assertSame('EXECUTED', $result['status']);
            self::assertTrue($result['outputTruncated']);
            self::assertSame(4 * 1024 * 1024, filesize($log));
        } finally {
            if (is_file($log)) {
                unlink($log);
            }
            rmdir($directory);
        }
    }
}
