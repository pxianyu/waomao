<?php

declare(strict_types=1);

namespace Harness\Verification;

use RuntimeException;
use Throwable;

/** Execute registered checks or independently read evidence using the current checkout. */
final class Verification
{
    public static function execute(string $root, array $project, array $registry, ProcessRunner $runner, array $argv): int
    {
        $policyPath = $root . '/harness/policy.json';
        $policy = json_decode(file_get_contents($policyPath), true, flags: JSON_THROW_ON_ERROR);
        $catalog = FeatureCatalog::load($root, $project['featureMaps']);
        $checks = [];
        foreach ($registry['checks'] as $check) {
            $id = $check['id'];
            if (!preg_match('/^[a-z][a-z0-9.-]+$/D', $id) || isset($checks[$id])) {
                throw new RuntimeException('Invalid or repeated check: ' . $id);
            }
            if (in_array('{junit}', $check['argv'] ?? [], true)) {
                $check['junit'] = $id . '.xml';
            }
            if ($check['catalogLaws'] ?? false) {
                $check['cases'] = array_column($catalog['checks'], 'test');
            }
            $checks[$id] = $check;
        }
        foreach ($catalog['uiChecks'] as $id => $check) {
            if (!isset($checks[$id]['junit']) || empty($check['cases'])) {
                throw new RuntimeException('Missing registered browser cases: ' . $id);
            }
            $checks[$id]['cases'] = $check['cases'];
        }
        foreach (array_keys($policy['profiles']) as $profile) {
            QualityGate::required($policy, $checks, $profile);
        }
        $command = $argv[1];
        if ($command === 'correct:validate' && count($argv) === 2) {
            $pr = QualityGate::required($policy, $checks, 'pr');
            echo json_encode(Correction::validate($root, $policy['corrections'], $catalog, $pr), JSON_THROW_ON_ERROR), PHP_EOL;
            return 0;
        }

        if ($command === 'plan' || ($command === 'verify' && ($argv[2] ?? '') === '--changed')) {
            $options = array_slice($argv, $command === 'plan' ? 2 : 3);
            if (count($options) > 1 || ($options && !preg_match('~^--base=([a-zA-Z0-9][a-zA-Z0-9./_-]*)$~D', $options[0], $match))) {
                throw new RuntimeException('Expected an optional --base=<ref>.');
            }
            $base = trim(QualityGate::git($root, ['merge-base', 'HEAD', $match[1] ?? 'HEAD']));
            $paths = ChangePlan::paths($root, $base);
            $required = ChangePlan::select($paths, $project, QualityGate::required($policy, $checks, 'fast'), $checks);
            $plan = ['base' => $base, 'paths' => $paths, 'features' => ChangePlan::features($paths, $catalog['features'])];
            if ($command === 'plan') {
                echo json_encode($plan + ['checks' => array_keys($required)], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), PHP_EOL;
                return 0;
            }
            if (!$required) {
                throw new RuntimeException('No changes to verify. Use --base=origin/main for committed changes.');
            }
            $binding = ['profile' => 'changed', 'commit' => trim(QualityGate::git($root, ['rev-parse', 'HEAD'])),
                'policyDigest' => hash_file('sha256', $policyPath), 'planDigest' => hash('sha256', json_encode($required, JSON_THROW_ON_ERROR)),
                'changes' => $plan];
            return self::verify($root, $project, $runner, $required, $binding, self::clean($root));
        }

        $featureId = null;
        if ($command === 'verify' && preg_match('/^--feature=([a-z][a-z0-9.-]+)$/D', $argv[2] ?? '', $matches)) {
            $featureId = $matches[1];
            if (!isset($catalog['features'][$featureId])) {
                throw new RuntimeException('Unknown feature: ' . $featureId);
            }
            $profile = 'pr';
        } elseif (preg_match('/^--profile=(fast|pr|release)$/D', $argv[2] ?? '', $matches)) {
            $profile = $matches[1];
        } else {
            throw new RuntimeException('Expected --profile=fast|pr|release or verify --feature=<id>.');
        }
        $required = QualityGate::required($policy, $checks, $profile);
        if ($profile !== 'fast') {
            foreach ($catalog['laws'] as $law) {
                if ($law['status'] !== 'approved' || !isset($required['laws.critical'])) {
                    throw new RuntimeException('Law is unapproved or outside the required plan: ' . $law['id']);
                }
            }
            foreach ($catalog['uiChecks'] as $id => $check) {
                if ($check['status'] !== 'active' || $check['visualBaseline'] !== 'approved' || !isset($required[$id])) {
                    throw new RuntimeException('Browser check is unapproved or outside the required plan: ' . $id);
                }
            }
        }
        if ($featureId !== null) {
            $browserIds = array_column($catalog['features'][$featureId]['uiChecks'] ?? [], 'id');
            $required = array_intersect_key($required, array_flip([
                'spec.validate', 'environment.up', 'environment.doctor', 'laws.critical', ...$browserIds, 'environment.down',
            ]));
        }
        $commit = trim(QualityGate::git($root, ['rev-parse', 'HEAD']));
        $clean = self::clean($root);
        $binding = ['profile' => $featureId === null ? $profile : 'feature:' . $featureId, 'commit' => $commit,
            'policyDigest' => hash_file('sha256', $policyPath), 'planDigest' => hash('sha256', json_encode($required, JSON_THROW_ON_ERROR))];

        if ($command === 'gate') {
            return self::gate($root, $policy, $required, $binding, $clean, $argv);
        }
        if ($command !== 'verify' || count($argv) !== 3) {
            throw new RuntimeException('Verification accepts one registered profile or feature.');
        }
        return self::verify($root, $project, $runner, $required, $binding, $clean);
    }

    public static function gate(string $root, array $policy, array $required, array $binding, bool $clean, array $argv): int
    {
        try {
            if ($binding['profile'] === 'fast' || count($argv) !== 4
                || !preg_match('~^--report=\.harness-artifacts/([a-z0-9-]+)/report\.json$~D', $argv[3], $matches)) {
                throw new RuntimeException('Gate requires a PR or release report under .harness-artifacts.');
            }
            $relative = '.harness-artifacts/' . $matches[1] . '/report.json';
            $entry = Evidence::file($root, $relative);
            $path = $root . '/' . $relative;
            $report = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            QualityGate::evidence($report, $binding + ['runId' => $matches[1]], dirname($path), $required);
            $base = (string)getenv('HARNESS_BASE_SHA');
            if (!$clean || !preg_match('/^[a-f0-9]{40}$/D', $base) || getenv('HARNESS_EXPECTED_SHA') !== $binding['commit']
                || !hash_equals($entry['sha256'], (string)getenv('HARNESS_REPORT_SHA256'))
                || ($report['workingTreeClean'] ?? null) !== true || ($report['environment']['isolated'] ?? null) !== true) {
                throw new RuntimeException('Missing trusted commit or report binding, or checkout is dirty.');
            }
            $mergeBase = trim(QualityGate::git($root, ['merge-base', $base, $binding['commit']]));
            if ($mergeBase !== $base) {
                throw new RuntimeException('Candidate does not include the trusted base.');
            }
            $protected = QualityGate::protectedDiff($root, $base, $binding['commit'], $policy['protectedPaths']);
            if ($protected !== []) {
                throw new RuntimeException('Protected changes require independent maintainer integration: ' . implode(', ', $protected));
            }
            echo 'PASS ', $binding['profile'], ' ', $binding['commit'], PHP_EOL;
            return 0;
        } catch (Throwable $exception) {
            fwrite(STDERR, $exception->getMessage() . PHP_EOL);
            return 3;
        }
    }

    public static function verify(string $root, array $project, ProcessRunner $runner, array $required, array $binding, bool $clean): int
    {
        $runId = gmdate('Ymd-His') . '-' . bin2hex(random_bytes(5));
        $run = $root . '/.harness-artifacts/' . $runId;
        if (!mkdir($run, 0700, true)) {
            throw new RuntimeException('Cannot create a new evidence directory.');
        }
        echo $run, PHP_EOL;
        $results = [];
        $exit = 0;
        foreach ($required as $id => $check) {
            $cwd = realpath($root . '/' . $check['cwd']);
            if ($cwd === false || !str_starts_with(str_replace(DIRECTORY_SEPARATOR, '/', $cwd) . '/', $root . '/')) {
                throw new RuntimeException('Invalid registered check directory: ' . $id);
            }
            $action = $check['environmentAction'] ?? null;
            $junit = isset($check['junit']) ? $run . '/' . $check['junit'] : null;
            $template = $check['argv'] ?? $project['testEnvironment']['command'];
            $arguments = array_map(static fn (string $arg): string => strtr($arg, [
                '{junit}' => $junit ?? '', '{action}' => $action ?? '', '{runId}' => $runId,
            ]), $template);
            if ($arguments[0] === 'php') {
                $arguments[0] = PHP_BINARY;
            }
            $log = $run . '/' . $id . '.log';
            if ($action !== null && !in_array($action, ['up', 'down'], true) && ($results['environment.up']['status'] ?? null) !== 'PASS') {
                file_put_contents($log, "Isolated environment did not start.\n");
                $result = ['status' => 'ERROR', 'exitCode' => null, 'reason' => 'environment_unavailable',
                    'durationMs' => 0, 'outputTruncated' => false];
            } else {
                $result = $runner->run($arguments, $cwd, $check['timeout'], $log, $check['allowNetworkProxy'] ?? ($action === 'up'));
            }
            $files = [$id . '.log'];
            if ($junit !== null) {
                if (is_file($junit)) {
                    $files[] = basename($junit);
                }
                try {
                    $counts = Evidence::junit($junit, $check['cases'] ?? [])['counts'];
                    $result['statistics'] = $counts;
                    if ($result['status'] === 'EXECUTED' && $counts['failures'] + $counts['errors'] + $counts['skipped'] > 0) {
                        $result['status'] = 'FAIL';
                        $result['reason'] = 'junit_contains_unsuccessful_tests';
                    }
                } catch (RuntimeException $exception) {
                    if ($result['status'] === 'EXECUTED') {
                        $result['status'] = 'ERROR';
                        $result['reason'] = $exception->getMessage();
                    }
                }
            }
            if ($result['status'] === 'EXECUTED') {
                $result['status'] = 'PASS';
            }
            $result['evidence'] = array_map(static fn (string $file): array => Evidence::file($run, $file), $files);
            $results[$id] = $result + ['id' => $id, 'argv' => $arguments, 'cwd' => $check['cwd']];
            echo $result['status'], ' ', $id, PHP_EOL;
            $exit = max($exit, match ($result['status']) {'PASS' => 0, 'FAIL' => 1, default => 2});
        }

        $report = $binding + [
            'schemaVersion' => 1, 'runId' => $runId, 'workingTreeClean' => $clean && self::clean($root),
            'environment' => ['isolated' => ($results['environment.doctor']['status'] ?? null) === 'PASS', 'php' => PHP_VERSION],
            'checks' => array_values($results),
        ];
        $json = json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        if (file_put_contents($run . '/report.tmp', $json) !== strlen($json) || !rename($run . '/report.tmp', $run . '/report.json')) {
            throw new RuntimeException('Cannot publish report.');
        }
        return $exit;
    }

    public static function clean(string $root): bool
    {
        return QualityGate::git($root, ['status', '--porcelain=v1', '-z', '--untracked-files=normal']) === '';
    }
}
