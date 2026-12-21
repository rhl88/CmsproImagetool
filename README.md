# 图片压缩（cmspro.imagetool）

批量扫描附件表里的历史图片，在服务端转成 WebP 压缩；同时提供前台在线图片压缩工具（浏览器本地批量压缩、格式转换与尺寸调整，游客免登录访问）。

## 功能

- **三步式工作台**：参数与扫描 → 预检 → 执行压缩 → 压缩明细，每步只读可中断。
- **引用预检**：扫描 `app_` 前缀业务表，列出一张图被哪些表、哪些字段、多少行引用，并支持两种扫描范围（按附件所属应用定位 / 全部应用数据表）。
- **安全执行**：先写新文件，再在事务内更新附件表与业务引用，事务提交后才按开关删除原图；失败自动回删新文件。
- **可回滚**：未清理原图时，可把附件记录与业务引用改回原地址。
- **前台在线压缩工具**：极简工具页（无站点导航 / 页脚 / FAQ / 外链），支持 JPG / PNG / WEBP / AVIF / JXL / GIF / 动态 WEBP / APNG 输出，质量滑块 50%–100%，尺寸设置支持「按比例缩放」与「自定义尺寸」（可锁定宽高比），支持单张下载与 ZIP 打包下载；图片全程在浏览器本地处理，编码器全部本地自托管，不依赖外部 CDN。
- **访问设置**：路径前缀（默认 `/pic-compress`）、子域名绑定、根路径三种访问方式，根路径被占用时自动拦截并提示。
- **前台导航菜单**：`manifest.json` 通过 `home_menus` 声明官网前端导航菜单「图片压缩」（默认链接 `/pic-compress`，排序 60），安装 / 升级时写入 `admin_menus`（`terminal_type=home`）；保存访问设置修改访问模式或路径前缀时自动同步菜单链接。
- **权限控制**：4 条权限分别覆盖扫描、执行、回滚、设置（设置权限同时覆盖前台工具参数与访问设置）。

## 环境要求

| 项目 | 要求 |
|------|------|
| PHP | >= 8.3，需 `gd`（带 WebP 支持）；`exif` 可选 |
| CmsPro | >= 5.0.0 |
| 数据库 | MySQL（表前缀 `app_cmspro_imagetool_`） |

## 安装

后台「应用管理」安装，或：

```bash
cd /path/to/cmspro/code
php artisan app:install cmspro.imagetool
```

## 目录结构

```
app/Apps/CmsproImagetool/
├── manifest.json              应用声明（菜单、配置组、权限、home_menus、home_routes）
├── ServiceProvider.php        后台路由 / 前台路由（按访问模式注册）与视图命名空间
├── Install.php                安装 / 升级 / 卸载 + 配置项三向同步
├── Config/imagetool.php       默认配置（config_items 缺失时回退）
├── Migrations/                建表迁移
├── Models/                    CompressTask / CompressItem
├── Routes/admin.php           后台页面路由 + /api 接口
├── Routes/home.php            前台路由（在线压缩工具页）
├── Http/Middleware/           EnsureAppPermission / ForceJsonResponse
├── Controllers/Admin/         TaskController / SettingController
├── Controllers/Home/          ToolController（前台工具页渲染与默认参数注入）
├── Services/                  压缩、扫描、预检、执行、回滚、配置读取
├── Support/                   EXIF 方向解析
├── Views/Admin/               三个后台页面
├── Views/Home/                前台极简工具页
├── Assets/                    前台静态资源（css / js / 本地编码器 vendor / favicon，安装时发布到 public/apps/cmspro.imagetool）
├── Tests/                     不随应用导出
└── doc/                       使用指南 / 扩展指南 / 特性清单
```

## 前台访问

安装 / 升级后默认通过 `https://站点域名/pic-compress` 访问前台在线压缩工具，官网前端导航也会出现「图片压缩」入口；访问方式可在后台「图片压缩 → 应用设置 → 访问设置」改为子域名绑定或根路径（菜单链接会随保存自动同步）。前台页面依赖浏览器脚本，资源由框架在安装 / 升级时发布到 `public/apps/cmspro.imagetool/`。

## 开发

```bash
# 应用测试（在框架根目录执行，测试用例在应用自己的 Tests 目录）
php artisan test app/Apps/CmsproImagetool/Tests
```

规范遵循 `docs/规则技能包/`：修改仅限 `app/Apps/CmsproImagetool/` 内，数据库结构变更必须落 Migration。

## 官方地址

<https://www.cmspro.cn/apps/cmspro.imagetool>

## 文档

- [`doc/CmsPro-图片压缩-使用指南.md`](doc/CmsPro-图片压缩-使用指南.md)：操作流程、参数说明、权限、常见问题
- [`doc/CmsPro-图片压缩-扩展指南.md`](doc/CmsPro-图片压缩-扩展指南.md)：数据表、服务分层、路由接口、扩展点
- [`doc/CmsPro-图片压缩-特性清单.md`](doc/CmsPro-图片压缩-特性清单.md)：能力边界、技术选型、版本变更

## 版本

当前版本 1.1.1。
