# V3.1 国际化验证记录

- 基线：原始 V3.0 ZIP。131 个原型总览页面入口，138 个 HTML 文件（包括设计变体及总览），均注入独立语言层。未逐页执行所有语言切换。英文语言包 1356 个词条，词条数不等于全量 UI 翻译覆盖率。
- 保持原有业务引擎及历史页面业务脚本不变。新文件：i18n31.js、i18n31.css、locales/zh-CN.js、locales/en-US.js、locales/en-US.json。
- Chromium 测试：实际加载源码脚本及 CSS，使用模拟 localStorage（环境限制真实 HTTP 导航）。每页执行切换 English 再切回简体中文，核对 JSON.stringify(S) 前后一致、所有非语言选择器的 option.value 前后一致、页面 lang 及语言入口存在，记录异常和主滚动区溢出。

| 页面 | 结果 | 英文模式未识别片段数（含姓名及数据，不是覆盖率） | H5 主内容溢出 |
|---|---|---:|---|
| pages/platform/home.html | 通过 | 17 | 未测 |
| pages/pc/settings.html | 通过 | 35 | 未测 |
| pages/pc/orders.html | 通过 | 21 | 未测 |
| pages/staff/settings.html | 通过 | 8 | 0px |
| pages/staff/profile.html | 通过 | 6 | 0px |
| pages/dealer/settings.html | 通过 | 6 | 0px |
| pages/dealer/catalog.html | 通过 | 5 | 0px |
| pages/dealer-pc/catalog.html | 通过 | 26 | 未测 |
| pages/dealer-pc/settings.html | 通过 | 7 | 未测 |

## 限制

- 未执行所有页面、弹窗及业务交易路径的英文回归；部分旧长说明及动态文案仍显示中文。
- 测试采用源码注入和模拟本地存储，未验证真实 HTTP 下多 iframe / 多标签页同步、跨刷新持久化及真实设备。未验证全部小屏宽度。
- 原型语言偏好与生产账号、服务端租户、真实商品多语言资料、英文搜索索引和多语言单据生成尚未联动。页面显示翻译不能替代生产语义化 key；英语对用户自定义中文资料不保证翻译。原业务格式及导出不随语言变化。
- 初次测试的脚本内联注入因 HTML 解析失败，改用逐个注入实际 JS 文件后通过以上测试；此问题属于测试载入方式，不是已确认的项目运行错误。
