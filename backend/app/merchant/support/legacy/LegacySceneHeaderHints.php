<?php

declare(strict_types=1);

namespace app\merchant\support\legacy;

final class LegacySceneHeaderHints
{
    /** 返回指定场景可用的表头提示。 */
    public static function forScene(string $scene): array
    {
        foreach (self::sceneCandidates($scene) as $candidate) {
            $headers = self::all()[$candidate] ?? [];
            if (!is_array($headers) || $headers === []) {
                continue;
            }

            $result = [];
            foreach ($headers as $header) {
                $label = trim((string)$header);
                if ($label !== '') {
                    $result[] = $label;
                }
            }

            if ($result !== []) {
                return $result;
            }
        }

        return [];
    }

    /** 返回完整的 legacy 表头提示映射。 */
    public static function all(): array
    {
        $file = base_path('app/merchant/support/legacy/legacy_scene_header_hints.php');
        if (!is_file($file)) {
            return [];
        }

        $rows = require $file;
        return is_array($rows) ? $rows : [];
    }

    private static function sceneCandidates(string $scene): array
    {
        $scene = trim($scene);
        if ($scene === '') {
            return [];
        }

        if (str_ends_with($scene, '_list')) {
            return [$scene, substr($scene, 0, -5)];
        }

        return [$scene, $scene . '_list'];
    }
}
