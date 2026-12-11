<?php

declare(strict_types=1);

return [
    'service_provider_list' => [
        'title' => '服务商属性配置',
        'note' => '说明：【基本属性】名称不可更改（修改后请刷新列表生效）',
        'mode' => 'list_only',
        'fields' => [
            ['field_key' => 'fuwushang_type_id', 'field_type' => '* 基本属性', 'field_label_zh' => '服务商类型', 'width' => 120, 'enabled' => 1, 'list_visible' => 1, 'sort' => 10, 'label_editable' => 0],
            ['field_key' => 'name', 'field_type' => '* 基本属性', 'field_label_zh' => '名称', 'width' => 100, 'enabled' => 1, 'list_visible' => 1, 'sort' => 20, 'label_editable' => 0],
            ['field_key' => 'lianxiren', 'field_type' => '* 基本属性', 'field_label_zh' => '联系人', 'width' => 100, 'enabled' => 1, 'list_visible' => 1, 'sort' => 30, 'label_editable' => 0],
            ['field_key' => 'tel', 'field_type' => '* 基本属性', 'field_label_zh' => '电话', 'width' => 100, 'enabled' => 1, 'list_visible' => 1, 'sort' => 40, 'label_editable' => 0],
            ['field_key' => 'website', 'field_type' => '* 基本属性', 'field_label_zh' => '网站', 'width' => 100, 'enabled' => 1, 'list_visible' => 1, 'sort' => 50, 'label_editable' => 0],
            ['field_key' => 'other2', 'field_type' => '* 基本属性', 'field_label_zh' => '开户银行', 'width' => 120, 'enabled' => 1, 'list_visible' => 1, 'sort' => 60, 'label_editable' => 0],
            ['field_key' => 'other3', 'field_type' => '* 基本属性', 'field_label_zh' => '银行账户', 'width' => 120, 'enabled' => 1, 'list_visible' => 1, 'sort' => 70, 'label_editable' => 0],
            ['field_key' => 'youbian', 'field_type' => '* 基本属性', 'field_label_zh' => '邮编', 'width' => 100, 'enabled' => 1, 'list_visible' => 1, 'sort' => 80, 'label_editable' => 0],
            ['field_key' => 'fax', 'field_type' => '* 基本属性', 'field_label_zh' => '传真', 'width' => 100, 'enabled' => 1, 'list_visible' => 1, 'sort' => 90, 'label_editable' => 0],
            ['field_key' => 'address', 'field_type' => '* 基本属性', 'field_label_zh' => '地址', 'width' => 100, 'enabled' => 1, 'list_visible' => 1, 'sort' => 100, 'label_editable' => 0],
            ['field_key' => 'shuxing1', 'field_type' => '自定义属性', 'field_label_zh' => '属性1', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 110, 'label_editable' => 1],
            ['field_key' => 'shuxing2', 'field_type' => '自定义属性', 'field_label_zh' => '属性2', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 120, 'label_editable' => 1],
            ['field_key' => 'shuxing3', 'field_type' => '自定义属性', 'field_label_zh' => '属性3', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 130, 'label_editable' => 1],
            ['field_key' => 'shuxing4', 'field_type' => '自定义属性', 'field_label_zh' => '属性4', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 140, 'label_editable' => 1],
            ['field_key' => 'shuxing5', 'field_type' => '自定义属性', 'field_label_zh' => '属性5', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 150, 'label_editable' => 1],
            ['field_key' => 'shuxing6', 'field_type' => '自定义属性', 'field_label_zh' => '属性6', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 160, 'label_editable' => 1],
            ['field_key' => 'shuxing7', 'field_type' => '自定义属性', 'field_label_zh' => '属性7', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 170, 'label_editable' => 1],
            ['field_key' => 'shuxing8', 'field_type' => '自定义属性', 'field_label_zh' => '属性8', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 180, 'label_editable' => 1],
            ['field_key' => 'shuxing9', 'field_type' => '自定义属性', 'field_label_zh' => '属性9', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 190, 'label_editable' => 1],
            ['field_key' => 'shuxing10', 'field_type' => '自定义属性', 'field_label_zh' => '属性10', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 200, 'label_editable' => 1],
            ['field_key' => 'beizhu', 'field_type' => '* 基本属性', 'field_label_zh' => '备注', 'width' => 160, 'enabled' => 1, 'list_visible' => 1, 'sort' => 210, 'label_editable' => 0],
            ['field_key' => 'create_user', 'field_type' => '* 基本属性', 'field_label_zh' => '创建人', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 220, 'label_editable' => 0],
            ['field_key' => 'create_time', 'field_type' => '* 基本属性', 'field_label_zh' => '创建时间', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 230, 'label_editable' => 0],
            ['field_key' => 'update_user', 'field_type' => '* 基本属性', 'field_label_zh' => '更新人', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 240, 'label_editable' => 0],
            ['field_key' => 'update_time', 'field_type' => '* 基本属性', 'field_label_zh' => '更新时间', 'width' => 120, 'enabled' => 0, 'list_visible' => 0, 'sort' => 250, 'label_editable' => 0],
        ],
    ],
];
