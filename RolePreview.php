<?php

declare(strict_types=1);

namespace nova\plugin\login;

use nova\framework\core\Logger;
use nova\plugin\cookie\Session;
use nova\plugin\login\db\Dao\RoleDao;
use nova\plugin\login\db\Model\UserModel;

final class RolePreview
{
    public const string SESSION_KEY = '__role_preview';

    private const string CSRF_KEY = '__role_preview_csrf';

    public static function isSuperAdmin(UserModel $user): bool
    {
        return in_array(1, UserModel::roleIds($user->role), true) && in_array('all', $user->realRole()->permissions, true);
    }

    public static function apply(UserModel $user): ?string
    {
        if ((new TokenManager())->hasBearerToken()) {
            return null;
        }

        $session = Session::getInstance();
        $state = $session->get(self::SESSION_KEY);
        if ($state === null) {
            return null;
        }
        if (!self::isSuperAdmin($user) || !is_array($state) || ($state['user_id'] ?? null) !== $user->id) {
            $session->delete(self::SESSION_KEY);
            Logger::warning('Role preview cleared: real identity changed', ['userId' => $user->id]);
            return null;
        }

        $roleId = $state['role_id'] ?? null;
        $role = is_int($roleId) ? RoleDao::getInstance()->id($roleId) : null;
        if ($role === null || $role->id === 1 || in_array('all', $role->permissions, true)) {
            Logger::warning('Role preview unavailable', ['userId' => $user->id, 'roleId' => $roleId]);
            return '预览角色已删除或不再支持预览，请重新选择角色或退出预览';
        }

        $user->setPreviewRole($role);
        return null;
    }

    public static function deniesRequest(UserModel $user, string $method, string $path, ?string $action = null): bool
    {
        // Default application routes accept ANY method, including GET on mutating actions.
        $action = strtolower($action ?? rawurldecode(basename(rtrim($path, '/'))));
        $writeActions = [
            'action', 'add', 'addevent', 'approve', 'assign', 'cleaninactive', 'cleanup',
            'create', 'delete', 'edit', 'executesuggestion', 'executesuggestions', 'handle',
            'kick', 'kill', 'markactiveandsetmaintenance', 'markinactiveandsetmaintenance',
            'organize', 'organizesuggest', 'penetrationorganizerrun', 'probe', 'recorddelete',
            'recordsave', 'reject', 'remove', 'resettoken', 'resolve', 'retest', 'review',
            'revoke', 'run', 'save', 'saveevent', 'setapplication', 'setgeo', 'setmaintenance',
            'setowned', 'setwhitelist', 'submit', 'sync', 'syncmetadata', 'syncpublicips',
            'test', 'unlinkservice', 'update', 'updategeo', 'upload', 'withdraw',
        ];
        return $user->isRolePreview() && (
            !in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true)
            || in_array($action, $writeActions, true)
        );
    }

    public static function csrfToken(): string
    {
        $session = Session::getInstance();
        $token = $session->get(self::CSRF_KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $session->set(self::CSRF_KEY, $token);
        }
        return $token;
    }

    public static function validCsrf(mixed $token): bool
    {
        $expected = Session::getInstance()->get(self::CSRF_KEY);
        return is_string($token) && is_string($expected) && hash_equals($expected, $token);
    }

    public static function viewData(UserModel $user): array
    {
        return [
            'canPreviewRoles' => self::isSuperAdmin($user),
            'isRolePreview' => $user->isRolePreview(),
            'rolePreviewCsrf' => self::isSuperAdmin($user) ? self::csrfToken() : '',
        ];
    }

    public static function clear(): void
    {
        Session::getInstance()->delete(self::SESSION_KEY);
        Session::getInstance()->delete(self::CSRF_KEY);
    }
}
