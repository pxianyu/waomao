<?php

declare(strict_types=1);

namespace app\merchant\service\menu;

use app\common\TreeBuilder;
use app\database\tables\VueMenusDataBase;
use support\Db;

/** 读取商户手写菜单，将当前账号授权投影为 Art Design Pro 动态路由。 */
final class MerchantMenuService
{
    /** 套餐中保存的商户菜单授权键前缀。 */
    public const string MENU_PREFIX = 'waimao.menu.';

    /** 同一业务组件拆成多个菜单时，各入口实际需要的动作。 */
    public const array MENU_ACTIONS = [
        'DmsWorkbench' => ['view', 'report', 'direct'],
        'DmsRfqs' => ['view', 'create', 'update', 'direct'],
        'DmsTradeDocuments' => ['view', 'create'],
        'DmsOrders' => ['view', 'create', 'approve', 'direct', 'export'],
        'DmsAfterSales' => ['view', 'create_return', 'approve', 'settle', 'ship', 'direct', 'export'],
        'DmsShipments' => ['view', 'ship', 'export', 'direct'],
        'DmsReceivables' => ['view', 'report', 'direct'],
        'DmsPayments' => ['view', 'report', 'settle', 'direct'],
        'DmsReports' => ['view', 'report', 'direct'],
        'DmsAssistedImport' => ['view', 'create', 'direct'],
        'DmsReplenishments' => ['view', 'replenish', 'manage_all'],
        'DmsPayables' => ['view', 'replenish', 'replenish_settle', 'manage_all'],
        'DmsCompensationProfiles' => ['view', 'manage'],
        'DmsCommissions' => ['view', 'manage', 'store_view', 'export_commissions'],
        'DmsPayroll' => ['view', 'manage', 'export'],
        'DmsCredit' => ['view', 'update'],
    ];

    /** 读取当前发布的全部商户菜单，按菜单 ID 保留导航顺序。 */
    public function menuTree(): array
    {
        return TreeBuilder::make(Db::table(VueMenusDataBase::TABLE)
            ->where('application', 'merchant')->orderBy('id')->get()
            ->map(static fn (object $row): array => (array)$row)->all());
    }

    /** 菜单授权键取自稳定的路由名称，共用组件的入口也能独立开通。 */
    public function menuMark(string $name): string
    {
        return self::MENU_PREFIX . $name;
    }

    /** 菜单条目按配置顺序返回，操作按钮由有效的角色与套餐权限决定。 */
    public function menuListForPermissions(array $permissions, bool $afterSalesVisible = true): array
    {
        if ($permissions === []) {
            return [];
        }
        $catalog = (new VueMenuService())->permissionPayload($permissions);
        $actions = [];
        foreach ($catalog['actions'] as $action) {
            $actions[$action['pageAuthMark']][$action['actionAuthMark']] = [
                'title' => $action['title'],
                'authMark' => $action['actionAuthMark'],
            ];
        }

        $menus = [];
        $allowed = array_fill_keys($permissions, true);
        foreach ($this->menuTree() as $group) {
            $children = [];
            foreach ($group['children'] as $page) {
                if ($page['name'] === 'DmsAfterSales' && !$afterSalesVisible) {
                    continue;
                }
                $permission = $page['permission'];
                $availableActions = $actions[$permission] ?? [];
                if (isset(self::MENU_ACTIONS[$page['name']])) {
                    $availableActions = array_intersect_key($availableActions, array_fill_keys(self::MENU_ACTIONS[$page['name']], true));
                }
                $required = $page['required_actions'] === null ? [] : json_decode($page['required_actions'], true, flags: JSON_THROW_ON_ERROR);
                if (!isset($allowed['*']) && !isset($allowed[$this->menuMark($page['name'])])) {
                    continue;
                }
                if (!isset($allowed['*']) && !isset($allowed[$permission]) && !isset($allowed[$permission . '.view']) && $availableActions === []) {
                    continue;
                }
                if (array_diff($required, array_keys($availableActions))) {
                    continue;
                }
                $children[] = [
                    'path' => $page['path'],
                    'name' => $page['name'],
                    'component' => $page['component'],
                    'meta' => [
                        'title' => $page['title'],
                        'icon' => $page['icon'],
                        'authMark' => $permission,
                        'authList' => array_values($availableActions),
                        'dmsSection' => $page['path'],
                    ],
                ];
            }
            if ($children !== []) {
                $menus[] = [
                    'path' => $group['path'],
                    'name' => $group['name'],
                    'component' => $group['component'],
                    'redirect' => '/' . $group['path'] . '/' . $children[0]['path'],
                    'meta' => ['title' => $group['title'], 'icon' => $group['icon']],
                    'children' => $children,
                ];
            }
        }
        return $menus;
    }

    /** 登录后进入第一项已授权的业务页面。 */
    public function defaultRoute(array $permissions, bool $afterSalesVisible = true): string
    {
        return $this->menuListForPermissions($permissions, $afterSalesVisible)[0]['redirect'] ?? '/403';
    }
}
