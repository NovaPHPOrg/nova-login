<title id="title">用户管理 - {$title}</title>
<style id="style">
    .table-card {
        box-sizing: border-box;
    }

    mdui-card {
        width: 100%;
    }

    .table-filter {
        display: flex;
        gap: 1rem;
        margin-bottom: 1rem;
        padding: 0.5rem;
        background: var(--mdui-color-container-emphasis);
        border-radius: 8px;
    }

    .table-filter mdui-search-input {
        flex: 1;
        min-width: 0;
    }

    .table-filter mdui-search-input .search-input-box {
        max-width: none;
    }
</style>

<div id="container" class="container p-4">
    <div class="row col-space16">
        <div class="col-xs12 title-large center-vertical mb-4">
            <mdui-icon name="people" class="refresh mr-2"></mdui-icon>
            <span>用户管理</span>
            <div style="flex-grow: 1"></div>
            <mdui-button icon="add" id="addUser">创建</mdui-button>
            <mdui-button-icon icon="refresh" id="refreshTable" variant="outlined" class="ml-2"></mdui-button-icon>
        </div>
        <div class="col-xs12">
            <div class="table-filter">
                <mdui-search-input variant="search-box" clearable label="搜索用户名/显示名称" placeholder="搜索用户名/显示名称" id="searchInput"></mdui-search-input>
            </div>
            <div id="dataTable" class="table-card mt-2 w-100"></div>
        </div>
    </div>

    <mdui-dialog-form label="用户编辑" id="userDialog">
        <form class="row col-space16">
            <mdui-search-input name="id" type="hidden"></mdui-search-input>
            <div class="col-md12">
                <mdui-search-input label="用户名" name="username" required id="usernameField"></mdui-search-input>
            </div>
            <div class="col-md12">
                <mdui-search-input label="显示名称" name="display_name" required></mdui-search-input>
            </div>
            <div class="col-md12">
                <mdui-select label="角色" name="role" variant="outlined" required id="roleSelect">
                    {foreach $roles as $role}
                        <mdui-menu-item value="{$role->id}">{$role->name}</mdui-menu-item>
                    {/foreach}
                </mdui-select>
            </div>
            <div class="col-md12">
                <mdui-search-input label="密码" name="password" type="password" toggle-password helper="留空则保持原密码"></mdui-search-input>
            </div>
        </form>
    </mdui-dialog-form>
</div>

<script id="script" src="/login/static/js/user.js?v={$__v}"></script>