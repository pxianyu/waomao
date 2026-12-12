<?php

declare(strict_types=1);

namespace Harness\Verification;

/** Local feedback only. Gate always reconstructs a complete PR or release plan. */
final class ChangePlan
{
    public static function paths(string $root, string $base): array
    {
        // Keep both sides of a move, including moves across application boundaries.
        $tracked = QualityGate::git($root, ['diff', '--no-renames', '--name-only', '-z', $base, '--']);
        $new = QualityGate::git($root, ['ls-files', '--others', '--exclude-standard', '-z']);
        $paths = array_unique(array_filter(explode("\0", $tracked . $new), 'strlen'));
        sort($paths, SORT_STRING);
        return $paths;
    }

    public static function features(array $paths, array $features): array
    {
        $matched = [];
        foreach ($features as $id => $feature) {
            $sources = [...$feature['paths'], $feature['spec'], $feature['lawFile']];
            foreach ($feature['uiChecks'] ?? [] as $ui) {
                array_push($sources, $ui['test'], $ui['runner'], $ui['designReference']);
            }
            if (array_intersect($paths, $sources)) {
                $matched[] = $id;
            }
        }
        return $matched;
    }

    public static function select(array $paths, array $project, array $fast, array $checks): array
    {
        if (!$paths) {
            return [];
        }
        $roots = [$project['backend']['root'], ...array_column($project['frontends'], 'root')];
        $affected = [];
        foreach ($paths as $path) {
            foreach ($roots as $root) {
                if (str_starts_with($path, $root . '/')) {
                    $affected[$root] = true;
                    continue 2;
                }
            }
            if (!preg_match('~^(?:\.agentdocs|docs)/.*\.md$~D', $path)) {
                // Shared tooling or an unknown directory can affect every module.
                $affected = array_fill_keys($roots, true);
                break;
            }
        }
        $selected = array_filter($fast, static fn (array $check): bool =>
            isset($affected[$check['cwd']]) || !in_array($check['cwd'], $roots, true));
        foreach (['spec.validate', 'correction.validate'] as $id) {
            $selected[$id] = $checks[$id] ?? throw new \RuntimeException('Missing check: ' . $id);
        }
        return $selected;
    }
}
