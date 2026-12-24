<?php

declare(strict_types=1);

namespace app\dealer\controller\api;

use app\dealer\middleware\DealerTokenAuthMiddleware;
use app\dealer\service\crm\DealerPricingService;
use app\dealer\service\sales\DealerCartImportService;
use app\dealer\service\sales\DealerFulfillmentService;
use app\dealer\service\sales\DealerOrderService;
use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\controller\api\BaseController;
use app\merchant\model\SalesStore;
use app\validate\BaseValidate;
use Illuminate\Database\Query\Builder;
use stdClass;
use support\Context;
use support\Db;
use Webman\Http\Request;
use Webman\Http\Response;

/** 经销商在当前渠道管理采购清单，并按当前价格核对加购。 */
final class DealerPurchaseListController extends BaseController
{
    /** 查询本人清单，或读取指定清单和当前可订商品。 */
    public function index(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $storeId = (int)$request->get('store_id', -1);
        $channel = (new DealerOrderService())->channel($account, $storeId, 'order');
        $lists = $this->lists($account, $storeId);
        if (($id = (int)$request->get('id', 0)) > 0) {
            $list = $lists->where('id', $id)->first(['id', 'name', 'kind', 'planned_date', 'items']);
            if ($list === null) {
                throw new BusinessException('采购清单不存在或无权查看', 404);
            }
            $counts = json_decode($list->items, true, flags: JSON_THROW_ON_ERROR);
            if ($request->get('preview') === '1') {
                $import = new DealerCartImportService();
                $review = $import->quote($account, $channel, $counts, $import->cart($account, $storeId, false));
                $errors = [];
                foreach ($review['errors'] as $key => $reason) {
                    $parts = explode(':', (string)$key, 2);
                    $errors[] = ['product_id' => (int)$parts[0], 'unit_code' => $parts[1] ?? null, 'message' => $reason];
                }
                $required = [];
                foreach ($review['items'] as $item) {
                    $productId = $item['product_id'];
                    $required[$productId] = ($required[$productId] ?? 0) + $item['merged_quantity'] * $item['unit_factor'];
                }
                $shortages = (new DealerFulfillmentService())->stockShortages(
                    $account->tenant_id, $channel['mode'] === SalesStore::INDEPENDENT ? $storeId : 0,
                    $required
                );
                return $this->success(['items' => $review['items'], 'errors' => $errors, 'shortages' => $shortages,
                    'preview_key' => $errors === [] ? $review['preview_key'] : null]);
            }
            $lines = (new DealerOrderService())->orderLines($counts);
            $products = (new DealerPricingService())->pricedProducts($account->tenant_id, $account->customer_id, $channel)
                ->whereIn('p.id', array_column($lines, 'product_id'))->get()->keyBy('id');
            $list->items = [];
            foreach ($lines as $line) {
                $product = $products->get($line['product_id']);
                $list->items[] = $line + ['product' => $product?->only(['name_zh', 'sku_no', 'product_no', 'unit_code'])];
            }
            return $this->success((array)$list);
        }
        $page = PaginationDTO::fromArray($request->all());
        $keyword = trim((string)$request->get('keyword', ''));
        $kind = (string)$request->get('kind', '');
        $lists->when($keyword !== '', static fn (Builder $query) => $query->where('name', 'like', '%' . $keyword . '%'))
            ->when($kind !== '', static fn (Builder $query) => $query->where('kind', $kind));
        $total = (clone $lists)->count();
        $rows = $lists->orderByDesc('id')->offset($page->offset())->limit($page->limit)
            ->get(['id', 'name', 'kind', 'planned_date', 'updated_at', 'items'])
            ->map(static function ($list): array {
                $list->item_count = count(json_decode($list->items, true, flags: JSON_THROW_ON_ERROR));
                unset($list->items);
                return (array)$list;
            })->all();
        return $this->paginated($rows, $total, $page);
    }

    /** 保存计划数量或删除清单，购物车和订单由各自入口变更。 */
    public function save(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $storeId = (int)$request->post('store_id', -1);
        $orders = new DealerOrderService();
        $channel = $orders->channel($account, $storeId, 'order');
        $lists = $this->lists($account, $storeId);
        $id = (int)$request->post('id', 0);
        if ($request->post('action') === 'delete') {
            if ($lists->where('id', $id)->delete() !== 1) {
                throw new BusinessException('采购清单不存在或无权删除', 404);
            }
            return $this->success([], '采购清单已删除');
        }
        $form = BaseValidate::make($request->post(), [
            'name' => 'required|string|max:80',
            'kind' => 'required|in:REGULAR,PLANNED,BACKORDER',
            'planned_date' => 'nullable|date_format:Y-m-d',
            'items' => 'required|array|min:1|max:100',
        ], [
            'name.*' => '请填写 80 字以内的清单名称',
            'kind.*' => '请选择有效的清单类型',
            'planned_date.*' => '请选择有效的计划日期',
            'items.*' => '请添加 1 至 100 种商品',
        ])->goCheck();
        $items = $orders->quantities($form['items'], byUnit: true);
        $review = (new DealerCartImportService())->quote($account, $channel, $items, [], true);
        if ($review['errors'] !== []) {
            throw new BusinessException(reset($review['errors']), 409);
        }
        $data = ['name' => trim($form['name']), 'kind' => $form['kind'], 'planned_date' => $form['planned_date'] ?? null,
            'items' => json_encode((object)$items, JSON_THROW_ON_ERROR), 'updated_at' => date('Y-m-d H:i:s')];
        if ($id > 0) {
            $list = $lists->where('id', $id);
            if (!$list->update($data) && !$list->exists()) {
                throw new BusinessException('采购清单不存在或无权修改', 404);
            }
        } else {
            $id = (int)$lists->insertGetId($data + ['tenant_id' => $account->tenant_id, 'dealer_user_id' => $account->id,
                'store_id' => $storeId, 'created_at' => $data['updated_at']]);
        }
        return $this->success(['id' => $id], '采购清单已保存');
    }

    /** 清单由主账号或子账号各自持有，渠道切换后独立查询。 */
    public function lists(stdClass $account, int $storeId): Builder
    {
        return Db::table('dealer_purchase_lists')->where(['tenant_id' => $account->tenant_id, 'dealer_user_id' => $account->id,
            'store_id' => $storeId]);
    }
}
