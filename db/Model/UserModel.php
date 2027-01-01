<?php

declare(strict_types=1);

namespace nova\plugin\login\db\Model;

use nova\plugin\login\db\Dao\RoleDao;
use nova\plugin\orm\object\Model;

use function nova\framework\config;

/**
 * 用户模型类
 *
 * 用于管理用户账户信息，包括用户名、密码、显示名称和头像等基本信息
 * 继承自 Model 基类，提供数据库操作功能
 *
 * @package nova\plugin\login\db\Model
 * @since 1.0.0
 */
class UserModel extends Model
{
    /**
     * 用户名
     *
     * 用于登录的唯一标识符，通常为邮箱地址或自定义用户名
     *
     * @var string
     */
    public string $username = '';

    /**
     * 密码哈希值
     *
     * 存储经过加密处理的用户密码，不应以明文形式存储
     *
     * @var string
     */
    public string $password = '';

    /**
     * 用户显示名称
     *
     * 用于界面显示的友好名称，可以与用户名不同
     *
     * @var string
     */
    public string $display_name = '';

    /**
     * 用户头像
     *
     * 用户头像的URL地址或文件路径
     *
     * @var string
     */
    public string $avatar = '';

    /**
     * 用户角色 ID 列表
     *
     * @var list<int>
     */
    public array $role = [];

    private ?RoleModel $previewRole = null;

    public function setPreviewRole(RoleModel $role): void
    {
        $this->previewRole = $role;
    }

    public function isRolePreview(): bool
    {
        return $this->previewRole !== null;
    }

    /**
     * 邮箱；SSO 登录时从 userinfo 的 email 同步
     *
     * @var string
     */
    public string $email = '';

    /**
     * 获取模型的唯一字段
     *
     * 返回用于标识记录唯一性的字段数组
     * 这些字段在数据库中应该具有唯一约束
     *
     * @return array 唯一字段数组
     */
    public function getUnique(): array
    {
        return ['username'];
    }

    /**
     * 获取表结构版本号
     *
     * @return int 表结构版本号
     */
    public function getSchemaVersion(): int
    {
        return 6;
    }

    /**
     * 获取表结构升级SQL
     *
     * @return array 包含各版本升级SQL的数组
     */
    public function getUpgradeSql(): array
    {
        return [
            "1_2" => [
                "ALTER TABLE `user` ADD COLUMN `role` INT NOT NULL DEFAULT 2 COMMENT '用户角色';",
                "UPDATE `user` SET `role` = 1 WHERE id = 1;",
                "UPDATE `user` SET `role` = 2 WHERE id <> 1;",
            ],

            "2_3" => [
                "ALTER TABLE `user` ADD COLUMN `permissions` TEXT COMMENT '用户权限数组';",
                "UPDATE `user` SET `permissions` = 'a:1:{i:0;s:3:\"all\";}' WHERE role = 1;",
                "UPDATE `user` SET `permissions` = 'a:0:{}' WHERE role <> 1;",
                "ALTER TABLE `user` DROP COLUMN `role`;",
                "DROP TABLE IF EXISTS `role`;"
            ],

            "3_4" => [
                "ALTER TABLE `user` ADD COLUMN `role` TEXT COMMENT '用户角色ID数组';",
                "UPDATE `user` SET `role` = 1 WHERE id = 1;",
                "ALTER TABLE `user` DROP COLUMN `permissions`;",
            ],

            "4_5" => [
                "ALTER TABLE {table} ADD COLUMN `email` VARCHAR(255) DEFAULT ''",
            ],

            "5_6" => $this->roleArrayUpgradeSql(),
        ];
    }

    public function onParseType(string $key, mixed &$val, mixed $demo): bool
    {
        if ($key !== 'role') {
            return parent::onParseType($key, $val, $demo);
        }
        parent::onParseType($key, $val, $demo);
        $val = self::roleIds($val);
        return true;
    }

    /**
     * 旧库里的 role 可能是单个整数，也可能已经是序列化数组。
     *
     * @return list<int>
     */
    public static function roleIds(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = trim($raw);
            if ($raw === '' || $raw === '0') {
                return [];
            }
            if (is_numeric($raw)) {
                $raw = [(int)$raw];
            } else {
                $model = new self();
                if (!$model->is_serialized($raw)) {
                    return [];
                }
                $decoded = unserialize($raw, ['allowed_classes' => false]);
                $raw = is_array($decoded) ? $decoded : [];
            }
        } elseif (is_int($raw) || is_float($raw)) {
            $raw = [(int)$raw];
        }

        if (!is_array($raw)) {
            return [];
        }

        $ids = [];
        foreach ($raw as $item) {
            if (!is_numeric($item)) {
                continue;
            }
            $id = (int)$item;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    /**
     * 当前生效角色。预览时返回被预览的角色，否则合并用户全部角色。
     */
    public function role(): RoleModel
    {
        return $this->previewRole ?? $this->realRole();
    }

    /**
     * 合并用户全部角色。名称和权限都从这里取，调用方不用再区分单角色。
     */
    public function realRole(): RoleModel
    {
        $merged = new RoleModel();
        $names = [];
        $permissions = [];
        foreach ($this->role as $id) {
            $role = RoleDao::getInstance()->id((int)$id);
            if ($role === null) {
                continue;
            }
            $names[] = $role->name;
            foreach ($role->permissions as $permission) {
                $permissions[$permission] = true;
            }
        }
        if ($names !== []) {
            $merged->name = implode('、', $names);
        }
        $merged->permissions = array_keys($permissions);
        return $merged;
    }

    /**
     * @return list<string>
     */
    private function roleArrayUpgradeSql(): array
    {
        $type = (string)(config('db.type') ?? 'sqlite');
        if ($type === 'mysql') {
            return [
                "ALTER TABLE {table} MODIFY `role` LONGTEXT NULL",
                "UPDATE {table} SET `role` = CONCAT('a:1:{i:0;i:', `role`, ';}') WHERE `role` REGEXP '^[1-9][0-9]*$'",
                "UPDATE {table} SET `role` = 'a:0:{}' WHERE `role` IS NULL OR `role` = '' OR `role` = '0'",
            ];
        }
        if ($type === 'postgresql') {
            return [
                'ALTER TABLE {table} ALTER COLUMN `role` TYPE TEXT USING `role`::TEXT',
                "UPDATE {table} SET `role` = 'a:1:{i:0;i:' || `role` || ';}' WHERE `role` ~ '^[1-9][0-9]*$'",
                "UPDATE {table} SET `role` = 'a:0:{}' WHERE `role` IS NULL OR `role` = '' OR `role` = '0'",
            ];
        }
        return [
            "UPDATE {table} SET `role` = 'a:1:{i:0;i:' || CAST(`role` AS INTEGER) || ';}' WHERE typeof(`role`) IN ('integer', 'real') AND CAST(`role` AS INTEGER) > 0",
            "UPDATE {table} SET `role` = 'a:1:{i:0;i:' || `role` || ';}' WHERE typeof(`role`) = 'text' AND `role` GLOB '[1-9]*' AND `role` NOT GLOB '*[^0-9]*'",
            "UPDATE {table} SET `role` = 'a:0:{}' WHERE `role` IS NULL OR `role` = '' OR `role` = 0 OR `role` = '0'",
        ];
    }
}
