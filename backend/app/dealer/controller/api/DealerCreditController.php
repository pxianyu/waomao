<?php

declare(strict_types=1);

namespace app\dealer\controller\api;

use app\dealer\service\finance\DealerCreditService;
use app\dealer\validate\DealerCreditValidate;
use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\controller\api\BaseController;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\model\SalesOrder;
use support\Db;
use Webman\Http\Request;
use Webman\Http\Response;

/** 管理商户侧经销商账期额度和逾期策略。 */
final class DealerCreditController extends BaseController
{
    /** 读取授信页面可见渠道。 */
    public function channels(): Response
    {
        if (!CurrentUserContext::canAny(['waimao.page.dealer_credit.view'])) {
            throw new BusinessException('无权查看客户授信', 403);
        }
        return $this->success(['items' => (new DealerCreditService())->channels()]);
    }

    /** 按当前渠道分页读取客户额度和账款占用。 */
    public function index(Request $request): Response
    {
        if (!CurrentUserContext::canAny(['waimao.page.dealer_credit.view'])) {
            throw new BusinessException('无权查看客户授信', 403);
        }
        return $this->success((new DealerCreditService())->page(
            (int)$request->get('store_id', -1), PaginationDTO::fromArray($request->all()), trim((string)$request->get('keyword', ''))
        ));
    }

    /** 保存授信政策并记录商户操作审计。 */
    public function save(Request $request): Response
    {
        if (!CurrentUserContext::canAny(['waimao.page.dealer_credit.update'])) {
            throw new BusinessException('无权修改客户授信', 403);
        }
        $form = DealerCreditValidate::make($request->post())->goCheck('save');
        $service = new DealerCreditService();
        $policy = Db::transaction(function () use ($service, $form, $request): object {
            $policy = $service->save(
                (int)$form['store_id'], (int)$form['customer_id'], (bool)$form['enabled'],
                (string)$form['credit_limit'], (int)$form['payment_terms_days'], (bool)$form['block_overdue']
            );
            Db::table('operation_logs')->insert([
                'user_id' => CurrentUserContext::userId(), 'username' => CurrentUserContext::userLabel(),
                'module' => 'dealer_credit', 'action_code' => 'save', 'target_type' => 'dealer_credit_policy',
                'target_id' => (int)$policy->id, 'request_ip' => $request->getRealIp(false),
                'request_payload' => json_encode($form, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'result' => 'SUCCESS', 'created_at' => SalesOrder::nowString(),
            ]);
            return $policy;
        });
        return $this->success(['id' => (int)$policy->id], '授信政策已保存');
    }
}
