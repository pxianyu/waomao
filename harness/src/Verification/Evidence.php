<?php

declare(strict_types=1);

namespace Harness\Verification;

use RuntimeException;

/** Interpret PHPUnit, Vitest and Playwright JUnit at the evidence boundary. */
final class Evidence
{
    public static function junit(string $path, array $required = []): array
    {
        $xml = is_file($path) ? simplexml_load_file($path, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) : false;
        if ($xml === false || !in_array($xml->getName(), ['testsuite', 'testsuites'], true)) {
            throw new RuntimeException('Missing or invalid JUnit: ' . basename($path));
        }

        $counts = ['tests' => 0, 'failures' => 0, 'errors' => 0, 'skipped' => 0];
        $cases = [];
        foreach ($xml->xpath('//testcase') as $case) {
            $name = (string)$case['name'];
            $class = (string)($case['class'] ?? $case['classname']);
            $suite = $case->xpath('parent::testsuite')[0];
            $project = (string)$suite['hostname'];
            $id = ($project === '' ? '' : $project . ':') . $class . '::' . $name;
            if ($name === '' || $class === '' || isset($cases[$id])) {
                throw new RuntimeException('Empty or duplicate JUnit case: ' . $id);
            }
            $counts['tests']++;
            $failed = isset($case->failure);
            $errored = isset($case->error);
            $skipped = isset($case->skipped);
            $counts['failures'] += (int)$failed;
            $counts['errors'] += (int)$errored;
            $counts['skipped'] += (int)$skipped;
            $cases[$id] = !$failed && !$errored && !$skipped;
        }
        foreach ($xml->xpath('//testsuite | /testsuites') as $suite) {
            $descendants = $suite->xpath('.//testcase');
            foreach (['tests' => count($descendants), 'failures' => count($suite->xpath('.//testcase[failure]')),
                'errors' => count($suite->xpath('.//testcase[error]')), 'skipped' => count($suite->xpath('.//testcase[skipped]'))] as $key => $count) {
                if (isset($suite[$key]) && (string)$suite[$key] !== (string)$count) {
                    throw new RuntimeException('JUnit declared count differs: ' . $key);
                }
            }
        }
        if ($counts['tests'] === 0 || array_diff($required, array_keys($cases))) {
            throw new RuntimeException('Empty suite or required JUnit case missing: ' . basename($path));
        }

        return ['counts' => $counts, 'cases' => $cases];
    }

    public static function file(string $directory, string $relative): array
    {
        $base = str_replace(DIRECTORY_SEPARATOR, '/', realpath($directory) ?: '');
        $path = $base . '/' . $relative;
        $resolved = realpath($path);
        if ($base === '' || !preg_match('~^[a-zA-Z0-9_.-]+(?:/[a-zA-Z0-9_.-]+)*$~D', $relative)
            || $resolved === false || str_replace(DIRECTORY_SEPARATOR, '/', $resolved) !== $path || !is_file($path) || is_link($path)) {
            throw new RuntimeException('Missing or unsafe evidence path: ' . $relative);
        }

        return ['path' => $relative, 'size' => filesize($path), 'sha256' => hash_file('sha256', $path)];
    }
}
