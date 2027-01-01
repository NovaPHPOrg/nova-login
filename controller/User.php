<?php

declare(strict_types=1);

namespace nova\plugin\login\controller;

use nova\framework\http\Response;
use nova\plugin\cookie\Session;
use nova\plugin\login\db\Dao\PersonalTokenDao;
use nova\plugin\login\db\Dao\RecordDao;
use nova\plugin\login\db\Dao\RoleDao;
use nova\plugin\login\db\Dao\UserDao;
use nova\plugin\login\db\Model\RecordModel;
use nova\plugin\login\db\Model\UserModel;

/**
 * 用户管理控制器
 *
 * 提供用户列表、创建、更新、删除、详情获取等管理功能
 */
class User extends BaseAPIController
{
    /**
     * 获取用户列表
     *
     * @return Response 返回用户列表JSON响应
     */
    public function list(): Response
    {
        $page = (int)$this->request->get('page', 1);
        $pageSize = (int)$this->request->get('pageSize', 10);
        // 同时支持search和keyword参数
        $keyword = (string)$this->request->get('search', '');
        if ($keyword === '') {
            $keyword = (string)$this->request->get('keyword', '');
        }

        $conditions = [];
        if ($keyword !== '') {
            $conditions[] = '(`username` LIKE :kw OR `display_name` LIKE :kw)';
            $conditions[':kw'] = '%' . $keyword . '%';
        }

        $result = UserDao::getInstance()->getAll(null, $conditions, $page, $pageSize, 'id', false);
        $rows = $result['data'];
        $roles = RoleDao::getInstance()->getRoleMap();

        foreach ($rows as &$row) {
            $ids = UserModel::roleIds($row['role'] ?? null);
            $names = [];
            foreach ($ids as $id) {
                if (isset($roles[$id])) {
                    $names[] = $roles[$id]->name;
                }
            }
            $row['role'] = array_map('strval', $ids);
            $row['role_names'] = $names;
            $row['role_name'] = implode('、', $names);
        }

        return Response::asJson([
            'code' => 200,
            'data' => $rows,
            'count' => $result['total'],
        ]);
    }

    /**
     * 创建或更新用户
     *
     * @return Response 返回操作结果JSON响应
     */
    public function update(): Response
    {
        $dao = UserDao::getInstance();
        $id = (int)$this->request->post('id', 0);

        if ($id > 0) {
            $model = $dao->id($id);
            if (!$model) {
                return Response::asJson(['code' => 404, 'msg' => '不存在该用户'], 404);
            }
            $model->display_name = $this->request->post('display_name', '');

            if ($model->id !== 1) {
                $model->role = $this->existingRoleIds($this->request->post('role', []));
            }

            $pwd = $this->request->post('password', '');
            if ($pwd !== '') {
                $model->password = password_hash($pwd, PASSWORD_DEFAULT);
            }
            $dao->updateModel($model);
        } else {
            $post = $this->request->post();
            $model = new UserModel($post);
            $model->role = $this->existingRoleIds($post['role'] ?? []);
            $model->password = password_hash($model->password, PASSWORD_DEFAULT);
            $model->id = $dao->insertModel($model);
        }

        return Response::asJson(['code' => 200, 'msg' => '保存成功', 'data' => $model]);
    }

    /**
     * 删除用户
     *
     * @return Response 返回操作结果JSON响应
     */
    public function remove(): Response
    {
        $id = (int)$this->request->post('id', 0);
        if ($id === 1) {
            return Response::asJson(['code' => 400, 'msg' => '不能删除默认管理员']);
        }

        $user = UserDao::getInstance()->id($id);
        if (!$user) {
            return Response::asJson(['code' => 404, 'msg' => '用户不存在']);
        }

        if ($this->userModel->id === $user->id) {
            return Response::asJson(['code' => 400, 'msg' => '不能删除自己']);
        }

        UserDao::getInstance()->deleteById($id);

        RecordDao::getInstance()->deleteByUserId($id);
        PersonalTokenDao::getInstance()->revokeByUserId($id);

        return Response::asJson(['code' => 200, 'msg' => '删除成功']);
    }

    /**
     * @return list<int>
     */
    private function existingRoleIds(mixed $raw): array
    {
        $roles = RoleDao::getInstance()->getRoleMap();
        $ids = [];
        foreach (UserModel::roleIds($raw) as $id) {
            if (isset($roles[$id])) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    public function records(): Response
    {
        $page = (int)$this->request->get('page', 1);
        $pageSize = (int)$this->request->get('pageSize', 10);

        $result = RecordDao::getInstance()->getAll(
            null,
            ['user_id' => $this->userModel->id],
            $page,
            $pageSize,
            'id',
            false
        );

        $currentRecord = Session::getInstance()->get('__record');
        $currentRecordId = $currentRecord instanceof RecordModel ? $currentRecord->id : 0;

        foreach ($result['data'] as &$row) {
            $row['is_current'] = (int)$row['id'] === $currentRecordId;
        }

        return Response::asJson([
            'code' => 200,
            'data' => $result['data'],
            'count' => $result['total'],
        ]);
    }

    public function kick(): Response
    {
        $id = (int)$this->request->post('id', 0);
        if ($id <= 0) {
            return Response::asJson(['code' => 400, 'msg' => '参数错误']);
        }

        $record = RecordDao::getInstance()->id($id);
        if (!$record || $record->user_id !== $this->userModel->id) {
            return Response::asJson(['code' => 403, 'msg' => '无权操作']);
        }

        $currentRecord = Session::getInstance()->get('__record');
        if ($currentRecord instanceof RecordModel && $currentRecord->id === $id) {
            return Response::asJson(['code' => 400, 'msg' => '不能踢掉当前会话']);
        }

        RecordDao::getInstance()->deleteModel($record);
        return Response::asJson(['code' => 200, 'msg' => '已将该设备踢下线']);
    }

}
