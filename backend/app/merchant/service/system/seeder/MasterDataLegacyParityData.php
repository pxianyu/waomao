<?php

declare(strict_types=1);

namespace app\merchant\service\system\seeder;

final class MasterDataLegacyParityData
{
    public static function dictConfigs(): array
    {
        return [
            [
                'dict_code' => 'LOADING_PORT',
                'rows' => [
                    ['label' => '国内', 'value' => '国内', 'ename' => 'China Mainland', 'created_at' => '2021-08-30 11:51:45', 'updated_at' => '2021-08-30 11:52:04', 'create_time_display' => '2021/8/30 11:51:45', 'update_time_display' => '2021/8/30 11:52:04', 'sort' => 10],
                    ['label' => '天津港', 'value' => '天津港', 'ename' => 'TianJin port', 'created_at' => '2020-06-30 11:34:23', 'updated_at' => '2020-06-30 11:34:34', 'create_time_display' => '2020/6/30 11:34:23', 'update_time_display' => '2020/6/30 11:34:34', 'sort' => 20],
                    ['label' => '青岛港', 'value' => '青岛港', 'ename' => 'Qingdao port', 'created_at' => '2020-03-31 10:44:39', 'updated_at' => '2020-04-16 11:29:51', 'create_time_display' => '2020/3/31 10:44:39', 'update_time_display' => '2020/4/16 11:29:51', 'sort' => 30],
                ],
            ],
            [
                'dict_code' => 'DESTINATION_PORT',
                'rows' => [
                    ['label' => '国内', 'value' => '国内', 'ename' => 'China Mainland', 'created_at' => '2021-08-30 11:52:28', 'updated_at' => '2021-08-30 11:52:28', 'create_time_display' => '2021/8/30 11:52:28', 'update_time_display' => '2021/8/30 11:52:28', 'sort' => 10],
                    ['label' => '西雅图', 'value' => '西雅图', 'ename' => 'SEATTLE,WA', 'created_at' => '2020-06-30 11:45:01', 'updated_at' => '2020-06-30 11:45:01', 'create_time_display' => '2020/6/30 11:45:01', 'update_time_display' => '2020/6/30 11:45:01', 'sort' => 20],
                    ['label' => '洛杉矶', 'value' => '洛杉矶', 'ename' => 'LOS ANGELES', 'created_at' => '2020-06-29 11:30:10', 'updated_at' => '2020-06-30 11:44:44', 'create_time_display' => '2020/6/29 11:30:10', 'update_time_display' => '2020/6/30 11:44:44', 'sort' => 30],
                ],
            ],
            [
                'dict_code' => 'RECEIPT_METHOD',
                'rows' => [
                    ['label' => '出货前付清', 'value' => '出货前付清', 'created_at' => '2021-08-30 11:50:45', 'updated_at' => '2021-08-30 11:50:45', 'create_time_display' => '2021/8/30 11:50:45', 'update_time_display' => '2021/8/30 11:50:45', 'sort' => 10],
                    ['label' => 'T/T ,30% advance payment ,70%balance Before the shipment', 'value' => 'T/T ,30% advance payment ,70%balance Before the shipment', 'created_at' => '2020-03-31 10:45:16', 'updated_at' => '2020-04-16 11:28:52', 'create_time_display' => '2020/3/31 10:45:16', 'update_time_display' => '2020/4/16 11:28:52', 'sort' => 20],
                ],
            ],
            [
                'dict_code' => 'TRADE_TERM',
                'rows' => [
                    ['label' => 'CIF', 'value' => 'CIF', 'created_at' => '2020-03-31 10:45:08', 'updated_at' => '2020-03-31 10:45:08', 'create_time_display' => '2020/3/31 10:45:08', 'update_time_display' => '2020/3/31 10:45:08', 'sort' => 10],
                    ['label' => 'FOB', 'value' => 'FOB', 'created_at' => '2020-03-31 10:45:03', 'updated_at' => '2020-03-31 10:45:03', 'create_time_display' => '2020/3/31 10:45:03', 'update_time_display' => '2020/3/31 10:45:03', 'sort' => 20],
                ],
            ],
            [
                'dict_code' => 'CURRENCY',
                'rows' => [
                    ['label' => '人民币', 'value' => 'RMB', 'ename' => 'RMB', 'created_at' => '2020-07-25 10:30:38', 'updated_at' => '2020-07-25 10:30:38', 'create_time_display' => '2020/7/25 10:30:38', 'update_time_display' => '2020/7/25 10:30:38', 'sort' => 10],
                    ['label' => '日元', 'value' => 'JAY', 'ename' => 'JAY', 'created_at' => '2020-03-31 10:45:45', 'updated_at' => '2020-03-31 10:45:45', 'create_time_display' => '2020/3/31 10:45:45', 'update_time_display' => '2020/3/31 10:45:45', 'sort' => 20],
                    ['label' => '美元', 'value' => 'USD', 'ename' => 'USD', 'created_at' => '2020-03-31 10:45:33', 'updated_at' => '2020-03-31 10:45:33', 'create_time_display' => '2020/3/31 10:45:33', 'update_time_display' => '2020/3/31 10:45:33', 'sort' => 30],
                ],
            ],
            [
                'dict_code' => 'SALES_STATUS',
                'rows' => [
                    ['label' => '已下单', 'value' => '已下单', 'color' => '#ff8c00', 'created_at' => '2020-04-09 09:37:48', 'updated_at' => '2020-10-26 10:51:56', 'create_time_display' => '2020/4/9 9:37:48', 'update_time_display' => '2020/10/26 10:51:56', 'sort' => 1],
                    ['label' => '付预付款', 'value' => '付预付款', 'color' => '#1e90ff', 'created_at' => '2020-04-09 09:38:17', 'updated_at' => '2020-10-26 10:52:04', 'create_time_display' => '2020/4/9 9:38:17', 'update_time_display' => '2020/10/26 10:52:04', 'sort' => 2],
                    ['label' => '已排货', 'value' => '已排货', 'color' => '#393d49', 'created_at' => '2020-04-09 09:46:01', 'updated_at' => '2020-06-27 16:12:03', 'create_time_display' => '2020/4/9 9:46:01', 'update_time_display' => '2020/6/27 16:12:03', 'sort' => 3],
                    ['label' => '已付尾款', 'value' => '已付尾款', 'color' => '#631948', 'created_at' => '2020-06-27 11:29:54', 'updated_at' => '2020-06-27 16:12:12', 'create_time_display' => '2020/6/27 11:29:54', 'update_time_display' => '2020/6/27 16:12:12', 'sort' => 4],
                    ['label' => '运输中', 'value' => '运输中', 'color' => '#01aaed', 'created_at' => '2020-06-27 16:12:25', 'updated_at' => '2020-10-26 10:53:02', 'create_time_display' => '2020/6/27 16:12:25', 'update_time_display' => '2020/10/26 10:53:02', 'sort' => 5],
                    ['label' => '已收货', 'value' => '已收货', 'color' => '#00babd', 'created_at' => '2020-06-27 16:12:48', 'updated_at' => '2024-03-05 12:56:34', 'create_time_display' => '2020/6/27 16:12:48', 'update_time_display' => '2024-03-05 12:56:34', 'sort' => 6],
                    ['label' => '已结束', 'value' => '已结束', 'color' => '#5fb878', 'created_at' => '2020-06-27 16:12:56', 'updated_at' => '2024-03-05 12:56:26', 'create_time_display' => '2020/6/27 16:12:56', 'update_time_display' => '2024-03-05 12:56:26', 'sort' => 7],
                ],
            ],
            [
                'dict_code' => 'PURCHASE_STATUS',
                'rows' => [
                    ['label' => '已下单', 'value' => '已下单', 'color' => '#ff8c00', 'created_at' => '2020-07-20 14:33:58', 'updated_at' => '2020-07-20 14:33:58', 'create_time_display' => '2020/7/20 14:33:58', 'update_time_display' => '2020/7/20 14:33:58', 'sort' => 1],
                    ['label' => '付预付款', 'value' => '付预付款', 'color' => '#67c17f', 'created_at' => '2020-07-20 14:34:07', 'updated_at' => '2021-04-09 13:19:02', 'create_time_display' => '2020/7/20 14:34:07', 'update_time_display' => '2021-04-09 13:19:02', 'sort' => 2],
                    ['label' => '已付尾款', 'value' => '已付尾款', 'color' => '#631948', 'created_at' => '2020-07-24 11:41:48', 'updated_at' => '2020-07-24 11:41:48', 'create_time_display' => '2020/7/24 11:41:48', 'update_time_display' => '2020/7/24 11:41:48', 'sort' => 3],
                    ['label' => '已收货', 'value' => '已收货', 'color' => '#5fb878', 'created_at' => '2020-07-24 11:41:48', 'updated_at' => '2020-10-26 10:54:04', 'create_time_display' => '2020/7/24 11:41:48', 'update_time_display' => '2020/10/26 10:54:04', 'sort' => 4],
                    ['label' => '已结束', 'value' => '已结束', 'color' => '#009688', 'created_at' => '2020-07-24 11:41:48', 'updated_at' => '2020-07-24 11:41:48', 'create_time_display' => '2020/7/24 11:41:48', 'update_time_display' => '2020/7/24 11:41:48', 'sort' => 5],
                ],
            ],
        ];
    }
}
