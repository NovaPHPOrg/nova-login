<?php

declare(strict_types=1);

namespace nova\plugin\login\controller;

use app\auth\AccessGuard;
use nova\framework\core\Logger;
use nova\framework\http\Response;
use nova\framework\route\Controller;
use nova\plugin\cookie\Session;
use nova\plugin\login\db\Dao\RoleDao;
use nova\plugin\login\db\Model\UserModel;
use nova\plugin\login\LoginManager;
use nova\plugin\login\RolePreview;
use nova\plugin\login\TokenManager;

final class Preview extends Controller
{
    private UserModel $user;

    // This recovery entry must use the real identity, not the selected role's permissions.
    public function init(): ?Response
    {
        if ((new TokenManager())->hasBearerToken()) {
            return Response::asJson(['code' => 403, 'msg' => '角色预览仅支持浏览器登录会话'], 403);
        }
        $user = LoginManager::getInstance()->checkLogin();
        if ($user === null) {
            return Response::asRedirect(LoginManager::getInstance()->redirectLogin());
        }
        if (!RolePreview::isSuperAdmin($user)) {
            return Response::asJson(['code' => 403, 'msg' => '仅超级管理员可以切换角色视角'], 403);
        }
        $this->user = $user;
        if ($this->request->getRequestMethod() === 'POST'
            && !RolePreview::validCsrf($this->request->post('csrf'))) {
            return Response::asJson(['code' => 403, 'msg' => '请求校验失败，请刷新页面后重试'], 403);
        }
        return null;
    }

    public function config(): Response
    {
        $user = clone $this->user;
        $error = RolePreview::apply($user);
        $roles = array_values(array_filter(
            RoleDao::getInstance()->getAll()['data'],
            static fn ($role): bool => $role->id !== 1 && !in_array('all', $role->permissions, true),
        ));
        return Response::asJson(['code' => 200, 'data' => [
            'roles' => array_map(static fn ($role): array => ['id' => $role->id, 'name' => $role->name], $roles),
            'csrf' => RolePreview::csrfToken(),
            'role' => $user->isRolePreview() ? $user->role()->id : 0,
            'error' => $error,
        ]]);
    }

    public function switchRole(): Response
    {
        $raw = $this->request->post('role');
        $roleId = is_string($raw) || is_int($raw)
            ? filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]])
            : false;
        $role = $roleId === false ? null : RoleDao::getInstance()->id($roleId);
        if ($role === null || in_array('all', $role->permissions, true)) {
            return Response::asJson(['code' => 400, 'msg' => '请选择有效的非超级管理员角色']);
        }
        Session::getInstance()->set(RolePreview::SESSION_KEY, [
            'user_id' => $this->user->id,
            'role_id' => $role->id,
        ]);
        Logger::info('Role preview started', ['userId' => $this->user->id, 'roleId' => $role->id]);
        return Response::asJson([
            'code' => 200,
            'msg' => '已切换为只读角色视角',
            'redirect' => AccessGuard::isPortalOnly($role->permissions) ? '/my/main/index' : '/',
        ]);
    }

    public function exitPreview(): Response
    {
        RolePreview::clear();
        Logger::info('Role preview exited', ['userId' => $this->user->id]);
        return Response::asJson(['code' => 200, 'msg' => '已退出角色预览', 'redirect' => '/']);
    }
}
