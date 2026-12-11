<?php

declare(strict_types=1);

namespace app\merchant\support\crm;

final class QuotationImportRegistry
{
    /** 按新商品写入报价明细的导入模式。 */
    public const string MODE_NEW_PRODUCT = 'new_product';
    /** 通过商品编号关联现有商品的导入模式。 */
    public const string MODE_PRODUCT_NO = 'product_no';
    /** 通过货号关联现有商品的导入模式。 */
    public const string MODE_SKU_NO = 'sku_no';

    public static function mode(string $mode): array
    {
        return self::all()[$mode] ?? self::all()[self::MODE_NEW_PRODUCT];
    }

    public static function all(): array
    {
        return [
            self::MODE_NEW_PRODUCT => [
                'title' => '报价单(询价单)导入_自动创建新产品',
                'headline' => '第2步：导入excel数据文件',
                'intro_lines' => [
                    '导入文件说明：请先下载模板',
                    '1.【客户编号】不能为空，报价单内容填写一行即可，多个产品，则产品列添加多行产品内容',
                    '2.导入过程中，系统会根据填写的产品信息自动创建新产品',
                    '3.导入时必须先关闭文档，文件必须是xls格式(xlsx表格请另存为xls格式)',
                    '4.一次导入最多导入 100 条数据',
                ],
                'with_image' => true,
                'item_hint' => '【图片名称】列内容为图片文件名，不要带扩展名。(例：abc.png 只需要填 abc)',
                'template_name' => 'quotation-import-new-product-template.xls',
            ],
            self::MODE_PRODUCT_NO => [
                'title' => '报价单(询价单)导入_根据产品编号关联导入',
                'headline' => '导入报价单 (适合系统内已有产品)',
                'intro_lines' => [
                    '导入文件说明：请先下载模板',
                    '1.【客户编号】不能为空，报价单主内容填写一行即可',
                    '2.多个产品，则产品列添加多行产品内容(产品编号必填且不能有重复)',
                    '3.导入时必须先关闭文档，文件必须是xls格式(xlsx表格请另存为xls格式)',
                    '4.一次导入最多导入 100 条数据',
                ],
                'with_image' => false,
                'item_hint' => '系统将按【产品编号】关联已有产品。',
                'template_name' => 'quotation-import-product-no-template.xls',
            ],
            self::MODE_SKU_NO => [
                'title' => '报价单(询价单)导入_根据产品货号关联导入',
                'headline' => '导入报价单 (适合系统内已有产品)',
                'intro_lines' => [
                    '导入文件说明：请先下载模板',
                    '1.【客户编号】不能为空，报价单主内容填写一行即可',
                    '2.多个产品，则产品列添加多行产品内容(产品货号必填且不能有重复)',
                    '3.导入时必须先关闭文档，文件必须是xls格式(xlsx表格请另存为xls格式)',
                    '4.一次导入最多导入 100 条数据',
                ],
                'with_image' => false,
                'item_hint' => '系统将按【产品货号】关联已有产品。',
                'template_name' => 'quotation-import-sku-template.xls',
            ],
        ];
    }
}
