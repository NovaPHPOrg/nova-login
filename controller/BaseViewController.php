<?php

declare(strict_types=1);

namespace nova\plugin\login\controller;

use app\Application;
use nova\framework\core\Logger;
use nova\framework\event\EventManager;
use nova\framework\http\Response;
use nova\framework\route\Controller;
use nova\plugin\login\db\Model\UserModel;
use nova\plugin\login\db\Model\RoleModel;
use nova\plugin\login\LoginManager;
use nova\plugin\login\RolePreview;
use nova\plugin\login\route\Permission;
use nova\plugin\tpl\Pjax;
use nova\plugin\tpl\ViewResponse;

abstract class BaseViewController extends Controller
{
    // 当前登录用户模型
    protected ?UserModel $userModel = null;
    protected ViewResponse $viewResponse;
    /**
     * 初始化方法，进行域名和登录校验
     * @return Response|null
     */
    public function init(): ?Response
    {
        $this->userModel = LoginManager::getInstance()->checkLogin();

        if (empty($this->userModel)) {
            Logger::info('Access denied: not logged in', ['uri' => $_SERVER['REQUEST_URI'] ?? 'unknown']);
            // 获取登录跳转地址
            $uri = LoginManager::getInstance()->redirectLogin();
            // 如果是 UI 侧控制器，使用 redirectTo 方法跳转
            return Pjax::redirectTo($uri);
        }

        Logger::debug('Access check', ['userId' => $this->userModel->id, 'username' => $this->userModel->username]);

        $this->userModel = clone $this->userModel;
        $previewError = RolePreview::apply($this->userModel);
        if ($previewError !== null) {
            if ($this->request->isPjax()) {
                return Pjax::redirectTo('/');
            }
            $this->userModel->setPreviewRole(new RoleModel(['name' => '预览角色不可用']));
        }
        if (RolePreview::deniesRequest($this->userModel, $this->request->getRequestMethod(), $this->request->getPath(), $this->request->getRoute()?->action)) {
            return Response::asJson(['code' => 403, 'msg' => '角色预览为只读模式，请退出预览后操作'], 403);
        }

        if ($previewError === null && !Permission::getInstance()->hasPermission($this->userModel)) {
            Logger::warning('Access denied: no permission', [
                'userId' => $this->userModel->id,
                'username' => $this->userModel->username,
                'uri' => $_SERVER['REQUEST_URI'] ?? 'unknown',
                'role' => $this->userModel->role,
                'permissions' => $this->userModel->role()->permissions
            ]);
            return Pjax::responseError(403);
        }

        $this->viewResponse = new ViewResponse();

        // 非 PJAX 首屏用 layout 包裹（子页渲染进 layout 的 <template id="page">，前端首屏零请求）；
        // PJAX 时不套 layout，只输出片段。
        $this->viewResponse->init($this->request->isPjax() ? '' : 'layout', [
            'title' => Application::SYSTEM_NAME,
            'brandName' => Application::SYSTEM_NAME,
            'brandLogo' => '/static/icons/android-chrome-192x192.png',
            'user' => $this->userModel,
            'menuConfig' => $previewError === null ? $this->getTotalMenu() : [],
            'userDisplayName' => $this->userModel->display_name !== ''
                ? $this->userModel->display_name
                : $this->userModel->username,
            'userRole' => $this->userModel->role()->name,
            ...RolePreview::viewData($this->userModel),
            'rolePreviewError' => $previewError,
            ...$this->initData()
        ]);

        if ($previewError !== null) {
            return $this->viewResponse->asTpl(ROOT_PATH . DS . 'nova' . DS . 'plugin' . DS . 'tpl' . DS . 'error' . DS . 'error', [
                'error_title' => '角色预览不可用',
                'error_message' => $previewError,
                'error_sub_message' => '请在角色视角弹窗中重新选择角色，或点击退出预览。',
            ]);
        }

        $data = [
            $this->viewResponse,
            $this->userModel,
            $this->request,
        ];

        // 调用父类的初始化方法
        return EventManager::trigger('admin.init', $data, true);
    }

    abstract protected function getMenu(): array;

    protected function getTotalMenu(): array
    {
        $menu = $this->getMenu();

        EventManager::trigger('admin.menu', $menu);

        return Permission::getInstance()->filterMenu($menu, $this->userModel);
    }

    private function findFirstMenu(array $menus): string
    {
        foreach ($menus as $menu) {
            if (isset($menu['url'])) {
                return $menu['url'];
            }
            if (isset($menu['sub'])) {
                return $this->findFirstMenu($menu['sub']);
            }
        }
        return '/';
    }
    protected function firstUri(): string
    {
        return $this->findFirstMenu($this->getTotalMenu());
    }

    protected function initData(): array
    {
        return [];
    }
}
