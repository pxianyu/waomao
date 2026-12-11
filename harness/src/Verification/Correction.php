<?php

declare(strict_types=1);

namespace Harness\Verification;

use RuntimeException;

/** Confirm that each recorded correction still has a required regression and valid proof. */
final class Correction
{
    public static function validate(string $root, array $paths, array $catalog, array $prChecks): array
    {
        if ($paths === []) {
            throw new RuntimeException('Correction registry is empty.');
        }
        $validated = [];
        foreach ($paths as $path) {
            Evidence::file($root, $path);
            $record = json_decode(file_get_contents($root . '/' . $path), true, flags: JSON_THROW_ON_ERROR);
            $id = $record['id'];
            $feature = $catalog['features'][$record['feature']] ?? null;
            if ($record['schemaVersion'] !== 1 || !preg_match('/^COR-[0-9]{4}$/D', $id) || isset($validated[$id])
                || basename($path) !== $id . '.json' || $feature === null || $record['owner'] === ''
                || !in_array($record['severity'], ['critical', 'high', 'medium', 'low'], true)
                || !in_array($record['status'], ['open', 'reproduced', 'guarded', 'verified', 'needs-investigation'], true)
                || $record['lawIds'] === [] || array_diff($record['lawIds'], $feature['laws']) || $record['guards'] === []) {
                throw new RuntimeException('Invalid correction: ' . $id);
            }
            Evidence::file($root, $record['reproduction']);
            $activeCases = [];
            foreach ($record['guards'] as $guard) {
                $check = $catalog['checks'][$guard] ?? null;
                if (!in_array($guard, array_column($feature['checks'], 'id'), true) || $check === null
                    || !in_array($check['test'], $prChecks['laws.critical']['cases'] ?? [], true)) {
                    throw new RuntimeException('Correction guard is outside the required suite: ' . $guard);
                }
                $activeCases[$check['case']] = $check['test'];
            }
            if (!isset($activeCases[$record['case']])) {
                throw new RuntimeException('Correction case is not replayable: ' . $id);
            }
            if ($record['status'] !== 'verified') {
                if (in_array($record['severity'], ['critical', 'high'], true)) {
                    throw new RuntimeException('Unresolved high-risk correction: ' . $id);
                }
                $validated[$id] = $record['status'];
                continue;
            }
            $proof = $record['proof'];
            if (!preg_match('/^[0-9a-f]{40}$/D', $proof['baseCommit'])
                || !preg_match('/^[0-9a-f]{64}$/D', $proof['sourceSha256']) || $proof['red'] === $proof['green']
                || !preg_match('/^[a-z0-9][a-z0-9-]{5,31}$/D', $proof['runId']) || $proof['mutation'] === '') {
                throw new RuntimeException('Invalid correction provenance: ' . $id);
            }
            foreach (['red' => 1, 'green' => 0] as $label => $failures) {
                Evidence::file($root, $proof[$label]);
                $evidence = Evidence::junit($root . '/' . $proof[$label], [$activeCases[$record['case']]]);
                if ($evidence['counts'] !== ['tests' => 1, 'failures' => $failures, 'errors' => 0, 'skipped' => 0]) {
                    throw new RuntimeException('Invalid correction ' . $label . ' evidence: ' . $id);
                }
            }
            $validated[$id] = 'verified';
        }

        return $validated;
    }
}
