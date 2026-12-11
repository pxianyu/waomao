<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\merchant\service\product\ProductCatalogTemplateService;
use app\validate\BaseValidate;
use Webman\Http\Request;
use Webman\Http\Response;

/** 商品目录模板的查询与维护。 */
final class ProductCatalogTemplateController extends BaseController
{
    /** 返回符合名称或抬头的模板。 */
    public function index(Request $request): Response
    {
        return $this->success(['items' => (new ProductCatalogTemplateService())->list(trim((string)$request->get('keyword')))]);
    }

    /** 保存并按内容维护模板版本。 */
    public function save(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), [
            'id' => 'nullable|integer|min:0',
            'name' => 'required|string|max:120',
            'company' => 'required|string|max:180',
            'layout' => 'required|in:CARD,LIST,ALBUM',
            'show_image' => 'required|boolean',
            'enabled' => 'required|boolean',
            'subject' => 'required|string|max:250',
            'body' => 'required|string|max:10000',
        ], [], [
            'name' => '模板名称',
            'company' => '企业抬头',
            'layout' => '版式',
            'show_image' => '显示商品图片',
            'enabled' => '启用状态',
            'subject' => '邮件主题',
            'body' => '邮件正文',
        ])->goCheck();
        return $this->success(['id' => (new ProductCatalogTemplateService())->save($form)], '模板已保存');
    }

    /** 为新建商品目录设置首选版式。 */
    public function makeDefault(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), ['id' => 'required|integer|min:-2'])->goCheck();
        (new ProductCatalogTemplateService())->makeDefault((int)$form['id']);
        return $this->success([], '已设为默认模板');
    }

    /** 删除非默认的自定义模板。 */
    public function delete(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), ['id' => 'required|integer|min:1'])->goCheck();
        (new ProductCatalogTemplateService())->delete((int)$form['id']);
        return $this->success([], '模板已删除');
    }
}
