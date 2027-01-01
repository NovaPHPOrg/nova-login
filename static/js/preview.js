(() => {
    const script = document.currentScript;
    const trigger = document.getElementById('role-preview-open');
    const exit = document.getElementById('role-preview-exit');
    const dialog = document.getElementById('role-preview-dialog');
    const select = document.getElementById('role-preview-select');
    const error = document.getElementById('role-preview-error');
    let opening = false;
    let bound = false;

    function open() {
        if (opening) return;
        opening = true;
        trigger.disabled = true;
        $.loader(['Form', 'DialogForm'], () => {
            if (typeof dialog.open !== 'function') {
                opening = false;
                trigger.disabled = false;
                $.toaster.error('角色视角弹窗加载失败，请刷新后重试');
                return;
            }
            if (!bound) {
                dialog.submit('/login/preview/switch', (data, response) => {
                    window.location.replace(response.redirect);
                });
                bound = true;
            }
            dialog.hidden = false;
            $.request.get('/login/preview/config', {}, response => {
                opening = false;
                trigger.disabled = false;
                if (response.code !== 200) {
                    $.toaster.error(response.msg || '获取角色失败');
                    return;
                }
                select.replaceChildren();
                response.data.roles.forEach(role => {
                    const option = document.createElement('mdui-menu-item');
                    option.value = String(role.id);
                    option.textContent = role.name;
                    select.appendChild(option);
                });
                error.textContent = response.data.error || '';
                error.hidden = !response.data.error;
                dialog.setValue({csrf: response.data.csrf, role: response.data.role || ''});
                dialog.open(false);
            }, () => {
                opening = false;
                trigger.disabled = false;
            });
        });
    }

    trigger.addEventListener('click', open);
    if (exit) {
        exit.addEventListener('click', () => {
            if (exit.disabled) return;
            exit.disabled = exit.loading = true;
            const finish = () => { exit.disabled = exit.loading = false; };
            $.request.postForm('/login/preview/exit', {csrf: script.dataset.csrf}, response => {
                if (response.code !== 200) {
                    finish();
                    $.toaster.error(response.msg || '退出预览失败');
                    return;
                }
                window.location.replace(response.redirect);
            }, finish);
        });
    }
    if (script.dataset.recover === 'true') open();
})();
