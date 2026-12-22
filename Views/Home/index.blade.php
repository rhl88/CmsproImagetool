@php
    /**
     * 在线图片压缩 · 前台工具页
     *
     * 顶部为公开站点栏（主站导航 + 前台账号登录/注册/登录后状态），
     * 主体为标题 + 工具本体 + 简要说明，不带页脚 / FAQ / 外链菜单。
     * 所有图片处理在浏览器本地完成；编码器静态资源由应用 Assets 本地提供。
     *
     * @var array<string, mixed> $frontConfig 后台「前台工具」设置项解析后的默认值
     * @var array<int, array{value:string,label:string,id:string}> $formats 输出格式选项
     * @var string $siteName 站点名称
     * @var string $siteAnalytics 系统统计代码（原始 HTML）
     * @var string $assetVersion 静态资源版本号（文件修改时间）
     * @var string $assetBase 应用静态资源根 URL
     */
    $fmt = $frontConfig['format'];
    $q = (int) $frontConfig['quality'];
    $qPct = max(0, min(100, ($q - 50) / 50 * 100));
    $resizeOn = ! empty($frontConfig['resizeEnabled']);
    $mode = $frontConfig['resizeMode'] === 'custom' ? 'custom' : 'scale';
    $scale = (int) $frontConfig['scale'];
    $scaleRatio = max(0, min(1, ($scale - 10) / 190)) * 100;
@endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>在线图片压缩 - {{ $siteName }}</title>
    <meta name="description" content="免费在线图片压缩工具，支持 JPG、PNG、WebP、AVIF、JXL、GIF、动态 WebP、APNG 批量压缩与格式转换，可按比例缩放或自定义宽高。图片在浏览器本地处理，无需上传服务器。">
    <link rel="icon" type="image/svg+xml" href="{{ asset('apps/cmspro.imagetool/img/favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('apps/cmspro.imagetool/css/app.css') }}?v={{ $assetVersion }}">
    @include('cmspro.imagetool::Partials.public-site-bar-style')
</head>
<body>
@include('cmspro.imagetool::Partials.public-site-bar')
<div class="it-page">
    <header class="it-head">
        <h1 class="it-title">在线图片压缩</h1>
        <p class="it-sub">免费批量压缩 JPG、PNG、WebP 等图片，按需调整画质、尺寸和输出格式。图片在浏览器本地处理，无需上传服务器；压缩结果可逐张下载或打包为 ZIP。</p>
    </header>

    <main class="it-tool">
        <div id="tool-root" class="w-full">
            <div data-slot="card" class="bg-card text-card-foreground border border-border p-3">
                <div>
                    {{-- ===== 文件选择 / 拖放 ===== --}}
                    <div data-tour="file-selector">
                        <div id="dropzone" role="presentation" tabindex="0" class="card-surface border-dashed flex flex-col items-center justify-center w-full min-h-[200px] cursor-pointer transition-colors hover:bg-muted/60 mb-4">
                            <input id="file-input" multiple type="file" accept="image/*,.jpg,.jpeg,.jfif,.png,.apng,.webp,.avif,.jxl,.gif,.bmp,.svg,.tif,.tiff" style="border:0;clip:rect(0, 0, 0, 0);clip-path:inset(50%);height:1px;margin:0 -1px -1px 0;overflow:hidden;padding:0;position:absolute;width:1px;white-space:nowrap" tabindex="-1" aria-label="选择图片文件">
                            <div class="flex flex-col items-center gap-4 text-muted-foreground">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-12 h-12" aria-hidden="true">
                                    <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7"></path>
                                    <line x1="16" y1="5" x2="22" y2="5"></line>
                                    <line x1="19" y1="2" x2="19" y2="8"></line>
                                    <circle cx="9" cy="9" r="2"></circle>
                                    <path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"></path>
                                </svg>
                                <div class="text-center">
                                    <p class="text-sm" id="dropzone-label">选择图片，或将其拖放到此处</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col gap-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:gap-6">
                            {{-- ===== 格式选择 ===== --}}
                            <div data-tour="format-selector" class="md:col-span-2">
                                <div class="card-surface p-4 h-full">
                                    <label class="text-sm flex mb-3 text-[14px]">格式</label>
                                    <div id="format-group" role="radiogroup" aria-required="false" dir="ltr" data-slot="radio-group" class="grid grid-cols-2 sm:grid-cols-4 gap-4" tabindex="0" style="outline:none">
                                        @foreach ($formats as $f)
                                            @php $checked = $f['value'] === $fmt; @endphp
                                            <div class="flex flex-col space-y-2">
                                                <div class="flex items-center space-x-2">
                                                    <button type="button" role="radio" aria-checked="{{ $checked ? 'true' : 'false' }}" data-state="{{ $checked ? 'checked' : 'unchecked' }}" value="{{ $f['value'] }}" data-slot="radio-group-item" class="fmt-radio aspect-square size-4 rounded-full border border-muted-foreground/50 bg-input-bg text-foreground data-[state=checked]:border-foreground transition-colors focus-visible:outline-hidden focus-visible:ring-[3px] focus-visible:ring-foreground/30 disabled:cursor-not-allowed disabled:opacity-50" id="{{ $f['id'] }}" tabindex="-1" data-radix-collection-item="">
                                                        @if ($checked)
                                                            <span data-state="checked" class="flex items-center justify-center"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-circle size-2 fill-current text-current"><circle cx="12" cy="12" r="10"></circle></svg></span>
                                                        @endif
                                                    </button>
                                                    <label for="{{ $f['id'] }}" class="text-sm cursor-pointer text-[14px]">{{ $f['label'] }}</label>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>

                            {{-- ===== 质量 ===== --}}
                            <div data-tour="quality-slider">
                                <div class="card-surface p-4 h-full">
                                    <label class="text-sm flex mb-3 text-[14px]">质量</label>
                                    <div class="w-full space-y-2">
                                        <span dir="ltr" data-orientation="horizontal" aria-disabled="false" data-slot="slider" id="quality-slider" class="relative flex touch-none select-none items-center w-full" style="--radix-slider-thumb-transform:translateX(-50%)">
                                            <span id="quality-track" data-orientation="horizontal" data-slot="slider-track" class="relative w-full grow overflow-hidden rounded-full bg-muted border-0 h-1.5">
                                                <span id="quality-range" data-orientation="horizontal" data-slot="slider-range" class="absolute bg-foreground h-full" style="left:0%;right:{{ 100 - $qPct }}%"></span>
                                            </span>
                                            <span id="quality-thumb-wrap" style="transform:translateX(-50%);position:absolute;left:calc({{ $qPct }}% + 0px)">
                                                <span id="quality-thumb" role="slider" aria-valuemin="50" aria-valuemax="100" aria-valuenow="{{ $q }}" aria-orientation="horizontal" data-orientation="horizontal" tabindex="0" data-slot="slider-thumb" class="block size-4 rounded-full border-2 border-border-strong bg-input-bg transition-colors focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-foreground/30"> </span>
                                            </span>
                                        </span>
                                        <div class="flex justify-between text-sm items-center">
                                            <button type="button" class="q-preset" data-q="50">50%</button>
                                            <span id="quality-value">{{ $q }}%</span>
                                            <button type="button" class="q-preset" data-q="100">100%</button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- ===== 尺寸设置：按比例缩放 / 自定义尺寸 ===== --}}
                            <div data-tour="size-settings">
                                <div class="card-surface p-4 h-full" id="size-card">
                                    <div class="flex items-center gap-2 mb-3">
                                        <h3 class="text-sm text-[14px]">尺寸设置</h3>
                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-circle-help h-4 w-4 text-muted-foreground/60 hover:text-muted-foreground cursor-help" data-slot="tooltip-trigger" aria-hidden="true">
                                            <title>开启后可调整输出图片尺寸：支持按比例缩放，或自定义宽度和高度。</title>
                                            <circle cx="12" cy="12" r="10"></circle>
                                            <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path>
                                            <path d="M12 17h.01"></path>
                                        </svg>
                                        <button type="button" role="switch" aria-checked="{{ $resizeOn ? 'true' : 'false' }}" data-state="{{ $resizeOn ? 'checked' : 'unchecked' }}" value="on" data-slot="switch" class="peer data-[state=checked]:bg-accent data-[state=unchecked]:bg-input focus-visible:border-foreground focus-visible:ring-foreground/30 inline-flex h-[1.15rem] w-8 shrink-0 items-center rounded-full border border-transparent transition-all outline-none focus-visible:ring-[3px] disabled:cursor-not-allowed disabled:opacity-50" id="resize-enabled" aria-label="开启尺寸调整">
                                            <span data-state="{{ $resizeOn ? 'checked' : 'unchecked' }}" data-slot="switch-thumb" class="bg-background pointer-events-none block size-4 rounded-full ring-0 transition-transform data-[state=checked]:translate-x-[calc(100%-2px)] data-[state=unchecked]:translate-x-0"></span>
                                        </button>
                                    </div>
                                    <div id="resize-panel" class="space-y-3" @if (! $resizeOn) hidden @endif>
                                        <div class="seg" role="tablist" aria-label="尺寸调整方式">
                                            <button type="button" role="tab" class="seg-btn" data-resize-mode="ratio" aria-selected="{{ $mode === 'scale' ? 'true' : 'false' }}">按比例缩放</button>
                                            <button type="button" role="tab" class="seg-btn" data-resize-mode="custom" aria-selected="{{ $mode === 'custom' ? 'true' : 'false' }}">自定义尺寸</button>
                                        </div>

                                        {{-- 按比例缩放 --}}
                                        <div id="panel-ratio" class="space-y-3" @if ($mode !== 'scale') hidden @endif>
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <label class="text-sm" for="scale-percent">缩放比例:</label>
                                                <div class="flex items-center gap-1.5">
                                                    <input id="scale-percent" class="flex border border-input bg-input-bg px-3 py-1 text-base transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-foreground focus-visible:ring-[3px] focus-visible:ring-foreground/20 md:text-sm w-20 h-9" min="1" max="500" step="1" type="number" value="{{ $scale }}" inputmode="numeric">
                                                    <span class="text-sm text-muted-foreground">%</span>
                                                </div>
                                            </div>
                                            <div class="w-full space-y-2">
                                                <span dir="ltr" data-orientation="horizontal" data-slot="slider" id="scale-slider" class="relative flex touch-none select-none items-center w-full">
                                                    <span id="scale-track" data-orientation="horizontal" data-slot="slider-track" class="relative w-full grow overflow-hidden rounded-full bg-muted border-0 h-1.5">
                                                        <span id="scale-range" data-orientation="horizontal" data-slot="slider-range" class="absolute bg-foreground h-full" style="left:0%;right:{{ 100 - $scaleRatio }}%"></span>
                                                    </span>
                                                    <span id="scale-thumb-wrap" style="transform:translateX(-50%);position:absolute;left:calc({{ $scaleRatio }}% + 0px)">
                                                        <span id="scale-thumb" role="slider" aria-valuemin="10" aria-valuemax="200" aria-valuenow="{{ $scale }}" aria-orientation="horizontal" data-orientation="horizontal" tabindex="0" data-slot="slider-thumb" class="block size-4 rounded-full border-2 border-border-strong bg-input-bg transition-colors focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-foreground/30"> </span>
                                                    </span>
                                                </span>
                                                <div class="flex justify-between items-center text-xs text-muted-foreground">
                                                    <span>10%</span>
                                                    <span>200%</span>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-2 flex-wrap">
                                                @foreach ([25, 50, 75, 100, 150] as $preset)
                                                    <button type="button" class="chip" data-scale="{{ $preset }}" aria-pressed="{{ $scale === $preset ? 'true' : 'false' }}">{{ $preset }}%</button>
                                                @endforeach
                                            </div>
                                            <p class="mode-hint">按每张图片的原始宽高等比例缩放，适合统一缩小或放大整批图片。</p>
                                        </div>

                                        {{-- 自定义尺寸 --}}
                                        <div id="panel-custom" class="space-y-2" @if ($mode !== 'custom') hidden @endif>
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <div class="flex items-center gap-2">
                                                    <label class="text-sm" for="custom-width">宽度:</label>
                                                    <input id="custom-width" class="flex border border-input bg-input-bg px-3 py-1 text-base transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-foreground focus-visible:ring-[3px] focus-visible:ring-foreground/20 md:text-sm w-20 h-9" min="0" max="9999" type="number" value="{{ $frontConfig['width'] }}" inputmode="numeric">
                                                </div>
                                                <div class="flex items-center justify-center">
                                                    <button type="button" id="ratio-lock" class="link-toggle" data-locked="false" aria-pressed="false" aria-label="锁定宽高比" title="锁定宽高比">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-unlink2 h-4 w-4" id="ratio-lock-icon">
                                                            <path d="M15 7h2a5 5 0 0 1 0 10h-2m-6 0H7A5 5 0 0 1 7 7h2"></path>
                                                        </svg>
                                                    </button>
                                                </div>
                                                <div class="flex items-center gap-2">
                                                    <label class="text-sm" for="custom-height">高度:</label>
                                                    <input id="custom-height" class="flex border border-input bg-input-bg px-3 py-1 text-base transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-foreground focus-visible:ring-[3px] focus-visible:ring-foreground/20 md:text-sm w-20 h-9" min="0" max="9999" type="number" value="{{ $frontConfig['height'] }}" inputmode="numeric">
                                                </div>
                                            </div>
                                            <p class="mode-hint" id="custom-hint">留空则保持原始尺寸；只填一边时另一边按原图比例自动计算。点击中间的链接图标可锁定宽高比。</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- ===== 操作按钮 ===== --}}
                    <div class="flex flex-col sm:flex-row gap-4 mt-6">
                        <button id="start-btn" type="button" data-slot="button" class="inline-flex items-center justify-center whitespace-nowrap text-sm ring-offset-background transition-[color,background-color,border-color,box-shadow] duration-150 ease-in-out gap-2 select-none focus-visible:outline-hidden focus-visible:ring-[3px] focus-visible:ring-foreground/30 disabled:pointer-events-none disabled:opacity-50 bg-main text-main-foreground border-2 border-border-strong rounded-xs hover:bg-main-hover hover:shadow-hard active:bg-main-active h-11 px-6 py-2 flex-1 min-w-[120px]" disabled>开始压缩</button>
                        <button id="clear-btn" type="button" data-slot="button" class="inline-flex items-center justify-center whitespace-nowrap text-sm ring-offset-background transition-[color,background-color,border-color,box-shadow] duration-150 ease-in-out gap-2 select-none focus-visible:outline-hidden focus-visible:ring-[3px] focus-visible:ring-foreground/30 disabled:pointer-events-none disabled:opacity-50 bg-main text-main-foreground border-2 border-border-strong rounded-xs hover:bg-main-hover hover:shadow-hard active:bg-main-active h-11 px-6 py-2 flex-1 min-w-[100px]" disabled>清除全部</button>
                        <button id="download-btn" type="button" data-slot="button" class="inline-flex items-center justify-center whitespace-nowrap text-sm ring-offset-background transition-[color,background-color,border-color,box-shadow] duration-150 ease-in-out gap-2 select-none focus-visible:outline-hidden focus-visible:ring-[3px] focus-visible:ring-foreground/30 disabled:pointer-events-none disabled:opacity-50 bg-main text-main-foreground border-2 border-border-strong rounded-xs hover:bg-main-hover hover:shadow-hard active:bg-main-active h-11 px-6 py-2 flex-1 min-w-[120px]" disabled>下载全部</button>
                    </div>

                    {{-- ===== 文件列表 ===== --}}
                    <div class="mt-6" id="file-area"></div>
                </div>
            </div>
        </div>

        <noscript>
            <p class="it-notes" style="margin-top:20px">本工具依赖浏览器脚本在本地完成图片压缩，请启用 JavaScript 后重新打开页面。</p>
        </noscript>
    </main>

    {{-- ===== 简要说明 ===== --}}
    <section class="it-notes" aria-label="使用说明">
        <h2 class="it-notes-title">使用说明</h2>
        <ul class="it-notes-list">
            <li><b>本地处理</b>：图片只在你的浏览器内解码与重编码，不会上传到服务器，关闭页面即清除。</li>
            <li><b>格式与画质</b>：支持输出 JPG、PNG、WebP、AVIF、JXL、GIF、动态 WebP、APNG；JPG、WebP、AVIF、JXL 可调节压缩质量（50%–100%），PNG 与 GIF 等无损或调色板格式不使用该参数。</li>
            <li><b>尺寸调整</b>：开启「尺寸设置」后可选「按比例缩放」（1%–500%）或「自定义尺寸」；自定义模式下留空一边会按原图比例自动计算另一边，点击中间链接图标可锁定宽高比，两边都填时按框内等比适配。</li>
            <li><b>下载</b>：压缩完成后可逐张下载，也可「下载全部」打包为 ZIP；只有一张结果时直接下载该图片。</li>
            <li><b>浏览器要求</b>：建议使用最新版 Chrome、Edge、Firefox 或 Safari；AVIF、JXL、GIF、APNG 输出由浏览器加载页面内置编码器完成，首次使用会多花一点时间。</li>
        </ul>
    </section>
</div>

<div class="toast-box" id="toast-box" role="status" aria-live="polite"></div>

<script>
    window.IMAGETOOL_CONFIG = @json($frontConfig);
    window.IMAGETOOL_ASSET_BASE = @json($assetBase, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
</script>
<script src="{{ asset('apps/cmspro.imagetool/js/app.js') }}?v={{ $assetVersion }}"></script>
@if (! empty($siteAnalytics))
    {!! $siteAnalytics !!}
@endif
</body>
</html>