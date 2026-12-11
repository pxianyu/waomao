<?php

declare(strict_types=1);

namespace app\platform\service;

use app\common\TreeBuilder;
use app\database\tables\VueMenusDataBase;
use support\Db;

/** 从已同步的菜单表读取超管动态路由。 */
final class PlatformMenuService
{
    /** 返回当前超管可访问的菜单，首个可见页面作为分组落点。 */
    public function menuList(array $permissions): array
    {
        $rows = Db::table(VueMenusDataBase::TABLE)->where('application', 'platform')->orderBy('id')->get()
            ->map(static fn (object $row): array => (array)$row)->all();
        $result = [];
        foreach (TreeBuilder::make($rows) as $group) {
            $children = [];
            foreach ($group['children'] as $page) {
                if (!in_array('*', $permissions, true) && !in_array($page['permission'], $permissions, true)) {
                    continue;
                }
                $children[] = [
                    'id' => $page['id'], 'path' => $page['path'], 'name' => $page['name'], 'component' => $page['component'],
                    'meta' => ['title' => $page['title'], 'icon' => $page['icon'], 'permission' => $page['permission']],
                ];
            }
            if ($children !== []) {
                $result[] = [
                    'id' => $group['id'], 'path' => $group['path'], 'name' => $group['name'], 'component' => $group['component'],
                    'redirect' => '/' . $group['path'] . '/' . $children[0]['path'],
                    'meta' => ['title' => $group['title'], 'icon' => $group['icon']],
                    'children' => $children,
                ];
            }
        }
        return $result;
    }
}
