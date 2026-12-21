<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\Install;
use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;
use App\Models\ConfigGroup;
use App\Models\ConfigItem;

/**
 * 安装 / 升级 / 卸载时的配置项三向同步回归
 */
class InstallConfigSeedTest extends CmsproImagetoolTestCase
{
    public function test_安装后按manifest写入全部配置组与配置项(): void
    {
        $groups = ConfigGroup::where('app_id', 'cmspro.imagetool')->pluck('code')->all();

        $this->assertContains('app_cmspro_imagetool_imagetool_settings', $groups);
        $this->assertContains('app_cmspro_imagetool_front_settings', $groups);
        $this->assertContains('app_cmspro_imagetool_access_settings', $groups);

        // 8 个压缩策略 + 7 个前台工具默认参数 + 3 个访问设置
        $count = ConfigItem::where('code', 'like', 'app_cmspro_imagetool_%')->count();
        $this->assertSame(18, $count);

        $this->assertSame('jpeg', $this->configValue('front_format'));
        $this->assertSame('75', $this->configValue('front_quality'));
        $this->assertSame('0', $this->configValue('front_resize_enabled'));
        $this->assertSame('scale', $this->configValue('front_resize_mode'));
        $this->assertSame('100', $this->configValue('front_scale'));
        $this->assertSame('', $this->configValue('front_width'));
        $this->assertSame('', $this->configValue('front_height'));
        $this->assertSame('path', $this->configValue('access_mode'));
        $this->assertSame('pic-compress', $this->configValue('access_path'));
        $this->assertSame('', $this->configValue('access_domain'));

        // 配置项挂在正确的配置组下
        $frontGroupId = (int) ConfigGroup::where('code', 'app_cmspro_imagetool_front_settings')->value('id');
        $item = ConfigItem::where('code', 'app_cmspro_imagetool_front_resize_enabled')->first();
        $this->assertSame($frontGroupId, (int) $item->group_id);
        $this->assertSame('switch', $item->type);
        $this->assertSame('尺寸开关', $item->name);

        // 下拉选项随 manifest 写入
        $formatItem = ConfigItem::where('code', 'app_cmspro_imagetool_front_format')->first();
        $this->assertIsArray($formatItem->options);
        $this->assertCount(8, $formatItem->options);
    }

    public function test_升级同步新增配置项且保留已保存的值(): void
    {
        ConfigItem::where('code', 'app_cmspro_imagetool_quality')->update(['value' => '77']);
        ConfigItem::where('code', 'app_cmspro_imagetool_access_path')->update(['value' => 'my-tool']);
        // 模拟旧版本库没有前台配置项
        ConfigItem::where('code', 'like', 'app_cmspro_imagetool_front_%')->delete();

        (new Install())->upgrade('1.0.1', '1.1.0');

        $this->assertSame('77', $this->configValue('quality'));
        $this->assertSame('my-tool', $this->configValue('access_path'));
        $this->assertSame('jpeg', $this->configValue('front_format'));
        $this->assertSame('75', $this->configValue('front_quality'));
        $this->assertSame(18, ConfigItem::where('code', 'like', 'app_cmspro_imagetool_%')->count());
    }

    public function test_升级清理manifest中已移除的孤儿配置项(): void
    {
        ConfigItem::create([
            'group_id' => 0,
            'name' => '历史字段',
            'code' => 'app_cmspro_imagetool_legacy_key',
            'value' => '1',
            'type' => 'text',
            'status' => 1,
        ]);

        (new Install())->upgrade('1.0.1', '1.1.0');

        $this->assertNull(ConfigItem::where('code', 'app_cmspro_imagetool_legacy_key')->first());
        $this->assertSame(18, ConfigItem::where('code', 'like', 'app_cmspro_imagetool_%')->count());
    }

    public function test_卸载时清理本应用全部配置(): void
    {
        (new Install())->uninstall();

        $this->assertSame(0, ConfigGroup::where('app_id', 'cmspro.imagetool')->count());
        $this->assertSame(0, ConfigItem::where('code', 'like', 'app_cmspro_imagetool_%')->count());
    }

    protected function configValue(string $key): ?string
    {
        $value = ConfigItem::where('code', 'app_cmspro_imagetool_'.$key)->value('value');

        return $value === null ? null : (string) $value;
    }
}