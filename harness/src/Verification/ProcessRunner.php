<?php

declare(strict_types=1);

namespace Harness\Verification;

use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Exception\RuntimeException as ProcessException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Execute a registered check and collect its bounded local diagnostics. */
final class ProcessRunner
{
    /** @param list<string> $argv Command arguments from the project check registry. */
    public function run(array $argv, string $cwd, int $timeout, string $log, bool $allowNetworkProxy = false): array
    {
        $environment = [];
        $allowed = ['PATH', 'PATHEXT', 'SYSTEMROOT', 'SYSTEMDRIVE', 'WINDIR', 'COMSPEC', 'TEMP', 'TMP', 'TMPDIR',
            'USERPROFILE', 'HOME', 'APPDATA', 'LOCALAPPDATA', 'PUBLIC', 'PROGRAMDATA', 'LANG', 'LC_ALL', 'NUMBER_OF_PROCESSORS'];
        if ($allowNetworkProxy) {
            $allowed = array_merge($allowed, ['HTTP_PROXY', 'HTTPS_PROXY', 'NO_PROXY']);
        }
        foreach (array_keys($_SERVER + $_ENV + getenv()) as $name) {
            if (!in_array(strtoupper($name), $allowed, true)) {
                $environment[$name] = false;
            }
        }
        $file = fopen($log, 'xb');
        if ($file === false) {
            throw new RuntimeException('Cannot create process evidence.');
        }
        $executable = (new ExecutableFinder())->find($argv[0]);
        $start = hrtime(true);
        if ($executable === null && !is_file($argv[0])) {
            fwrite($file, "Executable not found.\n");
            fclose($file);
            return ['status' => 'ERROR', 'exitCode' => null, 'reason' => 'executable_missing',
                'durationMs' => 0, 'outputTruncated' => false];
        }
        $argv[0] = $executable ?? $argv[0];
        $process = new Process($argv, $cwd, $environment, null, $timeout);
        $remaining = 4 * 1024 * 1024;
        try {
            $code = $process->run(static function (string $type, string $chunk) use ($file, $process, &$remaining): void {
                $process->clearOutput();
                $process->clearErrorOutput();
                if ($remaining > 0) {
                    $written = fwrite($file, substr($chunk, 0, $remaining));
                    if ($written === false) {
                        throw new RuntimeException('Cannot write process evidence.');
                    }
                    $remaining -= $written;
                }
            });
            $status = $code === 0 ? 'EXECUTED' : 'FAIL';
            $reason = null;
        } catch (ProcessTimedOutException) {
            $code = null;
            $status = 'ERROR';
            $reason = 'timeout';
        } catch (ProcessException) {
            $code = null;
            $status = 'ERROR';
            $reason = 'process_error';
        } finally {
            fclose($file);
        }
        return [
            'status' => $status,
            'exitCode' => $code,
            'reason' => $reason,
            'durationMs' => (int)((hrtime(true) - $start) / 1_000_000),
            'outputTruncated' => $remaining === 0,
        ];
    }
}
