<?php

declare(strict_types=1);

namespace Harness\Verification;

use RuntimeException;
use Symfony\Component\Process\Process;

/** Independently validate the check plan and the raw evidence produced by one run. */
final class QualityGate
{
    public static function git(string $root, array $arguments): string
    {
        $command = new Process(['git', ...$arguments], $root, timeout: 30);
        $command->mustRun();

        return $command->getOutput();
    }

    public static function required(array $policy, array $checks, string $profile, array $visited = []): array
    {
        $definition = $policy['profiles'][$profile] ?? null;
        if ($policy['schemaVersion'] !== 1 || $definition === null || isset($visited[$profile]) || $definition['required'] === []) {
            throw new RuntimeException('Unknown, empty or cyclic profile: ' . $profile);
        }
        $visited[$profile] = true;
        $inherited = isset($definition['extends']) ? self::required($policy, $checks, $definition['extends'], $visited) : [];
        $required = [];
        foreach ($definition['required'] as $id) {
            if (!isset($checks[$id]) || isset($required[$id]) || isset($inherited[$id])) {
                throw new RuntimeException('Unknown or repeated required check: ' . $id);
            }
            $required[$id] = $checks[$id];
        }

        // Cleanup must run after both inherited and profile-specific checks.
        // The registry orders builds before consumers of generated frontend declarations.
        $required = array_intersect_key($checks, $inherited + $required);
        if (isset($required['environment.down'])) {
            $cleanup = $required['environment.down'];
            unset($required['environment.down']);
            $required['environment.down'] = $cleanup;
        }

        return $required;
    }

    public static function evidence(array $report, array $expected, string $directory, array $checks): void
    {
        foreach ($expected + ['schemaVersion' => 1] as $key => $value) {
            if (($report[$key] ?? null) !== $value) {
                throw new RuntimeException('Report binding differs: ' . $key);
            }
        }
        if (array_column($report['checks'] ?? [], 'id') !== array_keys($checks)) {
            throw new RuntimeException('Report has missing, unknown or repeated checks.');
        }
        foreach ($report['checks'] as $result) {
            $id = $result['id'];
            $check = $checks[$id];
            if ($result['status'] !== 'PASS' || $result['exitCode'] !== 0 || $result['reason'] !== null
                || ($result['outputTruncated'] ?? true)
                || !is_int($result['durationMs']) || $result['durationMs'] < 0 || $result['durationMs'] > $check['timeout'] * 1000
                || ($result['cwd'] ?? null) !== $check['cwd']) {
                throw new RuntimeException('Required check did not pass: ' . $id);
            }
            $junit = $check['junit'] ?? null;
            $files = [$id . '.log'];
            if ($junit !== null) {
                $files[] = $junit;
            }
            if (array_column($result['evidence'] ?? [], 'path') !== $files) {
                throw new RuntimeException('Incomplete raw evidence: ' . $id);
            }
            foreach ($result['evidence'] as $entry) {
                if ($entry !== Evidence::file($directory, $entry['path'])) {
                    throw new RuntimeException('Evidence hash or size differs: ' . $entry['path']);
                }
            }
            if ($junit !== null) {
                $counts = Evidence::junit($directory . '/' . $junit, $check['cases'] ?? [])['counts'];
                if ($counts !== ($result['statistics'] ?? null) || $counts['failures'] + $counts['errors'] + $counts['skipped'] !== 0) {
                    throw new RuntimeException('Test did not execute successfully: ' . $id);
                }
            }
        }
    }

    /** Git pathspecs use the protected policy's slash-delimited glob patterns. */
    public static function protectedDiff(string $root, string $base, string $commit, array $patterns): array
    {
        $argv = ['git', '-c', 'core.quotepath=false', 'diff', '--no-renames', '--name-only', '-z', $base, $commit, '--'];
        foreach ($patterns as $pattern) {
            $argv[] = ':(top,glob)' . $pattern;
        }

        return array_values(array_filter(explode(chr(0), self::git($root, array_slice($argv, 1))), static fn (string $path): bool => $path !== ''));
    }
}
