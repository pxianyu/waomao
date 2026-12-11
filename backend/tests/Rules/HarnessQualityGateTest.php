<?php

declare(strict_types=1);

namespace Tests\Rules;

use Harness\Verification\Evidence;
use Harness\Verification\QualityGate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Exercise false-conclusion cases at the independent report validation boundary. */
final class HarnessQualityGateTest extends TestCase
{
    public static function defectiveReports(): array
    {
        return [
            'success' => ['success', null],
            'required check deleted' => ['missing-check', 'missing, unknown or repeated checks'],
            'required test deleted' => ['missing-case', 'required JUnit case missing'],
            'all cases skipped' => ['skipped', 'Test did not execute successfully'],
            'zero executed' => ['empty', 'Empty suite'],
            'timeout with zero exit code' => ['timeout', 'Required check did not pass'],
            'truncated output' => ['truncated-output', 'Required check did not pass'],
            'raw evidence deleted' => ['missing-file', 'Missing or unsafe evidence path'],
            'raw evidence edited' => ['edited-file', 'Evidence hash or size differs'],
            'wrong commit' => ['commit', 'Report binding differs: commit'],
            'wrong policy' => ['policy', 'Report binding differs: policyDigest'],
            'fake JSON PASS' => ['fake', 'Incomplete raw evidence'],
        ];
    }

    #[DataProvider('defectiveReports')]
    public function testGateChecksActualCasesAndEvidence(string $scenario, ?string $message): void
    {
        $directory = sys_get_temp_dir() . '/harness-gate-test-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        $xml = $directory . '/laws.xml';
        $log = $directory . '/laws.critical.log';
        try {
            $caseName = $scenario === 'missing-case' ? 'testOther' : 'testReplay';
            $case = '<testcase class="ExampleTest" name="' . $caseName . '">'
                . ($scenario === 'skipped' ? '<skipped />' : '') . '</testcase>';
            file_put_contents($xml, '<testsuite>' . ($scenario === 'empty' ? '' : $case) . '</testsuite>');
            file_put_contents($log, "Test process finished.\n");
            $check = [
                'id' => 'laws.critical', 'cwd' => '.', 'status' => 'PASS', 'exitCode' => 0,
                'reason' => $scenario === 'timeout' ? 'timeout' : null, 'durationMs' => 12,
                'outputTruncated' => $scenario === 'truncated-output',
                'statistics' => ['tests' => 1, 'failures' => 0, 'errors' => 0, 'skipped' => (int)($scenario === 'skipped')],
                'evidence' => $scenario === 'fake' ? [] : [Evidence::file($directory, basename($log)), Evidence::file($directory, 'laws.xml')],
            ];
            $expected = ['commit' => str_repeat('a', 40), 'profile' => 'pr', 'policyDigest' => str_repeat('b', 64)];
            $report = $expected + ['schemaVersion' => 1, 'checks' => $scenario === 'missing-check' ? [] : [$check]];
            if ($scenario === 'commit') {
                $report['commit'] = str_repeat('c', 40);
            }
            if ($scenario === 'policy') {
                $report['policyDigest'] = str_repeat('d', 64);
            }
            if ($scenario === 'missing-file') {
                unlink($xml);
            }
            if ($scenario === 'edited-file') {
                file_put_contents($xml, ' ', FILE_APPEND);
            }
            if ($message !== null) {
                $this->expectException(RuntimeException::class);
                $this->expectExceptionMessage($message);
            }
            QualityGate::evidence($report, $expected, $directory, [
                'laws.critical' => ['cwd' => '.', 'timeout' => 10, 'junit' => 'laws.xml', 'cases' => ['ExampleTest::testReplay']],
            ]);
            $this->addToAssertionCount(1);
        } finally {
            if (is_file($xml)) {
                unlink($xml);
            }
            unlink($log);
            rmdir($directory);
        }
    }
}
