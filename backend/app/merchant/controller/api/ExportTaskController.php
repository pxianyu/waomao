<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\report\ReportExportTaskService;
use Webman\Http\Request;
use Webman\Http\Response;

final class ExportTaskController extends BaseController
{
    /**
     * 获取当前用户可见的导出任务列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new ReportExportTaskService())->taskPage($pageQuery, CurrentUserContext::userId(), [
            'dataset' => trim((string)$request->input('dataset', '')),
            'status' => trim((string)$request->input('status', '')),
        ]);

        return $this->paginated($result['items'] ?? [], (int)($result['total'] ?? 0), $pageQuery);
    }

    /**
     * 获取当前用户可见的导出任务通知摘要。
     */
    public function notifications(Request $request): Response
    {
        return $this->success((new ReportExportTaskService())->notificationSummary(CurrentUserContext::userId()));
    }

    /**
     * 重试当前用户可见的导出任务。
     */
    public function retry(Request $request): Response
    {
        return $this->success((new ReportExportTaskService())->retry(
            (int)$request->input('task_id', 0),
            CurrentUserContext::userId()
        ), '导出任务已重新提交');
    }

    /**
     * 下载当前用户可见的导出任务文件。
     */
    public function download(Request $request): Response
    {
        try {
            $task = (new ReportExportTaskService())->taskDetail((int)$request->input('task_id', 0), CurrentUserContext::userId());
            return $this->exportTaskFileResponse($task);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }
}
