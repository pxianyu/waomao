<?php

declare(strict_types=1);

namespace Tests\Rules;

use Harness\Verification\ChangePlan;
use Harness\Verification\FeatureCatalog;
use Harness\Verification\QualityGate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HarnessChangePlanTest extends TestCase
{
    public static function changes(): array
    {
        return [
            'clean tree' => [[], [], []],
            'notes' => [['.agentdocs/workflow/note.md'], [], ['spec.validate', 'correction.validate']],
            'pc' => [['web/art-design-pro/src/new.vue'], ['web/art-design-pro'], ['pc.typecheck']],
            'checkout' => [['web/h5/src/pages/dealer/checkout.vue'], ['web/h5'], ['h5.prepare', 'h5.unit'], ['dealer.checkout']],
            'api and client' => [['backend/app/test.php', 'web/h5/src/api/dealer.ts'], ['backend', 'web/h5'], ['php.rules', 'h5.lint'], ['dealer.checkout']],
            'staff H5' => [['web/h5/src/pages/staff/index.vue'], ['web/h5'], ['h5.unit'], ['dealer.trade']],
            'unmapped' => [['new-tool.php'], ['backend', 'web/art-design-pro', 'web/h5'], ['pc.lint', 'php.rules', 'h5.unit']],
        ];
    }

    #[DataProvider('changes')]
    public function testLocalSelection(array $paths, array $roots, array $expected, array $matched = []): void
    {
        $root = str_replace('\\', '/', dirname(__DIR__, 3));
        $read = static fn (string $file): array => json_decode(file_get_contents($root . '/harness/' . $file . '.json'), true, flags: JSON_THROW_ON_ERROR);
        $project = $read('project');
        $checks = array_column($read('checks')['checks'], null, 'id');
        $fast = QualityGate::required($read('policy'), $checks, 'fast');
        $selected = ChangePlan::select($paths, $project, $fast, $checks);
        $actual = array_diff(array_unique(array_column($selected, 'cwd')), ['.']);
        self::assertEqualsCanonicalizing($roots, $actual);
        foreach ($expected as $id) {
            self::assertArrayHasKey($id, $selected);
        }
        if (!$paths) {
            self::assertSame([], $selected);
        }
        $features = FeatureCatalog::load($root, $project['featureMaps'])['features'];
        self::assertSame($matched, ChangePlan::features($paths, $features));
    }
}
