<?php

declare(strict_types=1);

namespace app\dealer\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\controller\api\BaseController;
use app\merchant\model\Product;
use app\merchant\model\SalesStore;
use app\merchant\service\auth\CurrentUserContext;
use app\service\Money;
use app\validate\BaseValidate;
use support\Db;
use Webman\Http\Request;
use Webman\Http\Response;

/** 维护当前商户的订货优惠。 */
final class DealerPromotionController extends BaseController
{
    /** 返回活动和可配置的等级、供货渠道。 */
    public function index(Request $request): Response
    {
        $tenantId = CurrentUserContext::tenantId();
        if ($request->get('gift_keyword') !== null) {
            $keyword = '%' . trim((string)$request->get('gift_keyword')) . '%';
            $products = Product::applySystemHiddenFilter(Product::query()->where(['tenant_id' => $tenantId, 'status' => 1]))
                ->whereNull('deleted_at')->where(static fn ($query) => $query->where('name_zh', 'like', $keyword)
                    ->orWhere('sku_no', 'like', $keyword))->orderBy('name_zh')->limit(30);
            return $this->success(['products' => $products->get(['id', 'name_zh', 'sku_no', 'unit_code'])]);
        }
        $page = PaginationDTO::fromArray($request->get());
        $query = Db::table('dealer_promotions')->where('dealer_promotions.tenant_id', $tenantId);
        $keyword = trim((string)$request->get('keyword'));
        if ($keyword !== '') {
            $query->where('dealer_promotions.name', 'like', '%' . $keyword . '%');
        }

        return $this->success([
            'records' => (clone $query)->leftJoin('products as gift', static function ($join): void {
                $join->on('gift.id', '=', 'dealer_promotions.gift_product_id')->on('gift.tenant_id', '=', 'dealer_promotions.tenant_id');
            })->orderByDesc('dealer_promotions.id')->offset($page->offset())->limit($page->limit)
                ->get(['dealer_promotions.*', 'gift.name_zh as gift_name', 'gift.unit_code as gift_unit'])->all(),
            'total' => $query->count(),
            'stores' => Db::table('sales_stores')->where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name', 'mode', 'enabled'])->all(),
            'levels' => Db::table('dealer_price_levels')->where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'store_id', 'name', 'status'])->all(),
        ]);
    }

    /** 验证渠道和等级归属后新增或修改活动。 */
    public function save(Request $request): Response
    {
        $decimal = 'regex:/^\d{1,14}(?:\.\d{1,4})?$/D';
        $form = BaseValidate::make($request->post(), [
            'id' => 'nullable|integer|min:1',
            'name' => 'required|string|max:120',
            'store_id' => 'nullable|integer|min:0',
            'level_id' => 'nullable|integer|min:1',
            'minimum_amount' => ['required', $decimal, 'numeric', 'gt:0'],
            'discount_amount' => ['nullable', $decimal, 'numeric'],
            'gift_product_id' => 'nullable|integer|min:1',
            'gift_quantity' => 'required_with:gift_product_id|nullable|integer|min:1|max:999999',
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'enabled' => 'required|boolean',
        ], ['*' => '请核对活动名称、范围、门槛、优惠金额和起止日期'])->goCheck();
        $tenantId = CurrentUserContext::tenantId();
        $storeId = isset($form['store_id']) ? (int)$form['store_id'] : null;
        $levelId = isset($form['level_id']) ? (int)$form['level_id'] : null;
        $store = $storeId > 0
            ? Db::table('sales_stores')->where(['tenant_id' => $tenantId, 'id' => $storeId])->first(['mode'])
            : null;
        if ($storeId > 0 && $store === null) {
            throw new BusinessException('供货渠道不存在', 422);
        }
        if ($levelId !== null) {
            $level = Db::table('dealer_price_levels')->where(['tenant_id' => $tenantId, 'id' => $levelId])->first(['store_id']);
            $levelStoreId = $store?->mode === SalesStore::INDEPENDENT ? $storeId : 0;
            if ($level === null || ($storeId !== null && (int)$level->store_id !== $levelStoreId)) {
                throw new BusinessException('所选等级不属于该供货渠道', 422);
            }
        }
        $giftId = $form['gift_product_id'] ?? null;
        if ($giftId === null) {
            $discount = $form['discount_amount'] ?? '0';
            if (!Money::gt($discount, '0') || Money::cmp($discount, $form['minimum_amount']) >= 0) {
                throw new BusinessException('减免金额必须大于零且小于订货门槛', 422);
            }
        } else {
            $gift = Product::applySystemHiddenFilter(Product::query()->where(['tenant_id' => $tenantId, 'status' => 1]))
                ->whereNull('deleted_at')->whereKey($giftId);
            if (!$gift->exists()) {
                throw new BusinessException('请选择有效的在售赠品', 422);
            }
            $discount = '0';
        }

        $id = (int)($form['id'] ?? 0);
        unset($form['id']);
        $form['store_id'] = $storeId;
        $form['level_id'] = $levelId;
        $form['gift_product_id'] = $giftId;
        $form['gift_quantity'] = $giftId === null ? 0 : $form['gift_quantity'];
        $form['discount_amount'] = $discount;
        $table = Db::table('dealer_promotions')->where('tenant_id', $tenantId);
        if ($id === 0) {
            $id = (int)$table->insertGetId($form + ['tenant_id' => $tenantId]);
        } else {
            $activity = $table->where('id', $id);
            if (!$activity->exists()) {
                throw new BusinessException('活动不存在', 404);
            }
            $activity->update($form);
        }
        return $this->success(['id' => $id], '活动已保存');
    }
}
