<?php

declare(strict_types=1);

namespace app\merchant\support\legacy;

final class LegacyTemplateHelpRegistry
{
    public static function dictionarySections(): array
    {
        $company = self::companyEntries();
        $customer = self::customerEntries();
        $quickProductOne = self::quickProductEntriesOne();
        $quickProductTwo = self::quickProductEntriesTwo();
        $documentProductOne = self::documentProductEntriesOne();
        $documentProductTwo = self::documentProductEntriesTwo();

        return [
            [
                'title' => '极速报价',
                'cards' => [
                    ['title' => '公司信息', 'entries' => $company],
                    ['title' => '产品列表信息1', 'entries' => $quickProductOne],
                    ['title' => '产品列表信息2', 'entries' => $quickProductTwo],
                ],
            ],
            [
                'title' => '报价单',
                'cards' => [
                    ['title' => '公司信息', 'entries' => $company],
                    ['title' => '客户信息', 'entries' => $customer],
                    ['title' => '报价单基本信息', 'entries' => [
                        '#报价单编号#',
                        '#价格条款#',
                        '#有效日期#',
                        '#币种#',
                        '#汇率#',
                        '#收汇方式#',
                        '#装运港口#',
                        '#装运港口(中文)#',
                        '#目的港口#',
                        '#目的港口(中文)#',
                        '#其他费用#',
                        '#优惠金额#',
                        '#明细总金额#',
                        '#总金额#',
                        '#汇总产品数量#',
                        '#汇总产品件数(箱数)#',
                        '#汇总产品体积#',
                        '#汇总产品毛重#',
                        '#汇总产品净重#',
                        '#备注#',
                        '#创建人#',
                        '#创建时间#',
                        '#更新人#',
                        '#更新时间#',
                    ]],
                    ['title' => '报价单自定义信息', 'entries' => self::numberedEntries('报价单属性')],
                    ['title' => '产品列表信息1', 'entries' => array_merge($documentProductOne, ['#产品_单价#', '#产品_数量#', '#产品_总价#', '#产品_备注#'])],
                    ['title' => '产品列表信息2', 'entries' => array_merge($documentProductTwo, ['#产品_件数(箱数)#', '#产品_总净重(kg)#', '#产品_总毛重(kg)#', '#产品_总体积(m3)#'])],
                ],
            ],
            [
                'title' => '样品单',
                'cards' => [
                    ['title' => '公司信息', 'entries' => $company],
                    ['title' => '客户信息', 'entries' => $customer],
                    ['title' => '样品单基本信息', 'entries' => [
                        '#样品单编号#',
                        '#寄样日期#',
                        '#寄样状态#',
                        '#快递单号#',
                        '#服务商名称#',
                        '#服务商联系人#',
                        '#服务商电话#',
                        '#收件人姓名#',
                        '#收件人国家#',
                        '#收件人电话#',
                        '#收件人邮编#',
                        '#收件人地址#',
                        '#收客户样品费运费#',
                        '#汇率#',
                        '#兑人民币金额(RMB)#',
                        '#我方付样品费用(RMB)#',
                        '#我方付运费(RMB)#',
                        '#备注#',
                    ]],
                    ['title' => '样品单自定义信息', 'entries' => self::numberedEntries('样品单属性')],
                    ['title' => '产品列表信息1', 'entries' => array_merge($documentProductOne, ['#产品_单价#', '#产品_数量#', '#产品_总价#', '#产品_备注#'])],
                    ['title' => '产品列表信息2', 'entries' => array_merge($documentProductTwo, ['#产品_件数(箱数)#', '#产品_总净重(kg)#', '#产品_总毛重(kg)#', '#产品_总体积(m3)#'])],
                ],
            ],
            [
                'title' => '销售订单',
                'cards' => [
                    ['title' => '公司信息', 'entries' => $company],
                    ['title' => '客户信息', 'entries' => $customer],
                    ['title' => '销售订单基本信息', 'entries' => [
                        '#销售订单编号#',
                        '#订单状态#',
                        '#价格条款#',
                        '#单据日期#',
                        '#交货日期#',
                        '#币种#',
                        '#币种(中文)#',
                        '#收汇方式#',
                        '#装运港口#',
                        '#装运港口(中文)#',
                        '#目的港口#',
                        '#目的港口(中文)#',
                        '#运输方式#',
                        '#收款状态#',
                        '#其他费用#',
                        '#优惠金额#',
                        '#明细总金额#',
                        '#总金额#',
                        '#明细总金额(大写)#',
                        '#总金额(大写)#',
                        '#唛头#',
                        '#汇总产品数量#',
                        '#汇总产品件数(箱数)#',
                        '#汇总产品体积#',
                        '#汇总产品毛重#',
                        '#汇总产品净重#',
                        '#备注#',
                        '#创建人#',
                        '#创建时间#',
                        '#更新人#',
                        '#更新时间#',
                    ]],
                    ['title' => '销售订单自定义信息', 'entries' => self::numberedEntries('销售订单属性')],
                    ['title' => '结算账户信息', 'entries' => [
                        '#开户银行名称#',
                        '#开户行地址#',
                        '#开户账户名#',
                        '#银行账号#',
                        '#SwiftCode#',
                        '#网点名#',
                    ]],
                    ['title' => '订单出运信息', 'entries' => [
                        '#服务商名称#',
                        '#服务商编号#',
                        '#服务商联系人#',
                        '#服务商电话#',
                        '#服务商地址#',
                        '#出口公司名称#',
                        '#出口公司联系人#',
                        '#出口公司地址#',
                        '#出口公司电话#',
                        '#出口公司邮箱#',
                        '#收货公司名称#',
                        '#收货公司联系人#',
                        '#收货公司地址#',
                        '#收货公司电话#',
                        '#收货公司邮箱#',
                        '#船名#',
                        '#航次#',
                        '#集装箱号#',
                        '#铅封号#',
                        '#报关单号#',
                        '#提单号#',
                        '#商检日期#',
                        '#托运日期#',
                        '#装柜完成日期#',
                        '#实际装船日期#',
                        '#运输备注#',
                        ...self::numberedEntries('出运单属性'),
                        '#出运明细总金额#',
                        '#出运明细总金额(大写)#',
                        '#汇总出运产品数量#',
                        '#汇总出运产品件数(箱数)#',
                        '#汇总出运产品体积#',
                        '#汇总出运产品毛重#',
                        '#汇总出运产品净重#',
                    ]],
                    ['title' => '产品列表信息1', 'entries' => array_merge($documentProductOne, ['#产品_单位(中文)#', '#产品_单价#', '#产品_数量#', '#产品_总价#', '#产品_备注#'])],
                    ['title' => '产品列表信息2', 'entries' => array_merge($documentProductTwo, ['#产品_包装单位(中文)#', '#产品_件数(箱数)#', '#产品_总净重(kg)#', '#产品_总毛重(kg)#', '#产品_总体积(m3)#'])],
                ],
            ],
            [
                'title' => '采购订单',
                'cards' => [
                    ['title' => '公司信息', 'entries' => $company],
                    ['title' => '供应商信息', 'entries' => [
                        '#供应商名称#',
                        '#供应商联系人#',
                        '#供应商电话#',
                        '#供应商地址#',
                        '#供应商开户银行#',
                        '#供应商银行账号#',
                        '#供应商纳税人识别号#',
                        ...self::numberedEntries('供应商属性'),
                    ]],
                    ['title' => '采购订单基本信息', 'entries' => [
                        '#采购订单编号#',
                        '#单据日期#',
                        '#订单状态#',
                        '#预计交货日期#',
                        '#付款状态#',
                        '#其他费用#',
                        '#优惠金额#',
                        '#明细总金额#',
                        '#总金额#',
                        '#明细总金额(大写)#',
                        '#总金额(大写)#',
                        '#汇总产品数量#',
                        '#汇总产品件数(箱数)#',
                        '#汇总产品体积#',
                        '#汇总产品毛重#',
                        '#汇总产品净重#',
                        '#备注#',
                        '#创建人#',
                        '#创建时间#',
                        '#更新人#',
                        '#更新时间#',
                    ]],
                    ['title' => '采购订单自定义信息', 'entries' => self::numberedEntries('采购订单属性')],
                    ['title' => '产品列表信息1', 'entries' => array_merge([
                        '#产品_序号#',
                        '#产品_产品编号#',
                        '#产品_产品货号#',
                        '#产品_供应商货号#',
                    ], array_slice($documentProductOne, 3), ['#产品_单价#', '#产品_数量#', '#产品_总价#', '#产品_备注#'])],
                    ['title' => '产品列表信息2', 'entries' => array_merge($documentProductTwo, ['#产品_件数(箱数)#', '#产品_总净重(kg)#', '#产品_总毛重(kg)#', '#产品_总体积(m3)#'])],
                ],
            ],
        ];
    }

    public static function guidePayload(): array
    {
        return [
            'title' => '帮助文档',
            'lead' => '通过自定义模板，可以制作任何符合你需求的导出模板',
            'intro' => '以下以制作一个报价单为案例讲述如何制作模板',
            'steps' => [
                [
                    'headline' => '第一：官方给提供4个制作好的通用模板,可以下载参照官方报价单模板，看里面模板内容',
                    'tips' => [
                        '先下载现有模板，确认占位符写法与排版方式。',
                        '建议从最接近业务场景的模板复制修改，避免从空白文件开始。',
                    ],
                ],
                [
                    'headline' => '第二：打开右上角模板字典，切换到报价单模板字典, 如果想要哪个字段信息，直接将字典中对应的字段添加到模板中即可，例如客户邮箱',
                    'tips' => [
                        '模板管理页点击“模板参考字典”即可查看所有可用字段。',
                        '占位符写法需保持完整，例如 `#客户邮箱#`。',
                    ],
                ],
                [
                    'headline' => '第三: 添加并上传制作好的模板并命名',
                    'tips' => [
                        '模板类型要与实际业务单据一致，导出文件命名用于最终下载文件名。',
                        '上传后可先用“浏览”或业务导出链路检查文件是否正确。',
                    ],
                ],
                [
                    'headline' => '第五：随便打开一个报价单，然后导出报价单，选择制作好的模板并导出',
                    'tips' => [
                        '建议直接用真实报价单数据回归，便于检查占位符是否都被替换。',
                        '如模板涉及自定义字段，请先确认对应模块属性配置已启用并有数据。',
                    ],
                ],
                [
                    'headline' => '第六：预览生成的报价单效果',
                    'tips' => [
                        '重点检查图片、金额大写、产品明细行与自定义字段是否完整。',
                        '若导出效果不对，返回模板管理重新调整占位符或样式后再试。',
                    ],
                ],
            ],
        ];
    }

    private static function companyEntries(): array
    {
        return [
            '#公司LOGO#',
            '#公司中文名#',
            '#公司英文名#',
            '#公司电话#',
            '#公司传真#',
            '#公司邮箱#',
            '#公司网站#',
            '#公司中文地址#',
            '#公司英文地址#',
            '#创建人_姓名#',
            '#创建人_电话#',
            '#创建人_邮箱#',
            '#操作人_姓名#',
            '#操作人_电话#',
            '#操作人_邮箱#',
        ];
    }

    private static function customerEntries(): array
    {
        return [
            '#客户名称#',
            '#客户联系人#',
            '#客户邮箱#',
            '#客户电话#',
            '#客户国家(中文)#',
            '#客户国家(英文)#',
            '#客户地址#',
            ...self::numberedEntries('客户属性'),
        ];
    }

    private static function quickProductEntriesOne(): array
    {
        return [
            '#产品_序号#',
            '#产品_产品编号#',
            '#产品_产品货号#',
            '#产品_产品名称(中文)#',
            '#产品_产品名称(英文)#',
            '#产品_产品类型#',
            '#产品_产品图片#',
            '#产品_单位#',
            '#产品_规格描述(中文)#',
            '#产品_规格描述(英文)#',
            '#产品_海关编码#',
            '#产品_增值税率%#',
            '#产品_退税率%#',
            '#产品_采购指导价(RMB)#',
            '#产品_销售指导价(USD)#',
        ];
    }

    private static function quickProductEntriesTwo(): array
    {
        return [
            ...self::numberedEntries('产品_属性'),
            '#产品_包装单位#',
            '#产品_内装数量#',
            '#产品_长(cm)#',
            '#产品_宽(cm)#',
            '#产品_高(cm)#',
            '#产品_体积(m3)#',
            '#产品_毛重(kg)#',
            '#产品_净重(kg)#',
        ];
    }

    private static function documentProductEntriesOne(): array
    {
        return [
            '#产品_序号#',
            '#产品_产品编号#',
            '#产品_产品货号#',
            '#产品_产品名称(中文)#',
            '#产品_产品名称(英文)#',
            '#产品_产品类型#',
            '#产品_产品图片#',
            '#产品_单位#',
            '#产品_规格描述(中文)#',
            '#产品_规格描述(英文)#',
            '#产品_海关编码#',
            '#产品_增值税率%#',
            '#产品_退税率%#',
            '#产品_采购指导价(RMB)#',
            '#产品_销售指导价(USD)#',
        ];
    }

    private static function documentProductEntriesTwo(): array
    {
        return [
            ...self::numberedEntries('产品_属性'),
            '#产品_包装单位#',
            '#产品_内装数量#',
            '#产品_长(cm)#',
            '#产品_宽(cm)#',
            '#产品_高(cm)#',
            '#产品_体积(m3)#',
            '#产品_毛重(kg)#',
            '#产品_净重(kg)#',
        ];
    }

    private static function numberedEntries(string $prefix, int $max = 10): array
    {
        $entries = [];
        for ($index = 1; $index <= $max; $index++) {
            $entries[] = '#' . $prefix . $index . '#';
        }
        return $entries;
    }
}
