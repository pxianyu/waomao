<?php

declare(strict_types=1);

namespace app\dealer\validate;

use app\validate\BaseValidate;

/** 经销商账号登录和激活的输入规则。 */
final class DealerAccountValidate extends BaseValidate
{
    protected array $rules = [
        'username' => 'required|string|max:64',
        'invitation' => 'required|string',
        'password' => 'required|string',
    ];

    protected array $scenes = [
        'login' => ['username', 'password'],
        'activate' => ['invitation', 'password'],
    ];

    /** 登录凭据和激活口令使用各自的反馈。 */
    public function messages(): array
    {
        return ['*' => $this->scene() === 'activate' ? '请输入有效邀请口令及 10 至 72 字节的密码' : '账号或密码错误'];
    }
}
