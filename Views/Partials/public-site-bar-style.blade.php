<style>
/* 公开页面顶部站点栏：主站导航菜单 + 前台账号登录/注册/登录后信息 */
.it-sitebar {
    position: relative;
    z-index: 60;
    background: #f6fafb;
    border-bottom: 1px solid #e1ecee;
    color: #50686f;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif;
    font-size: 12.5px;
    line-height: 1.5;
}
.it-sitebar-inner {
    width: min(1160px, calc(100% - 40px));
    min-height: 38px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}
.it-sitebar-menu {
    display: flex;
    align-items: center;
    gap: 18px;
    min-width: 0;
    overflow-x: auto;
    scrollbar-width: none;
}
.it-sitebar-menu::-webkit-scrollbar { display: none; }
.it-sitebar-link {
    display: inline-flex;
    align-items: center;
    padding: 8px 0;
    color: #50686f;
    text-decoration: none;
    font-weight: 500;
    white-space: nowrap;
}
.it-sitebar-link:hover,
.it-sitebar-link.is-active { color: #0b6f66; }
.it-sitebar-link.is-active { font-weight: 600; }
.it-sitebar-account {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    gap: 8px;
}
.it-sitebar-login,
.it-sitebar-register {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 26px;
    padding: 0 12px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition: background-color .15s ease, border-color .15s ease, color .15s ease;
}
.it-sitebar-login {
    color: #0b6f66;
    background: #fff;
    border: 1px solid #cfe0e3;
}
.it-sitebar-login:hover { background: #edf8f7; border-color: #a9d3ce; }
.it-sitebar-register {
    color: #fff;
    background: linear-gradient(135deg, #12a89a, #0b7a70);
    border: 1px solid transparent;
}
.it-sitebar-register:hover { filter: brightness(1.03); }
.it-sitebar-user { position: relative; }
.it-sitebar-user-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    max-width: 240px;
    padding: 4px 7px 4px 4px;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: #1c3138;
    font: inherit;
    font-size: 12.5px;
    cursor: pointer;
}
.it-sitebar-user-btn:hover { background: #e8f4f3; }
.it-sitebar-avatar {
    flex: 0 0 auto;
    width: 26px;
    height: 26px;
    border-radius: 50%;
    object-fit: cover;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    background: linear-gradient(135deg, #18b7a8, #0b7485);
    font-size: 12px;
    font-weight: 700;
    line-height: 1;
    overflow: hidden;
}
.it-sitebar-name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-weight: 600;
}
.it-sitebar-caret {
    flex: 0 0 auto;
    font-size: 12px;
    color: #6a8086;
    transition: transform .15s ease;
}
.it-sitebar-user.is-open .it-sitebar-caret { transform: rotate(180deg); }
.it-sitebar-panel {
    position: absolute;
    right: 0;
    top: calc(100% + 8px);
    width: 224px;
    padding: 6px;
    border: 1px solid #dfeaec;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 16px 40px rgba(12, 42, 48, .14);
    z-index: 80;
}
.it-sitebar-panel[hidden] { display: none; }
.it-sitebar-panel-head {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 9px 10px;
    margin-bottom: 4px;
    border-bottom: 1px solid #edf3f4;
}
.it-sitebar-panel-head .it-sitebar-avatar { width: 32px; height: 32px; font-size: 13px; }
.it-sitebar-panel-meta { min-width: 0; flex: 1 1 auto; }
.it-sitebar-panel-name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: #16343a;
    font-size: 13px;
    font-weight: 700;
}
.it-sitebar-panel-role {
    display: inline-block;
    margin-top: 2px;
    padding: 1px 6px;
    border-radius: 999px;
    background: #f0f6f7;
    color: #5f737a;
    font-size: 11px;
    line-height: 1.5;
}
.it-sitebar-panel-item {
    display: flex;
    align-items: center;
    gap: 8px;
    width: 100%;
    padding: 9px 10px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: #29454b;
    font: inherit;
    font-size: 13px;
    text-align: left;
    text-decoration: none;
    cursor: pointer;
}
.it-sitebar-panel-item:hover { background: #f1f8f8; color: #0b6f66; }
.it-sitebar-panel-item.is-danger { color: #b43318; }
.it-sitebar-panel-item.is-danger:hover { background: #fff4f0; color: #9d2b13; }
.it-sitebar-panel-item:disabled { opacity: .55; cursor: not-allowed; }
.it-sitebar-panel-item .fa { width: 14px; text-align: center; }
@media (max-width: 640px) {
    .it-sitebar-inner {
        width: calc(100% - 28px);
        gap: 10px;
    }
    .it-sitebar-menu { gap: 13px; }
    .it-sitebar-link { font-size: 12px; }
    .it-sitebar-login,
    .it-sitebar-register { height: 25px; padding: 0 10px; font-size: 11.5px; }
    .it-sitebar-name { max-width: 86px; }
}
</style>