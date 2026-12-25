<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\service\ExcelService;
use app\dealer\controller\api\DealerAccountController;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\repository\crm\CustomerRepository;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\CustomerCareService;
use app\merchant\service\crm\CustomerContactService;
use app\merchant\service\crm\CustomerCrudService;
use app\dealer\service\crm\DealerPricingService;
use app\merchant\service\crm\CustomerEngagementService;
use app\merchant\service\crm\CustomerFollowRecordService;
use app\merchant\service\crm\CustomerMoreActionImportExportService;
use app\merchant\service\crm\CustomerMoreActionService;
use app\merchant\service\crm\CustomerService;
use app\merchant\service\legacy\LegacyFieldConfigService;
use app\merchant\service\system\DataScopeService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;

final class CustomerController extends BaseController
{
    /** 客户查询与操作使用的商户权限。 */
    private const string PAGE_CUSTOMER_LIST = 'waimao.page.custom_list';

    /**
     * 获取客户列表页面结构。
     */
    public function meta(Request $request): Response
    {
        $formPayload = (new CustomerCrudService())->formPayload(0);
        $fieldMeta = (new LegacyFieldConfigService())->meta('custom_list');

        return $this->success([
            'title' => '客户列表',
            'dealerActivity' => CustomerRepository::dealerActivityAccess(),
            'searchFields' => [
                ['key' => 'keyword', 'label' => '关键词', 'type' => 'text'],
                ['key' => 'dealer_status', 'label' => '经销商状态', 'type' => 'select', 'options' => [
                    ['value' => 'NONE', 'label' => '待开通'],
                    ['value' => 'PENDING', 'label' => '待审核'],
                    ['value' => 'ACTIVE', 'label' => '已启用'],
                    ['value' => 'DISABLED', 'label' => '已停用'],
                ]],
                ['key' => 'follow_status_code', 'label' => '跟进进度', 'type' => 'select', 'options' => $formPayload['progress_options'] ?? []],
                ['key' => 'owner_user_id', 'label' => '所属人员', 'type' => 'select', 'options' => (new CustomerEngagementService())->ownerOptions()],
            ],
            'columns' => array_map(static fn (array $field): array => [
                'key' => (string)$field['field_key'],
                'label' => (string)$field['field_label_zh'],
                'width' => (int)$field['width'],
            ], $fieldMeta['list_fields'] ?? []),
            'formFields' => [
                ['key' => 'category_id', 'label' => '客户类型', 'type' => 'select', 'options' => $formPayload['category_options'] ?? []],
                ['key' => 'name_zh', 'label' => '客户名称', 'type' => 'text', 'required' => true],
                ['key' => 'contact_name', 'label' => '联系人', 'type' => 'text'],
                ['key' => 'country_code', 'label' => '国家', 'type' => 'select', 'options' => $formPayload['country_options'] ?? []],
                ['key' => 'source_code', 'label' => '客户来源', 'type' => 'select', 'options' => $formPayload['source_options'] ?? []],
                ['key' => 'follow_status_code', 'label' => '跟进进度', 'type' => 'select', 'options' => $formPayload['progress_options'] ?? []],
                ['key' => 'dealer_status', 'label' => '经销商状态', 'type' => 'select', 'options' => [
                    ['value' => 'NONE', 'label' => '普通客户'],
                    ['value' => 'PENDING', 'label' => '待审核'],
                    ['value' => 'ACTIVE', 'label' => '已启用'],
                    ['value' => 'DISABLED', 'label' => '已停用'],
                ]],
                ['key' => 'dealer_price_level_id', 'label' => '经销商等级', 'type' => 'select', 'options' => (new DealerPricingService())->levelOptions()],
                ...((CurrentUserContext::canAny([DealerAccountController::PAGE . '.update'])) ? [
                    ['key' => 'dealer_sales_region', 'label' => '授权销售区域代码', 'type' => 'text'],
                ] : []),
                ['key' => 'phone', 'label' => '电话', 'type' => 'text'],
                ['key' => 'whatsapp', 'label' => 'WhatsApp', 'type' => 'text'],
                ['key' => 'email', 'label' => '邮箱', 'type' => 'text'],
                ['key' => 'website', 'label' => '网站', 'type' => 'text'],
                ['key' => 'folder_path', 'label' => '文件夹', 'type' => 'text'],
                ['key' => 'address', 'label' => '地址', 'type' => 'textarea'],
                ['key' => 'remark', 'label' => '备注', 'type' => 'textarea'],
            ],
            'formDefaults' => $formPayload['detail'] ?? [],
            'followMethodOptions' => (new CustomerEngagementService())->followMethodOptions(),
            'progressOptions' => $formPayload['progress_options'] ?? [],
        ]);
    }

    /**
     * 获取客户列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $isPublicPool = in_array(
            strtolower(trim((string)$request->input('public_pool', '0'))),
            ['1', 'true', 'yes', 'on'],
            true
        );
        $filters = $this->customerFilterPayload($request);
        $filters['dealer_view'] = $filters['dealer_view'] && !$isPublicPool
            && CurrentUserContext::canAny([self::PAGE_CUSTOMER_LIST . '.view']);
        $result = (new CustomerService())->list($pageQuery, $isPublicPool, CurrentUserContext::userId(), $filters);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 检查疑似重复客户。
     */
    public function duplicateCheck(Request $request): Response
    {
        $fuzzy = in_array(
            strtolower(trim((string)$request->input('fuzzy', '0'))),
            ['1', 'true', 'yes', 'on'],
            true
        );
        $result = (new CustomerService())->duplicateCheck([
            'name' => trim((string)$request->input('name', '')),
            'contact' => trim((string)$request->input('contact', '')),
            'email' => trim((string)$request->input('email', '')),
            'phone' => trim((string)$request->input('phone', '')),
            'whatsapp' => trim((string)$request->input('whatsapp', '')),
        ], $fuzzy, CurrentUserContext::userId());
        $items = $result['items'];

        return $this->success([
            'items' => $items,
            'duplicated' => $items !== [],
            'message' => $result['message'],
        ]);
    }

    /**
     * 获取客户详情表单数据。
     */
    public function detail(Request $request): Response
    {
        return $this->success(['detail' => (new CustomerCrudService())->detail(
            (int)$request->input('id', 0),
            CurrentUserContext::userId()
        )]);
    }

    /** 获取客户主档及跟踪、联系人、报价和订单关联信息。 */
    public function overview(Request $request): Response
    {
        return $this->success((new CustomerService())->overview(
            (int)$request->input('id', 0),
            CurrentUserContext::userId()
        ));
    }

    /**
     * 获取客户跟进记录。
     */
    public function followLogs(Request $request): Response
    {
        return $this->success(['items' => (new CustomerEngagementService())->followLogRows(
            (int)$request->input('id', 0),
            CurrentUserContext::userId()
        )]);
    }

    public function care(Request $request): Response
    {
        return $this->success((new CustomerCareService())->report(
            (int)$request->input('days', 30),
            (int)$request->input('owner_id', 0),
            trim((string)$request->input('keyword', '')),
            (int)$request->input('page', 1),
            (string)$request->input('focus', 'all')
        ));
    }

    public function saveCare(Request $request): Response
    {
        $input = $request->post();
        (new CustomerCareService())->record($input);
        return $this->success([], trim($input['next_date'] ?? '') === '' ? '已记录跟进' : '已记录跟进并安排下次维护');
    }

    public function followRecordMeta(Request $request): Response
    {
        return $this->success([
            'title' => '客户跟踪记录',
            'followMethodOptions' => (new CustomerFollowRecordService())->followMethodOptions(),
        ]);
    }

    public function followRecords(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new CustomerFollowRecordService())->page(
            $pageQuery,
            $this->followRecordFilters($request),
            CurrentUserContext::userId()
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    public function followRecordDetail(Request $request): Response
    {
        return $this->success([
            'detail' => (new CustomerFollowRecordService())->detail(
                (int)$request->input('id', 0),
                CurrentUserContext::userId()
            ),
        ]);
    }

    public function updateFollowRecord(Request $request): Response
    {
        return $this->success([
            'detail' => (new CustomerFollowRecordService())->update([
                'id' => (int)$request->input('id', 0),
                'follow_method_code' => trim((string)$request->input('follow_method_code', '')),
                'follow_at' => trim((string)$request->input('follow_at', '')),
                'content' => trim((string)$request->input('content', '')),
            ], CurrentUserContext::userId()),
        ], '跟踪记录已保存');
    }

    public function deleteFollowRecords(Request $request): Response
    {
        return $this->success([
            'deleted_count' => (new CustomerFollowRecordService())->delete(
                $this->parseIds($request->input('ids', [])),
                CurrentUserContext::userId()
            ),
        ], '跟踪记录已删除');
    }

    public function exportAllFollowRecords(Request $request): Response
    {
        return $this->followRecordCsvResponse((new CustomerFollowRecordService())->exportRows(
            $this->followRecordFilters($request),
            CurrentUserContext::userId()
        ));
    }

    public function exportSelectedFollowRecords(Request $request): Response
    {
        return $this->followRecordCsvResponse((new CustomerFollowRecordService())->exportRows(
            [],
            CurrentUserContext::userId(),
            $this->parseIds($request->input('ids', []))
        ));
    }

    /**
     * 获取客户联系人列表。
     */
    public function contacts(Request $request): Response
    {
        $customerId = (int)$request->input('customer_id', $request->input('custom_id', 0));
        return $this->success((new CustomerContactService())->list($customerId, CurrentUserContext::userId()));
    }

    /**
     * 获取客户联系人详情。
     */
    public function contactDetail(Request $request): Response
    {
        $customerId = (int)$request->input('customer_id', $request->input('custom_id', 0));

        return $this->success(['detail' => (new CustomerContactService())->detail(
            $customerId,
            (int)$request->input('id', 0),
            CurrentUserContext::userId()
        )]);
    }

    /**
     * 获取客户类型管理页面结构。
     */
    public function typeMeta(Request $request): Response
    {
        return $this->success([
            'title' => '客户类型管理',
            'searchFields' => [
                ['key' => 'name', 'label' => '分类名称', 'type' => 'text'],
            ],
            'columns' => [
                ['key' => 'id', 'label' => '编号'],
                ['key' => 'name', 'label' => '分类名称'],
                ['key' => 'parent_name', 'label' => '上级分类'],
                ['key' => 'sort', 'label' => '排序'],
                ['key' => 'updated_at', 'label' => '更新时间'],
            ],
            'formFields' => [
                ['key' => 'parent_id', 'label' => '上级分类', 'type' => 'select', 'options' => (new CustomerService())->customerTypeOptions()],
                ['key' => 'name', 'label' => '分类名称', 'type' => 'text', 'required' => true],
                ['key' => 'sort', 'label' => '排序', 'type' => 'number'],
            ],
        ]);
    }

    public function fieldConfigs(Request $request): Response
    {
        return $this->success((new LegacyFieldConfigService())->pagePayload('custom_list'));
    }

    public function saveFieldConfig(Request $request): Response
    {
        $service = new LegacyFieldConfigService();
        $id = (int)$request->input('id', 0);
        $field = trim((string)$request->input('field', ''));
        if ($field === 'width') {
            $service->updateWidth($id, (int)$request->input('value', 0));
        } elseif (in_array($field, ['enabled', 'list_visible', 'search_visible'], true)) {
            $service->updateToggle($id, $field, (int)$request->input('value', 0) === 1);
        } else {
            throw new BusinessException('不支持的字段配置');
        }
        return $this->success($service->pagePayload('custom_list'), '字段配置已保存');
    }

    public function moveFieldConfig(Request $request): Response
    {
        $service = new LegacyFieldConfigService();
        $service->move((int)$request->input('id', 0), trim((string)$request->input('direction', '')));
        return $this->success($service->pagePayload('custom_list'), '字段顺序已更新');
    }

    /**
     * 获取客户类型列表。
     */
    public function types(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new CustomerService())->customerTypePage($pageQuery, [
            'name' => (string)$request->input('name', ''),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存客户类型。
     */
    public function saveType(Request $request): Response
    {
        (new CustomerService())->customerTypeSave([
            'id' => (int)$request->input('id', 0),
            'parent_id' => (int)$request->input('parent_id', 0),
            'name' => trim((string)$request->input('name', '')),
            'sort' => (int)$request->input('sort', 0),
        ]);

        return $this->success([], '客户类型已保存');
    }

    /**
     * 删除客户类型。
     */
    public function deleteType(Request $request): Response
    {
        $ok = (new CustomerService())->customerTypeDelete((string)$request->input('ids', ''));
        if (!$ok) {
            throw new BusinessException('客户类型存在下级分类或仍被客户使用，不能删除');
        }

        return $this->success(['deleted' => true], '客户类型已删除');
    }

    /**
     * 保存客户主档。
     */
    public function save(Request $request): Response
    {
        $id = (new CustomerCrudService())->save([
            'id' => (int)$request->input('id', 0),
            'category_id' => (int)$request->input('category_id', 0),
            'name_zh' => trim((string)$request->input('name_zh', '')),
            'contact_name' => trim((string)$request->input('contact_name', '')),
            'country_code' => trim((string)$request->input('country_code', '')),
            'source_code' => trim((string)$request->input('source_code', '')),
            'follow_status_code' => trim((string)$request->input('follow_status_code', '')),
            'dealer_status' => trim((string)$request->input('dealer_status', 'NONE')),
            'dealer_price_level_id' => (int)$request->input('dealer_price_level_id', 0),
            'dealer_sales_region' => $request->input('dealer_sales_region'),
            'phone' => trim((string)$request->input('phone', '')),
            'whatsapp' => trim((string)$request->input('whatsapp', '')),
            'email' => trim((string)$request->input('email', '')),
            'website' => trim((string)$request->input('website', '')),
            'folder_path' => trim((string)$request->input('folder_path', '')),
            'address' => trim((string)$request->input('address', '')),
            'remark' => trim((string)$request->input('remark', '')),
        ], CurrentUserContext::userId());

        return $this->success(['id' => $id], '客户已保存');
    }

    /**
     * 保存客户联系人。
     */
    public function saveContact(Request $request): Response
    {
        (new CustomerContactService())->save(
            (int)$request->input('customer_id', $request->input('custom_id', 0)),
            (int)$request->input('id', 0),
            [
                'name' => trim((string)$request->input('name', '')),
                'position' => trim((string)$request->input('position', '')),
                'email' => trim((string)$request->input('email', '')),
                'phone' => trim((string)$request->input('phone', '')),
                'remark' => trim((string)$request->input('remark', '')),
            ],
            CurrentUserContext::userId()
        );

        return $this->success([], '联系人已保存');
    }

    /**
     * 删除客户主档。
     */
    public function delete(Request $request): Response
    {
        (new CustomerCrudService())->delete((string)$request->input('ids', ''), CurrentUserContext::userId());
        return $this->success([], '客户已删除');
    }

    /**
     * 删除客户联系人。
     */
    public function deleteContact(Request $request): Response
    {
        $count = (new CustomerContactService())->delete(
            (int)$request->input('customer_id', $request->input('custom_id', 0)),
            $this->parseIds($request->input('ids', [])),
            CurrentUserContext::userId()
        );

        return $this->success(['deleted_count' => $count], '联系人已删除');
    }

    /** 导入客户 CSV 文件。 */
    public function importTemplate(Request $request): Response
    {
        $mode = trim((string)$request->input('mode', 'upsert'));
        $template = CustomerMoreActionImportExportService::importTemplate($mode);

        return response((string)$template['content'])->withHeaders([
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . rawurlencode((string)$template['file_name'])
                . '"; filename*=UTF-8\'\'' . rawurlencode((string)$template['file_name']),
        ]);
    }

    /** 导入客户 xls/csv 文件。 */
    public function import(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile) {
            throw new BusinessException('请上传 xls/csv 文件');
        }

        return $this->success(CustomerMoreActionImportExportService::importCustomers(
            $file,
            CurrentUserContext::userId(),
            trim((string)$request->input('mode', 'upsert')),
            trim((string)$request->input('ids', ''))
        ), '客户导入成功');
    }

    /** 导出当前页客户。 */
    public function exportCurrent(Request $request): Response
    {
        return $this->success(CustomerMoreActionImportExportService::exportCurrent(
            PaginationDTO::fromArray($request->all(), 50),
            $this->customerFilterPayload($request),
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), self::PAGE_CUSTOMER_LIST)
        ), '客户导出成功');
    }

    /** 导出选中客户。 */
    public function exportSelected(Request $request): Response
    {
        return $this->success(CustomerMoreActionImportExportService::exportSelected(
            trim((string)$request->input('ids', '')),
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), self::PAGE_CUSTOMER_LIST)
        ), '客户导出成功');
    }

    /** 导出全部筛选客户。 */
    public function exportAll(Request $request): Response
    {
        $filters = $this->customerFilterPayload($request);
        $scope = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), self::PAGE_CUSTOMER_LIST);
        if ($filters['dealer_view']) {
            if (!CurrentUserContext::canAny([self::PAGE_CUSTOMER_LIST . '.view'])) {
                throw new BusinessException('无权查看经销商列表', 403);
            }
            $rows = (new CustomerRepository())->exportRows($filters, null, $scope);
            return CustomerMoreActionImportExportService::downloadDealers($rows, CustomerRepository::dealerActivityAccess());
        }
        return $this->success(CustomerMoreActionImportExportService::exportAll(
            $filters,
            $scope
        ), '客户导出成功');
    }

    /** 领取公海客户。 */
    public function claim(Request $request): Response
    {
        $ids = $this->parseIds($request->input('ids', []));
        $count = (new CustomerService())->batchClaimFromPool($ids, CurrentUserContext::userId());

        return $this->success(['claimed_count' => $count], '领取成功');
    }

    /**
     * 新增客户跟进记录。
     */
    public function saveFollow(Request $request): Response
    {
        (new CustomerEngagementService())->addFollowLog([
            'customer_id' => (int)$request->input('customer_id', 0),
            'follow_method_code' => trim((string)$request->input('follow_method_code', '')),
            'follow_at' => trim((string)$request->input('follow_at', '')),
            'content' => trim((string)$request->input('content', '')),
        ], CurrentUserContext::userId());

        return $this->success([], '跟进已记录');
    }

    /**
     * 新增客户提醒。
     */
    public function saveReminder(Request $request): Response
    {
        (new CustomerEngagementService())->addReminder([
            'customer_id' => (int)$request->input('customer_id', 0),
            'remind_at' => trim((string)$request->input('remind_at', '')),
            'content' => trim((string)$request->input('content', '')),
        ], CurrentUserContext::userId());

        return $this->success([], '提醒已保存');
    }

    /** 批量新增客户跟踪记录。 */
    public function batchFollow(Request $request): Response
    {
        $count = (new CustomerMoreActionService())->batchAddFollow(
            (string)$request->input('ids', ''),
            [
                'follow_method_code' => trim((string)$request->input('follow_method_code', '')),
                'follow_at' => trim((string)$request->input('follow_at', '')),
                'content' => trim((string)$request->input('content', '')),
            ],
            CurrentUserContext::userId()
        );

        return $this->success(['updated_count' => $count], '客户跟踪已批量添加');
    }

    /**
     * 批量修改客户跟进进度。
     */
    public function batchProgress(Request $request): Response
    {
        $count = (new CustomerMoreActionService())->batchUpdateProgress(
            (string)$request->input('ids', ''),
            trim((string)$request->input('follow_status_code', '')),
            CurrentUserContext::userId()
        );

        return $this->success(['updated_count' => $count], '客户进度已更新');
    }

    /**
     * 批量修改客户类型。
     */
    public function batchType(Request $request): Response
    {
        $count = (new CustomerMoreActionService())->batchUpdateType(
            (string)$request->input('ids', ''),
            (int)$request->input('category_id', 0),
            CurrentUserContext::userId()
        );

        return $this->success(['updated_count' => $count], '客户类型已更新');
    }

    /**
     * 批量修改客户来源。
     */
    public function batchSource(Request $request): Response
    {
        $count = (new CustomerMoreActionService())->batchUpdateSource(
            (string)$request->input('ids', ''),
            trim((string)$request->input('source_code', '')),
            CurrentUserContext::userId()
        );

        return $this->success(['updated_count' => $count], '客户来源已更新');
    }

    /**
     * 批量修改客户负责人。
     */
    public function batchOwner(Request $request): Response
    {
        $count = (new CustomerMoreActionService())->batchAssignOwner(
            (string)$request->input('ids', ''),
            (int)$request->input('owner_user_id', 0),
            trim((string)$request->input('reason', '')),
            CurrentUserContext::userId(),
            (int)$request->input('previous_owner_id', 0),
            $request->input('follow_orders') === true
        );

        return $this->success(['updated_count' => $count], '客户负责人已更新');
    }

    /**
     * 批量修改客户内容字段。
     */
    public function batchContent(Request $request): Response
    {
        $count = (new CustomerMoreActionService())->batchUpdateContent(
            (string)$request->input('ids', ''),
            trim((string)$request->input('field', '')),
            trim((string)$request->input('mode', 'replace')),
            trim((string)$request->input('content', '')),
            CurrentUserContext::userId()
        );

        return $this->success(['updated_count' => $count], '客户内容已更新');
    }

    /**
     * 批量移入客户公海。
     */
    public function moveToPublicPool(Request $request): Response
    {
        $count = (new CustomerMoreActionService())->moveToPublicPool(
            (string)$request->input('ids', ''),
            CurrentUserContext::userId()
        );

        return $this->success(['updated_count' => $count], '客户已移入公海');
    }

    /** 经销商列表和导出共用筛选字段。 */
    private function customerFilterPayload(Request $request): array
    {
        return [
            'keyword' => trim((string)$request->input('keyword', '')),
            'dealer_status' => trim((string)$request->input('dealer_status', '')),
            'dealer_price_level_id' => trim((string)$request->input('dealer_price_level_id', '')),
            'dealer_view' => $request->input('dealer_view') === '1',
            'dealer_focus' => trim((string)$request->input('dealer_focus', '')),
            'follow_status_code' => trim((string)$request->input('follow_status_code', '')),
            'owner_user_id' => trim((string)$request->input('owner_user_id', '')),
            'type_id' => trim((string)$request->input('type_id', '')),
            'name' => trim((string)$request->input('name', '')),
            'email' => trim((string)$request->input('email', '')),
            'tel' => trim((string)$request->input('tel', '')),
            'country' => trim((string)$request->input('country', '')),
            'owner_name' => trim((string)$request->input('owner_name', '')),
            'customer_no' => trim((string)$request->input('customer_no', '')),
            'contact' => trim((string)$request->input('contact', '')),
            'phone' => trim((string)$request->input('phone', '')),
            'address' => trim((string)$request->input('address', '')),
            'source_code' => trim((string)$request->input('source_code', '')),
            'country_code' => trim((string)$request->input('country_code', '')),
            'whatsapp' => trim((string)$request->input('whatsapp', '')),
            'remark' => trim((string)$request->input('remark', '')),
            'created_start' => trim((string)$request->input('created_start', '')),
            'created_end' => trim((string)$request->input('created_end', '')),
            'newgenzongtime' => trim((string)$request->input('newgenzongtime', '')),
            'public_pool' => trim((string)$request->input('public_pool', '')),
        ];
    }

    private function followRecordFilters(Request $request): array
    {
        return [
            'customer_no' => trim((string)$request->input('customer_no', '')),
            'customer_name' => trim((string)$request->input('customer_name', '')),
            'follow_method_code' => trim((string)$request->input('follow_method_code', '')),
        ];
    }

    /** 输出客户跟进表的业务列。 */
    private function followRecordCsvResponse(array $rows): Response
    {
        $lines = array_map(static fn (array $row): array => [
            (string)($row['customer_no'] ?? ''),
            (string)($row['customer_name'] ?? ''),
            (string)($row['follow_method_name'] ?? ''),
            (string)($row['follow_at'] ?? ''),
            (string)($row['content'] ?? ''),
            (string)($row['created_by_name'] ?? ''),
            (string)($row['created_at'] ?? ''),
        ], $rows);

        return ExcelService::download(
            'customer-follow-records-' . date('YmdHis') . '.csv',
            ['客户编号', '客户名称', '跟踪方式', '实际跟踪日期', '跟踪详情', '创建人', '创建时间'],
            $lines
        );
    }
}
