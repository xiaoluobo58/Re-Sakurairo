**简体中文** | [繁體中文](README_tw.md) | [English](README_en.md) | [日本語](README_ja.md)

<h1 align="left">Re: Sakurairo ——— 从零开始的Sakura主题</h1>


> Sakurairo 主题的社区维护重构版

[![GitHub release](https://img.shields.io/github/v/release/xiaoluobo58/Re-Sakurairo.svg?style=for-the-badge&logo=appveyor)](https://github.com/xiaoluobo58/Re-Sakurairo/releases)
[![GitHub Release Date](https://img.shields.io/github/release-date/xiaoluobo58/Re-Sakurairo?style=for-the-badge&logo=appveyor)](https://github.com/xiaoluobo58/Re-Sakurairo/releases)
![GitHub code size in bytes](https://img.shields.io/github/languages/code-size/xiaoluobo58/Re-Sakurairo?style=for-the-badge&logo=appveyor)
[![jsDelivr hits (GitHub)](https://img.shields.io/jsdelivr/gh/hm/xiaoluobo58/Re-Sakurairo?color=red&logo=jsdelivr&logoColor=red&style=for-the-badge)](https://www.jsdelivr.com/package/gh/xiaoluobo58/Re-Sakurairo)

## 你们这项目与原Sakurairo比起来有何不同？
- 重构了说说系统！UI与体验更加现代化，像发推特和QQ空间一样在你的博客上发布说说吧~
- 新增「书架页面模板」，支持自动同步诸如NeoDB之类平台的书单，你现在可以在博客上分享你的书单了~
- 重构和修复了评论区QQ号系统（大概吧？）
- 支持WordPress原生方式更新
- 更加频繁的维护
- 更多功能更新！
- 大幅删减了原项目之石山代码
- 修复了若干上游未修复之安全漏洞

## 项目待办：

- [x] 重构说说系统
- [x] 合并上游自动关闭之实用PR
- [x] “书架”模板开发
- [x] [修复 QQ 评论头像，支持自定义昵称接口](docs/qq-comments.md)
- [ ] “留言板”模板开发
- [ ] 拓展评论区表情包系统
- [ ] 重构B站等级系统

## 做出贡献

我们非常欢迎你的贡献！如果你有什么好点子，请提出[Issue](https://github.com/xiaoluobo58/Re-Sakurairo/issues/new/choose)。如果你能帮助我们开发待办项目中的功能，我们将感激不尽~

## 主题贡献：

感谢Sakura V3以及原Sakurairo项目维护者做出的贡献！

## 主题说明：

### 下载及使用相关：

- 正式版请查看 [GitHub Releases](https://github.com/xiaoluobo58/Re-Sakurairo/releases)，开发版可下载 [main 分支 ZIP](https://github.com/xiaoluobo58/Re-Sakurairo/archive/refs/heads/main.zip)。

- 启用主题后，可在 WordPress 后台的「仪表盘 → 更新」检查并安装更新。正式版（默认）跟随 GitHub 标记的 Latest，预览版取正式版和预发布版中版本号最高的一个，也可在主题设置里关闭检查。

- 主题从 GitHub 读取[静态更新清单](https://raw.githubusercontent.com/xiaoluobo58/Re-Sakurairo/main/update.json)，无需访问 GitHub REST API。检查更新和下载 ZIP 均优先直连 GitHub，失败时自动尝试 gh-proxy.org。安装前会校验 SHA-256。若清单和 ZIP 都需要代理，主题还会通过 jsDelivr 核对清单，无法确认时停止安装。

- 书架模板的 NeoDB 同步、豆瓣迁移和发布方法见[书架使用说明](docs/bookshelf.md)。

- 发布时请让 GitHub Release 的标签与 `style.css` 中的 `Version` 一致（标签可以带 `v` 前缀），预览版请标记为预发布。建议在草稿中先上传一个 `Re-Sakurairo*.zip` 主题包，没有附件时会使用标签源码 ZIP。发布后 GitHub Actions 会核对 ZIP 里的版本号并更新 `main` 分支的 `update.json`。单独替换附件后，请在 Actions 中手动运行 **Update theme manifest**。

- 在确认你遇到的现象确实是一个 Bug 后，请在 [Issues](https://github.com/xiaoluobo58/Re-Sakurairo/issues/new/choose) 提交问题，并为该问题尽可能的描述清楚，
按照提供的 issue 模板进行填写，谢谢配合。

### 开源相关：

- 本主题**基于 [Sakura V3 Series](https://github.com/mashirozx/sakura/tree/3.x) 与[Sakurairo](https://github.com/mirai-mamori/Sakurairo)主题进行重构开发**，使用 [GPL V2.0](LICENSE) 协议开源。

- 本主题使用了部分来自互联网的特效。由于版权及开源协议不明，无法具体说明相关信息。如果本主题使用到您制作的特效，烦请您通过Github Issues系统来与我们取得联系。

### 引用相关：

- 本主题社交网络图标中，流畅设计图标引用于由 Paradox 设计的 Fluent 图标包

- 本主题社交网络图标中，沐氢图标引用于由缄默设计的沐氢图标包

### 依赖相关：

- 本主题使用 Codestar [Codestar Framework](https://github.com/Codestar/codestar-framework) 作为设置框架

- 本主题使用 Themeum [Kirki](https://github.com/themeum/kirki) 以提供可视化编辑器相关功能
