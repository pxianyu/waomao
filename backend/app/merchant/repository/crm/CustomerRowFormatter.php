<?php

declare(strict_types=1);

namespace app\merchant\repository\crm;

use Carbon\Carbon;

class CustomerRowFormatter
{
    public static function mapDuplicateRow(array $row): array
    {
        $phone = trim((string)($row['phone'] ?? ''));
        $mobile = trim((string)($row['mobile'] ?? ''));

        return [
            'id' => (int)($row['id'] ?? 0),
            'customer_no' => (string)($row['customer_no'] ?? ''),
            'name_zh' => trim((string)($row['name_zh'] ?? '')),
            'name_en' => trim((string)($row['name_en'] ?? '')),
            'contact_name' => trim((string)($row['contact_name'] ?? '')),
            'email' => trim((string)($row['email'] ?? '')),
            'phone' => $phone !== '' ? $phone : $mobile,
            'mobile' => $mobile,
            'whatsapp' => trim((string)($row['whatsapp'] ?? '')),
            'owner_name' => static::displayName(
                (string)($row['owner_nickname'] ?? ''),
                (string)($row['owner_username'] ?? ''),
                (string)($row['owner_user_id'] ?? '')
            ),
        ];
    }

    public static function mapListRows(array $rows): array
    {
        return array_map(static function (array $row): array {
            $mobile = trim((string)($row['mobile'] ?? ''));
            $phone = trim((string)($row['phone'] ?? ''));
            $phoneText = $phone !== '' ? $phone : $mobile;
            $latestFollowAt = trim((string)($row['latest_follow_at'] ?? ''));
            if ($latestFollowAt === '') {
                $latestFollowAt = trim((string)($row['last_follow_at'] ?? ''));
            }
            $currentTime = static::currentTimeText($row['country_time_offset'] ?? null);

            return [
                'id' => (int)($row['id'] ?? 0),
                'folder_path' => (string)($row['folder_path'] ?? ''),
                'website' => (string)($row['website'] ?? ''),
                'customer_no' => (string)($row['customer_no'] ?? ''),
                'dealer_status' => (string)($row['dealer_status'] ?? 'NONE'),
                'dealer_price_level_name' => $row['dealer_price_level_name'] ?? '',
                'dealer_last_order_date' => $row['dealer_last_order_date'] ?? '',
                'dealer_month_amount' => $row['dealer_month_amount'] ?? '',
                'dealer_unpaid_amount' => $row['dealer_unpaid_amount'] ?? '',
                'dealer_sales_region' => (string)($row['dealer_sales_region'] ?? ''),
                'follow_status_code' => (string)($row['follow_status_code'] ?? ''),
                'follow_status_name' => trim((string)($row['follow_status_name'] ?? '')) ?: '无',
                'name_zh' => trim((string)($row['name_zh'] ?? '')),
                'country_name' => trim((string)($row['country_name'] ?? '')),
                'current_time' => $currentTime,
                'current_time_text' => $currentTime,
                'email' => (string)($row['email'] ?? ''),
                'latest_follow_at' => $latestFollowAt,
                'last_follow_at' => $latestFollowAt,
                'latest_follow_content' => (string)($row['latest_follow_content'] ?? ''),
                'follow_alert_text' => static::followAlertText($row),
                'contact_name' => trim((string)($row['contact_name'] ?? '')) ?: '无',
                'source_name' => trim((string)($row['source_name'] ?? '')) ?: '无',
                'category_name' => trim((string)($row['category_name'] ?? '')) ?: '无',
                'phone' => $phoneText,
                'whatsapp' => trim((string)($row['whatsapp'] ?? '')) ?: $phoneText,
                'owner_name' => static::displayName(
                    (string)($row['owner_nickname'] ?? ''),
                    (string)($row['owner_username'] ?? ''),
                    (string)($row['owner_user_id'] ?? '')
                ) ?: '无',
                'owner_user_id' => (int)($row['owner_user_id'] ?? 0),
                'remark' => trim((string)($row['remark'] ?? '')) ?: '无',
                'address' => trim((string)($row['address'] ?? '')),
                'created_at' => (string)($row['created_at'] ?? ''),
                'updated_by_name' => static::displayName(
                    (string)($row['updated_nickname'] ?? ''),
                    (string)($row['updated_username'] ?? ''),
                    (string)($row['updated_by'] ?? '')
                ) ?: '无',
                'updated_at' => (string)($row['updated_at'] ?? ''),
                'operation_text' => (int)($row['is_public_pool'] ?? 0) === 1 ? '领取' : '',
            ];
        }, $rows);
    }

    private static function displayName(string $nickname, string $username, string $fallback): string
    {
        $name = trim($nickname);
        if ($name !== '') {
            return $name;
        }
        $name = trim($username);
        if ($name !== '') {
            return $name;
        }
        $fallbackName = trim($fallback);
        return $fallbackName === '0' ? '' : $fallbackName;
    }

    private static function followAlertText(array $row): string
    {
        $remindAt = trim((string)($row['reminder_at'] ?? $row['next_follow_at'] ?? ''));
        if ($remindAt !== '') {
            $content = trim((string)($row['reminder_content'] ?? ''));
            return $content === '' ? $remindAt : $remindAt . ' ' . $content;
        }

        $latestFollowAt = trim((string)($row['latest_follow_at'] ?? ''));
        if ($latestFollowAt === '') {
            $latestFollowAt = trim((string)($row['last_follow_at'] ?? $row['created_at'] ?? ''));
        }
        if ($latestFollowAt === '') {
            return '无';
        }

        $time = strtotime($latestFollowAt);
        if ($time === false) {
            return '无';
        }

        $todayStart = strtotime(date('Y-m-d'));
        if ($todayStart === false) {
            $todayStart = time();
        }

        $days = (int)floor(($todayStart - $time) / 86400);
        return max($days, 0) . ' 天未联系';
    }

    private static function currentTimeText(mixed $offsetValue): string
    {
        $offsetText = trim((string)$offsetValue);
        if ($offsetText === '' || !is_numeric($offsetText)) {
            return Carbon::now()->format('H:i');
        }

        $minutes = (int)round(((float)$offsetText) * 60);
        return Carbon::now()->addMinutes($minutes)->format('H:i');
    }
}
