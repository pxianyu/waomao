<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\merchant\repository\workbench\WorkbenchRepository;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\system\DataScopeService;
use app\merchant\service\workbench\WorkbenchDashboardService;
use app\merchant\service\workbench\WorkbenchService;
use Webman\Http\Request;
use Webman\Http\Response;

final class WorkbenchController extends BaseController
{
    /**
     * 获取工作台控制台统计。
     */
    public function dashboard(Request $request): Response
    {
        $service = new WorkbenchDashboardService();

        return $this->success([
            'expireDate' => $service->dashboardExpireDate(),
            'metrics' => $service->dashboardMetrics(
                CurrentUserContext::userId(),
                (string)$request->input('scope', 'self'),
                (string)$request->input('period', 'today'),
                (string)$request->input('range', '')
            ),
        ]);
    }

    /**
     * 获取工作台日程列表。
     */
    public function schedules(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new WorkbenchDashboardService())->scheduleList(
            $pageQuery,
            CurrentUserContext::userId(),
            (string)$request->input('scope', 'self'),
            (string)$request->input('period', 'today'),
            (string)$request->input('range', '')
        );

        return $this->success([
            'records' => $result['items'],
            'current' => $pageQuery->page,
            'size' => $pageQuery->limit,
            'total' => (int)$result['total'],
        ]);
    }

    /**
     * 保存工作台日程。
     */
    public function saveSchedule(Request $request): Response
    {
        return $this->success((new WorkbenchDashboardService())->saveSchedule(
            (int)$request->input('id', 0),
            CurrentUserContext::userId(),
            (string)$request->input('date', ''),
            (string)$request->input('title', ''),
            (string)$request->input('content', '')
        ), '日程已保存');
    }

    /**
     * 删除工作台日程。
     */
    public function deleteSchedule(Request $request): Response
    {
        $deleted = (new WorkbenchDashboardService())->deleteSchedule(
            (int)$request->input('id', 0),
            CurrentUserContext::userId()
        );

        return $deleted ? $this->success([], '日程已删除') : $this->error('日程不存在或无权限');
    }

    /**
     * 获取工作任务列表。
     */
    public function tasks(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $currentUserId = CurrentUserContext::userId();
        $result = (new WorkbenchRepository())->taskPage($pageQuery, [
            'rwnr' => (string)$request->input('rwnr', ''),
            'sfwc' => (string)$request->input('sfwc', ''),
            'status' => (string)$request->input('status', ''),
            'assign_user_id' => (int)$request->input('assign_user_id', 0),
            'user_id' => (int)$request->input('user_id', 0),
        ], (new DataScopeService())->resolveAllowedUserIds($currentUserId));

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    public function taskMeta(): Response
    {
        return $this->success(['users' => (new WorkbenchRepository())->taskUserOptions()]);
    }

    /**
     * 保存工作任务。
     */
    public function saveTask(Request $request): Response
    {
        $currentUserId = CurrentUserContext::userId();
        $scope = (new DataScopeService())->resolveAllowedUserIds($currentUserId);
        $repository = new WorkbenchRepository();
        $id = (int)$request->input('id', 0);
        if ($request->input('action') === 'complete') {
            $repository->completeTask($id, $scope);
            return $this->success([], '任务已完成');
        }
        $repository->taskSave([
            'id' => $id,
            'riqi' => (string)$request->input('riqi', ''),
            'rwnr' => (string)$request->input('rwnr', ''),
            'sfwc' => (string)$request->input('sfwc', ''),
        ], $currentUserId, $scope);
        return $this->success([], '任务已保存');
    }

    /**
     * 删除工作任务。
     */
    public function deleteTask(Request $request): Response
    {
        $currentUserId = CurrentUserContext::userId();
        $deleted = (new WorkbenchRepository())->taskDelete(
            $this->parseIds($request->input('ids', '')),
            (new DataScopeService())->resolveAllowedUserIds($currentUserId)
        );

        return $deleted ? $this->success([], '任务已删除') : $this->error('至少保留一条工作任务');
    }

    public function assignTask(Request $request): Response
    {
        (new WorkbenchService())->assignTask(
            (int)$request->input('task_id', 0),
            (int)$request->input('assign_user_id', 0),
            CurrentUserContext::userId()
        );
        return $this->success([], '任务已分配');
    }

    /**
     * 获取常用笔记列表。
     */
    public function notes(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new WorkbenchRepository())->notePage($pageQuery, [
            'title' => (string)$request->input('title', ''),
            'content' => (string)$request->input('content', ''),
        ], CurrentUserContext::userId());

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存常用笔记。
     */
    public function saveNote(Request $request): Response
    {
        return $this->success((new WorkbenchService())->saveNote(
            (int)$request->input('id', $request->input('note_id', 0)),
            CurrentUserContext::userId(),
            trim((string)$request->input('title', '')),
            trim((string)$request->input('content', '')),
            (int)$request->input('pinned', $request->input('is_public', 0))
        ), '笔记已保存');
    }

    /**
     * 删除常用笔记。
     */
    public function deleteNote(Request $request): Response
    {
        $deleted = (new WorkbenchRepository())->noteDelete(
            $this->parseIds($request->input('ids', '')),
            CurrentUserContext::userId()
        );

        return $deleted ? $this->success([], '笔记已删除') : $this->error('至少保留一条常用笔记');
    }
}
