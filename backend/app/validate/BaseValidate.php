<?php

declare(strict_types=1);

namespace app\validate;

use app\exception\BusinessException;
use Webman\Validation\Validator;

/** 使用 Webman 的表单场景和项目统一的业务错误码。 */
class BaseValidate extends Validator
{
    /** 返回当前场景通过验证的字段。 */
    public function goCheck(?string $scene = null): array
    {
        $validator = $scene === null ? $this : $this->withScene($scene);
        if ($validator->fails()) {
            throw new BusinessException($validator->errors()->first(), 422);
        }

        return $validator->validated();
    }
}
