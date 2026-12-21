# 前台在线压缩工具 · 本地自托管编码器

前台「在线图片压缩」工具需要 AVIF / JXL / GIF / APNG 四类编码器。为保证内网、离线环境可用且不依赖第三方 CDN，
这些库已全部下载并随应用一起分发（`Assets/js/vendor/`），页面通过 `window.IMAGETOOL_ASSET_BASE` 注入的本地路径动态加载。

## 文件清单与来源

| 文件 | 来源包 | 版本 | 许可 | 用途 |
| ---- | ---- | ---- | ---- | ---- |
| `jsquash/avif/avif.js`、`avif_enc.js`、`avif_enc.wasm`、`avif_dec.js`、`avif_dec.wasm` | [@jsquash/avif](https://www.npmjs.com/package/@jsquash/avif) | 2.1.1 | MIT | AVIF 编码（基于 libavif / SVT-AV1，WASM 单线程版本） |
| `jsquash/jxl/jxl.js`、`jxl_enc.js`、`jxl_enc.wasm`、`jxl_dec.js`、`jxl_dec.wasm` | [@jsquash/jxl](https://www.npmjs.com/package/@jsquash/jxl) | 1.3.0 | MIT | JXL 编码（基于 libjxl，WASM 单线程版本） |
| `gifenc.js` | [gifenc](https://www.npmjs.com/package/gifenc) | 1.0.3 | MIT | GIF 调色板量化与编码 |
| `upng.js`、`pako.js` | [upng-js](https://www.npmjs.com/package/upng-js) + [pako](https://www.npmjs.com/package/pako) | 2.1.0 / 1.0.6 | MIT | APNG 编码（UPNG 依赖 pako 做 zlib 压缩） |
| `wasm-feature-detect.js` | [wasm-feature-detect](https://www.npmjs.com/package/wasm-feature-detect) | 1.8.0 | MIT | @jsquash 编码器运行时特性检测 |

JPG / PNG / WebP 输出使用浏览器原生 `canvas.toBlob`，不需要额外库。

## 本地化改动

1. 去掉原文件顶部的 CDN 横幅注释；
2. 将 `@jsquash` 内部的裸模块说明符与 `/npm/...` 绝对路径改为相对路径（`import.meta.url` 相对定位 WASM 文件，`wasm-feature-detect` 引用 `../../wasm-feature-detect.js`）；
3. 仅保留单线程（无 `_mt`）WASM 变体，避免依赖跨源隔离（COOP/COEP）响应头；
4. 不包含任何 CDN 域名或 npm 绝对路径引用，可通过全文检索 `jsdelivr` / `unpkg` / `/npm/` 校验。

## 许可说明

以上依赖均为 MIT 许可（具体以各项目仓库的 LICENSE 声明为准），允许随应用再分发；版权归各项目作者所有。
升级这些库时请同步更新本表，并确认编码器能在 Chrome / Edge / Firefox 中正常产出对应格式。