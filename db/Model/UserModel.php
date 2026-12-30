<?php

declare(strict_types=1);

namespace nova\plugin\login\db\Model;

use nova\plugin\login\db\Dao\RoleDao;
use nova\plugin\orm\object\Model;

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
     * 用户角色ID
     *
     * @var int
     */
    public int $role = 0;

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
        return 5;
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
        ];
    }

    /**
     * 获取用户角色信息
     *
     * @return RoleModel 角色模型对象
     */
    public function role(): RoleModel
    {
        return $this->previewRole ?? $this->realRole();
    }

    public function realRole(): RoleModel
    {
        $role = RoleDao::getInstance()->id($this->role);
        if (empty($role)) {
            return new RoleModel();
        }
        return $role;
    }
}
