# MarketProject - 电商平台系统

## 项目概述
基于原生 PHP + MySQL 开发的地方特产电商平台，支持买家、卖家、管理员三种角色。

## 核心功能

### 用户模块
- **买家**：浏览商品、加入购物车、下单支付、收藏商品、查看订单
- **卖家**：发布商品、管理库存、处理订单、查看销售数据
- **管理员**：用户管理（冻结/解冻账号）、创建卖家账号、数据监控

### 商品管理
- 商品状态：draft（草稿）、active（上架）、archived（已归档）
- 支持图片上传、库存管理、价格设置
- 商品分类、推荐系统、浏览记录

### 订单系统
- 购物车管理
- 订单创建与支付（支持存储过程计算总额）
- 多卖家订单分拆
- 订单状态跟踪

### 自动化机制
- **触发器 trg_user_freeze**：
  - 冻结用户时自动归档其所有商品
  - 解冻用户时自动恢复商品为上架状态
  - 自动记录违规日志

## 技术栈
- **后端**：PHP 8.x（原生 mysqli）
- **数据库**：MySQL/MariaDB（InnoDB 引擎）
- **前端**：Bootstrap 5 + 原生 JavaScript
- **服务器**：WAMP/Apache

## 数据库对象

### 主要数据表
- `users`：用户表（status: active/frozen/deleted）
- `products`：商品表（status: draft/active/archived）
- `orders`：订单表
- `order_details`：订单明细
- `order_sellers`：订单卖家关联
- `carts`：购物车
- `categories`：分类表
- `violation_logs`：违规记录（type, severity, description）
- `favorites`：收藏夹
- `product_views`：浏览记录
- `addresses`：收货地址

### 存储过程
- `proc_calc_total`：计算订单总金额并更新订单表

### 触发器
- `trg_user_freeze`：用户冻结/解冻时自动管理商品状态

### 视图
- `view_product_info`：商品信息视图

## 项目结构
```
MarketProject/
├── config/
│   └── db.php              # 数据库连接配置
├── includes/
│   └── navbar.php          # 导航栏组件
├── assets/
│   └── uploads/            # 商品图片上传目录
├── sql/
│   └── schema.sql          # 数据库结构定义
├── index.php               # 首页（商品列表）
├── login.php               # 用户登录
├── register.php            # 用户注册
├── admin_login.php         # 管理员登录
├── admin.php               # 管理员后台
├── seller.php              # 卖家中心
├── cart.php                # 购物车
├── checkout.php            # 结算页面
├── payment.php             # 支付页面
├── product.php             # 商品详情
├── my_orders.php           # 我的订单
├── seller_orders.php       # 卖家订单
├── favorites.php           # 我的收藏
├── complaints.php          # 投诉管理
├── leaderboard.php         # 排行榜
└── recommend.php           # 推荐系统
```

## 部署说明

### 1. 数据库初始化
```sql
-- 导入数据库结构
mysql -u root -p < sql/schema.sql
```

### 2. 配置数据库连接
编辑 `config/db.php`，设置数据库连接参数：
```php
$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'market_db';
```

### 3. 文件权限
确保 `assets/uploads/` 目录有写权限：
```bash
chmod 755 assets/uploads
```

### 4. 访问系统
- 首页：`http://localhost/MarketProject/`
- 管理员后台：`http://localhost/MarketProject/admin_login.php`
  - 默认管理员账号：admin / admin

## 核心业务逻辑

### 用户冻结机制
1. 管理员在后台点击"冻结"按钮，填写违规原因
2. 系统执行 `UPDATE users SET status='frozen'`
3. 触发器 `trg_user_freeze` 自动执行：
   - 将该卖家的所有商品状态改为 `archived`
   - 在 `violation_logs` 表插入记录
4. 前台商品列表只显示 `status='active'` 的商品

### 用户解冻机制
1. 管理员点击"解冻"按钮
2. 系统执行 `UPDATE users SET status='active'`
3. 触发器自动执行：
   - 将该卖家的已归档商品恢复为 `active`
   - 记录解冻日志

### 订单结算流程
1. 用户在购物车点击"结算"
2. 系统创建订单记录
3. 调用存储过程 `CALL proc_calc_total(order_id, @total)`
4. 存储过程计算订单明细总额并更新 `orders.total_amount`
5. 跳转支付页面

## 注意事项
- 用户密码使用 `password_hash()` 加密
- 所有用户输入都经过转义处理防止 SQL 注入
- 使用 InnoDB 引擎支持事务和外键约束
- 触发器自动管理商品状态，无需手动维护

## 开发者信息
- 字符集：UTF-8mb4（支持中文和 Emoji）
- 时区：系统默认
- PHP 版本要求：>= 7.4

## 许可证
MIT License


本项目是深圳大学数据库实验四的实现，系一个用于练手的电商风格 PHP 项目，基于原生 PHP + MySQL（适合在 WAMP/LAMP 环境下运行）。本仓库作为长期练手平台，计划会逐步加入 Redis 缓存、全文检索、用户画像、推荐与搜索、测试与 CI 等功能。

**状态**: 开发中 — 可本地运行用于开发与测试。

**快速定位**
- 调试页面: [debug.php](debug.php)
- 数据库 schema: [sql/schema.sql](sql/schema.sql)

**主要目标**
- 提供一个轻量的、可扩展的练手项目
- 逐步实现性能优化（Redis 缓存）、搜索（全文检索）、个性化推荐与用户画像
- 保持代码简单，便于学习与实验

**本地准备 (Windows / WAMP)**
1. 将项目放到 WAMP 的 `www` 目录下（例如 `e:/wamp64/www/MarketProject`）。
2. 启动 WAMP（Apache + MySQL）。
3. 导入数据库架构：在 phpMyAdmin 或 mysql 命令行中运行 `sql/schema.sql`。
4. 编辑数据库配置文件 `config/db.php`，填写主机、用户名、密码与数据库名。

示例：在命令行中导入（假设 MySQL 已在 PATH 中）：
```
mysql -u root -p market_db < sql/schema.sql
```

**运行**
- 在浏览器中打开 `http://localhost/MarketProject/`。
- 开发期间可访问 `debug.php` 查看环境、表结构与测试插入；生产环境请删除或保护该文件。

**重要文件说明**
- `index.php` — 站点入口（展示商品等）
- `product.php` — 商品详情页
- `cart.php`, `checkout.php`, `payment.php` — 购物流程相关
- `login.php`, `register.php`, `admin.php` — 用户与管理员功能
- `config/db.php` — 数据库连接与封装
- `sql/schema.sql` — 数据库表结构

**管理员密码说明**
- 管理员账号 admin
- 管理员密码 hash_admin

- 其余密码一般均为123456

**安全与注意事项**
- `debug.php` 包含数据库写入测试，仅限本地或管理员使用。上线前务必删除或严格限制访问。
- 使用 `password_hash()`/`password_verify()` 管理用户密码（项目中已有示例）。
- 对所有外部输入使用 `htmlspecialchars()` 和 Prepared Statements（已在部分地方使用）。

**开发与贡献指南**
- 建议新功能先在本地分支开发并测试。
- 提交前运行手动测试：注册、登录、下单流程、管理员页面。
- 欢迎提交 Issue 与 Pull Request，描述你的改动和测试步骤。

**示例改进想法**
- 将 `favorites.php`、`recommend.php` 扩展为异步推荐 API
- 在 `assets/uploads/` 使用分层存储与 CDN 支持

**License**
- 本仓库默认采用 MIT 协议。


