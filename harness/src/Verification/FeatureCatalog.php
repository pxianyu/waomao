<?php

declare(strict_types=1);

namespace Harness\Verification;

use RuntimeException;

/** Resolve project-owned laws and test cases without loading application code. */
final class FeatureCatalog
{
    /** Load referenced files and reject ambiguous or dangling identifiers. */
    public static function load(string $root, array $maps): array
    {
        $resolve = static function (string $relativePath) use ($root): string {
            $absolute = realpath($root . '/' . $relativePath);
            if ($absolute === false || !is_file($absolute)
                || !str_starts_with(str_replace('\\', '/', $absolute), $root . '/')) {
                throw new RuntimeException('Invalid catalog path: ' . $relativePath);
            }
            return $absolute;
        };
        $read = static function (string $relativePath) use ($resolve): array {
            $document = json_decode(file_get_contents($resolve($relativePath)), true, flags: JSON_THROW_ON_ERROR);
            if (($document['schemaVersion'] ?? null) !== 1) {
                throw new RuntimeException('Unsupported catalog schema: ' . $relativePath);
            }

            return $document;
        };
        $features = [];
        $laws = [];
        $checks = [];
        $uiChecks = [];
        $cases = [];
        $methods = [];
        foreach ($maps as $path) {
            $feature = $read($path);
            $id = $feature['id'];
            if (!preg_match('/^[a-z][a-z0-9.-]+$/D', $id) || isset($features[$id])
                || !in_array($feature['status'], ['active', 'draft'], true)
                || $feature['laws'] === [] || $feature['checks'] === []) {
                throw new RuntimeException('Invalid feature definition: ' . $id);
            }
            $resolve($feature['spec']);
            foreach ($feature['paths'] as $sourcePath) {
                $resolve($sourcePath);
            }
            $featureChecks = [];
            foreach ($feature['checks'] as $check) {
                $checkId = $check['id'];
                $case = $check['case'];
                if (!preg_match('/^[a-z][a-z0-9.-]+$/D', $checkId) || isset($checks[$checkId]) || isset($cases[$case])
                    || !preg_match('/^[a-z][a-z0-9-]+$/D', $case)
                    || !preg_match('/^[A-Za-z0-9_\\\\]+::(test[A-Za-z0-9]+)$/D', $check['test'], $matches)
                    || isset($methods[$matches[1]])) {
                    throw new RuntimeException('Invalid check or case: ' . $checkId);
                }
                $checks[$checkId] = $check;
                $cases[$case] = $matches[1];
                $methods[$matches[1]] = true;
                $featureChecks[$checkId] = $case;
            }
            foreach ($feature['uiChecks'] ?? [] as $check) {
                $checkId = $check['id'];
                if (!preg_match('/^[a-z][a-z0-9.-]+$/D', $checkId) || isset($checks[$checkId]) || isset($uiChecks[$checkId])
                    || !in_array($check['status'], ['active', 'draft'], true) || $check['viewports'] === []) {
                    throw new RuntimeException('Invalid user-interface check: ' . $checkId);
                }
                $resolve($check['test']);
                $resolve($check['runner']);
                $resolve($check['designReference']);
                $uiChecks[$checkId] = $check;
            }
            $coveredChecks = [];
            $featureLaws = [];
            foreach ($read($feature['lawFile'])['laws'] as $law) {
                $lawId = $law['id'];
                if (!preg_match('/^[A-Z]+-[0-9]{3}$/D', $lawId) || isset($laws[$lawId])
                    || !in_array($law['status'], ['draft', 'approved'], true) || $law['owner'] === ''
                    || $law['checks'] === [] || $law['invariants'] === []) {
                    throw new RuntimeException('Invalid law definition: ' . $lawId);
                }
                foreach ($law['checks'] as $checkId) {
                    if (!isset($featureChecks[$checkId]) || !in_array($featureChecks[$checkId], $law['counterexamples'], true)) {
                        throw new RuntimeException('Unmapped check: ' . $checkId);
                    }
                    $coveredChecks[] = $checkId;
                }
                $featureLaws[] = $lawId;
                $laws[$lawId] = $law;
            }
            if (array_diff($feature['laws'], $featureLaws) || array_diff($featureLaws, $feature['laws'])
                || array_diff(array_keys($featureChecks), $coveredChecks)
                || count($feature['laws']) !== count($featureLaws) || count($coveredChecks) !== count($featureChecks)) {
                throw new RuntimeException('Feature has unmapped or repeated references: ' . $id);
            }
            $features[$id] = $feature;
        }

        return ['features' => $features, 'laws' => $laws, 'checks' => $checks, 'uiChecks' => $uiChecks, 'cases' => $cases];
    }
}
