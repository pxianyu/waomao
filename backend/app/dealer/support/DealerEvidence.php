<?php

declare(strict_types=1);

namespace app\dealer\support;

use app\exception\BusinessException;

/** 校验上传的付款或售后凭证内容。 */
final class DealerEvidence
{
    /** 限制凭证格式和大小，返回可安全存储的图片数据。 */
    public static function validate(mixed $attachment): void
    {
        if ($attachment === null) {
            return;
        }
        if (!is_string($attachment) || strlen($attachment) > 1398130
            || !preg_match('#^data:(image/(?:jpeg|png));base64,#D', $attachment, $format)) {
            throw new BusinessException('凭证须为不超过 1 MB 的 JPG 或 PNG 图片');
        }
        $bytes = base64_decode(substr($attachment, strlen($format[0])), true);
        $image = $bytes === false ? false : @getimagesizefromstring($bytes);
        if (!$image || $image['mime'] !== $format[1] || strlen($bytes) > 1048576) {
            throw new BusinessException('凭证图片格式无效或超过 1 MB');
        }
    }
}
