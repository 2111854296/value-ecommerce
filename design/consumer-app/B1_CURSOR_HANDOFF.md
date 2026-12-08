# B1 四页 Cursor V2 统一交接（仅设计资料）
仓库：2111854296/value-ecommerce；设计分支：design/b-ui；主研发分支：dev/initial-homepage（不合并设计分支、不擅自切换或修改当前研发分支）。用户已要求四页按原首页交付模式处理，首页已完成样式调整，禁止重复修改。四页原始拼图的方向确认不是逐页定稿或业务规则确认。
## 获取
先检查当前工作区及分支并保护未提交改动。使用 git fetch origin design/b-ui；另建独立只读设计 worktree（若不存在且当前工作区允许）：git worktree add --detach ../value-ecommerce-design FETCH_HEAD。若已存在则先检查，不强制覆盖或删除。读取本目录和每页目录，不将设计分支整体合并到研发线。
## 实际已回读校验的四页
| 顺序 | 页面 | 本目录相对入口 | PNG校验 | 原生尺寸 |
|---|---|---|---:|---|
| B1-01 | 商城 | [mall/CURSOR_PROMPT.md](mall/CURSOR_PROMPT.md) | 27/27 | 443×773 |
| B1-02 | 视频 | [video/CURSOR_PROMPT.md](video/CURSOR_PROMPT.md) | 17/17 | 443×773 |
| B1-03 | 任务 | [task/CURSOR_PROMPT.md](task/CURSOR_PROMPT.md) | 16/16 | 443×727 |
| B1-04 | 我的 | [me/CURSOR_PROMPT.md](me/CURSOR_PROMPT.md) | 25/25 | 443×727 |
85张PNG含8张参考/标注和77张裁切素材/fixture；源1024×1536、1705124 bytes、SHA-256 892e3fe73b4750cebedc25e10ee625330b7cf25053ed35bd51ab18134abde4dc。每个manifest逐项列真实尺寸、源坐标、SHA-256、Git Blob和用途。参考裁图不是高清独立原图；取样颜色真实，位置人工像素框选约±2px，渐变方向/字体/圆角为工程初值。没有未确认高清重绘，不要凭感觉改版。
## 单页执行
读取根AGENTS、UI Skill、相关references、首页需求、当前实际源码及STATUS/NEXT_TASKS。只在当前授权范围内先完成B1-01商城：打开reference.png与annotated-reference.png；核对manifest；按copy/layout/tokens/reference.rpx.css/STYLE_SPEC实施，五个彩色分类、三列商品，不再使用旧错误双列/纯文字建议。保持公共组件、真实API和路由，不把整张设计图当背景，不把图中示例价格/金额/奖励当业务数据。只在隔离测试中使用商品/视频fixture；视频预览烘焙时长与播放图标，不用于正式媒体或重复叠图。完成ACCEPTANCE真实H5与截图对照，输出实际路由、修改文件、运行地址、截图路径、差异、实际测试结果和未验项；再处理视频、任务、我的。当前不授权擅自修改其它研发线、push、部署、未确认业务，若已有授权仅做本地消费者样式；设计方向/高清独立定稿、H5/真机及代码CI尚未验收。
